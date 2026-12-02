<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\AdminActionException;
use App\Exceptions\OrderException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\AdminOrderService;
use App\Support\DateInput;
use App\Support\Search;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Administrators see every order. All actions go through AdminOrderService, which re-checks everything. */
class OrderController extends Controller
{
    public function __construct(private readonly AdminOrderService $orders)
    {
    }

    public function index(Request $request): View
    {
        $groups = $this->groups();
        $requested = $request->query('tab');
        $tab = is_string($requested) && isset($groups[$requested]) ? $requested : 'all';

        $q = Search::clean($request->query('q'));
        $from = DateInput::parse($request->query('from'));
        $to = DateInput::parse($request->query('to'));
        $dateError = null;

        if ($from && $to && $from->gt($to)) {
            $dateError = 'The start date must not be after the end date, so the dates were ignored.';
            $from = $to = null;
        }

        $orders = Order::query()
            ->with(['customer:id,name', 'vendorProfile:id,user_id,business_name', 'payment', 'deliveryZone:id,zone_name'])
            ->withSum('items', 'quantity')
            ->withCount('flags')
            ->when($groups[$tab][1], fn ($query, array $statuses) => $query->whereIn('order_status', $statuses))
            ->when($tab === 'flagged', fn ($query) => $query->has('flags'))
            ->when($q, function ($query, string $term) {
                $like = Search::like($term);

                $query->where(fn ($w) => $w
                    ->where('order_number', 'like', $like)
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like))
                    ->orWhereHas('vendorProfile', fn ($v) => $v->where('business_name', 'like', $like)));
            })
            ->when($from, fn ($query, $date) => $query->where('created_at', '>=', $date))
            ->when($to, fn ($query, $date) => $query->where('created_at', '<=', $date->endOfDay()))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        // Plain query builder (no model casts) so the status text can be used as an array key.
        $byStatus = DB::table('orders')
            ->selectRaw('order_status, COUNT(*) as total')
            ->groupBy('order_status')
            ->pluck('total', 'order_status');

        $tabs = [];

        foreach ($groups as $key => [$label, $statuses]) {
            $tabs[$key] = [
                'label' => $label,
                'count' => match (true) {
                    $key === 'flagged' => Order::query()->has('flags')->count(),
                    $statuses === null => (int) $byStatus->sum(),
                    default => (int) collect($statuses)->sum(fn (string $status) => $byStatus[$status] ?? 0),
                },
            ];
        }

        return view('admin.orders.index', [
            'orders' => $orders,
            'tabs' => $tabs,
            'tab' => $tab,
            'q' => $q,
            'from' => $from,
            'to' => $to,
            'dateError' => $dateError,
        ]);
    }

    public function show(int $order): View
    {
        $model = Order::query()
            ->with([
                'customer:id,name,email,phone',
                'vendor:id,name,email,phone',
                'vendorProfile',
                'deliveryZone',
                'payment.verifier:id,name',
                'delivery.rider:id,name,phone',
                'items.menuItem',
                'sukiPointTransactions',
                'statusHistories' => fn ($query) => $query->oldest('id')->with('updater:id,name'),
                'flags' => fn ($query) => $query->latest('id')->with('flagger:id,name'),
            ])
            ->findOrFail($order);

        $payment = $model->payment;

        $moneyIn = $payment !== null
            && $payment->payment_method === PaymentMethod::Gcash
            && in_array($payment->payment_status, [PaymentStatus::Submitted, PaymentStatus::Verified], true);

        $closed = in_array($model->order_status, [OrderStatus::Cancelled, OrderStatus::Declined], true);

        return view('admin.orders.show', [
            'order' => $model,
            'refund' => [
                'applies' => $moneyIn && $closed,
                'cents' => (int) round(((float) $model->total_amount) * 100),
                'returned' => $model->statusHistories->contains('status', AdminOrderService::REFUND_RETURNED),
            ],
        ]);
    }

    public function cancel(Request $request, int $order): RedirectResponse
    {
        $model = Order::query()->find($order);

        if (! $model) {
            return redirect()->route('admin.orders.index')->with('error', 'That order was not found.');
        }

        $data = $request->validateWithBag('cancel', [
            'reason' => ['required', 'string', 'min:5', 'max:250'],
        ], [
            'reason.required' => 'Give a short reason for cancelling this order.',
            'reason.min' => 'The reason must be at least 5 characters.',
            'reason.max' => 'The reason must not be longer than 250 characters.',
        ]);

        try {
            $refund = $this->orders->cancel($model, $request->user(), trim($data['reason']));
        } catch (AdminActionException|OrderException $e) {
            return back()->with('error', $e->getMessage());
        }

        $message = "{$model->order_number} was cancelled. The customer, vendor and any rider were notified.";

        if ($refund > 0) {
            $message .= ' Refund due: ₱'.number_format($refund / 100, 2)
                .'. The vendor must return the customer’s GCash payment. Mark it returned on the Payments page when that is done.';
        }

        return back()->with('success', $message);
    }

    public function flag(Request $request, int $order): RedirectResponse
    {
        $model = Order::query()->find($order);

        if (! $model) {
            return redirect()->route('admin.orders.index')->with('error', 'That order was not found.');
        }

        $data = $request->validateWithBag('flag', [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'reason.required' => 'Write what the flag is about.',
            'reason.min' => 'The note must be at least 3 characters.',
            'reason.max' => 'The note must not be longer than 500 characters.',
        ]);

        $this->orders->flag($model, $request->user(), trim($data['reason']));

        return back()->with('success', 'The order was flagged.');
    }

    /** @return array<string, array{0: string, 1: array<int, string>|null}> */
    private function groups(): array
    {
        $values = fn (OrderStatus ...$statuses) => array_map(fn (OrderStatus $status) => $status->value, $statuses);

        return [
            'all' => ['All', null],
            'pending' => ['Pending', $values(OrderStatus::Pending)],
            'progress' => ['In progress', $values(OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::ReadyForPickup, OrderStatus::OnTheWay)],
            'delivered' => ['Delivered', $values(OrderStatus::Delivered)],
            'closed' => ['Cancelled / declined', $values(OrderStatus::Declined, OrderStatus::Cancelled)],
            'flagged' => ['Flagged', null],
        ];
    }
}