<?php

namespace App\Http\Controllers\Api;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(Payment::with('order.customer')->latest('paid_at')->paginate(30));
    }

    public function store(Request $request, Order $order): JsonResponse
    {
        $data = $request->validate([
            'id' => ['nullable', 'uuid'],
            'payment_type' => ['required', Rule::enum(PaymentType::class)],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'proof_url' => ['nullable', 'url:http,https', 'max:1000'],
            'idempotency_key' => ['nullable', 'string', 'max:100'],
            'paid_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        if (! empty($data['idempotency_key'])) {
            $existing = Payment::where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                return response()->json($existing, 200);
            }
        }

        $payment = DB::transaction(function () use ($order, $data, $request) {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $amount = round((float) $data['amount'], 2);
            $type = PaymentType::from($data['payment_type']);

            if ($type !== PaymentType::Refund && $amount > $lockedOrder->remainingBalance()) {
                throw ValidationException::withMessages([
                    'amount' => 'Payment exceeds remaining balance of ₱'.number_format($lockedOrder->remainingBalance(), 2).'.',
                ]);
            }

            if ($type === PaymentType::Refund && $amount > (float) $lockedOrder->amount_paid) {
                throw ValidationException::withMessages([
                    'amount' => 'Refund exceeds net amount paid.',
                ]);
            }

            $payment = Payment::create([
                'id' => $data['id'] ?? (string) Str::uuid(),
                'order_id' => $lockedOrder->id,
                'payment_type' => $type,
                'amount' => $amount,
                'payment_method' => PaymentMethod::from($data['payment_method']),
                'reference_number' => $data['reference_number'] ?? null,
                'proof_url' => $data['proof_url'] ?? null,
                'idempotency_key' => $data['idempotency_key'] ?? null,
                'paid_at' => $data['paid_at'] ?? now(),
                'status' => PaymentRecordStatus::Posted,
                'notes' => $data['notes'] ?? null,
                'recorded_by' => $request->user()->id,
            ]);

            $this->recalculateOrder($lockedOrder);

            return $payment;
        });

        return response()->json($payment, 201);
    }

    public function void(Request $request, Payment $payment): JsonResponse
    {
        $data = $request->validate([
            'void_reason' => ['required', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($payment, $data) {
            $payment->update([
                'status' => PaymentRecordStatus::Voided,
                'voided_at' => now(),
                'void_reason' => $data['void_reason'],
            ]);

            $this->recalculateOrder($payment->order);
        });

        return response()->json($payment->fresh('order'));
    }

    private function recalculateOrder(Order $order): void
    {
        $totals = DB::table('payments')
            ->where('order_id', $order->id)
            ->where('status', PaymentRecordStatus::Posted->value)
            ->whereNull('deleted_at')
            ->selectRaw(
                "
                COALESCE(SUM(CASE WHEN payment_type IN (?, ?) THEN amount ELSE 0 END), 0) AS collected,
                COALESCE(SUM(CASE WHEN payment_type = ? THEN amount ELSE 0 END), 0) AS refunded
                ",
                [PaymentType::DownPayment->value, PaymentType::Payment->value, PaymentType::Refund->value]
            )
            ->first();

        $collected = (float) ($totals->collected ?? 0);
        $refunded = (float) ($totals->refunded ?? 0);

        $netPaid = max(0.0, round($collected - $refunded, 2));
        $totalDue = round((float) $order->total_amount, 2);

        $status = match (true) {
            $collected <= 0.0 => PaymentStatus::Unpaid,
            $refunded > 0.0 && $netPaid <= 0.0 => PaymentStatus::Refunded,
            $refunded > 0.0 && $netPaid < $totalDue => PaymentStatus::PartiallyRefunded,
            $totalDue > 0.0 && $netPaid >= $totalDue => PaymentStatus::FullyPaid,
            default => PaymentStatus::PartiallyPaid,
        };

        $order->update(['amount_paid' => $netPaid, 'payment_status' => $status]);
    }
}
