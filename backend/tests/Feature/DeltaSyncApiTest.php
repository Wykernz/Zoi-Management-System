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
}
