<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\OrderStatus;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Role;
use App\Models\User;
use App\Services\SettingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeliveryManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_delivery_cannot_be_dispatched_or_confirmed_before_fulfillment_gate_passes(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $rider = User::where('email', 'delivery@zoi.test')->firstOrFail();

        $order = Order::with('delivery')->where('order_reference', 'ZOI-20261223-0001')->firstOrFail();
        $delivery = $order->delivery;

        $this->assertSame(FulfillmentStatus::PartiallyFulfilled, $order->fulfillment_status);

        $this->actingAs($rider)->patch(route('deliveries.status', $delivery), [
            'status' => DeliveryStatus::OutForDelivery->value,
        ])->assertSessionHasErrors('status');

        $this->actingAs($admin)->patch(route('deliveries.status', $delivery), [
            'status' => DeliveryStatus::Delivered->value,
        ])->assertSessionHasErrors('status');

        $this->assertSame(DeliveryStatus::AwaitingFulfillment, $delivery->fresh()->status);
    }

    public function test_full_delivery_workflow_failed_attempt_full_payment_gate_and_idor_protection(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $rider = User::where('email', 'delivery@zoi.test')->firstOrFail();

        $otherRider = User::factory()->create();
        $otherRider->roles()->attach(Role::where('slug', 'delivery_staff')->firstOrFail()->id);

        $order = Order::with('delivery')->where('order_reference', 'ZOI-20261223-0001')->firstOrFail();
        /** @var Delivery $delivery */
        $delivery = $order->delivery;

        // Unlock fulfillment gate
        $order->update(['fulfillment_status' => FulfillmentStatus::Fulfilled]);
        $delivery->update(['status' => DeliveryStatus::ReadyForDelivery]);

        // Another rider cannot view or update this delivery (IDOR protection)
        $this->actingAs($otherRider)->get(route('deliveries.show', $delivery))->assertForbidden();
        $this->actingAs($otherRider)->patch(route('deliveries.status', $delivery), [
            'status' => DeliveryStatus::OutForDelivery->value,
        ])->assertForbidden();

        // Assigned rider cannot mark a Delivery order as Picked Up (method mismatch)
        $this->actingAs($rider)->patch(route('deliveries.status', $delivery), [
            'status' => DeliveryStatus::PickedUp->value,
        ])->assertSessionHasErrors('status');

        // Dispatch
        $this->actingAs($rider)->patch(route('deliveries.status', $delivery), [
            'status' => DeliveryStatus::OutForDelivery->value,
        ])->assertSessionHas('success');

        $delivery->refresh();
        $this->assertSame(DeliveryStatus::OutForDelivery, $delivery->status);
        $this->assertSame(1, $delivery->attempt_count);

        // Failed delivery requires remarks
        $this->actingAs($rider)->patch(route('deliveries.status', $delivery), [
            'status' => DeliveryStatus::FailedDelivery->value,
            'remarks' => '',
        ])->assertSessionHasErrors('remarks');

        $this->actingAs($rider)->patch(route('deliveries.status', $delivery), [
            'status' => DeliveryStatus::FailedDelivery->value,
            'remarks' => 'Customer not home',
        ])->assertSessionHas('success');

        // Admin reschedules -> resets to Ready for Delivery
        $this->actingAs($admin)->patch(route('deliveries.assign', $delivery), [
            'assigned_to' => $rider->id,
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '16:00',
        ])->assertSessionHas('success');

        $this->assertSame(DeliveryStatus::ReadyForDelivery, $delivery->fresh()->status);

        // Enforce full payment before handoff setting
        app(SettingService::class)->set('delivery.require_full_payment', true, 'delivery', 'boolean');

        $this->actingAs($rider)->patch(route('deliveries.status', $delivery), [
            'status' => DeliveryStatus::Delivered->value,
        ])->assertSessionHasErrors('status');

        // Pay remaining balance (2900.00), then confirm delivery
        $this->actingAs($admin)->post(route('orders.payments.store', $order), [
            'payment_type' => 'payment',
            'payment_method' => 'cash',
            'amount' => $order->fresh()->remainingBalance(),
        ])->assertRedirect();

        $this->actingAs($rider)->patch(route('deliveries.status', $delivery), [
            'status' => DeliveryStatus::Delivered->value,
            'remarks' => 'Received by Maria',
        ])->assertSessionHas('success');

        $delivery->refresh();
        $order->refresh();

        $this->assertSame(DeliveryStatus::Delivered, $delivery->status);
        $this->assertSame($rider->id, $delivery->confirmed_by);
        $this->assertNotNull($delivery->confirmed_at);
        $this->assertSame(OrderStatus::Completed, $order->status);
        $this->assertNotNull($order->completed_at);
    }
}
