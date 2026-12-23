<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\User;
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

    public function test_can_create_multi_item_order_with_new_customer_and_snapshotted_prices(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $lasagna = ProductVariant::where('sku', 'LAS-BEEF-MED')->firstOrFail(); // 980.00
        $cupcakes = ProductVariant::where('sku', 'CUP-RV-6')->firstOrFail();   // 420.00

        $response = $this->actingAs($admin)->post(route('orders.store'), [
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
        $order = Order::with(['items', 'delivery', 'fulfillmentSteps'])->where('customer_id', $customer->id)->firstOrFail();

        $this->assertSame('2380.00', $order->subtotal_amount);
        $this->assertSame('100.00', $order->discount_amount);
        $this->assertSame('150.00', $order->delivery_fee);
        $this->assertSame('2430.00', $order->total_amount);
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertCount(2, $order->items);
        $this->assertCount(6, $order->fulfillmentSteps);
        $this->assertSame(DeliveryStatus::AwaitingFulfillment, $order->delivery->status);

        $lasagna->update(['price' => 1200.00]);
        $savedLasagnaItem = $order->items->firstWhere('product_variant_id', $lasagna->id);
        $this->assertSame('980.00', $savedLasagnaItem->fresh()->unit_price);
    }

    public function test_discount_requires_reason_and_cannot_exceed_subtotal(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $customer = Customer::firstOrFail();
        $cake = ProductVariant::where('sku', 'CAKE-CHOC-8')->firstOrFail(); // 1350.00

        $this->actingAs($admin)->post(route('orders.store'), [
            'customer_mode' => 'existing',
            'customer_id' => $customer->id,
            'fulfillment_type' => 'pickup',
            'requested_date' => now()->addDay()->toDateString(),
            'discount_amount' => 300.00,
            'items' => [['product_variant_id' => $cake->id, 'quantity' => 1]],
        ])->assertSessionHasErrors('discount_reason');

        $this->actingAs($admin)->post(route('orders.store'), [
            'customer_mode' => 'existing',
            'customer_id' => $customer->id,
            'fulfillment_type' => 'pickup',
            'requested_date' => now()->addDay()->toDateString(),
            'discount_amount' => 2000.00,
            'discount_reason' => 'Too big',
            'items' => [['product_variant_id' => $cake->id, 'quantity' => 1]],
        ])->assertSessionHasErrors('discount_amount');
    }

    public function test_confirming_order_marks_order_verified_checklist_step(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $customer = Customer::firstOrFail();
        $cookies = ProductVariant::where('sku', 'COOK-BELG-6')->firstOrFail();

        $this->actingAs($admin)->post(route('orders.store'), [
            'customer_mode' => 'existing',
            'customer_id' => $customer->id,
            'fulfillment_type' => 'pickup',
            'requested_date' => now()->addDay()->toDateString(),
            'confirm_immediately' => 1,
            'items' => [['product_variant_id' => $cookies->id, 'quantity' => 3]],
        ])->assertRedirect();

        $order = Order::with('fulfillmentSteps')->latest('id')->firstOrFail();
        $this->assertSame(OrderStatus::Confirmed, $order->status);
        $verified = $order->fulfillmentSteps->firstWhere('step_key', 'order_verified');
        $this->assertNotNull($verified);
        $this->assertTrue($verified->is_completed);
    }

    public function test_cancelling_confirmed_order_cancels_delivery_while_preserving_payments(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();

        $order = Order::with(['delivery', 'payments'])
            ->where('order_reference', 'ZOI-20261223-0001')
            ->firstOrFail();

        $this->actingAs($admin)->patch(route('orders.cancel', $order), [
            'cancellation_reason' => 'Customer cancelled event',
        ])->assertRedirect(route('orders.show', $order));

        $order->refresh()->load(['delivery', 'payments']);

        $this->assertSame(OrderStatus::Cancelled, $order->status);
        $this->assertSame(DeliveryStatus::Cancelled, $order->delivery->status);
        $this->assertGreaterThan(0, Payment::where('order_id', $order->id)->count());
    }
}
