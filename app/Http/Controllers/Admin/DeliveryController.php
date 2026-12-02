<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DeliveryStatus;
use App\Enums\UserRole;
use App\Exceptions\AdminActionException;
use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\User;
use App\Services\AdminDeliveryService;
use App\Services\RiderWorkload;
use App\Support\Search;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DeliveryController extends Controller
{
    public function __construct(
        private readonly AdminDeliveryService $deliveries,
        private readonly RiderWorkload $workload,
    ) {
    }

    public function index(Request $request): View
    {
        $groups = [
            'waiting' => ['Waiting for a rider', [DeliveryStatus::ReadyForPickup]],
            'active' => ['On the road', [DeliveryStatus::Accepted, DeliveryStatus::PickedUp, DeliveryStatus::OnTheWay]],
            'delivered' => ['Delivered', [DeliveryStatus::Delivered]],
            'all' => ['All', null],
        ];

        $byStatus = DB::table('deliveries')
            ->selectRaw('delivery_status, COUNT(*) as total')
            ->groupBy('delivery_status')
            ->pluck('total', 'delivery_status');

        $tabs = [];

        foreach ($groups as $key => [$label, $statuses]) {
            $tabs[$key] = [
                'label' => $label,
                'count' => $statuses === null
                    ? (int) $byStatus->sum()
                    : (int) collect($statuses)->sum(fn (DeliveryStatus $status) => $byStatus[$status->value] ?? 0),
            ];
        }

        $requested = $request->query('tab');
        $tab = is_string($requested) && isset($groups[$requested])
            ? $requested
            : ($tabs['waiting']['count'] > 0 ? 'waiting' : 'all');

        $q = Search::clean($request->query('q'));

        $deliveries = Delivery::query()
            ->with([
                'rider:id,name,phone',
                'order' => fn ($query) => $query->with(['vendorProfile:id,user_id,business_name', 'deliveryZone:id,zone_name']),
            ])
            ->when($groups[$tab][1], fn ($query, array $statuses) => $query->whereIn(
                'delivery_status',
                array_map(fn (DeliveryStatus $status) => $status->value, $statuses)
            ))
            ->when($q, function ($query, string $term) {
                $like = Search::like($term);

                $query->where(fn ($w) => $w
                    ->whereHas('order', fn ($o) => $o
                        ->where('order_number', 'like', $like)
                        ->orWhereHas('vendorProfile', fn ($v) => $v->where('business_name', 'like', $like)))
                    ->orWhereHas('rider', fn ($r) => $r->where('name', 'like', $like)));
            })
            // The delivery that has waited longest comes first.
            ->when(
                $tab === 'waiting',
                fn ($query) => $query->orderBy('created_at'),
                fn ($query) => $query->latest('updated_at')
            )
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.deliveries.index', [
            'deliveries' => $deliveries,
            'tabs' => $tabs,
            'tab' => $tab,
            'q' => $q,
            'stuckMinutes' => $this->stuckMinutes(),
        ]);
    }

    public function show(int $delivery): View
    {
        $model = Delivery::query()
            ->with([
                'rider:id,name,phone',
                'order' => fn ($query) => $query->with([
                    'customer:id,name,phone',
                    'vendorProfile',
                    'deliveryZone',
                    'payment',
                    'items.menuItem',
                    'statusHistories' => fn ($h) => $h->oldest('id')->with('updater:id,name'),
                ]),
            ])
            ->findOrFail($delivery);

        $zoneId = $model->order->delivery_zone_id;

        $riders = User::query()
            ->ofRole(UserRole::Rider)
            ->approved()
            ->when($model->rider_id, fn ($query, int $id) => $query->whereKeyNot($id))
            ->orderBy('name')
            ->limit(100)
            ->get()
            ->map(fn (User $rider) => [
                'rider' => $rider,
                'active' => $this->workload->activeCount($rider),
                'serves' => $rider->serviceZones()->whereKey($zoneId)->exists(),
            ]);

        return view('admin.deliveries.show', [
            'delivery' => $model,
            'riders' => $riders,
            'limit' => $this->workload->limit(),
            'stuckMinutes' => $this->stuckMinutes(),
        ]);
    }

    public function assign(Request $request, int $delivery): RedirectResponse
    {
        $model = Delivery::query()->find($delivery);

        if (! $model) {
            return redirect()->route('admin.deliveries.index')->with('error', 'That delivery no longer exists.');
        }

        $data = $request->validateWithBag('assign', [
            'rider_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', UserRole::Rider->value)],
            'reason' => ['required', 'string', 'min:5', 'max:250'],
        ], [
            'rider_id.required' => 'Choose a rider.',
            'rider_id.exists' => 'Choose a rider from the list.',
            'reason.required' => 'Give a short reason, so there is a record of why the rider changed.',
            'reason.min' => 'The reason must be at least 5 characters.',
            'reason.max' => 'The reason must not be longer than 250 characters.',
        ]);

        $rider = User::query()->ofRole(UserRole::Rider)->find((int) $data['rider_id']);

        try {
            $this->deliveries->assign($model, $rider, $request->user(), trim($data['reason']));
        } catch (AdminActionException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "The delivery now belongs to {$rider->name}. The rider and the customer were notified.");
    }

    public function release(Request $request, int $delivery): RedirectResponse
    {
        $model = Delivery::query()->find($delivery);

        if (! $model) {
            return redirect()->route('admin.deliveries.index')->with('error', 'That delivery no longer exists.');
        }

        $data = $request->validateWithBag('release', [
            'reason' => ['required', 'string', 'min:5', 'max:250'],
        ], [
            'reason.required' => 'Give a short reason for releasing this delivery.',
            'reason.min' => 'The reason must be at least 5 characters.',
            'reason.max' => 'The reason must not be longer than 250 characters.',
        ]);

        try {
            $this->deliveries->release($model, $request->user(), trim($data['reason']));
        } catch (AdminActionException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'The delivery is back in the pool, and riders in that barangay were alerted.');
    }

    private function stuckMinutes(): int
    {
        return max(1, (int) config('admin.stuck_after_minutes', 30));
    }
}