<?php

namespace Tests\Unit;

use App\Enums\DeliveryStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductionStatus;
use App\Models\Order;
use App\Models\ProductionTask;
use App\Models\Setting;
use PHPUnit\Framework\TestCase;

class OrderAndEnumUnitTest extends TestCase
{
    public function test_fulfillment_status_handoff_gate_logic(): void
    {
        $this->assertFalse(FulfillmentStatus::Pending->isReadyForHandoff());
        $this->assertFalse(FulfillmentStatus::PartiallyFulfilled->isReadyForHandoff());
        $this->assertTrue(FulfillmentStatus::Fulfilled->isReadyForHandoff());
        $this->assertTrue(FulfillmentStatus::FulfilledWithException->isReadyForHandoff());
    }

    public function test_all_status_enums_expose_non_empty_labels_and_badge_classes(): void
    {
        $enumLists = [
            OrderStatus::cases(),
            PaymentStatus::cases(),
            ProductionStatus::cases(),
            DeliveryStatus::cases(),
            FulfillmentStatus::cases(),
        ];

        foreach ($enumLists as $cases) {
            foreach ($cases as $case) {
                $this->assertNotSame('', trim($case->label()));
                $this->assertNotSame('', trim($case->badgeClasses()));
            }
        }
    }

    public function test_order_remaining_balance_and_production_remaining_quantity_never_go_negative(): void
    {
        $order = new Order(['total_amount' => '1500.00', 'amount_paid' => '500.00']);
        $this->assertSame(1000.0, $order->remainingBalance());

        $overpaidOrder = new Order(['total_amount' => '1500.00', 'amount_paid' => '1800.00']);
        $this->assertSame(0.0, $overpaidOrder->remainingBalance());

        $task = new ProductionTask(['quantity_required' => 10, 'quantity_completed' => 6]);
        $this->assertSame(4, $task->remainingQuantity());

        $finishedTask = new ProductionTask(['quantity_required' => 10, 'quantity_completed' => 12]);
        $this->assertSame(0, $finishedTask->remainingQuantity());
    }

    public function test_setting_typed_value_casts_supported_types(): void
    {
        $this->assertSame('ZOI', (new Setting(['type' => 'string', 'value' => 'ZOI']))->typedValue());
        $this->assertSame(10, (new Setting(['type' => 'integer', 'value' => '10']))->typedValue());
        $this->assertSame(150.5, (new Setting(['type' => 'decimal', 'value' => '150.50']))->typedValue());
        $this->assertTrue((new Setting(['type' => 'boolean', 'value' => 'true']))->typedValue());
        $this->assertFalse((new Setting(['type' => 'boolean', 'value' => 'false']))->typedValue());
        $this->assertSame(['a' => 1], (new Setting(['type' => 'json', 'value' => '{"a":1}']))->typedValue());
    }
}
