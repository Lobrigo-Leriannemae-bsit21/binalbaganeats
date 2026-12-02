<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\AdminActionException;
use App\Exceptions\OrderException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Services\AdminOrderService;
use App\Services\PaymentReviewService;
use App\Support\Search;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentController extends Controller
{
    private const VIEWS = [
        'all' => 'All payments',
        'review' => 'GCash to review',
        'refunds' => 'Refunds to return',
        'cod' => 'COD to collect',
        'verified' => 'Verified',
        'paid' => 'Paid',
        'rejected' => 'Rejected',
    ];

    public function __construct(
        private readonly PaymentReviewService $reviews,
        private readonly AdminOrderService $orders,
    ) {
    }

    public function index(Request $request): View
    {
        $requested = $request->query('view');
        $view = is_string($requested) && isset(self::VIEWS[$requested]) ? $requested : 'all';

        $methodParam = $request->query('method');
        $method = PaymentMethod::tryFrom(is_string($methodParam) ? $methodParam : '');

        $q = Search::clean($request->query('q'));
        $active = OrderStatus::activeValues();

        $payments = null;
        $refunds = null;

        if ($view === 'refunds') {
            $refunds = $this->orders->refundsDue()
                ->with(['customer:id,name,phone', 'vendorProfile:id,user_id,business_name', 'payment'])
                ->when($q, function ($query, string $term) {
                    $like = Search::like($term);

                    $query->where(fn ($w) => $w
                        ->where('order_number', 'like', $like)
                        ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)));
                })
                ->latest('id')
                ->paginate(15)
                ->withQueryString();
        } else {
            $payments = Payment::query()
                ->with(['order' => fn ($query) => $query->with(['customer:id,name', 'vendorProfile:id,user_id,business_name'])])
                ->when($method, fn ($query, PaymentMethod $value) => $query->where('payment_method', $value->value))
                ->when($view === 'review', fn ($query) => $query
                    ->where('payment_method', PaymentMethod::Gcash->value)
                    ->where('payment_status', PaymentStatus::Submitted->value)
                    ->whereHas('order', fn ($o) => $o->whereIn('order_status', $active)))
                ->when($view === 'cod', fn ($query) => $query
                    ->where('payment_method', PaymentMethod::Cod->value)
                    ->where('payment_status', PaymentStatus::Pending->value)
                    ->whereHas('order', fn ($o) => $o->whereIn('order_status', $active)))
                ->when($view === 'verified', fn ($query) => $query->where('payment_status', PaymentStatus::Verified->value))
                ->when($view === 'paid', fn ($query) => $query->where('payment_status', PaymentStatus::Paid->value))
                ->when($view === 'rejected', fn ($query) => $query->where('payment_status', PaymentStatus::Rejected->value))
                ->when($q, function ($query, string $term) {
                    $like = Search::like($term);

                    $query->where(fn ($w) => $w
                        ->where('transaction_reference', 'like', $like)
                        ->orWhereHas('order', fn ($o) => $o
                            ->where('order_number', 'like', $like)
                            ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like))));
                })
                ->latest('id')
                ->paginate(15)
                ->withQueryString();
        }

        $review = Payment::query()
            ->where('payment_method', PaymentMethod::Gcash->value)
            ->where('payment_status', PaymentStatus::Submitted->value)
            ->whereHas('order', fn ($o) => $o->whereIn('order_status', $active))
            ->count();

        $cod = Payment::query()
            ->where('payment_method', PaymentMethod::Cod->value)
            ->where('payment_status', PaymentStatus::Pending->value)
            ->whereHas('order', fn ($o) => $o->whereIn('order_status', $active))
            ->count();

        $refundCount = $this->orders->refundsDue()->count();
        $refundCents = (int) round(((float) $this->orders->refundsDue()->sum('total_amount')) * 100);

        return view('admin.payments.index', [
            'views' => self::VIEWS,
            'view' => $view,
            'method' => $method,
            'q' => $q,
            'payments' => $payments,
            'refunds' => $refunds,
            'counts' => ['review' => $review, 'cod' => $cod, 'refunds' => $refundCount],
            'refundCents' => $refundCents,
        ]);
    }

    /** The customer's GCash screenshot, from private storage. Only administrators reach this route. */
    public function proof(int $order): StreamedResponse
    {
        $model = Order::query()->with('payment')->findOrFail($order);

        $path = $model->payment?->proof_of_payment;

        abort_unless(
            $path && str_starts_with($path, 'payment-proofs/') && Storage::disk('local')->exists($path),
            404
        );

        return Storage::disk('local')->response($path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** verify | reject a GCash payment when the vendor has not done it. */
    public function review(Request $request, int $order, string $decision): RedirectResponse
    {
        $model = Order::query()->find($order);

        if (! $model) {
            return redirect()->route('admin.payments.index')->with('error', 'That order was not found.');
        }

        $verified = $decision === 'verify';

        try {
            $this->reviews->review($model, $request->user(), $verified);
        } catch (OrderException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'success',
            $verified
                ? 'Payment verified. The customer and the vendor were notified.'
                : 'Payment rejected. The customer was asked to send their GCash details again, and the vendor was notified.'
        );
    }

    public function refundReturned(Request $request, int $order): RedirectResponse
    {
        $model = Order::query()->find($order);

        if (! $model) {
            return redirect()->route('admin.payments.index', ['view' => 'refunds'])->with('error', 'That order was not found.');
        }

        try {
            $this->orders->markRefundReturned($model, $request->user());
        } catch (AdminActionException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "The refund for {$model->order_number} was marked as returned. The customer was notified.");
    }
}