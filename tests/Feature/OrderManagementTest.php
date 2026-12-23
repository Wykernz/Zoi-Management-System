<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\ProductionStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\SettingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_order_staff_can_create_multi_item_order_with_new_customer_and_snapshotted_prices(): void
    {
        $orderStaff = User::where('email', 'orders@zoi.test')->firstOrFail();
        $lasagna = ProductVariant::where('sku', 'LAS-BEEF-MED')->firstOrFail(); // 980.00
        $cupcakes = ProductVariant::where('sku', 'CUP-RV-6')->firstOrFail();   // 420.00

        $response = $this->actingAs($orderStaff)->post(route('orders.store'), [
            'customer_mode' => 'new',
            'new_customer_name' => 'Bianca Tan',
            'new_customer_phone' => '09172223344',
            'fulfillment_type' => 'delivery',
            'requested_date' => now()->addDays(2)->toDateString(),
            'requested_time' => '15:00',
            'delivery_fee' => 150.00,
            'delivery_address' => '10 Ayala Ave, Makati City',
            'discount_amount' => 100.00,
            'discount_reason' => 'First order promo',
            'items' => [
                ['product_variant_id' => $lasagna->id, 'quantity' => 2, 'special_instructions' => 'Hot please'],
                ['product_variant_id' => $cupcakes->id, 'quantity' => 1],
            ],
        ]);

        $response->assertRedirect();

        $customer = Customer::where('name', 'Bianca Tan')->firstOrFail();
        $order = Order::with(['items', 'delivery'])->where('customer_id', $customer->id)->firstOrFail();

        // Subtotal: (980 * 2) + 420 = 2380.00; Discount: 100.00; Delivery: 150.00; Total: 2430.00
        $this->assertSame('2380.00', $order->subtotal_amount);
        $this->assertSame('100.00', $order->discount_amount);
        $this->assertSame('150.00', $order->delivery_fee);
        $this->assertSame('2430.00', $order->total_amount);
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertCount(2, $order->items);
        $this->assertSame(DeliveryStatus::AwaitingFulfillment, $order->delivery->status);

        // Changing product price later must NOT change saved order item price
        $lasagna->update(['price' => 1200.00]);
        $savedLasagnaItem = $order->items->firstWhere('product_variant_id', $lasagna->id);
        $this->assertSame('980.00', $savedLasagnaItem->fresh()->unit_price);
    }

    public function test_non_admin_discount_cap_is_enforced_while_admin_can_override(): void
    {
        $orderStaff = User::where('email', 'orders@zoi.test')->firstOrFail();
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $customer = Customer::firstOrFail();
        $cake = ProductVariant::where('sku', 'CAKE-CHOC-8')->firstOrFail(); // 1350.00 (10% cap = 135.00)

        $payload = [
            'customer_mode' => 'existing',
            'customer_id' => $customer->id,
            'fulfillment_type' => 'pickup',
            'requested_date' => now()->addDay()->toDateString(),
            'discount_amount' => 300.00,
            'discount_reason' => 'VIP discount',
            'items' => [
                ['product_variant_id' => $cake->id, 'quantity' => 1],
            ],
        ];

        $this->actingAs($orderStaff)
            ->post(route('orders.store'), $payload)
            ->assertSessionHasErrors('discount_amount');

        $this->actingAs($admin)
            ->post(route('orders.store'), $payload)
            ->assertRedirect();
    }

    public function test_confirming_order_auto_queues_kitchen_tasks_and_respects_down_payment_trigger(): void
    {
        $orderStaff = User::where('email', 'orders@zoi.test')->firstOrFail();
        $customer = Customer::firstOrFail();
        $cookies = ProductVariant::where('sku', 'COOK-BELG-6')->firstOrFail();

        // Default trigger: on_confirmation
        $this->actingAs($orderStaff)->post(route('orders.store'), [
            'customer_mode' => 'existing',
            'customer_id' => $customer->id,
            'fulfillment_type' => 'pickup',
            'requested_date' => now()->addDay()->toDateString(),
            'confirm_immediately' => 1,
            'items' => [
                ['product_variant_id' => $cookies->id, 'quantity' => 3],
            ],
        ])->assertRedirect();

        $orderImmediate = Order::with('productionTasks')->latest('id')->firstOrFail();
        $this->assertSame(OrderStatus::Confirmed, $orderImmediate->status);
        $this->assertCount(1, $orderImmediate->productionTasks);

        // Switch trigger to on_down_payment
        app(SettingService::class)->set('production.auto_queue_trigger', 'on_down_payment', 'production', 'string');

        $this->actingAs($orderStaff)->post(route('orders.store'), [
            'customer_mode' => 'existing',
            'customer_id' => $customer->id,
            'fulfillment_type' => 'pickup',
            'requested_date' => now()->addDay()->toDateString(),
            'confirm_immediately' => 1,
            'items' => [
                ['product_variant_id' => $cookies->id, 'quantity' => 2],
            ],
        ])->assertRedirect();

        $orderDeferred = Order::with('productionTasks')->latest('id')->firstOrFail();
        $this->assertSame(OrderStatus::Confirmed, $orderDeferred->status);
        $this->assertCount(0, $orderDeferred->productionTasks);

        // Recording a down payment automatically queues the kitchen tasks
        $this->actingAs($orderStaff)->post(route('orders.payments.store', $orderDeferred), [
            'payment_type' => 'down_payment',
            'payment_method' => 'gcash',
            'amount' => 200.00,
        ])->assertRedirect();

        $this->assertCount(1, $orderDeferred->fresh('productionTasks')->productionTasks);
    }

    public function test_cancelling_confirmed_order_cancels_tasks_and_delivery_while_preserving_payments(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $orderStaff = User::where('email', 'orders@zoi.test')->firstOrFail();

        $order = Order::with(['productionTasks', 'delivery', 'payments'])
            ->where('order_reference', 'ZOI-20261223-0001')
            ->firstOrFail();

        // Order staff cannot cancel an in-progress order
        $this->actingAs($orderStaff)->patch(route('orders.cancel', $order), [
            'cancellation_reason' => 'Customer changed mind',
        ])->assertForbidden();

        // Admin cancels order
        $this->actingAs($admin)->patch(route('orders.cancel', $order), [
            'cancellation_reason' => 'Customer cancelled event',
        ])->assertRedirect(route('orders.show', $order));

        $order->refresh()->load(['productionTasks', 'delivery', 'payments']);

        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertSame(DeliveryStatus::Cancelled, $order->delivery->status);
        $this->assertTrue($order->productionTasks->every(fn ($t) => $t->status === ProductionStatus::Cancelled));
        $this->assertGreaterThan(0, Payment::where('order_id', $order->id)->count());
    }
}
