<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CrudAndDashboardApiTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SettingSeeder::class);

        $this->user = User::create([
            'name' => 'Zoi Owner',
            'email' => 'zoiebernate@gmail.com',
            'password' => Hash::make('Zorii1301'),
            'is_active' => true,
        ]);

        Sanctum::actingAs($this->user);
    }

    public function test_full_crud_orders_checklist_payments_expenses_inventory_and_dashboard(): void
    {
        // Customer
        $customerId = (string) Str::uuid();
        $this->postJson('/api/customers', [
            'id' => $customerId,
            'name' => 'Elena Gomez',
            'phone' => '09171112222',
            'address' => 'Makati City',
        ])->assertCreated()->assertJsonPath('id', $customerId);

        // Product + Variant
        $productRes = $this->postJson('/api/products', [
            'name' => 'Ube Halaya Cake',
            'variants' => [
                ['name' => '8-inch Round', 'price' => 1200.00],
            ],
        ])->assertCreated();

        $variantId = $productRes->json('data.variants.0.id');

        // Order
        $orderRes = $this->postJson('/api/orders', [
            'customer_id' => $customerId,
            'fulfillment_type' => 'delivery',
            'requested_date' => now()->addDay()->toDateString(),
            'delivery_fee' => 150.00,
            'items' => [
                ['product_variant_id' => $variantId, 'quantity' => 2],
            ],
        ])->assertCreated();

        $orderId = $orderRes->json('id');
        $this->assertEquals('2550.00', $orderRes->json('total_amount'));
        $this->assertCount(2, $orderRes->json('fulfillment_steps'));

        // Checklist final step requires confirmation
        $this->patchJson("/api/orders/{$orderId}/checklist/delivered", [
            'is_completed' => true,
        ])->assertStatus(422);

        $this->patchJson("/api/orders/{$orderId}/checklist/delivered", [
            'is_completed' => true,
            'confirm_completion' => true,
        ])->assertOk()->assertJsonPath('status', 'completed');

        // Payment with idempotency
        $this->postJson("/api/orders/{$orderId}/payments", [
            'payment_type' => 'payment',
            'payment_method' => 'gcash',
            'amount' => 1500.00,
            'idempotency_key' => 'pay-key-123',
        ])->assertCreated();

        $this->postJson("/api/orders/{$orderId}/payments", [
            'payment_type' => 'payment',
            'payment_method' => 'gcash',
            'amount' => 1500.00,
            'idempotency_key' => 'pay-key-123',
        ])->assertOk();

        // Expense
        $this->postJson('/api/expenses', [
            'category' => 'ingredients',
            'description' => 'Fresh cream',
            'amount' => 450.00,
            'expense_date' => now()->toDateString(),
        ])->assertCreated();

        // Inventory + Adjust
        $invRes = $this->postJson('/api/inventory', [
            'name' => 'Cake Flour',
            'unit' => 'kg',
            'current_stock' => 2.0,
            'reorder_level' => 5.0,
            'unit_cost' => 70.00,
        ])->assertCreated()->assertJsonPath('is_low_stock', true);

        $invId = $invRes->json('id');
        $this->patchJson("/api/inventory/{$invId}/adjust", ['delta' => 10])
            ->assertOk()
            ->assertJsonPath('is_low_stock', false);

        // Dashboard KPIs
        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('kpis.sales_today', 2550)
            ->assertJsonPath('kpis.expenses_today', 450)
            ->assertJsonPath('kpis.net_profit_this_month', 2100)
            ->assertJsonPath('kpis.low_stock_count', 0);
    }

    public function test_upload_endpoint_stores_up_to_10mb_on_configured_s3_disk(): void
    {
        Storage::fake('s3');
        config(['filesystems.default' => 's3']);

        $res = $this->postJson('/api/uploads', [
            'file' => UploadedFile::fake()->image('cake.jpg', 800, 800),
            'folder' => 'products',
        ]);

        $res->assertCreated()->assertJsonStructure(['path', 'url', 'disk']);
        Storage::disk('s3')->assertExists($res->json('path'));
    }

    public function test_customer_and_order_can_be_created_without_phone_number(): void
    {
        $customerRes = $this->postJson('/api/customers', [
            'name' => 'Walk-in Guest',
        ])->assertCreated()->assertJsonPath('phone', null);

        $customerId = $customerRes->json('id');

        $productRes = $this->postJson('/api/products', [
            'name' => 'Lasagna Tray',
            'variants' => [
                ['name' => 'Medium', 'price' => 850.00],
            ],
        ])->assertCreated();

        $variantId = $productRes->json('data.variants.0.id');

        $this->postJson('/api/orders', [
            'customer_id' => $customerId,
            'fulfillment_type' => 'pickup',
            'requested_date' => now()->addDay()->toDateString(),
            'items' => [
                ['product_variant_id' => $variantId, 'quantity' => 1],
            ],
        ])->assertCreated()->assertJsonPath('recipient_phone', null);
    }

    public function test_product_category_and_cost_price_crud_filter_and_sync(): void
    {
        $cakeRes = $this->postJson('/api/products', [
            'name' => 'Sans Rival',
            'category' => 'Cakes',
            'cost_price' => 450.00,
            'description' => 'Cashew meringue buttercream cake',
            'variants' => [
                ['name' => 'Whole 8-inch', 'price' => 1350.00],
            ],
        ])->assertCreated();

        $cakeId = $cakeRes->json('data.id');
        $this->assertEquals('Cakes', $cakeRes->json('data.category'));
        $this->assertEquals('450.00', $cakeRes->json('data.cost_price'));

        $this->postJson('/api/products', [
            'name' => 'Garlic Pasta Tray',
            'category' => 'Pasta Trays',
            'cost_price' => 300.00,
            'variants' => [
                ['name' => 'Party Tray', 'price' => 950.00],
            ],
        ])->assertCreated();

        $filtered = $this->getJson('/api/products?category=Cakes')->assertOk();
        $this->assertCount(1, $filtered->json('data'));
        $this->assertEquals($cakeId, $filtered->json('data.0.id'));

        $syncId = (string) Str::uuid();
        $this->postJson('/api/sync/push', [
            'mutations' => [
                [
                    'idempotency_key' => (string) Str::uuid(),
                    'entity' => 'products',
                    'action' => 'create',
                    'id' => $syncId,
                    'updated_at' => now()->toIso8601ZuluString(),
                    'data' => [
                        'id' => $syncId,
                        'name' => 'Chocolate Crinkles',
                        'category' => 'Cookies',
                        'cost_price' => 120.50,
                        'is_available' => true,
                        'is_archived' => false,
                    ],
                ],
            ],
        ])->assertOk()->assertJsonPath('results.0.status', 'accepted');

        $this->assertDatabaseHas('products', [
            'id' => $syncId,
            'category' => 'Cookies',
            'cost_price' => 120.50,
        ]);
    }

    public function test_product_catalog_cache_invalidates_on_update_and_supports_cursor_pagination(): void
    {
        $createRes = $this->postJson('/api/products', [
            'name' => 'Original Pastry',
            'variants' => [
                ['name' => 'Box of 6', 'price' => 250.00],
            ],
        ])->assertCreated();

        $productId = $createRes->json('data.id');

        // Prime cache
        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Original Pastry');

        // Update invalidates versioned cache immediately
        $this->putJson("/api/products/{$productId}", [
            'name' => 'Updated Pastry',
        ])->assertOk();

        $this->getJson('/api/products')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Updated Pastry');

        // Cursor pagination endpoint works cleanly
        $this->getJson('/api/products?cursor=')
            ->assertOk()
            ->assertJsonStructure(['data', 'meta' => ['next_cursor', 'prev_cursor']]);
    }
}
