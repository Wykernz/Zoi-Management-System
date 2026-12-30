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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
     * Order-scoped entities grouped into an isolated per-order DB::transaction() bundle.
     *
     * @var array<string, int>
     */
    private const ORDER_BUNDLE_PRIORITY = [
        'orders' => 1,
        'order_items' => 2,
        'order_fulfillment_steps' => 3,
        'payments' => 4,
    ];

    /**
     * Apply a batch of offline outbox mutations with:
     * - Batched idempotency checks & entity preloading
     * - Collision-safe order_reference auto-resolution (prevents PostgreSQL 23505)
     * - Per-order atomic DB::transaction() bundles (prevents PostgreSQL 25P02 & 23503)
     * - Parent-failure short-circuiting so child rows are skipped cleanly if parent fails
     * - Safe for Supabase PgBouncer Transaction Mode (port 6543)
     *
     * @param  list<array<string, mixed>>  $mutations
     * @return array{server_time: string, db_ms: int, results: list<array<string, mixed>>}
     */
    public function push(array $mutations, User $actor): array
    {
        if ($mutations === []) {
            return [
                'server_time' => now()->toIso8601ZuluString(),
                'db_ms' => 0,
                'results' => [],
            ];
        }

        $dbStartedAt = microtime(true);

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

        // 2. Collect valid UUIDs per entity for batch preloading
        $idsByEntity = [];
        $hasOrderMutations = false;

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
                if ($entity === 'orders' && $action !== 'delete') {
                    $hasOrderMutations = true;
                }
            }
        }

        // 3. Batch-preload existing records (1 query per entity type)
        /** @var array<string, array<string, Model>> $recordCache */
        $recordCache = [];
        foreach ($idsByEntity as $entity => $idSet) {
            $modelClass = self::ENTITIES[$entity];
            $loaded = $modelClass::withTrashed()->whereIn('id', array_keys($idSet))->get();
            foreach ($loaded as $model) {
                $recordCache[$entity][(string) $model->getKey()] = $model;
            }
        }

        // 4. Scope order_reference collision check and product/variant FK checks to incoming batch only
        /** @var array<string, string> $usedOrderRefs lowercase ref => order UUID */
        $usedOrderRefs = [];
        $nextOrderNum = null;
        /** @var array<string, true> $newlyCreatedOrderIds */
        $newlyCreatedOrderIds = [];
        if ($hasOrderMutations) {
            $incomingRefs = [];
            foreach ($mutations as $m) {
                if (($m['entity'] ?? '') === 'orders' && strtolower((string) ($m['action'] ?? '')) !== 'delete') {
                    $ref = trim((string) ($m['data']['order_reference'] ?? ''));
                    if ($ref !== '') {
                        $incomingRefs[$ref] = true;
                    }
                }
            }

            if ($incomingRefs !== []) {
                $existingRefs = Order::withTrashed()
                    ->whereIn('order_reference', array_keys($incomingRefs))
                    ->pluck('id', 'order_reference');
                foreach ($existingRefs as $ref => $id) {
                    $usedOrderRefs[strtolower((string) $ref)] = (string) $id;
                }
            }
        }

        // Scope product / variant FK validation to ONLY the UUIDs referenced by incoming order_items
        $referencedProductIds = [];
        $referencedVariantIds = [];
        if (isset($idsByEntity['order_items'])) {
            foreach ($mutations as $m) {
                if (($m['entity'] ?? '') !== 'order_items' || strtolower((string) ($m['action'] ?? '')) === 'delete') {
                    continue;
                }
                $pid = (string) ($m['data']['product_id'] ?? '');
                if ($pid !== '' && Str::isUuid($pid)) {
                    $referencedProductIds[$pid] = true;
                }
                $vid = (string) ($m['data']['product_variant_id'] ?? '');
                if ($vid !== '' && Str::isUuid($vid)) {
                    $referencedVariantIds[$vid] = true;
                }
            }
        }
        /** @var array<string, true> $validProductIds */
        $validProductIds = $referencedProductIds === []
            ? []
            : array_fill_keys(
                Product::withTrashed()->whereIn('id', array_keys($referencedProductIds))->pluck('id')->map(fn ($id) => (string) $id)->all(),
                true
            );
        /** @var array<string, true> $validVariantIds */
        $validVariantIds = $referencedVariantIds === []
            ? []
            : array_fill_keys(
                ProductVariant::withTrashed()->whereIn('id', array_keys($referencedVariantIds))->pluck('id')->map(fn ($id) => (string) $id)->all(),
                true
            );

        // 5. Partition into: (a) immediate validation/duplicate results, (b) non-order mutations, (c) per-order bundles
        /** @var array<int, array<string, mixed>> $resultsByIndex */
        $resultsByIndex = [];
        /** @var list<array<string, mixed>> $keysToInsert */
        $keysToInsert = [];
        /** @var array<string, array<string, mixed>> $seenInBatch */
        $seenInBatch = [];
        /** @var array<string, array<string, true>> $failedParentIds */
        $failedParentIds = [
            'customers' => [],
            'products' => [],
            'orders' => [],
        ];

        $nowTimestamp = now()->format('Y-m-d H:i:s');
        $touchedProductCatalog = false;

        /** @var list<array{index: int, item: array<string, mixed>}> $nonOrderItems */
        $nonOrderItems = [];
        /** @var array<string, list<array{index: int, priority: int, item: array<string, mixed>}>> $orderBundles */
        $orderBundles = [];

        foreach ($mutations as $index => $mutation) {
            $idempotencyKey = trim((string) ($mutation['idempotency_key'] ?? ''));
            $entity = (string) ($mutation['entity'] ?? '');
            $action = strtolower((string) ($mutation['action'] ?? ''));
            $recordId = (string) ($mutation['id'] ?? ($mutation['data']['id'] ?? ''));
            $data = is_array($mutation['data'] ?? null) ? $mutation['data'] : [];

            if ($idempotencyKey === '') {
                $resultsByIndex[$index] = [
                    'idempotency_key' => null,
                    'entity' => $entity,
                    'id' => $recordId,
                    'status' => 'rejected',
                    'message' => 'Missing idempotency_key.',
                ];

                continue;
            }

            if ($existingKeys->has($idempotencyKey)) {
                $resultsByIndex[$index] = array_merge($existingKeys->get($idempotencyKey)->response_body, [
                    'status' => 'duplicate',
                ]);

                continue;
            }

            if (isset($seenInBatch[$idempotencyKey])) {
                $resultsByIndex[$index] = array_merge($seenInBatch[$idempotencyKey], [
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
                $resultsByIndex[$index] = $res;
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
                $resultsByIndex[$index] = $res;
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
                $resultsByIndex[$index] = $res;
                $seenInBatch[$idempotencyKey] = $res;
                $keysToInsert[] = $this->buildKeyRow($idempotencyKey, $actor, $res, 422, $nowTimestamp);

                continue;
            }

            $normalized = [
                'idempotency_key' => $idempotencyKey,
                'entity' => $entity,
                'action' => $action,
                'id' => $recordId,
                'data' => $data,
                'client_updated_at' => isset($mutation['updated_at'])
                    ? Carbon::parse($mutation['updated_at'])->utc()
                    : (isset($data['updated_at']) ? Carbon::parse($data['updated_at'])->utc() : now()->utc()),
            ];

            if (isset(self::ORDER_BUNDLE_PRIORITY[$entity])) {
                $bundleOrderId = $entity === 'orders'
                    ? $recordId
                    : (string) ($data['order_id'] ?? ($recordCache[$entity][$recordId]?->getAttribute('order_id') ?? $recordId));

                $orderBundles[$bundleOrderId][] = [
                    'index' => $index,
                    'priority' => self::ORDER_BUNDLE_PRIORITY[$entity],
                    'item' => $normalized,
                ];
            } else {
                $nonOrderItems[] = ['index' => $index, 'item' => $normalized];
            }
        }

        // 6. Execute non-order entities first in strict parent-before-child order
        //    (customers -> products -> product_variants -> expenses -> inventory_items).
        //    Each runs in its own isolated transaction so one error never poisons the rest (no 25P02).
        $entityRank = array_flip(array_keys(self::ENTITIES));
        usort(
            $nonOrderItems,
            fn ($a, $b) => ($entityRank[$a['item']['entity']] ?? 99) <=> ($entityRank[$b['item']['entity']] ?? 99)
                ?: $a['index'] <=> $b['index']
        );

        foreach ($nonOrderItems as $entry) {
            $idx = $entry['index'];
            $item = $entry['item'];
            $entity = $item['entity'];

            // Skip product_variants if parent product failed
            if ($entity === 'product_variants') {
                $parentProductId = (string) ($item['data']['product_id'] ?? '');
                if ($parentProductId !== '' && isset($failedParentIds['products'][$parentProductId])) {
                    $resultsByIndex[$idx] = [
                        'idempotency_key' => $item['idempotency_key'],
                        'entity' => $entity,
                        'id' => $item['id'],
                        'status' => 'rejected',
                        'message' => 'Skipped because parent product failed to sync.',
                    ];

                    continue;
                }
            }

            try {
                $paymentIds = [];
                $res = $this->applyMutation(
                    $item['entity'],
                    self::ENTITIES[$item['entity']],
                    $item['action'],
                    $item['id'],
                    $item['data'],
                    $item['client_updated_at'],
                    $actor,
                    $item['idempotency_key'],
                    $recordCache,
                    $usedOrderRefs,
                    $nextOrderNum,
                    $paymentIds,
                    $validProductIds,
                    $validVariantIds,
                    $newlyCreatedOrderIds
                );

                if ($entity === 'products' && $item['action'] !== 'delete') {
                    $validProductIds[$item['id']] = true;
                } elseif ($entity === 'product_variants' && $item['action'] !== 'delete') {
                    $validVariantIds[$item['id']] = true;
                }
                if ($entity === 'products' || $entity === 'product_variants') {
                    $touchedProductCatalog = true;
                }

                $resultsByIndex[$idx] = $res;
                $seenInBatch[$item['idempotency_key']] = $res;
                $keysToInsert[] = $this->buildKeyRow($item['idempotency_key'], $actor, $res, 200, $nowTimestamp);
            } catch (Throwable $e) {
                Log::warning('sync.mutation_failed', [
                    'entity' => $entity,
                    'record_id' => $item['id'],
                    'sqlstate' => (string) $e->getCode(),
                    'error' => Str::limit($e->getMessage(), 300),
                ]);
                if (isset($failedParentIds[$entity])) {
                    $failedParentIds[$entity][$item['id']] = true;
                }
                $resultsByIndex[$idx] = [
                    'idempotency_key' => $item['idempotency_key'],
                    'entity' => $entity,
                    'id' => $item['id'],
                    'status' => 'rejected',
                    'message' => $this->sanitizeExceptionMessage($e),
                ];
            }
        }

        // 7. Execute each Order Bundle (orders -> order_items -> order_fulfillment_steps -> payments)
        //    in its own isolated atomic DB::transaction() so one bad order never aborts other orders (no 25P02)
        //    and child rows are skipped cleanly when their parent fails (no 23503).
        foreach ($orderBundles as $bundleOrderId => $bundleEntries) {
            usort($bundleEntries, fn ($a, $b) => $a['priority'] <=> $b['priority'] ?: $a['index'] <=> $b['index']);

            // Short-circuit if the parent customer failed earlier in this push
            $orderEntry = null;
            foreach ($bundleEntries as $be) {
                if ($be['item']['entity'] === 'orders') {
                    $orderEntry = $be;
                    break;
                }
            }

            if ($orderEntry !== null) {
                $customerId = (string) ($orderEntry['item']['data']['customer_id'] ?? '');
                if ($customerId !== '' && isset($failedParentIds['customers'][$customerId])) {
                    $failedParentIds['orders'][$bundleOrderId] = true;
                    foreach ($bundleEntries as $be) {
                        $resultsByIndex[$be['index']] = [
                            'idempotency_key' => $be['item']['idempotency_key'],
                            'entity' => $be['item']['entity'],
                            'id' => $be['item']['id'],
                            'status' => 'rejected',
                            'message' => 'Skipped because parent customer failed to sync.',
                        ];
                    }

                    continue;
                }
            }

            // Snapshot caches so a rolled-back bundle does not pollute in-memory state
            $bundleUsedRefsSnapshot = $usedOrderRefs;
            $bundleNextNumSnapshot = $nextOrderNum;

            $executeBundle = function () use (
                $bundleEntries,
                $actor,
                &$recordCache,
                &$usedOrderRefs,
                &$nextOrderNum,
                &$validProductIds,
                &$validVariantIds,
                &$newlyCreatedOrderIds
            ) {
                return DB::transaction(function () use (
                    $bundleEntries,
                    $actor,
                    &$recordCache,
                    &$usedOrderRefs,
                    &$nextOrderNum,
                    &$validProductIds,
                    &$validVariantIds,
                    &$newlyCreatedOrderIds
                ) {
                    $localResults = [];
                    $paymentOrderIds = [];

                    foreach ($bundleEntries as $be) {
                        $item = $be['item'];
                        $res = $this->applyMutation(
                            $item['entity'],
                            self::ENTITIES[$item['entity']],
                            $item['action'],
                            $item['id'],
                            $item['data'],
                            $item['client_updated_at'],
                            $actor,
                            $item['idempotency_key'],
                            $recordCache,
                            $usedOrderRefs,
                            $nextOrderNum,
                            $paymentOrderIds,
                            $validProductIds,
                            $validVariantIds,
                            $newlyCreatedOrderIds
                        );
                        $localResults[$be['index']] = [
                            'item' => $item,
                            'result' => $res,
                        ];
                    }

                    foreach (array_keys($paymentOrderIds) as $oid) {
                        $this->recalculateOrderPayment((string) $oid);
                    }

                    return $localResults;
                });
            };

            try {
                try {
                    $bundleResults = $executeBundle();
                } catch (Throwable $raceError) {
                    // Retry once with a collision-proof ORD-YYYYMMDD-XXXXXX reference on concurrent 23505 race
                    if ($this->isOrderReferenceUniqueRace($raceError)) {
                        $usedOrderRefs = $bundleUsedRefsSnapshot;
                        $nextOrderNum = $bundleNextNumSnapshot;
                        $fallbackRef = 'ORD-'.now()->format('Ymd').'-'.strtoupper(substr($bundleOrderId, 0, 6));
                        foreach ($bundleEntries as &$be) {
                            unset($recordCache[$be['item']['entity']][$be['item']['id']]);
                            if ($be['item']['entity'] === 'orders') {
                                $be['item']['data']['order_reference'] = $fallbackRef;
                            }
                        }
                        unset($be);
                        $bundleResults = $executeBundle();
                    } else {
                        throw $raceError;
                    }
                }

                foreach ($bundleResults as $idx => $pair) {
                    $resultsByIndex[$idx] = $pair['result'];
                    $seenInBatch[$pair['item']['idempotency_key']] = $pair['result'];
                    $keysToInsert[] = $this->buildKeyRow($pair['item']['idempotency_key'], $actor, $pair['result'], 200, $nowTimestamp);
                }
            } catch (Throwable $e) {
                Log::warning('sync.order_bundle_failed', [
                    'order_id' => $bundleOrderId,
                    'sqlstate' => (string) $e->getCode(),
                    'error' => Str::limit($e->getMessage(), 300),
                ]);
                // Rollback occurred cleanly for ONLY this order bundle; restore in-memory snapshots
                $usedOrderRefs = $bundleUsedRefsSnapshot;
                $nextOrderNum = $bundleNextNumSnapshot;
                $failedParentIds['orders'][$bundleOrderId] = true;
                $reason = $this->sanitizeExceptionMessage($e);

                foreach ($bundleEntries as $be) {
                    $item = $be['item'];
                    unset($recordCache[$item['entity']][$item['id']]);
                    $isChild = $item['entity'] !== 'orders';
                    $resultsByIndex[$be['index']] = [
                        'idempotency_key' => $item['idempotency_key'],
                        'entity' => $item['entity'],
                        'id' => $item['id'],
                        'status' => 'rejected',
                        'message' => $isChild
                            ? "Skipped because parent order bundle failed: {$reason}"
                            : $reason,
                    ];
                }
            }
        }

        // 8. Batch-insert idempotency keys for accepted/validation results in ONE query
        if ($keysToInsert !== []) {
            IdempotencyKey::insertOrIgnore($keysToInsert);
        }

        if ($touchedProductCatalog) {
            Cache::forever('products_catalog_v', ((int) Cache::get('products_catalog_v', 1)) + 1);
        }

        ksort($resultsByIndex);

        return [
            'server_time' => now()->toIso8601ZuluString(),
            'db_ms' => (int) round((microtime(true) - $dbStartedAt) * 1000),
            'results' => array_values($resultsByIndex),
        ];
    }

    /**
     * Return all records (including soft-deleted tombstones) changed after $since.
     *
     * @return array{server_time: string, since: string|null, db_ms: int, changes: array<string, list<array<string, mixed>>>}
     */
    public function pull(?string $since = null): array
    {
        $dbStartedAt = microtime(true);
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
            'db_ms' => (int) round((microtime(true) - $dbStartedAt) * 1000),
            'changes' => $changes,
        ];
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $data
     * @param  array<string, array<string, Model>>  $recordCache
     * @param  array<string, string>  $usedOrderRefs
     * @param  array<string, true>  $paymentOrderIds
     * @param  array<string, true>  $validProductIds
     * @param  array<string, true>  $validVariantIds
     * @param  array<string, true>  $newlyCreatedOrderIds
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
        array &$usedOrderRefs,
        ?int &$nextOrderNum,
        array &$paymentOrderIds,
        array &$validProductIds,
        array &$validVariantIds,
        array &$newlyCreatedOrderIds
    ): array {
        /** @var Model|null $existing */
        $existing = $recordCache[$entity][$recordId] ?? null;

        // Avoid 23505 on unique (order_id, step_key) if client and server generated different UUIDs
        // Skip this SELECT when the parent order was just inserted in the same push batch.
        if (
            $entity === 'order_fulfillment_steps'
            && ! $existing
            && ! empty($data['order_id'])
            && ! empty($data['step_key'])
            && ! isset($newlyCreatedOrderIds[(string) $data['order_id']])
        ) {
            $existing = OrderFulfillmentStep::withTrashed()
                ->where('order_id', (string) $data['order_id'])
                ->where('step_key', (string) $data['step_key'])
                ->first();
        }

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
        $payload['id'] = $existing ? (string) $existing->getKey() : $recordId;

        // Sanitize non-UUID user FK fields (e.g., 'local-owner' created in offline Local-Only mode)
        foreach (['created_by', 'recorded_by'] as $userFk) {
            if (array_key_exists($userFk, $payload) && $payload[$userFk] !== null && ! Str::isUuid((string) $payload[$userFk])) {
                $payload[$userFk] = $actor->id;
            }
        }
        if (array_key_exists('completed_by', $payload) && $payload['completed_by'] !== null && ! Str::isUuid((string) $payload['completed_by'])) {
            $payload['completed_by'] = ! empty($payload['is_completed']) ? $actor->id : null;
        }

        // Preserve order_items snapshot even if referenced product/variant was deleted or not yet synced
        if ($entity === 'order_items') {
            if (! empty($payload['product_id'])) {
                $pid = (string) $payload['product_id'];
                if (! Str::isUuid($pid) || (! isset($validProductIds[$pid]) && ! isset($recordCache['products'][$pid]))) {
                    $payload['product_id'] = null;
                }
            }
            if (! empty($payload['product_variant_id'])) {
                $vid = (string) $payload['product_variant_id'];
                if (! Str::isUuid($vid) || (! isset($validVariantIds[$vid]) && ! isset($recordCache['product_variants'][$vid]))) {
                    $payload['product_variant_id'] = null;
                }
            }
        }

        if ($entity === 'products' && empty($payload['slug'])) {
            $payload['slug'] = Str::slug((string) ($payload['name'] ?? 'product')).'-'.substr($recordId, 0, 8);
        }

        // Collision-safe order_reference resolution (prevents PostgreSQL 23505 across offline devices)
        if ($entity === 'orders') {
            $incomingRef = trim((string) ($payload['order_reference'] ?? ''));
            $existingRef = $existing ? trim((string) $existing->getAttribute('order_reference')) : '';

            if ($existing && $existingRef !== '' && ($incomingRef === '' || strtolower($incomingRef) === strtolower($existingRef))) {
                $payload['order_reference'] = $existingRef;
            } else {
                $candidate = $incomingRef;
                $takenByOther = $candidate === ''
                    || (isset($usedOrderRefs[strtolower($candidate)]) && $usedOrderRefs[strtolower($candidate)] !== $recordId);

                if ($takenByOther) {
                    if ($nextOrderNum === null) {
                        $nextOrderNum = Order::withTrashed()->count() + 1;
                    }
                    while (isset($usedOrderRefs[strtolower("Order {$nextOrderNum}")])) {
                        $nextOrderNum++;
                    }
                    $candidate = "Order {$nextOrderNum}";
                    $nextOrderNum++;
                }

                $payload['order_reference'] = $candidate;
                $usedOrderRefs[strtolower($candidate)] = $recordId;
            }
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
            if ($entity === 'orders') {
                $newlyCreatedOrderIds[$recordId] = true;
            }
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

    private function isOrderReferenceUniqueRace(Throwable $e): bool
    {
        $code = (string) $e->getCode();
        $msg = strtolower($e->getMessage());

        return ($code === '23505' || str_contains($msg, 'unique constraint'))
            && str_contains($msg, 'order_reference');
    }

    private function sanitizeExceptionMessage(Throwable $e): string
    {
        $code = (string) $e->getCode();
        $msg = strtolower($e->getMessage());

        if ($code === '23505' || str_contains($msg, 'unique constraint') || str_contains($msg, 'duplicate key')) {
            return 'A matching record already exists on the server. Tap Retry to reconcile.';
        }

        if ($code === '23503' || str_contains($msg, 'foreign key constraint')) {
            return 'A required linked record (such as customer or order) has not synced yet.';
        }

        if ($code === '23502' || str_contains($msg, 'not null constraint')) {
            return 'One or more required fields were missing.';
        }

        if ($code === '22P02' || str_contains($msg, 'invalid input syntax')) {
            return 'Invalid data format received for this record.';
        }

        if ($code === '25P02' || str_contains($msg, 'current transaction is aborted')) {
            return 'Temporary database transaction conflict. Tap Retry to sync again.';
        }

        return 'Unable to save this change right now. Tap Retry when online.';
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
