<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentService
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly OrderService $orderService,
        private readonly ActivityLogService $activityLog,
    ) {}

    /**
     * Record a down payment, installment/full payment, or refund atomically.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordPayment(Order $order, array $data, User $actor): Payment
    {
        return DB::transaction(function () use ($order, $data, $actor): Payment {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            $paymentType = PaymentType::from($data['payment_type']);
            $amount = round((float) $data['amount'], 2);
            $idempotencyKey = ! empty($data['idempotency_key']) ? trim((string) $data['idempotency_key']) : null;

            if ($idempotencyKey && Payment::where('idempotency_key', $idempotencyKey)->exists()) {
                throw ValidationException::withMessages([
                    'amount' => 'This payment submission was already processed. Please refresh the order page to verify.',
                ]);
            }

            if ($amount <= 0) {
                throw ValidationException::withMessages([
                    'amount' => 'Payment amount must be greater than zero.',
                ]);
            }

            if ($paymentType === PaymentType::Refund) {
                if (! $actor->hasPermission('payments.void_or_refund')) {
                    throw ValidationException::withMessages([
                        'payment_type' => 'Only authorized administrators can issue refunds.',
                    ]);
                }

                $netPaid = (float) $lockedOrder->amount_paid;
                if ($amount > $netPaid) {
                    throw ValidationException::withMessages([
                        'amount' => 'Refund amount cannot exceed the net amount paid (₱'.number_format($netPaid, 2).').',
                    ]);
                }
            } else {
                if ($lockedOrder->status === OrderStatus::Cancelled) {
                    throw ValidationException::withMessages([
                        'order_id' => 'Cannot record new payments on a cancelled order.',
                    ]);
                }

                $remaining = $lockedOrder->remainingBalance();
                if ($amount > $remaining) {
                    throw ValidationException::withMessages([
                        'amount' => 'Payment amount exceeds the remaining balance of ₱'.number_format($remaining, 2).'.',
                    ]);
                }
            }

            $payment = Payment::create([
                'order_id' => $lockedOrder->id,
                'payment_type' => $paymentType,
                'amount' => $amount,
                'payment_method' => PaymentMethod::from($data['payment_method']),
                'reference_number' => ! empty($data['reference_number']) ? trim((string) $data['reference_number']) : null,
                'idempotency_key' => $idempotencyKey,
                'paid_at' => ! empty($data['paid_at']) ? $data['paid_at'] : now(),
                'status' => PaymentRecordStatus::Posted,
                'notes' => ! empty($data['notes']) ? trim((string) $data['notes']) : null,
                'recorded_by' => $actor->id,
            ]);

            $this->recalculateOrderPaymentTotals($lockedOrder);

            // If kitchen auto-queue waits for down payment, queue tasks as soon as funds arrive
            $trigger = (string) $this->settings->get('production.auto_queue_trigger', 'on_confirmation');
            if (
                $trigger === 'on_down_payment'
                && $lockedOrder->status === OrderStatus::Confirmed
                && (float) $lockedOrder->amount_paid > 0
            ) {
                $this->orderService->ensureProductionTasksQueued($lockedOrder);
            }

            $action = $paymentType === PaymentType::Refund ? 'payment.refunded' : 'payment.recorded';
            $this->activityLog->log(
                action: $action,
                subject: $lockedOrder,
                description: sprintf(
                    'Recorded %s of ₱%s via %s on order %s.',
                    strtolower($paymentType->label()),
                    number_format($amount, 2),
                    $payment->payment_method->label(),
                    $lockedOrder->order_reference
                ),
                newValues: [
                    'payment_id' => $payment->id,
                    'payment_type' => $paymentType->value,
                    'amount' => $amount,
                    'payment_status' => $lockedOrder->payment_status->value,
                    'amount_paid' => (float) $lockedOrder->amount_paid,
                ],
                actor: $actor,
            );

            return $payment;
        });
    }

    /**
     * Void a posted payment without ever hard-deleting the financial record.
     */
    public function voidPayment(Payment $payment, string $reason, User $actor): Payment
    {
        return DB::transaction(function () use ($payment, $reason, $actor): Payment {
            /** @var Payment $lockedPayment */
            $lockedPayment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($lockedPayment->status !== PaymentRecordStatus::Posted) {
                throw ValidationException::withMessages([
                    'status' => 'This payment has already been voided.',
                ]);
            }

            /** @var Order $lockedOrder */
            $lockedOrder = Order::whereKey($lockedPayment->order_id)->lockForUpdate()->firstOrFail();

            $lockedPayment->update([
                'status' => PaymentRecordStatus::Voided,
                'voided_by' => $actor->id,
                'voided_at' => now(),
                'void_reason' => $reason,
            ]);

            $this->recalculateOrderPaymentTotals($lockedOrder);

            $this->activityLog->log(
                action: 'payment.voided',
                subject: $lockedOrder,
                description: sprintf(
                    'Voided payment #%d (₱%s) on order %s. Reason: %s',
                    $lockedPayment->id,
                    number_format((float) $lockedPayment->amount, 2),
                    $lockedOrder->order_reference,
                    $reason
                ),
                oldValues: ['status' => PaymentRecordStatus::Posted->value],
                newValues: [
                    'status' => PaymentRecordStatus::Voided->value,
                    'order_amount_paid' => (float) $lockedOrder->amount_paid,
                    'order_payment_status' => $lockedOrder->payment_status->value,
                ],
                actor: $actor,
            );

            return $lockedPayment;
        });
    }

    /**
     * Recalculate authoritative net paid amount and payment_status from posted payment entries.
     */
    public function recalculateOrderPaymentTotals(Order $order): void
    {
        $totalCollected = (float) $order->payments()
            ->where('status', PaymentRecordStatus::Posted->value)
            ->whereIn('payment_type', [PaymentType::DownPayment->value, PaymentType::Payment->value])
            ->sum('amount');

        $totalRefunded = (float) $order->payments()
            ->where('status', PaymentRecordStatus::Posted->value)
            ->where('payment_type', PaymentType::Refund->value)
            ->sum('amount');

        $netPaid = max(0.00, round($totalCollected - $totalRefunded, 2));
        $totalDue = round((float) $order->total_amount, 2);

        if ($totalCollected <= 0.00) {
            $status = PaymentStatus::Unpaid;
        } elseif ($totalRefunded > 0.00 && $netPaid <= 0.00) {
            $status = PaymentStatus::Refunded;
        } elseif ($totalRefunded > 0.00 && $netPaid < $totalDue) {
            $status = PaymentStatus::PartiallyRefunded;
        } elseif ($totalDue > 0.00 && $netPaid >= $totalDue) {
            $status = PaymentStatus::FullyPaid;
        } elseif ($totalDue === 0.00 && $totalCollected > 0.00) {
            $status = PaymentStatus::FullyPaid;
        } else {
            $status = PaymentStatus::PartiallyPaid;
        }

        $order->update([
            'amount_paid' => $netPaid,
            'payment_status' => $status,
        ]);
    }
}
