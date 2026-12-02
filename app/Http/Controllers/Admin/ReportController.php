<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Services\AdminReportService;
use App\Support\ReportRange;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(private readonly AdminReportService $reports)
    {
    }

    public function sales(Request $request): View
    {
        $range = ReportRange::fromRequest($request);

        return view('admin.reports.sales', [
            'range' => $range,
            'summary' => $this->reports->sales($range),
            'chart' => $this->reports->salesSeries($range),
            'vendors' => $this->reports->salesByVendor($range),
            'orders' => $this->reports->deliveredOrders($range)->withQueryString(),
        ]);
    }

    public function orders(Request $request): View
    {
        $range = ReportRange::fromRequest($request);

        return view('admin.reports.orders', [
            'range' => $range,
            'report' => $this->reports->orderReport($range),
            'bfm' => $this->reports->buyForMe($range),
        ]);
    }

    public function users(Request $request): View
    {
        $range = ReportRange::fromRequest($request);

        return view('admin.reports.users', ['range' => $range, 'data' => $this->reports->userReport($range)]);
    }

    public function vendors(Request $request): View
    {
        $range = ReportRange::fromRequest($request);
        $report = $this->reports->vendorReport($range);

        $perPage = 15;
        $page = max(1, (int) $request->query('page', 1));

        $vendors = new LengthAwarePaginator(
            $report['rows']->forPage($page, $perPage)->values(),
            $report['rows']->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->except('page')]
        );

        return view('admin.reports.vendors', ['range' => $range, 'vendors' => $vendors, 'summary' => $report['summary']]);
    }

    /** sales | orders | users | vendors (the route only allows these four). */
    public function export(Request $request, string $report): StreamedResponse
    {
        $range = ReportRange::fromRequest($request);

        [$header, $rows] = match ($report) {
            'sales' => [
                ['Order number', 'Delivered on', 'Customer', 'Vendor', 'Items', 'Food subtotal (PHP)', 'Delivery fee (PHP)', 'Suki discount (PHP)', 'Customer paid (PHP)', 'Payment method'],
                $this->salesRows($range),
            ],
            'orders' => [
                ['Order number', 'Placed on', 'Status', 'Customer', 'Vendor', 'Barangay', 'Payment method', 'Payment status', 'Food subtotal (PHP)', 'Delivery fee (PHP)', 'Suki discount (PHP)', 'Total (PHP)'],
                $this->orderRows($range),
            ],
            'users' => [['Name', 'Role', 'Status', 'Joined on'], $this->userRows($range)],
            default => [
                ['Vendor', 'Owner', 'Store', 'Menu items (available / total)', 'Orders received', 'Cancelled or declined', 'Delivered', 'Food sales (PHP)', 'Suki discounts (PHP)', 'Average order (PHP)'],
                $this->vendorRows($range),
            ],
        };

        $filename = 'admin-'.$report.'-'.$range->start->toDateString().'-to-'.$range->end->toDateString().'.csv';

        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w');

            fwrite($out, "\xEF\xBB\xBF"); // lets Excel read the file as UTF-8
            fputcsv($out, $header, ',', '"', '');

            foreach ($rows as $row) {
                fputcsv($out, $row, ',', '"', '');
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function salesRows(ReportRange $range): \Generator
    {
        $items = 0;
        $food = $fee = $discount = $paid = 0;

        foreach ($this->reports->deliveredRows($range) as $row) {
            $items += (int) $row->items_count;
            $food += $this->cents($row->subtotal);
            $fee += $this->cents($row->delivery_fee);
            $discount += $this->cents($row->discount_amount);
            $paid += $this->cents($row->total_amount);

            yield [
                $this->safe((string) $row->order_number),
                Carbon::parse($row->delivered_at)->format('Y-m-d H:i'),
                $this->safe((string) $row->customer_name),
                $this->safe((string) $row->vendor_name),
                (int) $row->items_count,
                $this->money($this->cents($row->subtotal)),
                $this->money($this->cents($row->delivery_fee)),
                $this->money($this->cents($row->discount_amount)),
                $this->money($this->cents($row->total_amount)),
                PaymentMethod::from($row->payment_method)->label(),
            ];
        }

        yield ['TOTAL', '', '', '', $items, $this->money($food), $this->money($fee), $this->money($discount), $this->money($paid), ''];
    }

    private function orderRows(ReportRange $range): \Generator
    {
        foreach ($this->reports->placedRows($range) as $row) {
            yield [
                $this->safe((string) $row->order_number),
                Carbon::parse($row->created_at)->format('Y-m-d H:i'),
                OrderStatus::from($row->order_status)->label(),
                $this->safe((string) $row->customer_name),
                $this->safe((string) $row->vendor_name),
                $this->safe((string) $row->zone_name),
                $row->payment_method ? PaymentMethod::from($row->payment_method)->label() : '',
                (string) $row->payment_status,
                $this->money($this->cents($row->subtotal)),
                $this->money($this->cents($row->delivery_fee)),
                $this->money($this->cents($row->discount_amount)),
                $this->money($this->cents($row->total_amount)),
            ];
        }
    }

    private function userRows(ReportRange $range): \Generator
    {
        foreach ($this->reports->signupRows($range) as $row) {
            yield [
                $this->safe((string) $row->name),
                UserRole::from($row->role)->label(),
                UserStatus::from($row->status)->adminLabel(),
                Carbon::parse($row->created_at)->format('Y-m-d H:i'),
            ];
        }
    }

    private function vendorRows(ReportRange $range): \Generator
    {
        foreach ($this->reports->vendorReport($range)['rows'] as $row) {
            yield [
                $this->safe((string) $row['name']),
                $this->safe((string) $row['owner']),
                $row['open'] ? 'Open' : 'Closed',
                $row['menu_available'].' / '.$row['menu_total'],
                $row['received'],
                $row['closed'],
                $row['delivered'],
                $this->money($row['food']),
                $this->money($row['discounts']),
                $this->money($row['average']),
            ];
        }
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