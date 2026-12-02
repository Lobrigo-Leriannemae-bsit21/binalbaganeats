<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\AdminActionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ZoneRequest;
use App\Models\DeliveryZone;
use App\Models\User;
use App\Services\ZoneService;
use App\Support\Search;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ZoneController extends Controller
{
    public function __construct(private readonly ZoneService $zones)
    {
    }

    public function index(Request $request): View
    {
        $q = Search::clean($request->query('q'));
        $statusParam = $request->query('status');
        $status = in_array($statusParam, ['active', 'inactive'], true) ? $statusParam : null;

        $zones = DeliveryZone::query()
            ->withCount(['orders', 'buyForMeRequests', 'riders'])
            ->when($q, function ($query, string $term) {
                $like = Search::like($term);

                $query->where(fn ($w) => $w
                    ->where('zone_name', 'like', $like)
                    ->orWhere('distance_range', 'like', $like));
            })
            ->when($status, fn ($query, string $value) => $query->where('is_active', $value === 'active'))
            ->orderBy('zone_name')
            ->paginate(20)
            ->withQueryString();

        $active = DeliveryZone::query()->active()->count();
        $all = DeliveryZone::query()->count();

        return view('admin.zones.index', [
            'zones' => $zones,
            'q' => $q,
            'status' => $status,
            'counts' => ['all' => $all, 'active' => $active, 'inactive' => $all - $active],
        ]);
    }

    public function create(): View
    {
        return view('admin.zones.form', ['zone' => new DeliveryZone(['is_active' => true, 'estimated_travel_time' => 15])]);
    }

    public function store(ZoneRequest $request): RedirectResponse
    {
        $zone = $this->zones->create(array_merge($request->validated(), ['is_active' => $request->boolean('is_active')]));

        return redirect()->route('admin.zones.index')->with('success', "“{$zone->zone_name}” was added.");
    }

    public function edit(int $zone): View
    {
        $model = DeliveryZone::query()->withCount(['orders', 'buyForMeRequests', 'riders'])->findOrFail($zone);

        return view('admin.zones.form', [
            'zone' => $model,
            'customers' => User::query()->where('preferred_delivery_area', $model->zone_name)->count(),
        ]);
    }

    public function update(ZoneRequest $request, int $zone): RedirectResponse
    {
        $model = DeliveryZone::query()->findOrFail($zone);

        try {
            $this->zones->update($model, array_merge($request->validated(), ['is_active' => $request->boolean('is_active')]));
        } catch (AdminActionException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.zones.index')
            ->with('success', "“{$request->validated('zone_name')}” was updated. New orders and requests use the new details.");
    }

    /** activate | deactivate (the route only allows these two). */
    public function toggle(int $zone, string $action): RedirectResponse
    {
        $model = DeliveryZone::query()->find($zone);

        if (! $model) {
            return redirect()->route('admin.zones.index')->with('error', 'That zone was not found.');
        }

        try {
            $this->zones->setActive($model, $action === 'activate');
        } catch (AdminActionException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'success',
            $action === 'activate'
                ? "“{$model->zone_name}” is active. Customers can choose it."
                : "“{$model->zone_name}” is switched off. Customers can no longer choose it, but existing orders carry on."
        );
    }
}