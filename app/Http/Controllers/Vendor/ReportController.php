<?php

namespace App\Http\Controllers\Vendor;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Services\VendorReportService;
use App\Support\ReportRange;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Every report works on the SIGNED-IN vendor's own orders. No vendor id is ever taken from the browser. */
class ReportController extends Controller
{
    public function __construct(private readonly VendorReportService $reports)
    {
    }

    public function sales(Request $request): View
    {
        $vendor = $request->user();
        $range = ReportRange::fromRequest($request);

        return view('vendor.reports.sales', [
            'range' => $range,
            'summary' => $this->reports->sales($vendor, $range),
            'chart' => $this->reports->salesSeries($vendor, $range),
            'orders' => $this->reports->deliveredOrders($vendor, $range)->withQueryString(),
        ]);
    }

    public function orders(Request $request): View
    {
        $range = ReportRange::fromRequest($request);

        return view('vendor.reports.orders', [
            'range' => $range,
            'report' => $this->reports->orderReport($request->user(), $range),
        ]);
    }

    public function analytics(Request $request): View
    {
        $range = ReportRange::fromRequest($request);

        return view('vendor.reports.analytics', [
            'range' => $range,
            'data' => $this->reports->analytics($request->user(), $range),
        ]);
    }

    /** The delivered orders of the range as a spreadsheet file. */
    public function exportSales(Request $request): StreamedResponse
    {
        $vendor = $request->user();
        $range = ReportRange::fromRequest($request);

        $filename = 'sales-'.$range->start->toDateString().'-to-'.$range->end->toDateString().'.csv';

        return response()->streamDownload(function () use ($vendor, $range) {
            $out = fopen('php://output', 'w');

            fwrite($out, "\xEF\xBB\xBF"); // lets Excel read the file as UTF-8

            $this->line($out, [
                'Order number', 'Delivered on', 'Customer (first name)', 'Items',
                'Food subtotal (PHP)', 'Delivery fee (PHP)', 'Suki discount (PHP)', 'Customer paid (PHP)', 'Payment method',
            ]);

            $items = 0;
            $food = $fee = $discount = $paid = 0;

            foreach ($this->reports->exportRows($vendor, $range) as $row) {
                $items += (int) $row->items_count;
                $food += $this->cents($row->subtotal);
                $fee += $this->cents($row->delivery_fee);
                $discount += $this->cents($row->discount_amount);
                $paid += $this->cents($row->total_amount);

                $this->line($out, [
                    $this->safe($row->order_number),
                    Carbon::parse($row->delivered_at)->format('Y-m-d H:i'),
                    $this->safe(Str::before((string) $row->customer_name, ' ')),
                    (int) $row->items_count,
                    $this->money($this->cents($row->subtotal)),
                    $this->money($this->cents($row->delivery_fee)),
                    $this->money($this->cents($row->discount_amount)),
                    $this->money($this->cents($row->total_amount)),
                    PaymentMethod::from($row->payment_method)->label(),
                ]);
            }

            $this->line($out, [
                'TOTAL', '', '', $items,
                $this->money($food), $this->money($fee), $this->money($discount), $this->money($paid), '',
            ]);

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @param resource $out */
    private function line($out, array $fields): void
    {
        fputcsv($out, $fields, ',', '"', '');
    }

    /** Stops a spreadsheet from running text that starts with = + - or @ as a formula. */
    private function safe(string $text): string
    {
        return preg_match('/^[=+\-@\t\r]/', $text) ? "'".$text : $text;
    }

    private function cents(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}