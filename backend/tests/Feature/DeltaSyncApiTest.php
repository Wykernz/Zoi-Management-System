<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DeltaSyncApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::create([
            'name' => 'Zoi Owner',
            'email' => 'zoiebernate@gmail.com',
            'password' => Hash::make('Zorii1301'),
            'is_active' => true,
        ]);

        Sanctum::actingAs($user);
    }

    public function test_push_create_duplicate_idempotency_lww_conflict_and_pull_tombstones(): void
    {
        $customerId = (string) Str::uuid();
        $t1 = now()->subMinutes(10)->toIso8601ZuluString();
        $t2 = now()->subMinutes(5)->toIso8601ZuluString();
        $tOlder = now()->subMinutes(8)->toIso8601ZuluString();
        $tDelete = now()->subMinute()->toIso8601ZuluString();

        // 1. Offline create via push
        $push1 = $this->postJson('/api/sync/push', [
            'mutations' => [
                [
                    'idempotency_key' => 'mut-create-1',
                    'entity' => 'customers',
                    'action' => 'create',
                    'id' => $customerId,
                    'updated_at' => $t1,
                    'data' => [
                        'name' => 'Offline Buyer',
                        'phone' => '09170001111',
                    ],
                ],
            ],
        ]);
        $push1->assertOk()->assertJsonPath('results.0.status', 'accepted');
        $this->assertDatabaseHas('customers', ['id' => $customerId, 'name' => 'Offline Buyer']);

        // 2. Retry same idempotency_key -> duplicate (no double write)
        $dup = $this->postJson('/api/sync/push', [
            'mutations' => [
                [
                    'idempotency_key' => 'mut-create-1',
                    'entity' => 'customers',
                    'action' => 'create',
                    'id' => $customerId,
                    'updated_at' => $t1,
                    'data' => [
                        'name' => 'Offline Buyer Duplicate',
                        'phone' => '09170001111',
                    ],
                ],
            ],
        ]);
        $dup->assertOk()->assertJsonPath('results.0.status', 'duplicate');
        $this->assertSame('Offline Buyer', Customer::find($customerId)->name);

        // 3. Newer update wins
        $update = $this->postJson('/api/sync/push', [
            'mutations' => [
                [
                    'idempotency_key' => 'mut-update-new',
                    'entity' => 'customers',
                    'action' => 'update',
                    'id' => $customerId,
                    'updated_at' => $t2,
                    'data' => ['name' => 'Updated Buyer'],
                ],
            ],
        ]);
        $update->assertOk()->assertJsonPath('results.0.status', 'accepted');
        $this->assertSame('Updated Buyer', Customer::find($customerId)->name);

        // 4. Stale update loses (Last-Write-Wins)
        $stale = $this->postJson('/api/sync/push', [
            'mutations' => [
                [
                    'idempotency_key' => 'mut-update-stale',
                    'entity' => 'customers',
                    'action' => 'update',
                    'id' => $customerId,
                    'updated_at' => $tOlder,
                    'data' => ['name' => 'Stale Name'],
                ],
            ],
        ]);
        $stale->assertOk()->assertJsonPath('results.0.status', 'conflict_server_wins');
        $this->assertSame('Updated Buyer', Customer::find($customerId)->name);

        // 5. Soft delete tombstone syncs in pull
        $this->postJson('/api/sync/push', [
            'mutations' => [
                [
                    'idempotency_key' => 'mut-delete-1',
                    'entity' => 'customers',
                    'action' => 'delete',
                    'id' => $customerId,
                    'updated_at' => $tDelete,
                ],
            ],
        ])->assertOk()->assertJsonPath('results.0.status', 'accepted');

        $pull = $this->getJson('/api/sync/pull?since='.urlencode($t2));
        $pull->assertOk();

        $pulledCustomer = collect($pull->json('changes.customers'))->firstWhere('id', $customerId);
        $this->assertNotNull($pulledCustomer);
        $this->assertNotNull($pulledCustomer['deleted_at']);
    }

    public function test_batch_push_of_25_items_is_atomic_and_idempotent(): void
    {
        $ts = now()->toIso8601ZuluString();
        $mutations = [];

        for ($i = 1; $i <= 25; $i++) {
            $id = (string) Str::uuid();
            $mutations[] = [
                'idempotency_key' => "batch-key-{$i}",
                'entity' => 'customers',
                'action' => 'create',
                'id' => $id,
                'updated_at' => $ts,
                'data' => [
                    'name' => "Batch Customer {$i}",
                ],
            ];
        }

        // First push: all 25 accepted
        $first = $this->postJson('/api/sync/push', ['mutations' => $mutations]);
        $first->assertOk();
        $this->assertCount(25, $first->json('results'));
        $this->assertSame(25, Customer::count());

        foreach ($first->json('results') as $res) {
            $this->assertSame('accepted', $res['status']);
        }

        // Replay exact same 25 mutations: all 25 returned as duplicate, zero extra rows
        $replay = $this->postJson('/api/sync/push', ['mutations' => $mutations]);
        $replay->assertOk();
        $this->assertCount(25, $replay->json('results'));
        $this->assertSame(25, Customer::count());

        foreach ($replay->json('results') as $res) {
            $this->assertSame('duplicate', $res['status']);
        }
    }

    public function test_duplicate_order_reference_from_two_offline_devices_auto_resolves_without_23505(): void
    {
        $ts = now()->toIso8601ZuluString();
        $customerId = (string) Str::uuid();
        $orderA = (string) Str::uuid();
        $orderB = (string) Str::uuid();
        $stepB = (string) Str::uuid();

        // Device A creates customer + "Order 1"
        $this->postJson('/api/sync/push', [
            'mutations' => [
                [
                    'idempotency_key' => 'dev-a-cust',
                    'entity' => 'customers',
                    'action' => 'create',
                    'id' => $customerId,
                    'updated_at' => $ts,
                    'data' => ['name' => 'Maria Clara'],
                ],
                [
                    'idempotency_key' => 'dev-a-order',
                    'entity' => 'orders',
                    'action' => 'create',
                    'id' => $orderA,
                    'updated_at' => $ts,
                    'data' => [
                        'order_reference' => 'Order 1',
                        'customer_id' => $customerId,
                        'fulfillment_type' => 'delivery',
                        'requested_date' => now()->toDateString(),
                        'total_amount' => 500,
                    ],
                ],
            ],
        ])->assertOk()->assertJsonPath('results.1.server_record.order_reference', 'Order 1');

        // Device B (offline) also creates "Order 1" + child fulfillment step
        $resB = $this->postJson('/api/sync/push', [
            'mutations' => [
                [
                    'idempotency_key' => 'dev-b-order',
                    'entity' => 'orders',
                    'action' => 'create',
                    'id' => $orderB,
                    'updated_at' => $ts,
                    'data' => [
                        'order_reference' => 'Order 1',
                        'customer_id' => $customerId,
                        'fulfillment_type' => 'pickup',
                        'requested_date' => now()->toDateString(),
                        'total_amount' => 350,
                    ],
                ],
                [
                    'idempotency_key' => 'dev-b-step',
                    'entity' => 'order_fulfillment_steps',
                    'action' => 'create',
                    'id' => $stepB,
                    'updated_at' => $ts,
                    'data' => [
                        'order_id' => $orderB,
                        'step_key' => 'order_verified',
                        'label' => 'Order verified',
                        'sort_order' => 1,
                        'is_completed' => false,
                    ],
                ],
            ],
        ]);

        $resB->assertOk();
        $resB->assertJsonPath('results.0.status', 'accepted');
        $resB->assertJsonPath('results.0.server_record.order_reference', 'Order 2');
        $resB->assertJsonPath('results.1.status', 'accepted');
        $this->assertDatabaseHas('orders', ['id' => $orderB, 'order_reference' => 'Order 2']);
        $this->assertDatabaseHas('order_fulfillment_steps', ['id' => $stepB, 'order_id' => $orderB]);
    }

    public function test_failed_parent_order_skips_children_and_does_not_abort_next_order_bundle(): void
    {
        $ts = now()->toIso8601ZuluString();
        $validCustomerId = (string) Str::uuid();
        $missingCustomerId = (string) Str::uuid();
        $badOrderId = (string) Str::uuid();
        $badStepId = (string) Str::uuid();
        $goodOrderId = (string) Str::uuid();
        $goodStepId = (string) Str::uuid();

        $res = $this->postJson('/api/sync/push', [
            'mutations' => [
                [
                    'idempotency_key' => 'valid-cust-1',
                    'entity' => 'customers',
                    'action' => 'create',
                    'id' => $validCustomerId,
                    'updated_at' => $ts,
                    'data' => ['name' => 'Good Customer'],
                ],
                // Bad order bundle (missing customer_id FK)
                [
                    'idempotency_key' => 'bad-order-1',
                    'entity' => 'orders',
                    'action' => 'create',
                    'id' => $badOrderId,
                    'updated_at' => $ts,
                    'data' => [
                        'order_reference' => 'Order 1',
                        'customer_id' => $missingCustomerId,
                        'fulfillment_type' => 'delivery',
                        'requested_date' => now()->toDateString(),
                        'total_amount' => 100,
                    ],
                ],
                [
                    'idempotency_key' => 'bad-step-1',
                    'entity' => 'order_fulfillment_steps',
                    'action' => 'create',
                    'id' => $badStepId,
                    'updated_at' => $ts,
                    'data' => [
                        'order_id' => $badOrderId,
                        'step_key' => 'order_verified',
                        'label' => 'Order verified',
                        'sort_order' => 1,
                        'is_completed' => false,
                    ],
                ],
                // Subsequent valid order bundle in the SAME push must still succeed!
                [
                    'idempotency_key' => 'good-order-1',
                    'entity' => 'orders',
                    'action' => 'create',
                    'id' => $goodOrderId,
                    'updated_at' => $ts,
                    'data' => [
                        'order_reference' => 'Order 1',
                        'customer_id' => $validCustomerId,
                        'fulfillment_type' => 'pickup',
                        'requested_date' => now()->toDateString(),
                        'total_amount' => 420,
                    ],
                ],
                [
                    'idempotency_key' => 'good-step-1',
                    'entity' => 'order_fulfillment_steps',
                    'action' => 'create',
                    'id' => $goodStepId,
                    'updated_at' => $ts,
                    'data' => [
                        'order_id' => $goodOrderId,
                        'step_key' => 'order_verified',
                        'label' => 'Order verified',
                        'sort_order' => 1,
                        'is_completed' => false,
                    ],
                ],
            ],
        ]);

        $res->assertOk();
        $res->assertJsonPath('results.0.status', 'accepted');
        $res->assertJsonPath('results.1.status', 'rejected');
        $res->assertJsonPath('results.2.status', 'rejected');
        $res->assertJsonPath('results.3.status', 'accepted');
        $res->assertJsonPath('results.4.status', 'accepted');
        $this->assertDatabaseMissing('orders', ['id' => $badOrderId]);
        $this->assertDatabaseMissing('order_fulfillment_steps', ['id' => $badStepId]);
        $this->assertDatabaseHas('orders', ['id' => $goodOrderId]);
        $this->assertDatabaseHas('order_fulfillment_steps', ['id' => $goodStepId]);

        $badOrderMessage = (string) $res->json('results.1.message');
        $this->assertStringNotContainsString('SQLSTATE', $badOrderMessage);
        $this->assertStringNotContainsString('insert into', strtolower($badOrderMessage));
        $this->assertStringContainsString('linked record', strtolower($badOrderMessage));
    }

    public function test_repeated_offline_to_online_delta_sync_is_idempotent_and_cursor_accurate(): void
    {
        $t1 = now()->subMinutes(4)->toIso8601ZuluString();
        $t2 = now()->addSeconds(2)->toIso8601ZuluString();

        $customerId = (string) Str::uuid();
        $orderId = (string) Str::uuid();
        $itemId = (string) Str::uuid();
        $stepId = (string) Str::uuid();

        $cycle1Mutations = [
            [
                'idempotency_key' => 'delta-cust-1',
                'entity' => 'customers',
                'action' => 'create',
                'id' => $customerId,
                'updated_at' => $t1,
                'data' => ['name' => 'Delta Buyer'],
            ],
            [
                'idempotency_key' => 'delta-order-1',
                'entity' => 'orders',
                'action' => 'create',
                'id' => $orderId,
                'updated_at' => $t1,
                'data' => [
                    'order_reference' => 'Order 1',
                    'customer_id' => $customerId,
                    'fulfillment_type' => 'delivery',
                    'requested_date' => now()->toDateString(),
                    'total_amount' => 750,
                ],
            ],
            [
                'idempotency_key' => 'delta-item-1',
                'entity' => 'order_items',
                'action' => 'create',
                'id' => $itemId,
                'updated_at' => $t1,
                'data' => [
                    'order_id' => $orderId,
                    'product_name_snapshot' => 'Lasagna Tray',
                    'variant_name_snapshot' => 'Medium',
                    'unit_price' => 750,
                    'quantity' => 1,
                    'line_total' => 750,
                ],
            ],
            [
                'idempotency_key' => 'delta-step-1',
                'entity' => 'order_fulfillment_steps',
                'action' => 'create',
                'id' => $stepId,
                'updated_at' => $t1,
                'data' => [
                    'order_id' => $orderId,
                    'step_key' => 'order_verified',
                    'label' => 'Order verified',
                    'sort_order' => 1,
                    'is_completed' => false,
                ],
            ],
        ];

        // Cycle 1: push + initial pull
        $push1 = $this->postJson('/api/sync/push', ['mutations' => $cycle1Mutations]);
        $push1->assertOk();
        foreach ($push1->json('results') as $r) {
            $this->assertSame('accepted', $r['status']);
        }

        $pull1 = $this->getJson('/api/sync/pull');
        $pull1->assertOk();
        $cursor1 = (string) $pull1->json('server_time');
        $this->assertNotEmpty($cursor1);
        $this->assertCount(1, $pull1->json('changes.orders'));

        // Cycle 2: replay cycle 1 + toggle fulfillment step completed
        $cycle2Mutations = array_merge($cycle1Mutations, [
            [
                'idempotency_key' => 'delta-step-1-update',
                'entity' => 'order_fulfillment_steps',
                'action' => 'update',
                'id' => $stepId,
                'updated_at' => $t2,
                'data' => [
                    'order_id' => $orderId,
                    'step_key' => 'order_verified',
                    'label' => 'Order verified',
                    'sort_order' => 1,
                    'is_completed' => true,
                    'completed_at' => $t2,
                ],
            ],
        ]);

        $push2 = $this->postJson('/api/sync/push', ['mutations' => $cycle2Mutations]);
        $push2->assertOk();
        $this->assertSame('duplicate', $push2->json('results.0.status'));
        $this->assertSame('duplicate', $push2->json('results.1.status'));
        $this->assertSame('duplicate', $push2->json('results.2.status'));
        $this->assertSame('duplicate', $push2->json('results.3.status'));
        $this->assertSame('accepted', $push2->json('results.4.status'));

        // Incremental pull since cursor1 returns only the updated step, not unchanged Cycle 1 rows
        $pull2 = $this->getJson('/api/sync/pull?since='.urlencode($cursor1));
        $pull2->assertOk();
        $this->assertCount(0, $pull2->json('changes.customers'));
        $this->assertCount(0, $pull2->json('changes.orders'));
        $this->assertCount(0, $pull2->json('changes.order_items'));
        $this->assertCount(1, $pull2->json('changes.order_fulfillment_steps'));
        $this->assertTrue((bool) $pull2->json('changes.order_fulfillment_steps.0.is_completed'));
    }

    public function test_switching_order_fulfillment_type_back_and_forth_does_not_throw_23505(): void
    {
        $customer = Customer::create([
            'id' => (string) Str::uuid(),
            'name' => 'Toggle Customer',
        ]);

        $order = \App\Models\Order::create([
            'id' => (string) Str::uuid(),
            'order_reference' => 'Order Toggle Test',
            'customer_id' => $customer->id,
            'fulfillment_type' => 'delivery',
            'requested_date' => now()->toDateString(),
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'fulfillment_status' => 'pending',
            'subtotal_amount' => 300,
            'total_amount' => 300,
            'amount_paid' => 0,
        ]);

        // Delivery -> Pickup
        $toPickup = $this->patchJson("/api/orders/{$order->id}", [
            'fulfillment_type' => 'pickup',
        ]);
        $toPickup->assertOk();
        $pickupKeys = collect($toPickup->json('fulfillment_steps'))->pluck('step_key')->all();
        $this->assertSame(['payment_verified', 'picked_up'], $pickupKeys);
        $this->assertCount(2, $pickupKeys);

        // Pickup -> Delivery (previously hit 23505 on soft-deleted row)
        $toDelivery = $this->patchJson("/api/orders/{$order->id}", [
            'fulfillment_type' => 'delivery',
        ]);
        $toDelivery->assertOk();
        $deliveryKeys = collect($toDelivery->json('fulfillment_steps'))->pluck('step_key')->all();
        $this->assertSame(['payment_verified', 'delivered'], $deliveryKeys);
        $this->assertCount(2, $deliveryKeys);
    }

    public function test_sync_push_of_existing_fulfillment_step_key_with_new_uuid_merges_without_23505(): void
    {
        $customer = Customer::create([
            'id' => (string) Str::uuid(),
            'name' => 'Merge Step Customer',
        ]);

        $order = \App\Models\Order::create([
            'id' => (string) Str::uuid(),
            'order_reference' => 'Order Merge Step',
            'customer_id' => $customer->id,
            'fulfillment_type' => 'delivery',
            'requested_date' => now()->toDateString(),
            'status' => 'pending',
            'payment_status' => 'unpaid',
            'fulfillment_status' => 'pending',
            'subtotal_amount' => 450,
            'total_amount' => 450,
            'amount_paid' => 0,
        ]);

        $serverStepId = (string) Str::uuid();
        $clientStepId = (string) Str::uuid();
        $t1 = now()->subMinutes(5)->toIso8601ZuluString();
        $t2 = now()->toIso8601ZuluString();

        // Existing server row with serverStepId
        \App\Models\OrderFulfillmentStep::create([
            'id' => $serverStepId,
            'order_id' => $order->id,
            'step_key' => 'order_verified',
            'label' => 'Order verified',
            'sort_order' => 1,
            'is_completed' => false,
            'updated_at' => $t1,
        ]);

        // Offline client pushes a newer update for the same (order_id, step_key) with a different UUID
        $res = $this->postJson('/api/sync/push', [
            'mutations' => [
                [
                    'idempotency_key' => 'step-merge-new-uuid',
                    'entity' => 'order_fulfillment_steps',
                    'action' => 'create',
                    'id' => $clientStepId,
                    'updated_at' => $t2,
                    'data' => [
                        'order_id' => $order->id,
                        'step_key' => 'order_verified',
                        'label' => 'Order verified',
                        'sort_order' => 1,
                        'is_completed' => true,
                        'completed_at' => $t2,
                    ],
                ],
            ],
        ]);

        $res->assertOk();
        $res->assertJsonPath('results.0.status', 'accepted');
        $this->assertSame(1, \App\Models\OrderFulfillmentStep::where('order_id', $order->id)->where('step_key', 'order_verified')->count());
        $this->assertTrue((bool) \App\Models\OrderFulfillmentStep::find($serverStepId)->is_completed);
    }

    public function test_order_item_with_missing_product_fk_and_local_owner_user_id_syncs_cleanly(): void
    {
        $ts = now()->toIso8601ZuluString();
        $customerId = (string) Str::uuid();
        $orderId = (string) Str::uuid();
        $itemId = (string) Str::uuid();
        $missingProductId = (string) Str::uuid();
        $missingVariantId = (string) Str::uuid();

        $res = $this->postJson('/api/sync/push', [
            'mutations' => [
                [
                    'idempotency_key' => 'sh-cust-1',
                    'entity' => 'customers',
                    'action' => 'create',
                    'id' => $customerId,
                    'updated_at' => $ts,
                    'data' => ['name' => 'Local Mode Buyer'],
                ],
                [
                    'idempotency_key' => 'sh-order-1',
                    'entity' => 'orders',
                    'action' => 'create',
                    'id' => $orderId,
                    'updated_at' => $ts,
                    'data' => [
                        'order_reference' => 'Order 1',
                        'customer_id' => $customerId,
                        'created_by' => 'local-owner',
                        'fulfillment_type' => 'delivery',
                        'requested_date' => now()->toDateString(),
                        'total_amount' => 600,
                    ],
                ],
                [
                    'idempotency_key' => 'sh-item-1',
                    'entity' => 'order_items',
                    'action' => 'create',
                    'id' => $itemId,
                    'updated_at' => $ts,
                    'data' => [
                        'order_id' => $orderId,
                        'product_id' => $missingProductId,
                        'product_variant_id' => $missingVariantId,
                        'product_name_snapshot' => 'Deleted Cake',
                        'variant_name_snapshot' => 'Regular',
                        'unit_price' => 600,
                        'quantity' => 1,
                        'line_total' => 600,
                    ],
                ],
            ],
        ]);

        $res->assertOk();
        $res->assertJsonPath('results.0.status', 'accepted');
        $res->assertJsonPath('results.1.status', 'accepted');
        $res->assertJsonPath('results.2.status', 'accepted');
        $this->assertDatabaseHas('order_items', [
            'id' => $itemId,
            'order_id' => $orderId,
            'product_id' => null,
            'product_variant_id' => null,
            'product_name_snapshot' => 'Deleted Cake',
        ]);
    }

    public function test_pull_accepts_updated_since_alias_and_dashboard_supports_etag_304(): void
    {
        $ts = now()->subMinute()->toIso8601ZuluString();

        $pull = $this->getJson('/api/sync/pull?updated_since='.urlencode($ts));
        $pull->assertOk()->assertJsonStructure(['server_time', 'since', 'changes']);
        $this->assertNotEmpty($pull->headers->get('X-Request-Id'));

        $push = $this->postJson('/api/sync/push', [
            'mutations' => [
                [
                    'idempotency_key' => 'req-id-check-1',
                    'entity' => 'customers',
                    'action' => 'create',
                    'id' => (string) Str::uuid(),
                    'updated_at' => $ts,
                    'data' => ['name' => 'Header Check'],
                ],
            ],
        ]);
        $push->assertOk();
        $this->assertNotEmpty($push->headers->get('X-Request-Id'));

        $dash1 = $this->getJson('/api/dashboard');
        $dash1->assertOk();
        $etag = $dash1->headers->get('ETag');
        $this->assertNotEmpty($etag);

        $dash2 = $this->withHeaders(['If-None-Match' => $etag])->getJson('/api/dashboard');
        $dash2->assertStatus(304);
    }
}
