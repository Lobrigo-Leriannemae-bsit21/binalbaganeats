<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BuyForMeSettlement;
use App\Enums\BuyForMeStatus;
use App\Exceptions\AdminActionException;
use App\Http\Controllers\Controller;
use App\Models\BuyForMeRequest;
use App\Services\AdminBuyForMeService;
use App\Support\Search;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Administrators see every request. All actions go through AdminBuyForMeService, which re-checks everything. */
class BuyForMeController extends Controller
{
    public function __construct(private readonly AdminBuyForMeService $service)
    {
    }

    public function index(Request $request): View
    {
        $groups = $this->groups();
        $requested = $request->query('tab');
        $tab = is_string($requested) && isset($groups[$requested]) ? $requested : 'all';

        $q = Search::clean($request->query('q'));

        $query = $tab === 'refunds'
            ? $this->service->refundsDue()
            : BuyForMeRequest::query()->when($groups[$tab][1], fn ($builder, array $statuses) => $builder->whereIn('request_status', $statuses));

        $requests = $query
            ->with(['customer:id,name', 'rider:id,name', 'deliveryZone:id,zone_name'])
            ->when($q, function ($builder, string $term) {
                $like = Search::like($term);

                $builder->where(fn ($w) => $w
                    ->where('request_code', 'like', $like)
                    ->orWhere('establishment_name', 'like', $like)
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like))
                    ->orWhereHas('rider', fn ($r) => $r->where('name', 'like', $like)));
            })
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        // Plain query builder (no model casts) so the status text can be used as an array key.
        $byStatus = DB::table('buy_for_me_requests')
            ->selectRaw('request_status, COUNT(*) as total')
            ->groupBy('request_status')
            ->pluck('total', 'request_status');

        $tabs = [];

        foreach ($groups as $key => [$label, $statuses]) {
            $tabs[$key] = [
                'label' => $label,
                'count' => match (true) {
                    $key === 'refunds' => $this->service->refundsDue()->count(),
                    $statuses === null => (int) $byStatus->sum(),
                    default => (int) collect($statuses)->sum(fn (string $status) => $byStatus[$status] ?? 0),
                },
            ];
        }

        return view('admin.buyforme.index', ['requests' => $requests, 'tabs' => $tabs, 'tab' => $tab, 'q' => $q]);
    }

    public function show(int $buyForMe): View
    {
        $model = BuyForMeRequest::query()
            ->with([
                'customer:id,name,email,phone',
                'rider:id,name,phone,gcash_number,gcash_name',
                'deliveryZone',
                'statusHistories' => fn ($query) => $query->oldest('id')->with('updater:id,name'),
            ])
            ->findOrFail($buyForMe);

        $estimate = $model->estimated_expense !== null ? (int) round(((float) $model->estimated_expense) * 100) : null;
        $overrun = max(0, (int) config('buyforme.overrun_percent', 10));
        $total = $model->estimatedTotalCents();

        $advanceIn = $model->advance_amount !== null
            && in_array($model->settlement_status, [BuyForMeSettlement::AdvanceSubmitted, BuyForMeSettlement::PartiallyPaid], true);

        return view('admin.buyforme.show', [
            'buyForMe' => $model,
            'capCents' => $estimate !== null ? intdiv($estimate * (100 + $overrun), 100) : null,
            'overrunPercent' => $overrun,
            // The percentage this request was created with, even if the rule changed since.
            'advancePercent' => ($model->advance_amount !== null && $total)
                ? (int) round($model->advanceCents() / $total * 100)
                : (int) config('buyforme.advance_percent', 50),
            'refund' => [
                'applies' => $model->request_status === BuyForMeStatus::Cancelled && $advanceIn,
                'confirmed' => $model->settlement_status === BuyForMeSettlement::PartiallyPaid,
                'returned' => $model->statusHistories->contains('status', AdminBuyForMeService::REFUND_RETURNED),
            ],
        ]);
    }

    public function cancel(Request $request, int $buyForMe): RedirectResponse
    {
        $model = BuyForMeRequest::query()->find($buyForMe);

        if (! $model) {
            return redirect()->route('admin.buyforme.index')->with('error', 'That request was not found.');
        }

        $data = $request->validateWithBag('cancel', [
            'reason' => ['required', 'string', 'min:5', 'max:250'],
        ], [
            'reason.required' => 'Give a short reason for cancelling this request.',
            'reason.min' => 'The reason must be at least 5 characters.',
            'reason.max' => 'The reason must not be longer than 250 characters.',
        ]);

        try {
            $advance = $this->service->cancel($model, $request->user(), trim($data['reason']));
        } catch (AdminActionException $e) {
            return back()->with('error', $e->getMessage());
        }

        $message = "{$model->request_code} was cancelled. The customer".($model->rider_id ? ' and the rider were' : ' was').' notified.';

        if ($advance > 0) {
            $message .= ' An advance of ₱'.number_format($advance / 100, 2)
                .' was sent, so it must be settled outside the app. Mark it returned under Advances to settle when that is done.';
        }

        return back()->with('success', $message);
    }

    public function expense(Request $request, int $buyForMe): RedirectResponse
    {
        $model = BuyForMeRequest::query()->find($buyForMe);

        if (! $model) {
            return redirect()->route('admin.buyforme.index')->with('error', 'That request was not found.');
        }

        $data = $request->validateWithBag('expense', [
            'actual_expense' => ['required', 'numeric', 'min:1', 'max:100000', 'decimal:0,2'],
            'agreed' => ['accepted'],
            'reason' => ['required', 'string', 'min:5', 'max:250'],
        ], [
            'actual_expense.required' => 'Enter the actual cost of the items.',
            'actual_expense.numeric' => 'The amount must be a number, like 280 or 280.50.',
            'actual_expense.min' => 'The amount must be at least ₱1.',
            'actual_expense.max' => 'The amount cannot be more than ₱100,000.',
            'actual_expense.decimal' => 'Use at most two decimal places.',
            'agreed.accepted' => 'Confirm that the customer agreed to this amount.',
            'reason.required' => 'Give a short reason, so there is a record of why the limit was lifted.',
            'reason.min' => 'The reason must be at least 5 characters.',
            'reason.max' => 'The reason must not be longer than 250 characters.',
        ]);

        try {
            $updated = $this->service->setActualExpense($model, $request->user(), $data['actual_expense'], trim($data['reason']));
        } catch (AdminActionException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'success',
            $updated->request_status === BuyForMeStatus::OnTheWay
                ? 'The actual cost was recorded. The request is on the way, and the customer and the rider were notified.'
                : 'The actual cost was updated. The customer and the rider were notified.'
        );
    }

    public function refundReturned(Request $request, int $buyForMe): RedirectResponse
    {
        $model = BuyForMeRequest::query()->find($buyForMe);

        if (! $model) {
            return redirect()->route('admin.buyforme.index', ['tab' => 'refunds'])->with('error', 'That request was not found.');
        }

        try {
            $this->service->markRefundReturned($model, $request->user());
        } catch (AdminActionException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "The advance for {$model->request_code} was marked as returned. The customer was notified.");
    }

    /** The customer's advance screenshot, from private storage. Only administrators reach this route. */
    public function advanceProof(int $buyForMe): StreamedResponse
    {
        return $this->privateFile(BuyForMeRequest::query()->findOrFail($buyForMe)->advance_proof, 'buyforme-proofs/');
    }

    /** The rider's purchase receipt, from private storage. */
    public function receipt(int $buyForMe): StreamedResponse
    {
        return $this->privateFile(BuyForMeRequest::query()->findOrFail($buyForMe)->receipt_image, 'buyforme-receipts/');
    }

    private function privateFile(?string $path, string $folder): StreamedResponse
    {
        abort_unless($path && str_starts_with($path, $folder) && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @return array<string, array{0: string, 1: array<int, string>|null}> */
    private function groups(): array
    {
        $values = fn (BuyForMeStatus ...$statuses) => array_map(fn (BuyForMeStatus $status) => $status->value, $statuses);

        return [
            'all' => ['All', null],
            'open' => ['Open', $values(BuyForMeStatus::Open)],
            'progress' => ['In progress', $values(BuyForMeStatus::Accepted, BuyForMeStatus::AwaitingAdvance, BuyForMeStatus::Purchasing, BuyForMeStatus::OnTheWay)],
            'delivered' => ['Delivered', $values(BuyForMeStatus::Delivered)],
            'cancelled' => ['Cancelled', $values(BuyForMeStatus::Cancelled)],
            'refunds' => ['Advances to settle', null],
        ];
    }
}