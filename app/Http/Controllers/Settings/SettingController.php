<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateSettingsRequest;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ActivityLogService;
use App\Services\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SettingController extends Controller
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly ActivityLogService $activityLog,
    ) {}

    public function edit(): View
    {
        return view('settings.edit', [
            'values' => [
                'business_name' => $this->settings->get('business.name', 'Zoi Pastry & Pasta'),
                'business_phone' => $this->settings->get('business.phone', ''),
                'business_address' => $this->settings->get('business.address', ''),
                'currency_symbol' => $this->settings->get('business.currency_symbol', '₱'),
                'order_reference_prefix' => $this->settings->get('orders.reference_prefix', 'ZOI'),
                'default_delivery_fee' => $this->settings->get('orders.default_delivery_fee', 150.00),
                'order_staff_max_discount_percent' => $this->settings->get('orders.order_staff_max_discount_percent', 10),
                'production_auto_queue_trigger' => $this->settings->get('production.auto_queue_trigger', 'on_confirmation'),
                'delivery_require_full_payment' => (bool) $this->settings->get('delivery.require_full_payment', false),
            ],
        ]);
    }

    public function update(UpdateSettingsRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $requireFullPayment = $request->boolean('delivery_require_full_payment');

        DB::transaction(function () use ($validated, $requireFullPayment, $request): void {
            $oldValues = [
                'business.name' => $this->settings->get('business.name'),
                'orders.default_delivery_fee' => $this->settings->get('orders.default_delivery_fee'),
                'orders.order_staff_max_discount_percent' => $this->settings->get('orders.order_staff_max_discount_percent'),
                'production.auto_queue_trigger' => $this->settings->get('production.auto_queue_trigger'),
                'delivery.require_full_payment' => $this->settings->get('delivery.require_full_payment'),
            ];

            $actor = $request->user();

            $subject = $this->settings->set('business.name', $validated['business_name'], 'business', 'string', $actor);
            $this->settings->set('business.phone', $validated['business_phone'] ?? '', 'business', 'string', $actor);
            $this->settings->set('business.address', $validated['business_address'] ?? '', 'business', 'string', $actor);
            $this->settings->set('business.currency_symbol', $validated['currency_symbol'], 'business', 'string', $actor);
            $this->settings->set('orders.reference_prefix', strtoupper($validated['order_reference_prefix']), 'orders', 'string', $actor);
            $this->settings->set('orders.default_delivery_fee', number_format((float) $validated['default_delivery_fee'], 2, '.', ''), 'orders', 'decimal', $actor);
            $this->settings->set('orders.order_staff_max_discount_percent', (int) $validated['order_staff_max_discount_percent'], 'orders', 'integer', $actor);
            $this->settings->set('production.auto_queue_trigger', $validated['production_auto_queue_trigger'], 'production', 'string', $actor);
            $this->settings->set('delivery.require_full_payment', $requireFullPayment, 'delivery', 'boolean', $actor);

            $this->activityLog->log(
                action: 'settings.updated',
                subject: $subject,
                description: 'Updated system business rules and configuration settings.',
                oldValues: $oldValues,
                newValues: [
                    'business.name' => $validated['business_name'],
                    'orders.default_delivery_fee' => (float) $validated['default_delivery_fee'],
                    'orders.order_staff_max_discount_percent' => (int) $validated['order_staff_max_discount_percent'],
                    'production.auto_queue_trigger' => $validated['production_auto_queue_trigger'],
                    'delivery.require_full_payment' => $requireFullPayment,
                ],
                actor: $actor,
            );
        });

        return back()->with('success', 'System settings have been saved.');
    }

    public function auditLogs(Request $request): View
    {
        $search = trim((string) $request->string('search'));
        $userId = (string) $request->string('user_id');
        $dateFrom = (string) $request->string('date_from');
        $dateTo = (string) $request->string('date_to');

        $logs = ActivityLog::with('user:id,name,email')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('description', 'like', "%{$search}%")
                        ->orWhere('action', 'like', "%{$search}%");
                });
            })
            ->when($userId !== '', fn ($q) => $q->where('user_id', (int) $userId))
            ->when($dateFrom !== '', fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($q) => $q->whereDate('created_at', '<=', $dateTo))
            ->latest('created_at')
            ->paginate(25)
            ->withQueryString();

        return view('settings.audit-logs', [
            'logs' => $logs,
            'staff' => User::orderBy('name')->get(['id', 'name']),
            'filters' => [
                'search' => $search,
                'user_id' => $userId,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ],
        ]);
    }
}
