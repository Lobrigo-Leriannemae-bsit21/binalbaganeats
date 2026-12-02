<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Exceptions\AdminActionException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\RiderVerificationService;
use App\Services\SukiPointService;
use App\Services\UserReviewService;
use App\Support\Search;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Only customers, vendors and riders are reachable here. Administrator accounts never appear
 * in any list and never match a lookup, so they cannot be viewed or changed from these screens.
 */
class UserController extends Controller
{
    /** The kinds of accounts an administrator manages here. */
    private const ROLES = ['customer', 'vendor', 'rider'];

    private const META = [
        'all' => ['Users', 'Every customer, vendor and rider account.', 'admin.users.index'],
        'customer' => ['Customers', 'People who order food.', 'admin.customers.index'],
        'vendor' => ['Vendors', 'Food businesses on the platform.', 'admin.vendors.index'],
        'rider' => ['Riders', 'Delivery riders.', 'admin.riders.index'],
    ];

    public function __construct(
        private readonly UserReviewService $reviews,
        private readonly SukiPointService $suki,
        private readonly RiderVerificationService $verification,
    ) {
    }

    public function index(Request $request, string $kind = 'all'): View
    {
        abort_unless(isset(self::META[$kind]), 404);

        $roleFilter = $kind === 'all' && in_array($request->query('role'), self::ROLES, true)
            ? $request->query('role')
            : null;

        $roles = match (true) {
            $kind !== 'all' => [$kind],
            $roleFilter !== null => [$roleFilter],
            default => self::ROLES,
        };

        $search = Search::clean($request->query('q'));
        $statusParam = $request->query('status');
        $status = UserStatus::tryFrom(is_string($statusParam) ? $statusParam : '');
        $docs = $kind === 'rider' && $request->query('docs') === 'pending';

        $users = User::query()
            ->whereIn('role', $roles)
            ->with('vendorProfile:id,user_id,business_name')
            ->withCount(['customerOrders', 'vendorOrders', 'deliveries'])
            ->when($status, fn ($query, UserStatus $value) => $query->where('status', $value->value))
            ->when($docs, fn ($query) => $query->whereHas('riderDocuments', fn ($d) => $d->where('status', 'pending')))
            ->when($search, function ($query, string $term) {
                $like = Search::like($term);

                $query->where(fn ($w) => $w
                    ->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhereHas('vendorProfile', fn ($v) => $v->where('business_name', 'like', $like)));
            })
            // People waiting for a decision come first.
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $byStatus = DB::table('users')
            ->whereIn('role', $roles)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        [$title, $subtitle, $listRoute] = self::META[$kind];

        return view('admin.users.index', [
            'kind' => $kind,
            'title' => $title,
            'subtitle' => $subtitle,
            'listRoute' => $listRoute,
            'users' => $users,
            'search' => $search,
            'status' => $status,
            'roleFilter' => $roleFilter,
            'docs' => $docs,
            'docsCount' => $kind === 'rider'
                ? User::query()->where('role', 'rider')->whereHas('riderDocuments', fn ($d) => $d->where('status', 'pending'))->count()
                : 0,
            'counts' => [
                'all' => (int) $byStatus->sum(),
                'approved' => (int) ($byStatus['approved'] ?? 0),
                'pending' => (int) ($byStatus['pending'] ?? 0),
                'rejected' => (int) ($byStatus['rejected'] ?? 0),
            ],
        ]);
    }

    public function show(int $user): View
    {
        $target = User::query()->whereIn('role', self::ROLES)->findOrFail($user);

        $data = match ($target->role) {
            UserRole::Customer => $this->customerData($target),
            UserRole::Vendor => $this->vendorData($target),
            default => $this->riderData($target),
        };

        return view('admin.users.show', $data + [
            'target' => $target,
            'approvalProblems' => $this->reviews->approvalProblems($target),
            'suspendProblem' => $this->reviews->suspendProblem($target),
        ]);
    }

    /** approve | reactivate | reject | suspend (the route only allows these four). */
    public function update(Request $request, int $user, string $action): RedirectResponse
    {
        $target = User::query()->whereIn('role', self::ROLES)->find($user);

        if (! $target) {
            return redirect()->route('admin.users.index')->with('error', 'That account was not found.');
        }

        $admin = $request->user();

        try {
            match ($action) {
                'approve', 'reactivate' => $this->reviews->approve($target, $admin),
                'reject' => $this->reviews->reject($target, $admin),
                'suspend' => $this->reviews->suspend($target, $admin),
            };
        } catch (AdminActionException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', match ($action) {
            'approve' => "{$target->name} was approved and can now sign in.",
            'reactivate' => "{$target->name} was reactivated and can sign in again.",
            'reject' => "The application of {$target->name} was rejected.",
            'suspend' => "{$target->name} was suspended and signed out everywhere.",
        });
    }

    // ----------------------------------------------------------------- detail data

    /** @return array<string, mixed> */
    private function customerData(User $customer): array
    {
        $delivered = $customer->customerOrders()->where('order_status', OrderStatus::Delivered->value);

        return [
            'stats' => [
                'orders' => $customer->customerOrders()->count(),
                'delivered' => (clone $delivered)->count(),
                'spent_cents' => $this->cents((clone $delivered)->sum('total_amount')),
                'points' => $this->suki->availableBalance($customer),
                'requests' => $customer->buyForMeRequests()->count(),
            ],
            'recentOrders' => $customer->customerOrders()
                ->with('vendorProfile:id,user_id,business_name')
                ->latest('id')
                ->limit(5)
                ->get(),
        ];
    }

    /** @return array<string, mixed> */
    private function vendorData(User $vendor): array
    {
        return [
            'profile' => $vendor->vendorProfile,
            'stats' => [
                'orders' => $vendor->vendorOrders()->count(),
                'open' => $vendor->vendorOrders()->whereIn('order_status', OrderStatus::activeValues())->count(),
                'delivered' => $vendor->vendorOrders()->where('order_status', OrderStatus::Delivered->value)->count(),
                'sales_cents' => $this->cents($vendor->vendorOrders()->where('order_status', OrderStatus::Delivered->value)->sum('subtotal')),
                'menu_total' => $vendor->menuItems()->count(),
                'menu_available' => $vendor->menuItems()->where('is_available', true)->count(),
            ],
            'recentOrders' => $vendor->vendorOrders()
                ->with('customer:id,name')
                ->latest('id')
                ->limit(5)
                ->get(),
        ];
    }

    /** @return array<string, mixed> */
    private function riderData(User $rider): array
    {
        return [
            'summary' => $this->verification->summary($rider),
            'zones' => $rider->serviceZones()->orderBy('zone_name')->pluck('zone_name'),
            'stats' => [
                'active' => $this->reviews->activeWork($rider),
                'deliveries' => $rider->deliveries()->where('delivery_status', 'Delivered')->count(),
                'requests' => $rider->assignedBuyForMeRequests()->where('request_status', 'Delivered')->count(),
            ],
        ];
    }

    private function cents(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}