<?php

namespace App\Http\Controllers\Rider;

use App\Enums\BuyForMeStatus;
use App\Exceptions\BuyForMeException;
use App\Http\Controllers\Controller;
use App\Models\BuyForMeRequest;
use App\Services\BuyForMeService;
use App\Services\DeliveryPool;
use App\Services\RiderWorkload;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "My" pages only ever read the SIGNED-IN rider's own requests ($rider->assignedBuyForMeRequests()),
 * so another rider's request is simply not found (404). Actions go through BuyForMeService,
 * which re-checks everything inside a database transaction.
 */
class BuyForMeController extends Controller
{
    public function __construct(
        private readonly BuyForMeService $service,
        private readonly DeliveryPool $pool,
        private readonly RiderWorkload $workload,
    ) {
    }

    public function index(Request $request): View
    {
        $rider = $request->user();
        $tab = $request->query('tab') === 'mine' ? 'mine' : 'available';

        $mineQuery = fn () => $rider->assignedBuyForMeRequests()->whereIn('request_status', BuyForMeStatus::activeValues());

        return view('rider.buyforme.index', [
            'tab' => $tab,
            'available' => $tab === 'available'
                ? $this->pool->requestsForRider($rider)->with('deliveryZone')->orderBy('id')->paginate(10)->withQueryString()
                : null,
            'mine' => $tab === 'mine'
                ? $mineQuery()->with(['deliveryZone', 'customer:id,name'])->latest('updated_at')->get()
                : null,
            'availableCount' => $this->pool->requestCount($rider),
            'mineCount' => $mineQuery()->count(),
            'activeCount' => $this->workload->activeCount($rider),
            'limit' => $this->workload->limit(),
            'hasGcash' => filled($rider->gcash_number),
            'zoneCount' => $rider->serviceZones()->count(),
            'advancePercent' => (int) config('buyforme.advance_percent', 50),
        ]);
    }

    public function show(Request $request, int $buyForMe): View
    {
        $model = $request->user()->assignedBuyForMeRequests()
            ->with(['customer:id,name,phone', 'deliveryZone', 'statusHistories' => fn ($query) => $query->oldest('id')])
            ->findOrFail($buyForMe);

        return view('rider.buyforme.show', [
            'buyForMe' => $model,
            'advancePercent' => (int) config('buyforme.advance_percent', 50),
            'overrunPercent' => (int) config('buyforme.overrun_percent', 10),
            'hasGcash' => filled($request->user()->gcash_number),
        ]);
    }

    /** accept | estimate | confirm-advance | reject-advance | purchase | deliver */
    public function act(Request $request, int $buyForMe, string $action): RedirectResponse
    {
        $rider = $request->user();

        // The same message whether the request does not exist or is not for this rider.
        $model = $action === 'accept'
            ? BuyForMeRequest::query()->find($buyForMe)
            : $rider->assignedBuyForMeRequests()->find($buyForMe);

        if (! $model) {
            return redirect()->route('rider.buyforme.index')->with('error', 'This request is no longer available.');
        }

        try {
            match ($action) {
                'accept' => $this->service->acceptByRider($model, $rider),
                'estimate' => $this->service->confirmEstimate($model, $rider, $request->validate([
                    'estimated_expense' => ['required', 'numeric', 'min:1', 'max:100000', 'decimal:0,2'],
                ], [
                    'estimated_expense.required' => 'Enter the estimated cost of the items.',
                    'estimated_expense.numeric' => 'The estimate must be a number, like 300 or 300.50.',
                    'estimated_expense.min' => 'The estimate must be at least ₱1.',
                    'estimated_expense.max' => 'The estimate cannot be more than ₱100,000.',
                    'estimated_expense.decimal' => 'Use at most two decimal places.',
                ])['estimated_expense']),
                'confirm-advance' => $this->service->confirmAdvance($model, $rider),
                'reject-advance' => $this->service->rejectAdvance($model, $rider),
                'purchase' => $this->purchase($request, $model),
                'deliver' => $this->deliver($request, $model),
            };
        } catch (BuyForMeException $e) {
            return $action === 'accept'
                ? redirect()->route('rider.buyforme.index')->with('error', $e->getMessage())
                : back()->with('error', $e->getMessage());
        }

        return match ($action) {
            'accept' => redirect()->route('rider.buyforme.show', $model->id)
                ->with('success', 'Request accepted. Confirm the estimated cost for the customer.'),
            'estimate' => back()->with('success', 'Estimate sent. The customer was asked to send the advance payment.'),
            'confirm-advance' => back()->with('success', 'Advance confirmed. You can now buy the items.'),
            'reject-advance' => back()->with('status', 'Advance rejected. The customer was asked to send their details again.'),
            'purchase' => back()->with('success', 'Purchase recorded. Bring the items to the customer.'),
            'deliver' => back()->with('success', 'Delivered. Thank you!'),
        };
    }

    /** The customer's advance screenshot, for the rider that holds the request. */
    public function advanceProof(Request $request, int $buyForMe): StreamedResponse
    {
        $model = $request->user()->assignedBuyForMeRequests()->findOrFail($buyForMe);

        return $this->privateFile($model->advance_proof, 'buyforme-proofs/');
    }

    /** The rider's own purchase receipt. */
    public function receipt(Request $request, int $buyForMe): StreamedResponse
    {
        $model = $request->user()->assignedBuyForMeRequests()->findOrFail($buyForMe);

        return $this->privateFile($model->receipt_image, 'buyforme-receipts/');
    }

    private function purchase(Request $request, BuyForMeRequest $model): void
    {
        $data = $request->validate([
            'actual_expense' => ['required', 'numeric', 'min:1', 'max:100000', 'decimal:0,2'],
            'receipt' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ], [
            'actual_expense.required' => 'Enter how much you actually spent on the items.',
            'actual_expense.numeric' => 'The amount must be a number, like 280 or 280.50.',
            'actual_expense.min' => 'The amount must be at least ₱1.',
            'actual_expense.max' => 'The amount cannot be more than ₱100,000.',
            'actual_expense.decimal' => 'Use at most two decimal places.',
            'receipt.required' => 'Take a photo of the receipt and upload it.',
            'receipt.image' => 'The receipt must be a photo (JPG, PNG or WEBP).',
            'receipt.mimes' => 'The receipt must be a JPG, PNG or WEBP photo.',
            'receipt.max' => 'The receipt photo must not be larger than 4 MB.',
            'receipt.uploaded' => 'The upload failed. The file may be too large for the server.',
        ]);

        $this->service->recordPurchase($model, $request->user(), $data['actual_expense'], $request->file('receipt'));
    }

    private function deliver(Request $request, BuyForMeRequest $model): void
    {
        $request->validate(
            ['settled' => ['accepted']],
            ['settled.accepted' => 'Please confirm that the payment was settled with the customer.']
        );

        $this->service->completeDelivery($model, $request->user());
    }

    private function privateFile(?string $path, string $folder): StreamedResponse
    {
        abort_unless($path && str_starts_with($path, $folder) && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}