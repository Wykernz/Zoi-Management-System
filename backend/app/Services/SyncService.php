<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\IdempotencyKey;
use App\Models\InventoryItem;
use App\Models\Order;
use App\Models\OrderFulfillmentStep;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class SyncService
{
    /**
     * Ordered parent-before-child map so foreign keys resolve cleanly during push.
     *
     * @var array<string, class-string<Model>>
     */
    public const ENTITIES = [
        'customers' => Customer::class,
        'products' => Product::class,
        'product_variants' => ProductVariant::class,
        'orders' => Order::class,
        'order_items' => OrderItem::class,
        'order_fulfillment_steps' => OrderFulfillmentStep::class,
        'payments' => Payment::class,
        'expenses' => Expense::class,
        'inventory_items' => InventoryItem::class,
    ];

    /**
     * Apply a batch of offline outbox mutations with idempotency keys & Last-Write-Wins (LWW).
     *
     * @param  list<array<string, mixed>>  $mutations
     * @return array{server_time: string, results: list<array<string, mixed>>}
     */
    public function push(array $mutations, User $actor): array
    {
        $results = [];

        foreach ($mutations as $mutation) {
            $idempotencyKey = trim((string) ($mutation['idempotency_key'] ?? ''));
            $entity = (string) ($mutation['entity'] ?? '');
            $action = strtolower((string) ($mutation['action'] ?? ''));
            $recordId = (string) ($mutation['id'] ?? ($mutation['data']['id'] ?? ''));
            $data = is_array($mutation['data'] ?? null) ? $mutation['data'] : [];
            $clientUpdatedAt = isset($mutation['updated_at'])
                ? Carbon::parse($mutation['updated_at'])->utc()
                : (isset($data['updated_at']) ? Carbon::parse($data['updated_at'])->utc() : now()->utc());

            if ($idempotencyKey === '') {
                $results[] = [
                    'idempotency_key' => null,
                    'entity' => $entity,
                    'id' => $recordId,
                    'status' => 'rejected',
                    'message' => 'Missing idempotency_key.',
                ];

                continue;
            }

            $existingKey = IdempotencyKey::where('key', $idempotencyKey)->first();
            if ($existingKey) {
                $results[] = array_merge($existingKey->response_body, [
                    'status' => 'duplicate',
                ]);

                continue;
            }

            if (! isset(self::ENTITIES[$entity])) {
                $results[] = $this->storeResult($idempotencyKey, $actor, [
                    'idempotency_key' => $idempotencyKey,
                    'entity' => $entity,
                    'id' => $recordId,
                    'status' => 'rejected',
                    'message' => "Unsupported entity '{$entity}'.",
                ], 422);

                continue;
            }

            if (! in_array($action, ['create', 'update', 'delete'], true)) {
                $results[] = $this->storeResult($idempotencyKey, $actor, [
                    'idempotency_key' => $idempotencyKey,
                    'entity' => $entity,
                    'id' => $recordId,
                    'status' => 'rejected',
                    'message' => "Unsupported action '{$action}'.",
                ], 422);

                continue;
            }

            if ($recordId === '' || ! Str::isUuid($recordId)) {
                $results[] = $this->storeResult($idempotencyKey, $actor, [
                    'idempotency_key' => $idempotencyKey,
                    'entity' => $entity,
                    'id' => $recordId,
                    'status' => 'rejected',
                    'message' => 'A valid client-generated UUID id is required.',
                ], 422);

                continue;
            }

            try {
                $result = DB::transaction(fn () => $this->applyMutation(
                    $entity,
                    self::ENTITIES[$entity],
                    $action,
                    $recordId,
                    $data,
                    $clientUpdatedAt,
                    $actor,
                    $idempotencyKey
                ));

                $results[] = $this->storeResult($idempotencyKey, $actor, $result, 200);
            } catch (Throwable $e) {
                $results[] = [
                    'idempotency_key' => $idempotencyKey,
                    'entity' => $entity,
                    'id' => $recordId,
                    'status' => 'rejected',
                    'message' => $e->getMessage(),
                ];
            }
        }

        return [
            'server_time' => now()->toIso8601ZuluString(),
            'results' => $results,
        ];
    }

    /**
     * Return all records (including soft-deleted tombstones) changed after $since.
     *
     * @return array{server_time: string, since: string|null, changes: array<string, list<array<string, mixed>>>}
     */
    public function pull(?string $since = null): array
    {
        $sinceCarbon = $since ? Carbon::parse($since)->setTimezone((string) config('app.timezone', 'UTC')) : null;
        $changes = [];

        if (DB::connection()->getDriverName() === 'pgsql') {
            $selects = [];
            $bindings = [];
            $sinceStr = $sinceCarbon?->format('Y-m-d H:i:s');

            foreach (array_keys(self::ENTITIES) as $entity) {
                if ($sinceStr !== null) {
                    $selects[] = "COALESCE((SELECT json_agg(row_to_json(t)) FROM (SELECT * FROM \"{$entity}\" WHERE \"updated_at\" > ? ORDER BY \"updated_at\") t), '[]'::json) AS \"{$entity}\"";
                    $bindings[] = $sinceStr;
                } else {
                    $selects[] = "COALESCE((SELECT json_agg(row_to_json(t)) FROM (SELECT * FROM \"{$entity}\" ORDER BY \"updated_at\") t), '[]'::json) AS \"{$entity}\"";
                }
            }

            $row = (array) DB::selectOne('SELECT '.implode(', ', $selects), $bindings);

            foreach (array_keys(self::ENTITIES) as $entity) {
                $raw = $row[$entity] ?? '[]';
                $changes[$entity] = is_string($raw) ? (json_decode($raw, true) ?: []) : (array) $raw;
            }
        } else {
            foreach (self::ENTITIES as $entity => $modelClass) {
                $query = $modelClass::withTrashed()->orderBy('updated_at');

                if ($sinceCarbon) {
                    $query->where('updated_at', '>', $sinceCarbon);
                }

                $changes[$entity] = $query->get()->map(fn (Model $m) => $m->toArray())->values()->all();
            }
        }

        return [
            'server_time' => now()->toIso8601ZuluString(),
            'since' => $sinceCarbon?->toIso8601ZuluString(),
            'changes' => $changes,
        ];
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function applyMutation(
        string $entity,
        string $modelClass,
        string $action,
        string $recordId,
        array $data,
        Carbon $clientUpdatedAt,
        User $actor,
        string $idempotencyKey
    ): array {
        /** @var Model|null $existing */
        $existing = $modelClass::withTrashed()->find($recordId);

        // Last-Write-Wins conflict check: if server has a newer update, server wins
        $serverUpdatedAt = $existing?->updated_at ? $existing->updated_at->copy()->utc() : null;
        if ($existing && $serverUpdatedAt && $serverUpdatedAt->greaterThan($clientUpdatedAt)) {
            return [
                'idempotency_key' => $idempotencyKey,
                'entity' => $entity,
                'id' => $recordId,
                'status' => 'conflict_server_wins',
                'server_record' => $existing->toArray(),
            ];
        }

        $appTz = (string) config('app.timezone', 'UTC');
        $dbTime = $clientUpdatedAt->copy()->setTimezone($appTz)->format('Y-m-d H:i:s');

        if ($action === 'delete') {
            if ($existing && ! $existing->trashed()) {
                $existing->timestamps = false;
                $existing->setAttribute('deleted_at', $dbTime);
                $existing->setAttribute('updated_at', $dbTime);
                $existing->save();
            }

            return [
                'idempotency_key' => $idempotencyKey,
                'entity' => $entity,
                'id' => $recordId,
                'status' => 'accepted',
                'server_record' => $existing?->fresh()?->toArray(),
            ];
        }

        $fillable = (new $modelClass)->getFillable();
        $payload = array_intersect_key($data, array_flip($fillable));
        $payload['id'] = $recordId;

        if ($entity === 'products' && empty($payload['slug'])) {
            $payload['slug'] = Str::slug((string) ($payload['name'] ?? 'product')).'-'.substr($recordId, 0, 8);
        }

        if ($entity === 'orders' && empty($payload['order_reference'])) {
            $next = Order::withTrashed()->count() + 1;
            while (Order::withTrashed()->where('order_reference', "Order {$next}")->exists()) {
                $next++;
            }
            $payload['order_reference'] = "Order {$next}";
        }

        if ($entity === 'orders' && ! $existing && empty($payload['created_by'])) {
            $payload['created_by'] = $actor->id;
        }

        if ($entity === 'payments' && ! $existing && empty($payload['recorded_by'])) {
            $payload['recorded_by'] = $actor->id;
        }

        if ($entity === 'expenses' && ! $existing && empty($payload['created_by'])) {
            $payload['created_by'] = $actor->id;
        }

        if ($existing) {
            if ($existing->trashed() && empty($data['deleted_at'])) {
                $existing->restore();
            }
            $existing->fill($payload);
            $existing->setAttribute('updated_at', $dbTime);
            $existing->timestamps = false;
            $existing->save();
            $record = $existing;
        } else {
            /** @var Model $record */
            $record = new $modelClass;
            $record->fill($payload);
            $createdAt = isset($data['created_at']) ? Carbon::parse($data['created_at']) : $clientUpdatedAt;
            $record->setAttribute('created_at', $createdAt->copy()->setTimezone($appTz)->format('Y-m-d H:i:s'));
            $record->setAttribute('updated_at', $dbTime);
            $record->timestamps = false;
            $record->save();
        }

        // Recalculate parent order paid total when payments sync
        if ($entity === 'payments' && $record instanceof Payment) {
            $this->recalculateOrderPayment($record->order_id);
        }

        return [
            'idempotency_key' => $idempotencyKey,
            'entity' => $entity,
            'id' => $recordId,
            'status' => 'accepted',
            'server_record' => $record->fresh()->toArray(),
        ];
    }

    private function recalculateOrderPayment(string $orderId): void
    {
        $order = Order::find($orderId);
        if (! $order) {
            return;
        }

        $collected = (float) $order->payments()
            ->where('status', 'posted')
            ->whereIn('payment_type', ['down_payment', 'payment'])
            ->sum('amount');

        $refunded = (float) $order->payments()
            ->where('status', 'posted')
            ->where('payment_type', 'refund')
            ->sum('amount');

        $netPaid = max(0.0, round($collected - $refunded, 2));
        $totalDue = round((float) $order->total_amount, 2);

        $status = match (true) {
            $collected <= 0.0 => 'unpaid',
            $refunded > 0.0 && $netPaid <= 0.0 => 'refunded',
            $refunded > 0.0 && $netPaid < $totalDue => 'partially_refunded',
            $totalDue > 0.0 && $netPaid >= $totalDue => 'fully_paid',
            default => 'partially_paid',
        };

        $order->update([
            'amount_paid' => $netPaid,
            'payment_status' => $status,
        ]);
    }

    /**
     * @param  array<string, mixed>  $responseBody
     * @return array<string, mixed>
     */
    private function storeResult(string $key, User $actor, array $responseBody, int $statusCode): array
    {
        IdempotencyKey::firstOrCreate(
            ['key' => $key],
            [
                'user_id' => $actor->id,
                'method' => 'POST',
                'path' => '/api/sync/push',
                'status_code' => $statusCode,
                'response_body' => $responseBody,
                'created_at' => now(),
            ]
        );

        return $responseBody;
    }
}
