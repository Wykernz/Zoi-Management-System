<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\ProductionStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FulfillmentManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_partial_verification_damage_loopback_and_full_verification_unlocks_delivery(): void
    {
        $fulfillment = User::where('email', 'fulfillment@zoi.test')->firstOrFail();
        $kitchen = User::where('email', 'kitchen@zoi.test')->firstOrFail();

        // Seeded order ZOI-20261223-0001 has:
        // - 10 Red Velvet Cupcakes (kitchen completed 6, verified 0)
        // - 5 Baked Lasagna Trays (kitchen completed 3, verified 3 -> 2 remaining)
        $order = Order::with(['items.productionTask', 'delivery'])
            ->where('order_reference', 'ZOI-20261223-0001')
            ->firstOrFail();

        /** @var OrderItem $cupcakeItem */
        $cupcakeItem = $order->items->firstWhere('product_name_snapshot', 'Red Velvet Cream Cheese Cupcakes');
        /** @var OrderItem $lasagnaItem */
        $lasagnaItem = $order->items->firstWhere('product_name_snapshot', 'Creamy Beef Baked Lasagna');

        // Cannot verify more than kitchen completed (cupcakes have 6 done, trying 7)
        $this->actingAs($fulfillment)->post(route('fulfillment.checks.store', [$order, $cupcakeItem]), [
            'quantity_verified' => 7,
        ])->assertSessionHasErrors('quantity_verified');

        // Fulfillment records 5 good cupcakes and 1 damaged -> damaged returns to kitchen rework!
        $this->actingAs($fulfillment)->post(route('fulfillment.checks.store', [$order, $cupcakeItem]), [
            'quantity_verified' => 5,
            'quantity_damaged' => 1,
            'remarks' => '1 cupcake frosting crushed in tray',
        ])->assertSessionHas('success');

        $cupcakeTask = $cupcakeItem->productionTask->fresh();
        $this->assertSame(5, $cupcakeTask->quantity_completed); // Reopened from 6 to 5
        $this->assertSame(1, $cupcakeTask->quantity_rejected);
        $this->assertSame(FulfillmentStatus::PartiallyFulfilled, $order->fresh()->fulfillment_status);
        $this->assertSame(DeliveryStatus::AwaitingFulfillment, $order->delivery->fresh()->status);

        // Kitchen completes remaining 5 cupcakes and 2 lasagna trays
        $this->actingAs($kitchen)->patch(route('production.progress', $cupcakeTask), [
            'status' => ProductionStatus::Completed->value,
            'quantity_completed_delta' => 5,
        ])->assertSessionHas('success');

        $this->actingAs($kitchen)->patch(route('production.progress', $lasagnaItem->productionTask), [
            'status' => ProductionStatus::Completed->value,
            'quantity_completed_delta' => 2,
        ])->assertSessionHas('success');

        // Fulfillment verifies remaining 5 cupcakes and 2 lasagna trays -> order fulfills & unlocks delivery!
        $this->actingAs($fulfillment)->post(route('fulfillment.checks.store', [$order, $cupcakeItem]), [
            'quantity_verified' => 5,
        ])->assertSessionHas('success');

        $this->assertSame(DeliveryStatus::AwaitingFulfillment, $order->delivery->fresh()->status);

        $this->actingAs($fulfillment)->post(route('fulfillment.checks.store', [$order, $lasagnaItem]), [
            'quantity_verified' => 2,
        ])->assertSessionHas('success');

        $this->assertSame(FulfillmentStatus::Fulfilled, $order->fresh()->fulfillment_status);
        $this->assertSame(DeliveryStatus::ReadyForDelivery, $order->delivery->fresh()->status);
    }

    public function test_only_admin_can_approve_fulfillment_exceptions_and_unlock_delivery(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $fulfillment = User::where('email', 'fulfillment@zoi.test')->firstOrFail();

        $order = Order::with(['items', 'delivery'])
            ->where('order_reference', 'ZOI-20261223-0001')
            ->firstOrFail();

        $cupcakeItem = $order->items->firstWhere('product_name_snapshot', 'Red Velvet Cream Cheese Cupcakes');
        $lasagnaItem = $order->items->firstWhere('product_name_snapshot', 'Creamy Beef Baked Lasagna');

        // Fulfillment staff forbidden from approving exception
        $this->actingAs($fulfillment)->post(route('fulfillment.exceptions.store', [$order, $cupcakeItem]), [
            'exception_reason' => 'Customer agreed to partial',
        ])->assertForbidden();

        // Admin approves exception on both items
        $this->actingAs($admin)->post(route('fulfillment.exceptions.store', [$order, $cupcakeItem]), [
            'exception_reason' => 'Customer accepted refund for missing cupcakes',
        ])->assertSessionHas('success');

        $this->actingAs($admin)->post(route('fulfillment.exceptions.store', [$order, $lasagnaItem]), [
            'exception_reason' => 'Customer accepted 3 trays with partial refund',
        ])->assertSessionHas('success');

        $this->assertSame(FulfillmentStatus::FulfilledWithException, $order->fresh()->fulfillment_status);
        $this->assertSame(DeliveryStatus::ReadyForDelivery, $order->delivery->fresh()->status);
    }
}
