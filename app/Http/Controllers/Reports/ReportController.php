<?php

namespace App\Http\Controllers\Reports;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reportService,
    ) {}

    public function index(Request $request): View
    {
        $range = $this->reportService->resolveDateRange(
            (string) $request->string('period', 'monthly'),
            $request->string('date_from')->toString() ?: null,
            $request->string('date_to')->toString() ?: null,
        );

        return view('reports.index', [
            'range' => $range,
            'sales' => $this->reportService->salesSummary($range['from'], $range['to']),
            'unpaidOrders' => $this->reportService->unpaidOrders(),
            'products' => $this->reportService->productPerformance($range['from'], $range['to']),
            'fulfillment' => $this->reportService->fulfillmentChecklistPerformance($range['from'], $range['to']),
        ]);
    }

    public function print(Request $request): View
    {
        $range = $this->reportService->resolveDateRange(
            (string) $request->string('period', 'monthly'),
            $request->string('date_from')->toString() ?: null,
            $request->string('date_to')->toString() ?: null,
        );

        return view('reports.print', [
            'range' => $range,
            'sales' => $this->reportService->salesSummary($range['from'], $range['to']),
            'unpaidOrders' => $this->reportService->unpaidOrders(),
            'products' => $this->reportService->productPerformance($range['from'], $range['to']),
            'fulfillment' => $this->reportService->fulfillmentChecklistPerformance($range['from'], $range['to']),
        ]);
    }

    public function export(Request $request, string $type): StreamedResponse
    {
        $allowedTypes = ['sales', 'unpaid', 'products', 'fulfillment'];
        abort_unless(in_array($type, $allowedTypes, true), 404);

        $range = $this->reportService->resolveDateRange(
            (string) $request->string('period', 'monthly'),
            $request->string('date_from')->toString() ?: null,
            $request->string('date_to')->toString() ?: null,
        );

        $filename = "zoi-{$type}-report-{$range['from']->format('Ymd')}-{$range['to']->format('Ymd')}.csv";

        return response()->streamDownload(function () use ($type, $range): void {
            $output = fopen('php://output', 'w');
            // UTF-8 BOM so Microsoft Excel renders ₱ and accented characters cleanly
            fwrite($output, "\xEF\xBB\xBF");

            match ($type) {
                'sales' => $this->writeSalesCsv($output, $range['from'], $range['to']),
                'unpaid' => $this->writeUnpaidCsv($output),
                'products' => $this->writeProductsCsv($output, $range['from'], $range['to']),
                'fulfillment' => $this->writeFulfillmentCsv($output, $range['from'], $range['to']),
            };

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Prevent CSV formula injection when opening exported files in Excel/Sheets.
     */
    private function safeCell(mixed $value): string
    {
        $text = (string) $value;
        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@'], true) && ! is_numeric($text)) {
            return "'".$text;
        }

        return $text;
    }

    /** @param resource $output */
    private function writeSalesCsv($output, $from, $to): void
    {
        fputcsv($output, ['Order Reference', 'Date', 'Customer', 'Fulfillment Method', 'Status', 'Payment Status', 'Subtotal (PHP)', 'Discount (PHP)', 'Delivery Fee (PHP)', 'Total (PHP)', 'Paid (PHP)', 'Balance (PHP)']);

        $orders = Order::with('customer')
            ->whereBetween('created_at', [$from, $to])
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->orderBy('created_at')
            ->get();

        foreach ($orders as $order) {
            fputcsv($output, [
                $this->safeCell($order->order_reference),
                $order->created_at->format('Y-m-d H:i'),
                $this->safeCell($order->customer->name),
                $order->fulfillment_type->label(),
                $order->status->label(),
                $order->payment_status->label(),
                number_format((float) $order->subtotal_amount, 2, '.', ''),
                number_format((float) $order->discount_amount, 2, '.', ''),
                number_format((float) $order->delivery_fee, 2, '.', ''),
                number_format((float) $order->total_amount, 2, '.', ''),
                number_format((float) $order->amount_paid, 2, '.', ''),
                number_format($order->remainingBalance(), 2, '.', ''),
            ]);
        }
    }

    /** @param resource $output */
    private function writeUnpaidCsv($output): void
    {
        fputcsv($output, ['Order Reference', 'Customer', 'Phone', 'Requested Date', 'Order Status', 'Payment Status', 'Total (PHP)', 'Paid (PHP)', 'Remaining Balance (PHP)']);

        foreach ($this->reportService->unpaidOrders() as $order) {
            fputcsv($output, [
                $this->safeCell($order->order_reference),
                $this->safeCell($order->customer->name),
                $this->safeCell($order->customer->phone),
                $order->requested_date->toDateString(),
                $order->status->label(),
                $order->payment_status->label(),
                number_format((float) $order->total_amount, 2, '.', ''),
                number_format((float) $order->amount_paid, 2, '.', ''),
                number_format($order->remainingBalance(), 2, '.', ''),
            ]);
        }
    }

    /** @param resource $output */
    private function writeProductsCsv($output, $from, $to): void
    {
        fputcsv($output, ['Product', 'Variant', 'Units Sold', 'Orders Count', 'Gross Revenue (PHP)']);

        foreach ($this->reportService->productPerformance($from, $to, 500) as $row) {
            fputcsv($output, [
                $this->safeCell($row['product_name']),
                $this->safeCell($row['variant_name']),
                $row['units_sold'],
                $row['order_count'],
                number_format((float) $row['gross_revenue'], 2, '.', ''),
            ]);
        }
    }

    /** @param resource $output */
    private function writeFulfillmentCsv($output, $from, $to): void
    {
        fputcsv($output, ['Fulfillment Method', 'Total Orders', 'Completed', 'In Progress', 'Pending', 'Avg Checklist Progress (%)']);

        foreach ($this->reportService->fulfillmentChecklistPerformance($from, $to)['by_method'] as $row) {
            fputcsv($output, [
                $this->safeCell($row['method']),
                $row['total'],
                $row['completed'],
                $row['in_progress'],
                $row['pending'],
                $row['avg_progress'],
            ]);
        }
    }
}
