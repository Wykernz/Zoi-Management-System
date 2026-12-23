<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\OrderStatus;
use App\Enums\ProductionStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductionTask;
use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_kitchen_partial_production_and_rework_never_auto_fulfills_order(): void
    {
        $orderStaff = User::where('email', 'orders@zoi.test')->firstOrFail();
        $kitchen = User::where('email', 'kitchen@zoi.test')->firstOrFail();
        $delivery = User::where('email', 'delivery@zoi.test')->firstOrFail();
        $customer = Customer::firstOrFail();
        $cupcakes = ProductVariant::where('sku', 'CUP-RV-1')->firstOrFail();

        // Delivery staff forbidden from kitchen queue
        $this->actingAs($delivery)->get(route('production.index'))->assertForbidden();

        // Create & confirm order for 10 cupcakes
        $this->actingAs($orderStaff)->post(route('orders.store'), [
            'customer_mode' => 'existing',
            'customer_id' => $customer->id,
            'fulfillment_type' => 'delivery',
            'requested_date' => now()->addDay()->toDateString(),
            'delivery_address' => 'Makati City',
            'confirm_immediately' => 1,
            'items' => [
                ['product_variant_id' => $cupcakes->id, 'quantity' => 10],
            ],
        ])->assertRedirect();

        $order = Order::with(['productionTasks', 'delivery'])->latest('id')->firstOrFail();
        /** @var ProductionTask $task */
        $task = $order->productionTasks->firstOrFail();

        // Kitchen self-claims unassigned task
        $this->actingAs($kitchen)->patch(route('production.assign', $task), [
            'assigned_to' => $kitchen->id,
        ])->assertSessionHas('success');

        // Cannot mark Completed while 0/10 done
        $this->actingAs($kitchen)->patch(route('production.progress', $task), [
            'status' => ProductionStatus::Completed->value,
            'quantity_completed_delta' => 0,
        ])->assertSessionHasErrors('status');

        // Partial batch: 6 completed good, 2 rejected (rework needed)
        $this->actingAs($kitchen)->patch(route('production.progress', $task), [
            'status' => ProductionStatus::CookingBaking->value,
            'quantity_started_delta' => 8,
            'quantity_completed_delta' => 6,
            'quantity_rejected_delta' => 2,
            'remarks' => '2 cupcakes burnt on edge',
        ])->assertSessionHas('success');

        $task->refresh();
        $this->assertSame(6, $task->quantity_completed);
        $this->assertSame(2, $task->quantity_rejected);
        $this->assertSame(4, $task->remainingQuantity());
        $this->assertSame(OrderStatus::InProgress, $order->fresh()->status);

        // Cannot over-complete (6 + 5 = 11 > 10)
        $this->actingAs($kitchen)->patch(route('production.progress', $task), [
            'status' => ProductionStatus::CookingBaking->value,
            'quantity_completed_delta' => 5,
        ])->assertSessionHasErrors('quantity_completed_delta');

        // Finish remaining 4 good cupcakes (total started becomes 12 due to 2 reworked!)
        $this->actingAs($kitchen)->patch(route('production.progress', $task), [
            'status' => ProductionStatus::Completed->value,
            'quantity_started_delta' => 4,
            'quantity_completed_delta' => 4,
            'remarks' => 'Batch complete',
        ])->assertSessionHas('success');

        $task->refresh();
        $order->refresh()->load('delivery');

        $this->assertSame(ProductionStatus::Completed, $task->status);
        $this->assertSame(12, $task->quantity_started);
        $this->assertSame(10, $task->quantity_completed);
        $this->assertSame(0, $task->remainingQuantity());

        // CRITICAL RULE: Production completion must NOT auto-fulfill or unlock delivery!
        $this->assertSame(FulfillmentStatus::Pending, $order->fulfillment_status);
        $this->assertSame(DeliveryStatus::AwaitingFulfillment, $order->delivery->status);
    }
}
