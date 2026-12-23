<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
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

    public function test_complete_order_to_delivery_checklist_and_reporting_lifecycle(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();

        $cupcakes = ProductVariant::where('sku', 'CUP-RV-1')->firstOrFail();    // 75.00
        $lasagna = ProductVariant::where('sku', 'LAS-BEEF-MED')->firstOrFail(); // 980.00

        // 1. Create & confirm multi-item delivery order with new customer
        $this->actingAs($admin)->post(route('orders.store'), [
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

        $order = Order::with(['items', 'delivery', 'fulfillmentSteps'])->latest('id')->firstOrFail();
        $this->assertSame('5800.00', $order->total_amount);
        $this->assertSame(OrderStatus::Confirmed, $order->status);
        $this->assertCount(6, $order->fulfillmentSteps);

        // 2. Record 50% GCash down payment (2900.00)
        $this->actingAs($admin)->post(route('orders.payments.store', $order), [
            'payment_type' => 'down_payment',
            'payment_method' => 'gcash',
            'amount' => 2900.00,
            'reference_number' => 'GCASH-E2E-001',
        ])->assertRedirect();
        $this->assertSame(PaymentStatus::PartiallyPaid, $order->fresh()->payment_status);

        // 3. Complete Delivery checklist steps 2..6
        foreach (['items_checked', 'payment_verified', 'order_packed', 'dispatched'] as $stepKey) {
            $this->actingAs($admin)->patchJson(
                route('orders.checklist.toggle', [$order, $stepKey]),
                ['is_completed' => true]
            )->assertOk();
        }

        $this->assertSame(DeliveryStatus::OutForDelivery, $order->delivery->fresh()->status);

        $this->actingAs($admin)->patchJson(
            route('orders.checklist.toggle', [$order, 'delivered']),
            ['is_completed' => true, 'confirm_completion' => true]
        )->assertOk()->assertJsonPath('checklist.progress_percent', 100);

        $order->refresh()->load('delivery');
        $this->assertSame(DeliveryStatus::Delivered, $order->delivery->status);
        $this->assertSame(OrderStatus::Completed, $order->status);

        // 4. Collect remaining 50% balance -> Fully Paid
        $this->actingAs($admin)->post(route('orders.payments.store', $order), [
            'payment_type' => 'payment',
            'payment_method' => 'cash',
            'amount' => 2900.00,
        ])->assertRedirect();

        $order->refresh();
        $this->assertSame(PaymentStatus::FullyPaid, $order->payment_status);
        $this->assertSame(0.0, $order->remainingBalance());

        // 5. Verify order appears in Reports CSV export & Activity Logs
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
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $payload = '<script>alert("xss")</script>';

        $this->actingAs($admin)->post(route('customers.store'), [
            'name' => 'XSS Test Customer',
            'phone' => '09170001122',
            'notes' => $payload,
        ])->assertRedirect();

        $customer = Customer::where('name', 'XSS Test Customer')->firstOrFail();

        $response = $this->actingAs($admin)->get(route('customers.show', $customer));
        $response->assertOk();
        $response->assertDontSee($payload, false);
        $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
    }

    public function test_custom_404_error_page_renders_cleanly(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();

        $this->actingAs($admin)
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
