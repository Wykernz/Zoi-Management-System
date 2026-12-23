<?php

namespace App\Http\Controllers\Payments;

use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\StorePaymentRequest;
use App\Http\Requests\Payments\VoidPaymentRequest;
use App\Models\Order;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Payment::class);

        $search = trim((string) $request->string('search'));
        $methodFilter = (string) $request->string('payment_method');
        $typeFilter = (string) $request->string('payment_type');
        $statusFilter = (string) $request->string('status');
        $dateFrom = (string) $request->string('date_from');
        $dateTo = (string) $request->string('date_to');

        $baseQuery = Payment::query()
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('reference_number', 'like', "%{$search}%")
                        ->orWhereHas('order', function ($oq) use ($search) {
                            $oq->where('order_reference', 'like', "%{$search}%")
                                ->orWhereHas('customer', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
                        });
                });
            })
            ->when($methodFilter !== '', fn ($q) => $q->where('payment_method', $methodFilter))
            ->when($typeFilter !== '', fn ($q) => $q->where('payment_type', $typeFilter))
            ->when($statusFilter !== '', fn ($q) => $q->where('status', $statusFilter))
            ->when($dateFrom !== '', fn ($q) => $q->whereDate('paid_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($q) => $q->whereDate('paid_at', '<=', $dateTo));

        $totalCollected = (float) (clone $baseQuery)
            ->where('status', PaymentRecordStatus::Posted->value)
            ->whereIn('payment_type', [PaymentType::DownPayment->value, PaymentType::Payment->value])
            ->sum('amount');

        $totalRefunded = (float) (clone $baseQuery)
            ->where('status', PaymentRecordStatus::Posted->value)
            ->where('payment_type', PaymentType::Refund->value)
            ->sum('amount');

        $payments = $baseQuery
            ->with(['order.customer', 'recordedBy', 'voidedBy'])
            ->latest('paid_at')
            ->paginate(20)
            ->withQueryString();

        return view('payments.index', [
            'payments' => $payments,
            'totalCollected' => $totalCollected,
            'totalRefunded' => $totalRefunded,
            'netCollected' => round($totalCollected - $totalRefunded, 2),
            'methods' => PaymentMethod::cases(),
            'types' => PaymentType::cases(),
            'recordStatuses' => PaymentRecordStatus::cases(),
            'filters' => [
                'search' => $search,
                'payment_method' => $methodFilter,
                'payment_type' => $typeFilter,
                'status' => $statusFilter,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
        ]);
    }

    public function store(StorePaymentRequest $request, Order $order): RedirectResponse
    {
        $payment = $this->paymentService->recordPayment($order, $request->validated(), $request->user());

        $message = $payment->payment_type === PaymentType::Refund
            ? 'Refund of ₱'.number_format((float) $payment->amount, 2).' recorded.'
            : 'Payment of ₱'.number_format((float) $payment->amount, 2).' recorded.';

        return redirect()
            ->route('orders.show', $order)
            ->with('success', $message);
    }

    public function void(VoidPaymentRequest $request, Payment $payment): RedirectResponse
    {
        $this->paymentService->voidPayment($payment, $request->validated('void_reason'), $request->user());

        return back()->with('success', "Payment #{$payment->id} has been voided and order balance recalculated.");
    }
}
