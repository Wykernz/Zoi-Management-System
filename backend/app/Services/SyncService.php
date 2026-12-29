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
     * Apply a batch of offline outbox mutations with batched idempotency checks,
     * pre-loaded entity lookups, single-transaction happy path, and Last-Write-Wins (LWW).
     *
     * @param  list<array<string, mixed>>  $mutations
     * @return array{server_time: string, results: list<array<string, mixed>>}
     */
    public function push(array $mutations, User $actor): array
    {
        if ($mutations === []) {
            return [
                'server_time' => now()->toIso8601ZuluString(),
                'results' => [],
            ];
        }

        // 1. Batch-fetch all existing idempotency keys in ONE query
        $allKeys = [];
        foreach ($mutations as $m) {
            $k = trim((string) ($m['idempotency_key'] ?? ''));
            if ($k !== '') {
                $allKeys[$k] = true;
            }
        }

        $existingKeys = $allKeys === []
            ? collect()
            : IdempotencyKey::whereIn('key', array_keys($allKeys))->get()->keyBy('key');

        // 2. Partition mutations & collect IDs per entity for batch preloading
        $idsByEntity = [];
        $needsOrderRef = false;

        foreach ($mutations as $m) {
            $key = trim((string) ($m['idempotency_key'] ?? ''));
            if ($key === '' || $existingKeys->has($key)) {
                continue;
            }
            $entity = (string) ($m['entity'] ?? '');
            $action = strtolower((string) ($m['action'] ?? ''));
            $recordId = (string) ($m['id'] ?? ($m['data']['id'] ?? ''));
            if (isset(self::ENTITIES[$entity]) && in_array($action, ['create', 'update', 'delete'], true) && Str::isUuid($recordId)) {
                $idsByEntity[$entity][$recordId] = true;
                $data = is_array($m['data'] ?? null) ? $m['data'] : [];
                if ($entity === 'orders' && $action !== 'delete' && empty($data['order_reference'])) {
                    $needsOrderRef = true;
                }
            }
        }

        // 3. Batch-preload existing records (1 query per entity type instead of 1 per mutation)
        /** @var array<string, array<string, Model>> $recordCache */
        $recordCache = [];
        foreach ($idsByEntity as $entity => $idSet) {
            $modelClass = self::ENTITIES[$entity];
            $loaded = $modelClass::withTrashed()->whereIn('id', array_keys($idSet))->get();
            foreach ($loaded as $model) {
                $recordCache[$entity][(string) $model->getKey()] = $model;
            }
        }

        // Pre-compute next sequential order reference counter once if needed
        $nextOrderNum = $needsOrderRef ? $this->computeNextOrderNumber() : 0;

        // 4. Execute batch inside a single transaction (fast path); fall back to isolated per-item on DB error
        try {
            $batchResult = DB::transaction(function () use ($mutations, $actor, $existingKeys, &$recordCache, &$nextOrderNum) {
                return $this->processBatch($mutations, $actor, $existingKeys, $recordCache, $nextOrderNum, false);
            });
        } catch (Throwable) {
            // Isolated fallback so one invalid FK/constraint row never blocks valid mutations
            $recordCache = [];
            foreach ($idsByEntity as $entity => $idSet) {
                $modelClass = self::ENTITIES[$entity];
                $loaded = $modelClass::withTrashed()->whereIn('id', array_keys($idSet))->get();
                foreach ($loaded as $model) {
                    $recordCache[$entity][(string) $model->getKey()] = $model;
                }
            }
            $nextOrderNum = $needsOrderRef ? $this->computeNextOrderNumber() : 0;
            $batchResult = $this->processBatch($mutations, $actor, $existingKeys, $recordCache, $nextOrderNum, true);
        }

        // 5. Batch-insert new idempotency keys in ONE query
        if ($batchResult['keys_to_insert'] !== []) {
            IdempotencyKey::insertOrIgnore($batchResult['keys_to_insert']);
        }

        return [
            'server_time' => now()->toIso8601ZuluString(),
            'results' => $batchResult['results'],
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
     * @param  list<array<string, mixed>>  $mutations
     * @param  \Illuminate\Support\Collection<string, IdempotencyKey>  $existingKeys
     * @param  array<string, array<string, Model>>  $recordCache
     * @return array{results: list<array<string, mixed>>, keys_to_insert: list<array<string, mixed>>}
     */
    private function processBatch(
        array $mutations,
        User $actor,
        $existingKeys,
        array &$recordCache,
        int &$nextOrderNum,
        bool $isolatePerItem
    ): array {
        $results = [];
        $keysToInsert = [];
        $seenInBatch = [];
        $paymentOrderIds = [];
        $nowTimestamp = now()->format('Y-m-d H:i:s');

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

            if ($existingKeys->has($idempotencyKey)) {
                $results[] = array_merge($existingKeys->get($idempotencyKey)->response_body, [
                    'status' => 'duplicate',
                ]);

                continue;
            }

            if (isset($seenInBatch[$idempotencyKey])) {
                $results[] = array_merge($seenInBatch[$idempotencyKey], [
                    'status' => 'duplicate',
                ]);

                continue;
            }

            if (! isset(self::ENTITIES[$entity])) {
                $res = [
                    'idempotency_key' => $idempotencyKey,
                    'entity' => $entity,
                    'id' => $recordId,
                    'status' => 'rejected',
                    'message' => "Unsupported entity '{$entity}'.",
                ];
                $results[] = $res;
                $seenInBatch[$idempotencyKey] = $res;
                $keysToInsert[] = $this->buildKeyRow($idempotencyKey, $actor, $res, 422, $nowTimestamp);

                continue;
            }

            if (! in_array($action, ['create', 'update', 'delete'], true)) {
                $res = [
                    'idempotency_key' => $idempotencyKey,
                    'entity' => $entity,
                    'id' => $recordId,
                    'status' => 'rejected',
                    'message' => "Unsupported action '{$action}'.",
                ];
                $results[] = $res;
                $seenInBatch[$idempotencyKey] = $res;
                $keysToInsert[] = $this->buildKeyRow($idempotencyKey, $actor, $res, 422, $nowTimestamp);

                continue;
            }

            if ($recordId === '' || ! Str::isUuid($recordId)) {
                $res = [
                    'idempotency_key' => $idempotencyKey,
                    'entity' => $entity,
                    'id' => $recordId,
                    'status' => 'rejected',
                    'message' => 'A valid client-generated UUID id is required.',
                ];
                $results[] = $res;
                $seenInBatch[$idempotencyKey] = $res;
                $keysToInsert[] = $this->buildKeyRow($idempotencyKey, $actor, $res, 422, $nowTimestamp);

                continue;
            }

            $runApply = function () use (
                $entity,
                $action,
                $recordId,
                $data,
                $clientUpdatedAt,
                $actor,
                $idempotencyKey,
                &$recordCache,
                &$nextOrderNum,
                &$paymentOrderIds
            ): array {
                return $this->applyMutation(
                    $entity,
                    self::ENTITIES[$entity],
                    $action,
                    $recordId,
                    $data,
                    $clientUpdatedAt,
                    $actor,
                    $idempotencyKey,
                    $recordCache,
                    $nextOrderNum,
                    $paymentOrderIds
                );
            };

            if ($isolatePerItem) {
                try {
                    $result = DB::transaction($runApply);
                    $results[] = $result;
                    $seenInBatch[$idempotencyKey] = $result;
                    $keysToInsert[] = $this->buildKeyRow($idempotencyKey, $actor, $result, 200, $nowTimestamp);
                } catch (Throwable $e) {
                    $results[] = [
                        'idempotency_key' => $idempotencyKey,
                        'entity' => $entity,
                        'id' => $recordId,
                        'status' => 'rejected',
                        'message' => $e->getMessage(),
                    ];
                }
            } else {
                $result = $runApply();
                $results[] = $result;
                $seenInBatch[$idempotencyKey] = $result;
                $keysToInsert[] = $this->buildKeyRow($idempotencyKey, $actor, $result, 200, $nowTimestamp);
            }
        }

        // Recalculate parent order paid totals ONCE per affected order_id
        foreach (array_keys($paymentOrderIds) as $orderId) {
            $this->recalculateOrderPayment((string) $orderId);
        }

        return [
            'results' => $results,
            'keys_to_insert' => $keysToInsert,
        ];
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $data
     * @param  array<string, array<string, Model>>  $recordCache
     * @param  array<string, true>  $paymentOrderIds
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
        string $idempotencyKey,
        array &$recordCache,
        int &$nextOrderNum,
        array &$paymentOrderIds
    ): array {
        /** @var Model|null $existing */
        $existing = $recordCache[$entity][$recordId] ?? null;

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
                $recordCache[$entity][$recordId] = $existing;
            }

            return [
                'idempotency_key' => $idempotencyKey,
                'entity' => $entity,
                'id' => $recordId,
                'status' => 'accepted',
                'server_record' => $existing?->toArray(),
            ];
        }

        $fillable = (new $modelClass)->getFillable();
        $payload = array_intersect_key($data, array_flip($fillable));
        $payload['id'] = $recordId;

        if ($entity === 'products' && empty($payload['slug'])) {
            $payload['slug'] = Str::slug((string) ($payload['name'] ?? 'product')).'-'.substr($recordId, 0, 8);
        }

        if ($entity === 'orders' && empty($payload['order_reference'])) {
            if ($nextOrderNum <= 0) {
                $nextOrderNum = $this->computeNextOrderNumber();
            }
            $payload['order_reference'] = "Order {$nextOrderNum}";
            $nextOrderNum++;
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
                $existing->setAttribute('deleted_at', null);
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

        $recordCache[$entity][$recordId] = $record;

        if ($entity === 'payments' && $record instanceof Payment && $record->order_id) {
            $paymentOrderIds[(string) $record->order_id] = true;
        }

        return [
            'idempotency_key' => $idempotencyKey,
            'entity' => $entity,
            'id' => $recordId,
            'status' => 'accepted',
            'server_record' => $record->toArray(),
        ];
    }

    private function computeNextOrderNumber(): int
    {
        $refs = Order::withTrashed()->pluck('order_reference');
        $next = $refs->count() + 1;

        foreach ($refs as $ref) {
            if (preg_match('/^Order\s+(\d+)$/i', (string) $ref, $m)) {
                $next = max($next, ((int) $m[1]) + 1);
            }
        }

        return $next;
    }

    private function recalculateOrderPayment(string $orderId): void
    {
        $order = Order::find($orderId);
        if (! $order) {
            return;
        }

        $totals = DB::table('payments')
            ->where('order_id', $orderId)
            ->where('status', 'posted')
            ->whereNull('deleted_at')
            ->selectRaw("
                COALESCE(SUM(CASE WHEN payment_type IN ('down_payment', 'payment') THEN amount ELSE 0 END), 0) AS collected,
                COALESCE(SUM(CASE WHEN payment_type = 'refund' THEN amount ELSE 0 END), 0) AS refunded
            ")
            ->first();

        $collected = (float) ($totals->collected ?? 0);
        $refunded = (float) ($totals->refunded ?? 0);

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
    private function buildKeyRow(
        string $key,
        User $actor,
        array $responseBody,
        int $statusCode,
        string $createdAt
    ): array {
        return [
            'key' => $key,
            'user_id' => $actor->id,
            'method' => 'POST',
            'path' => '/api/sync/push',
            'status_code' => $statusCode,
            'response_body' => json_encode($responseBody, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at' => $createdAt,
        ];
    }
}
