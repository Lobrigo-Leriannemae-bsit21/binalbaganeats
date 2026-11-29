<?php

namespace App\Http\Controllers\Rider;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class HistoryController extends Controller
{
    /** Status texts that mean "still working on it" (food deliveries and Buy-for-Me). */
    private const ONGOING = ['Accepted', 'Picked Up', 'On the Way', 'Awaiting Advance Payment', 'Purchasing'];

    public function index(Request $request): View
    {
        $rider = $request->user();

        $requested = $request->query('filter');
        $filter = in_array($requested, ['completed', 'ongoing'], true) ? $requested : 'all';

        // Food deliveries and Buy-for-Me requests of THIS rider, side by side
        $food = DB::table('deliveries as d')
            ->join('orders as o', 'o.id', '=', 'd.order_id')
            ->leftJoin('vendor_profiles as vp', 'vp.user_id', '=', 'o.vendor_id')
            ->leftJoin('delivery_zones as z', 'z.id', '=', 'o.delivery_zone_id')
            ->where('d.rider_id', $rider->id)
            ->selectRaw("'food' as kind, d.id as ref_id, o.order_number as code, vp.business_name as place, z.zone_name as zone, d.delivery_status as status, COALESCE(d.delivered_at, d.assigned_at, d.updated_at) as sort_at");

        $requests = DB::table('buy_for_me_requests as b')
            ->leftJoin('delivery_zones as z', 'z.id', '=', 'b.delivery_zone_id')
            ->where('b.rider_id', $rider->id)
            ->selectRaw("'buyforme' as kind, b.id as ref_id, b.request_code as code, b.establishment_name as place, z.zone_name as zone, b.request_status as status, b.updated_at as sort_at");

        $union = $food->unionAll($requests);
        $jobs = fn () => DB::query()->fromSub($union, 'jobs');

        $rows = $jobs()
            ->when($filter === 'completed', fn ($query) => $query->where('status', 'Delivered'))
            ->when($filter === 'ongoing', fn ($query) => $query->whereIn('status', self::ONGOING))
            ->orderByDesc('sort_at')
            ->orderByDesc('ref_id')
            ->paginate(10)
            ->withQueryString();

        $byStatus = $jobs()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $counts = [
            'all' => (int) $byStatus->sum(),
            'completed' => (int) ($byStatus['Delivered'] ?? 0),
            'ongoing' => (int) collect(self::ONGOING)->sum(fn (string $status) => $byStatus[$status] ?? 0),
        ];

        return view('rider.history', [
            'jobs' => $rows,
            'filter' => $filter,
            'counts' => $counts,
        ]);
    }
}