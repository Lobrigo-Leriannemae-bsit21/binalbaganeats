<?php

namespace App\Http\Controllers\Vendor;

use App\Enums\OrderStatus;
use App\Exceptions\OrderException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\OrderStatusService;
use App\Services\PaymentReviewService;
use App\Support\Search;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Every query starts from the SIGNED-IN vendor's own orders ($vendor->vendorOrders()), so another
 * vendor's order can never be read or changed: it is simply not found (404).
 */
class OrderController extends Controller
{
    /** The only status changes a vendor can make. On the Way and Delivered belong to riders. */
    private const ACTIONS = [
        'accept' => [OrderStatus::Accepted, 'was accepted. The customer was notified.'],
        'decline' => [OrderStatus::Declined, 'was declined. The customer was notified.'],
        'prepare' => [OrderStatus::Preparing, 'is now being prepared.'],
        'ready' => [OrderStatus::ReadyForPickup, 'is ready for pickup. Riders can now accept the delivery.'],
    ];

    public function __construct(
        private readonly OrderStatusService $statuses,
        private readonly PaymentReviewService $payments,
    ) {
    }

    public function index(Request $request): View
    {
        $vendor = $request->user();

        $tabs = $this->tabs($this->statusCounts($vendor));

        // With no tab chosen: show New orders if there are any, otherwise everything.
        $requested = $request->query('tab');
        $active = is_string($requested) && isset($tabs[$requested])
            ? $requested
            : ($tabs['new']['count'] > 0 ? 'new' : 'all');

        $q = Search::clean($request->query('q'));

        $orders = $vendor->vendorOrders()
            ->with(['payment', 'customer:id,name'])
            ->withSum('items', 'quantity')
            ->when($tabs[$active]['statuses'], fn ($query, array $statuses) => $query->whereIn('order_status', $statuses))
            ->when($q, fn ($query, string $term) => $query->where('order_number', 'like', Search::like($term)))
            // New orders are listed oldest first, so the longest-waiting customer is on top.
            ->when(
                $active === 'new',
                fn ($query) => $query->orderBy('id'),
                fn ($query) => $query->latest('id')
            )
            ->paginate(10)
            ->withQueryString();

        return view('vendor.orders.index', [
            'orders' => $orders,
            'tabs' => $tabs,
            'active' => $active,
            'q' => $q,
        ]);
    }

    public function show(Request $request, int $order): View
    {
        $model = $request->user()->vendorOrders()
            ->with([
                'customer:id,name,phone',
                'items.menuItem',
                'deliveryZone',
                'payment',
                'delivery.rider:id,name,phone',
                'statusHistories' => fn ($query) => $query->oldest('id'),
            ])
            ->findOrFail($order);

        return view('vendor.orders.show', ['order' => $model]);
    }

    /** accept | decline | prepare | ready (the route only allows these four). */
    public function advance(Request $request, int $order, string $action): RedirectResponse
    {
        [$next, $message] = self::ACTIONS[$action];

        $model = $request->user()->vendorOrders()->findOrFail($order);

        try {
            $this->statuses->transition($model, $next, $request->user());
        } catch (OrderException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "{$model->order_number} {$message}");
    }

    public function verifyPayment(Request $request, int $order): RedirectResponse
    {
        return $this->review($request, $order, true);
    }

    public function rejectPayment(Request $request, int $order): RedirectResponse
    {
        return $this->review($request, $order, false);
    }

    /** The customer's GCash screenshot, from private storage, only for the vendor that owns the order. */
    public function paymentProof(Request $request, int $order): StreamedResponse
    {
        $model = $request->user()->vendorOrders()->with('payment')->findOrFail($order);

        $path = $model->payment?->proof_of_payment;

        abort_unless(
            $path && str_starts_with($path, 'payment-proofs/') && Storage::disk('local')->exists($path),
            404
        );

        return Storage::disk('local')->response($path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    private function review(Request $request, int $order, bool $verified): RedirectResponse
    {
        $model = $request->user()->vendorOrders()->findOrFail($order);

        try {
            $this->payments->review($model, $request->user(), $verified);
        } catch (OrderException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'success',
            $verified
                ? 'Payment verified. The customer was notified.'
                : 'Payment rejected. The customer was asked to submit their GCash details again.'
        );
    }

    /** @return array<string, int> order_status => number of orders */
    private function statusCounts(User $vendor): array
    {
        return DB::table('orders')
            ->where('vendor_id', $vendor->id)
            ->selectRaw('order_status, COUNT(*) as total')
            ->groupBy('order_status')
            ->pluck('total', 'order_status')
            ->all();
    }

    /**
     * @param  array<string, int>  $counts
     * @return array<string, array{label: string, statuses: array<int, string>|null, count: int}>
     */
    private function tabs(array $counts): array
    {
        $groups = [
            'new' => ['New', [OrderStatus::Pending]],
            'preparing' => ['Preparing', [OrderStatus::Accepted, OrderStatus::Preparing]],
            'ready' => ['Ready for pickup', [OrderStatus::ReadyForPickup]],
            'delivery' => ['On the way', [OrderStatus::OnTheWay]],
            'completed' => ['Completed', [OrderStatus::Delivered]],
            'cancelled' => ['Cancelled', [OrderStatus::Declined, OrderStatus::Cancelled]],
        ];

        $tabs = [];

        foreach ($groups as $key => [$label, $statuses]) {
            $values = array_map(fn (OrderStatus $status) => $status->value, $statuses);

            $tabs[$key] = [
                'label' => $label,
                'statuses' => $values,
                'count' => (int) collect($values)->sum(fn (string $value) => $counts[$value] ?? 0),
            ];
        }

        $tabs['all'] = ['label' => 'All', 'statuses' => null, 'count' => (int) array_sum($counts)];

        return $tabs;
    }
}