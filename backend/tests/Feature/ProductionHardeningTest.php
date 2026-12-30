<?php

namespace Tests\Feature;

use App\Http\Middleware\CompressApiResponse;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class ProductionHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_responses_include_and_echo_request_id(): void
    {
        $health = $this->getJson('/api/health');
        $health->assertOk()->assertHeader('X-Request-Id');

        $echo = $this->withHeaders(['X-Request-Id' => 'zoi-test-trace-123'])
            ->getJson('/api/health');
        $echo->assertOk()->assertHeader('X-Request-Id', 'zoi-test-trace-123');

        $user = User::factory()->create(['is_active' => true]);
        Sanctum::actingAs($user);

        $this->getJson('/api/dashboard')->assertOk()->assertHeader('X-Request-Id');
        $this->getJson('/api/sync/pull')->assertOk()->assertHeader('X-Request-Id');
        $this->postJson('/api/sync/push', [
            'mutations' => [
                [
                    'idempotency_key' => (string) Str::uuid(),
                    'entity' => 'customers',
                    'action' => 'create',
                    'id' => (string) Str::uuid(),
                    'data' => ['name' => 'Trace Customer'],
                ],
            ],
        ])->assertOk()->assertHeader('X-Request-Id');
    }

    public function test_compress_api_response_preserves_existing_vary_header(): void
    {
        $middleware = new CompressApiResponse;
        $request = Request::create('/api/test', 'GET', server: [
            'HTTP_ACCEPT_ENCODING' => 'gzip',
        ]);

        $response = $middleware->handle($request, function () {
            $resp = new Response(str_repeat('a', 2048), 200);
            $resp->headers->set('Vary', 'Origin');

            return $resp;
        });

        $this->assertSame('gzip', $response->headers->get('Content-Encoding'));
        $vary = strtolower((string) $response->headers->get('Vary'));
        $this->assertStringContainsString('origin', $vary);
        $this->assertStringContainsString('accept-encoding', $vary);
    }

    public function test_order_store_respects_idempotency_key_header(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        Sanctum::actingAs($user);

        $customer = Customer::create(['name' => 'Maria Clara']);
        $product = Product::create(['name' => 'Sans Rival', 'slug' => 'sans-rival', 'is_available' => true, 'is_archived' => false]);
        $variant = $product->variants()->create(['name' => 'Whole', 'price' => 1200, 'is_available' => true, 'sort_order' => 1]);

        $payload = [
            'customer_id' => $customer->id,
            'fulfillment_type' => 'pickup',
            'requested_date' => now()->addDay()->toDateString(),
            'items' => [
                ['product_variant_id' => $variant->id, 'quantity' => 1],
            ],
        ];

        $idemKey = 'order-idem-'.Str::uuid();

        $first = $this->withHeaders(['Idempotency-Key' => $idemKey])
            ->postJson('/api/orders', $payload)
            ->assertCreated();

        $second = $this->withHeaders(['Idempotency-Key' => $idemKey])
            ->postJson('/api/orders', $payload)
            ->assertCreated();

        $this->assertSame($first->json('id'), $second->json('id'));
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_upload_blocks_ephemeral_local_disk_in_production(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        Sanctum::actingAs($user);

        config(['filesystems.default' => 'local']);
        $this->app['env'] = 'production';

        $file = UploadedFile::fake()->image('cake.jpg', 100, 100);

        $this->postJson('/api/uploads', [
            'folder' => 'products',
            'file' => $file,
        ])->assertStatus(503);
    }

    public function test_upload_rejects_files_larger_than_10mb(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        Sanctum::actingAs($user);

        config(['filesystems.default' => 'public']);
        $this->app['env'] = 'testing';

        $oversized = UploadedFile::fake()->create('huge.jpg', 11 * 1024, 'image/jpeg');

        $this->postJson('/api/uploads', [
            'folder' => 'products',
            'file' => $oversized,
        ])->assertStatus(422);
    }

    public function test_sync_push_inline_pull_returns_changes_and_timing_headers(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        Sanctum::actingAs($user);

        $customerId = (string) Str::uuid();
        $res = $this->postJson('/api/sync/push', [
            'include_pull' => true,
            'mutations' => [
                [
                    'idempotency_key' => (string) Str::uuid(),
                    'entity' => 'customers',
                    'action' => 'create',
                    'id' => $customerId,
                    'data' => ['name' => 'Inline Pull Customer'],
                ],
            ],
        ])->assertOk()
            ->assertHeader('X-Server-Db-Ms')
            ->assertHeader('Server-Timing');

        $this->assertNotNull($res->json('changes.customers'));
        $this->assertIsInt($res->json('timing.db_ms'));
        $this->assertIsInt($res->json('timing.total_ms'));
        $ids = array_column($res->json('changes.customers'), 'id');
        $this->assertContains($customerId, $ids);
    }

    public function test_sanctum_token_throttles_last_used_at_updates(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $issued = $user->createToken('ios-pwa');
        $tokenModel = $issued->accessToken;

        $initialTime = now()->subMinutes(2)->startOfSecond();
        $tokenModel->forceFill(['last_used_at' => $initialTime])->save();

        // Reload fresh model and simulate another request within 15 minutes
        $fresh = \App\Models\PersonalAccessToken::find($tokenModel->id);
        $this->assertNotNull($fresh);
        $fresh->forceFill(['last_used_at' => now()])->save();

        $reloaded = \App\Models\PersonalAccessToken::find($tokenModel->id);
        $this->assertSame(
            $initialTime->toIso8601String(),
            $reloaded?->last_used_at?->toIso8601String(),
        );
    }
}
