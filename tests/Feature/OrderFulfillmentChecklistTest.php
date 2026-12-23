<?php

namespace Tests\Feature;

use App\Enums\FulfillmentType;
use App\Enums\OrderStatus;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\OrderService;
use Database\Seeders\RoleAndPermissionSeeder;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderFulfillmentChecklistTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Customer $customer;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(SettingSeeder::class);

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->customer = Customer::create([
            'name' => 'Test Buyer',
            'phone' => '09171234567',
            'address' => 'Makati City',
        ]);
        $category = Category::create(['name' => 'Pastries', 'slug' => 'pastries', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Truffle Pasta Tray',
            'slug' => 'truffle-pasta-tray',
            'is_available' => true,
        ]);
        $this->variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Medium Tray',
            'price' => 1200.00,
            'is_available' => true,
        ]);
    }

    public function test_delivery_order_initializes_exact_six_checklist_steps(): void
    {
        $order = app(OrderService::class)->createOrder([
            'customer_id' => $this->customer->id,
            'fulfillment_type' => FulfillmentType::Delivery->value,
            'requested_date' => now()->addDay()->toDateString(),
            'delivery_fee' => 150,
            'items' => [['product_variant_id' => $this->variant->id, 'quantity' => 1]],
        ], $this->admin);

        $labels = $order->fulfillmentSteps()->pluck('label')->all();
        $this->assertSame([
            'Order verified',
            'Products and quantities checked',
            'Payment verified',
            'Order packed',
            'Dispatched',
            'Successfully delivered',
        ], $labels);
    }

    public function test_pickup_order_initializes_exact_six_checklist_steps(): void
    {
        $order = app(OrderService::class)->createOrder([
            'customer_id' => $this->customer->id,
            'fulfillment_type' => FulfillmentType::Pickup->value,
            'requested_date' => now()->addDay()->toDateString(),
            'items' => [['product_variant_id' => $this->variant->id, 'quantity' => 1]],
        ], $this->admin);

        $labels = $order->fulfillmentSteps()->pluck('label')->all();
        $this->assertSame([
            'Order verified',
            'Products and quantities checked',
            'Payment verified',
            'Order packed',
            'Ready for pickup',
            'Successfully picked up',
        ], $labels);
    }

    public function test_toggling_steps_persists_progress_and_requires_confirmation_for_completion(): void
    {
        $order = app(OrderService::class)->createOrder([
            'customer_id' => $this->customer->id,
            'fulfillment_type' => FulfillmentType::Delivery->value,
            'requested_date' => now()->addDay()->toDateString(),
            'delivery_fee' => 150,
            'items' => [['product_variant_id' => $this->variant->id, 'quantity' => 1]],
        ], $this->admin);

        // Toggle step 1 -> 17% & Confirmed
        $res1 = $this->actingAs($this->admin)->patchJson(
            route('orders.checklist.toggle', [$order, 'order_verified']),
            ['is_completed' => true]
        );
        $res1->assertOk()->assertJsonPath('checklist.progress_percent', 17);
        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->status);

        // Final step without confirmation -> 422
        $unconfirmed = $this->actingAs($this->admin)->patchJson(
            route('orders.checklist.toggle', [$order, 'delivered']),
            ['is_completed' => true]
        );
        $unconfirmed->assertStatus(422);

        // Final step WITH confirmation -> Completed
        $confirmed = $this->actingAs($this->admin)->patchJson(
            route('orders.checklist.toggle', [$order, 'delivered']),
            ['is_completed' => true, 'confirm_completion' => true]
        );
        $confirmed->assertOk()->assertJsonPath('checklist.order_status', 'completed');
        $this->assertSame(OrderStatus::Completed, $order->fresh()->status);
        $this->assertNotNull($order->fresh()->completed_at);
    }

    public function test_switching_fulfillment_method_preserves_shared_steps(): void
    {
        $service = app(OrderService::class);
        $order = $service->createOrder([
            'customer_id' => $this->customer->id,
            'fulfillment_type' => FulfillmentType::Delivery->value,
            'requested_date' => now()->addDay()->toDateString(),
            'delivery_fee' => 150,
            'items' => [['product_variant_id' => $this->variant->id, 'quantity' => 1]],
        ], $this->admin);

        $this->actingAs($this->admin)->patchJson(
            route('orders.checklist.toggle', [$order, 'order_verified']),
            ['is_completed' => true]
        )->assertOk();

        $updated = $service->updateOrder($order, [
            'fulfillment_type' => FulfillmentType::Pickup->value,
            'requested_date' => now()->addDay()->toDateString(),
        ], $this->admin);

        $steps = $updated->fulfillmentSteps()->get()->keyBy('step_key');
        $this->assertTrue($steps['order_verified']->is_completed);
        $this->assertArrayHasKey('ready_for_pickup', $steps->all());
        $this->assertArrayHasKey('picked_up', $steps->all());
        $this->assertArrayNotHasKey('dispatched', $steps->all());
    }

    public function test_removed_staff_kitchen_fulfillment_and_delivery_routes_return_404(): void
    {
        foreach (['/staff', '/production', '/fulfillment', '/deliveries'] as $url) {
            $this->actingAs($this->admin)->get($url)->assertNotFound();
        }
    }
}
