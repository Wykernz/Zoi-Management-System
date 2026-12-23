<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductionStatus;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseSchemaAndRelationshipsTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeders_run_cleanly_and_are_idempotent(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('roles', 5);
        $this->assertDatabaseCount('users', 5);
        $this->assertDatabaseCount('categories', 6);
        $this->assertDatabaseCount('customers', 3);
        $this->assertDatabaseCount('orders', 2);

        $currency = Setting::where('key', 'business.currency_symbol')->firstOrFail();
        $deliveryFee = Setting::where('key', 'orders.default_delivery_fee')->firstOrFail();
        $requireFullPayment = Setting::where('key', 'delivery.require_full_payment')->firstOrFail();

        $this->assertSame('₱', $currency->typedValue());
        $this->assertSame(150.0, $deliveryFee->typedValue());
        $this->assertFalse($requireFullPayment->typedValue());
    }

    public function test_user_roles_and_permissions_work_correctly(): void
    {
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $kitchen = User::where('email', 'kitchen@zoi.test')->firstOrFail();
        $delivery = User::where('email', 'delivery@zoi.test')->firstOrFail();

        $this->assertTrue($admin->isAdmin());
        $this->assertTrue($admin->hasPermission('settings.manage'));
        $this->assertTrue($admin->hasPermission('fulfillment.approve_exception'));

        $this->assertTrue($kitchen->hasRole('kitchen_staff'));
        $this->assertTrue($kitchen->hasPermission('production.update'));
        $this->assertFalse($kitchen->hasPermission('payments.record'));
        $this->assertFalse($kitchen->hasPermission('staff.manage'));

        $this->assertTrue($delivery->hasRole('delivery_staff'));
        $this->assertTrue($delivery->hasPermission('deliveries.update_status'));
        $this->assertFalse($delivery->hasPermission('fulfillment.verify'));
    }

    public function test_order_relationships_partial_production_and_partial_fulfillment_math(): void
    {
        $this->seed(DatabaseSeeder::class);

        $order = Order::with([
            'customer',
            'creator',
            'items.product.category',
            'items.variant',
            'items.productionTask.updates.user',
            'items.fulfillmentChecks.checker',
            'payments.recordedBy',
            'delivery.assignedUser',
            'activityLogs.user',
        ])->where('order_reference', 'ZOI-20261223-0001')->firstOrFail();

        $this->assertSame(OrderStatus::InProgress, $order->status);
        $this->assertSame(PaymentStatus::PartiallyPaid, $order->payment_status);
        $this->assertSame(FulfillmentStatus::PartiallyFulfilled, $order->fulfillment_status);
        $this->assertSame('Maria Santos', $order->customer->name);
        $this->assertSame(2900.0, $order->remainingBalance());
        $this->assertCount(2, $order->items);
        $this->assertCount(1, $order->payments);
        $this->assertSame(DeliveryStatus::AwaitingFulfillment, $order->delivery->status);

        $cupcakeItem = $order->items->firstWhere('product_name_snapshot', 'Red Velvet Cream Cheese Cupcakes');
        $lasagnaItem = $order->items->firstWhere('product_name_snapshot', 'Creamy Beef Baked Lasagna');

        // Partial production: 6 of 10 cupcakes completed -> 4 remaining
        $this->assertSame(ProductionStatus::CookingBaking, $cupcakeItem->productionTask->status);
        $this->assertSame(6, $cupcakeItem->productionTask->quantity_completed);
        $this->assertSame(4, $cupcakeItem->productionTask->remainingQuantity());
        $this->assertCount(1, $cupcakeItem->productionTask->updates);

        // Partial fulfillment: 3 of 5 lasagna trays verified -> 2 remaining
        $this->assertSame(3, $lasagnaItem->verifiedQuantity());
        $this->assertSame(2, $lasagnaItem->remainingToVerify());

        // Polymorphic audit log points back to the Order model
        $log = ActivityLog::with('subject')->where('action', 'order.confirmed')->firstOrFail();
        $this->assertTrue($log->subject->is($order));
    }

    public function test_changing_product_variant_price_preserves_historical_order_item_prices(): void
    {
        $this->seed(DatabaseSeeder::class);

        $cakeVariant = ProductVariant::where('sku', 'CAKE-CHOC-8')->firstOrFail();
        $cakeVariant->update(['price' => 1650.00]);

        $completedOrder = Order::with('items.variant')
            ->where('order_reference', 'ZOI-20261223-0002')
            ->firstOrFail();

        $item = $completedOrder->items->firstOrFail();

        $this->assertSame('1350.00', $item->unit_price);
        $this->assertSame('1350.00', $item->line_total);
        $this->assertSame('1650.00', $item->variant->price);
    }

    public function test_foreign_key_constraints_prevent_hard_deleting_referenced_records(): void
    {
        $this->seed(DatabaseSeeder::class);

        $customerWithOrders = Customer::where('name', 'Maria Santos')->firstOrFail();

        $this->expectException(QueryException::class);
        $customerWithOrders->forceDelete();
    }

    public function test_catalog_hierarchy_and_soft_deletes_work(): void
    {
        $this->seed(DatabaseSeeder::class);

        $category = Category::with('products.variants')->where('slug', 'cakes')->firstOrFail();
        $this->assertGreaterThanOrEqual(2, $category->products->count());

        $product = Product::where('slug', 'signature-chocolate-moist-cake')->firstOrFail();
        $product->delete(); // Soft delete preserves historical order references

        $this->assertSoftDeleted('products', ['id' => $product->id]);

        $completedOrder = Order::with('items.product')
            ->where('order_reference', 'ZOI-20261223-0002')
            ->firstOrFail();

        $this->assertNotNull($completedOrder->items->first()->product);
    }
}
