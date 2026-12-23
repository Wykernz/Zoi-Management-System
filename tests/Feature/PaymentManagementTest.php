<?php

namespace Tests\Feature;

use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_multiple_payments_update_status_and_block_overpayments_and_duplicates(): void
    {
        $orderStaff = User::where('email', 'orders@zoi.test')->firstOrFail();
        $customer = Customer::firstOrFail();
        $spaghetti = ProductVariant::where('sku', 'SPAG-CLAS-MED')->firstOrFail(); // 750.00

        $this->actingAs($orderStaff)->post(route('orders.store'), [
            'customer_mode' => 'existing',
            'customer_id' => $customer->id,
            'fulfillment_type' => 'pickup',
            'requested_date' => now()->addDay()->toDateString(),
            'items' => [
                ['product_variant_id' => $spaghetti->id, 'quantity' => 1],
            ],
        ])->assertRedirect();

        $order = Order::latest('id')->firstOrFail();
        $this->assertSame(PaymentStatus::Unpaid, $order->payment_status);

        // Down payment of 300.00 with idempotency key
        $this->actingAs($orderStaff)->post(route('orders.payments.store', $order), [
            'payment_type' => 'down_payment',
            'payment_method' => 'gcash',
            'amount' => 300.00,
            'reference_number' => 'GCASH-111',
            'idempotency_key' => 'unique-key-abc-1',
        ])->assertRedirect(route('orders.show', $order));

        $order->refresh();
        $this->assertSame(PaymentStatus::PartiallyPaid, $order->payment_status);
        $this->assertSame('300.00', $order->amount_paid);
        $this->assertSame(450.0, $order->remainingBalance());

        // Duplicate submission with same idempotency_key must be rejected
        $this->actingAs($orderStaff)->post(route('orders.payments.store', $order), [
            'payment_type' => 'down_payment',
            'payment_method' => 'gcash',
            'amount' => 300.00,
            'idempotency_key' => 'unique-key-abc-1',
        ])->assertSessionHasErrors('amount');

        // Overpayment above remaining balance (450.00) must be rejected
        $this->actingAs($orderStaff)->post(route('orders.payments.store', $order), [
            'payment_type' => 'payment',
            'payment_method' => 'cash',
            'amount' => 500.00,
        ])->assertSessionHasErrors('amount');

        // Exact remaining balance marks order Fully Paid
        $this->actingAs($orderStaff)->post(route('orders.payments.store', $order), [
            'payment_type' => 'payment',
            'payment_method' => 'cash',
            'amount' => 450.00,
        ])->assertRedirect(route('orders.show', $order));

        $order->refresh();
        $this->assertSame(PaymentStatus::FullyPaid, $order->payment_status);
        $this->assertSame('750.00', $order->amount_paid);
        $this->assertSame(0.0, $order->remainingBalance());
    }

    public function test_admin_can_void_payment_and_issue_refunds_while_order_staff_cannot(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $orderStaff = User::where('email', 'orders@zoi.test')->firstOrFail();
        $order = Order::where('order_reference', 'ZOI-20261223-0001')->firstOrFail();
        $payment = Payment::where('order_id', $order->id)->firstOrFail();

        // Order staff cannot void or refund
        $this->actingAs($orderStaff)->patch(route('payments.void', $payment), [
            'void_reason' => 'Mistake',
        ])->assertForbidden();

        $this->actingAs($orderStaff)->post(route('orders.payments.store', $order), [
            'payment_type' => 'refund',
            'payment_method' => 'cash',
            'amount' => 500.00,
        ])->assertForbidden();

        // Admin voids payment -> preserved in DB, order returns to Unpaid
        $this->actingAs($admin)->patch(route('payments.void', $payment), [
            'void_reason' => 'Wrong GCash reference attached',
        ])->assertSessionHas('success');

        $this->assertSame(PaymentRecordStatus::Voided, $payment->fresh()->status);
        $this->assertSame(PaymentStatus::Unpaid, $order->fresh()->payment_status);
        $this->assertSame('0.00', $order->fresh()->amount_paid);

        // Re-collect in full, then issue partial and full refunds
        $this->actingAs($admin)->post(route('orders.payments.store', $order), [
            'payment_type' => 'payment',
            'payment_method' => 'bank_transfer',
            'amount' => (float) $order->total_amount,
        ])->assertRedirect();

        $this->assertSame(PaymentStatus::FullyPaid, $order->fresh()->payment_status);

        $this->actingAs($admin)->post(route('orders.payments.store', $order), [
            'payment_type' => 'refund',
            'payment_method' => 'bank_transfer',
            'amount' => 1000.00,
        ])->assertRedirect();

        $this->assertSame(PaymentStatus::PartiallyRefunded, $order->fresh()->payment_status);

        $remainingNet = (float) $order->fresh()->amount_paid;
        $this->actingAs($admin)->post(route('orders.payments.store', $order), [
            'payment_type' => 'refund',
            'payment_method' => 'bank_transfer',
            'amount' => $remainingNet,
        ])->assertRedirect();

        $this->assertSame(PaymentStatus::Refunded, $order->fresh()->payment_status);
        $this->assertSame('0.00', $order->fresh()->amount_paid);
    }

    public function test_payments_ledger_page_loads_and_restricts_unauthorized_roles(): void
    {
        $admin = User::where('email', 'admin@zoi.test')->firstOrFail();
        $kitchen = User::where('email', 'kitchen@zoi.test')->firstOrFail();

        $this->actingAs($kitchen)->get(route('payments.index'))->assertForbidden();

        $this->actingAs($admin)
            ->get(route('payments.index'))
            ->assertOk()
            ->assertSee('ZOI-20261223-0001')
            ->assertSee('ZOI-20261223-0002');
    }
}
