<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductionStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\SettingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EndToEndBusinessWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_complete_five_role_order_to_delivery_and_reporting_lifecycle(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $orderStaff = User::where('email', 'orders@zoi.test')->firstOrFail();
        $kitchen = User::where('email', 'kitchen@zoi.test')->firstOrFail();
        $fulfillment = User::where('email', 'fulfillment@zoi.test')->firstOrFail();
        $rider = User::where('email', 'delivery@zoi.test')->firstOrFail();

        $cupcakes = ProductVariant::where('sku', 'CUP-RV-1')->firstOrFail();    // 75.00
        $lasagna = ProductVariant::where('sku', 'LAS-BEEF-MED')->firstOrFail(); // 980.00

        // 1. Order Staff creates & confirms multi-item delivery order with new customer
        $this->actingAs($orderStaff)->post(route('orders.store'), [
            'customer_mode' => 'new',
            'new_customer_name' => 'Gabriel Lim',
            'new_customer_phone' => '09174445566',
            'fulfillment_type' => 'delivery',
            'requested_date' => now()->addDay()->toDateString(),
            'requested_time' => '15:00',
            'delivery_fee' => 150.00,
            'delivery_address' => '88 Rockwell Dr, Makati City',
            'confirm_immediately' => 1,
            'items' => [
                ['product_variant_id' => $cupcakes->id, 'quantity' => 10],
                ['product_variant_id' => $lasagna->id, 'quantity' => 5],
            ],
        ])->assertRedirect();

        $order = Order::with(['items.productionTask', 'delivery'])->latest('id')->firstOrFail();
        // (10 * 75) + (5 * 980) + 150 = 5800.00
        $this->assertSame('5800.00', $order->total_amount);
        $this->assertSame(OrderStatus::Confirmed, $order->status);
        $this->assertCount(2, $order->items);

        // Record 50% GCash down payment (2900.00)
        $this->actingAs($orderStaff)->post(route('orders.payments.store', $order), [
            'payment_type' => 'down_payment',
            'payment_method' => 'gcash',
            'amount' => 2900.00,
            'reference_number' => 'GCASH-E2E-001',
        ])->assertRedirect();

        $this->assertSame(PaymentStatus::PartiallyPaid, $order->fresh()->payment_status);

        $cupcakeItem = $order->items->firstWhere('product_variant_id', $cupcakes->id);
        $lasagnaItem = $order->items->firstWhere('product_variant_id', $lasagna->id);

        // 2. Kitchen completes partial batches (6/10 cupcakes, 2 spoiled; 3/5 lasagna)
        $this->actingAs($kitchen)->patch(route('production.progress', $cupcakeItem->productionTask), [
            'status' => ProductionStatus::CookingBaking->value,
            'quantity_started_delta' => 8,
            'quantity_completed_delta' => 6,
            'quantity_rejected_delta' => 2,
        ])->assertSessionHas('success');

        $this->actingAs($kitchen)->patch(route('production.progress', $lasagnaItem->productionTask), [
            'status' => ProductionStatus::CookingBaking->value,
            'quantity_started_delta' => 3,
            'quantity_completed_delta' => 3,
        ])->assertSessionHas('success');

        $order->refresh()->load('delivery');
        $this->assertSame(OrderStatus::InProgress, $order->status);
        $this->assertSame(FulfillmentStatus::Pending, $order->fulfillment_status);
        $this->assertSame(DeliveryStatus::AwaitingFulfillment, $order->delivery->status);

        // 3. Fulfillment partially verifies 3/5 lasagna & finds 1 damaged cupcake (rework loopback)
        $this->actingAs($fulfillment)->post(route('fulfillment.checks.store', [$order, $lasagnaItem]), [
            'quantity_verified' => 3,
        ])->assertSessionHas('success');

        $this->actingAs($fulfillment)->post(route('fulfillment.checks.store', [$order, $cupcakeItem]), [
            'quantity_verified' => 5,
            'quantity_damaged' => 1,
            'remarks' => 'Box corner bumped',
        ])->assertSessionHas('success');

        $this->assertSame(FulfillmentStatus::PartiallyFulfilled, $order->fresh()->fulfillment_status);
        $this->assertSame(DeliveryStatus::AwaitingFulfillment, $order->delivery->fresh()->status);

        // 4. Kitchen finishes remaining rework (5 cupcakes + 2 lasagna)
        $this->actingAs($kitchen)->patch(route('production.progress', $cupcakeItem->productionTask), [
            'status' => ProductionStatus::Completed->value,
            'quantity_completed_delta' => 5,
        ])->assertSessionHas('success');

        $this->actingAs($kitchen)->patch(route('production.progress', $lasagnaItem->productionTask), [
            'status' => ProductionStatus::Completed->value,
            'quantity_completed_delta' => 2,
        ])->assertSessionHas('success');

        // 5. Fulfillment verifies remaining units -> unlocks Delivery!
        $this->actingAs($fulfillment)->post(route('fulfillment.checks.store', [$order, $cupcakeItem]), [
            'quantity_verified' => 5,
        ])->assertSessionHas('success');

        $this->actingAs($fulfillment)->post(route('fulfillment.checks.store', [$order, $lasagnaItem]), [
            'quantity_verified' => 2,
        ])->assertSessionHas('success');

        $this->assertSame(FulfillmentStatus::Fulfilled, $order->fresh()->fulfillment_status);
        $this->assertSame(DeliveryStatus::ReadyForDelivery, $order->delivery->fresh()->status);

        // 6. Order Staff assigns Rider; Rider dispatches and confirms Delivered
        $this->actingAs($orderStaff)->patch(route('deliveries.assign', $order->delivery), [
            'assigned_to' => $rider->id,
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '15:00',
        ])->assertSessionHas('success');

        $this->actingAs($rider)->patch(route('deliveries.status', $order->delivery), [
            'status' => DeliveryStatus::OutForDelivery->value,
        ])->assertSessionHas('success');

        $this->actingAs($rider)->patch(route('deliveries.status', $order->delivery), [
            'status' => DeliveryStatus::Delivered->value,
            'remarks' => 'Handed to Gabriel Lim',
        ])->assertSessionHas('success');

        $order->refresh()->load('delivery');
        $this->assertSame(DeliveryStatus::Delivered, $order->delivery->status);
        $this->assertSame(OrderStatus::Completed, $order->status);

        // 7. Collect remaining 50% balance -> Fully Paid
        $this->actingAs($orderStaff)->post(route('orders.payments.store', $order), [
            'payment_type' => 'payment',
            'payment_method' => 'cash',
            'amount' => 2900.00,
        ])->assertRedirect();

        $order->refresh();
        $this->assertSame(PaymentStatus::FullyPaid, $order->payment_status);
        $this->assertSame(0.0, $order->remainingBalance());

        // 8. Admin verifies order appears in Reports CSV export & Audit Logs
        $csvResponse = $this->actingAs($admin)->get(route('reports.export', ['type' => 'sales', 'period' => 'monthly']));
        $csvResponse->assertOk();
        $this->assertStringContainsString($order->order_reference, $csvResponse->streamedContent());

        $this->actingAs($admin)->get(route('settings.audit-logs'))
            ->assertOk()
            ->assertSee($order->order_reference);
    }

    public function test_security_headers_are_attached_to_web_responses(): void
    {
        $response = $this->get(route('login'));

        $response->assertOk();
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
    }

    public function test_xss_payload_in_customer_notes_is_safely_escaped(): void
    {
        $orderStaff = User::where('email', 'orders@zoi.test')->firstOrFail();
        $payload = '<script>alert("xss")</script>';

        $this->actingAs($orderStaff)->post(route('customers.store'), [
            'name' => 'XSS Test Customer',
            'phone' => '09170001122',
            'notes' => $payload,
        ])->assertRedirect();

        $customer = Customer::where('name', 'XSS Test Customer')->firstOrFail();

        $response = $this->actingAs($orderStaff)->get(route('customers.show', $customer));
        $response->assertOk();
        $response->assertDontSee($payload, false);
        $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
    }

    public function test_custom_403_and_404_error_pages_render_cleanly(): void
    {
        $kitchen = User::where('email', 'kitchen@zoi.test')->firstOrFail();

        $this->actingAs($kitchen)
            ->get(route('staff.index'))
            ->assertForbidden()
            ->assertSee('Access Restricted');

        $this->actingAs($kitchen)
            ->get('/non-existent-page-check')
            ->assertNotFound()
            ->assertSee('Page Not Found');
    }

    public function test_setting_service_caches_and_invalidates_cleanly(): void
    {
        $service = app(SettingService::class);
        $service->clearCache();

        $this->assertSame('₱', $service->get('business.currency_symbol'));

        $service->set('orders.default_delivery_fee', 225.00, 'orders', 'decimal');
        $this->assertSame(225.0, $service->get('orders.default_delivery_fee'));
    }
}
