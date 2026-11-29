<?php

namespace App\Http\Controllers\Rider;

use App\Enums\DeliveryStatus;
use App\Exceptions\DeliveryException;
use App\Exceptions\OrderException;
use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Services\DeliveryPool;
use App\Services\DeliveryService;
use App\Services\RiderWorkload;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "My" pages only ever read the SIGNED-IN rider's own deliveries ($rider->deliveries()), so another
 * rider's delivery is simply not found (404). Actions go through DeliveryService, which re-checks
 * everything inside a database transaction.
 */
class DeliveryController extends Controller
{
    /** The delivery steps that mean "still working on it". */
    private const ACTIVE = [DeliveryStatus::Accepted, DeliveryStatus::PickedUp, DeliveryStatus::OnTheWay];

    public function __construct(
        private readonly DeliveryService $deliveries,
        private readonly DeliveryPool $pool,
        private readonly RiderWorkload $workload,
    ) {
    }

    public function index(Request $request): View
    {
        $rider = $request->user();
        $tab = $request->query('tab') === 'mine' ? 'mine' : 'available';

        $active = array_map(fn (DeliveryStatus $status) => $status->value, self::ACTIVE);
        $mineQuery = fn () => $rider->deliveries()->whereIn('delivery_status', $active);

        $available = $tab === 'available'
            ? $this->pool->forRider($rider)
                ->with(['order' => fn ($query) => $query
                    ->withSum('items', 'quantity')
                    ->with(['vendorProfile', 'deliveryZone', 'payment'])])
                ->orderBy('created_at') // the order that has waited longest comes first
                ->paginate(10)
                ->withQueryString()
            : null;

        $mine = $tab === 'mine'
            ? $mineQuery()
                ->with(['order' => fn ($query) => $query
                    ->withSum('items', 'quantity')
                    ->with(['vendorProfile', 'deliveryZone', 'payment', 'customer:id,name'])])
                ->orderBy('assigned_at')
                ->get()
            : null;

        return view('rider.deliveries.index', [
            'tab' => $tab,
            'available' => $available,
            'mine' => $mine,
            'availableCount' => $this->pool->count($rider),
            'mineCount' => $mineQuery()->count(),
            'activeCount' => $this->workload->activeCount($rider),
            'limit' => $this->workload->limit(),
            'zoneCount' => $rider->serviceZones()->count(),
        ]);
    }

    public function show(Request $request, int $delivery): View
    {
        $model = $request->user()->deliveries()
            ->with([
                'order.customer:id,name,phone',
                'order.vendor:id,name,phone',
                'order.vendorProfile',
                'order.deliveryZone',
                'order.payment',
                'order.items.menuItem',
            ])
            ->findOrFail($delivery);

        return view('rider.deliveries.show', ['delivery' => $model]);
    }

    /** The "Delivery Completed!" screen. */
    public function completed(Request $request, int $delivery): View|RedirectResponse
    {
        $model = $request->user()->deliveries()
            ->with(['order.payment'])
            ->findOrFail($delivery);

        if ($model->delivery_status !== DeliveryStatus::Delivered) {
            return redirect()->route('rider.deliveries.show', $model->id);
        }

        return view('rider.deliveries.completed', ['delivery' => $model]);
    }

    /** accept | release | pickup | start | complete (the route only allows these five). */
    public function act(Request $request, int $delivery, string $action): RedirectResponse
    {
        $rider = $request->user();

        // The same message whether the delivery does not exist or is not for this rider.
        $model = Delivery::query()->find($delivery);

        if (! $model) {
            return redirect()->route('rider.deliveries.index')->with('error', 'This delivery is no longer available.');
        }

        try {
            match ($action) {
                'accept' => $this->deliveries->accept($model, $rider),
                'release' => $this->deliveries->release($model, $rider),
                'pickup' => $this->deliveries->pickUp($model, $rider),
                'start' => $this->deliveries->startDelivery($model, $rider),
                'complete' => $this->deliveries->complete($model, $rider, $request->boolean('cash_collected')),
            };
        } catch (DeliveryException|OrderException $e) {
            return $action === 'accept'
                ? redirect()->route('rider.deliveries.index')->with('error', $e->getMessage())
                : back()->with('error', $e->getMessage());
        }

        return match ($action) {
            'accept' => redirect()->route('rider.deliveries.show', $model->id)
                ->with('success', 'Delivery accepted. Head to the pickup point.'),
            'release' => redirect()->route('rider.deliveries.index')
                ->with('status', 'Delivery released. It is back in the available list.'),
            'pickup' => back()->with('success', 'Marked as picked up. Head to the customer when you are ready.'),
            'start' => back()->with('success', 'Delivery started. The customer was told you are on the way.'),
            'complete' => redirect()->route('rider.deliveries.completed', $model->id),
        };
    }
}