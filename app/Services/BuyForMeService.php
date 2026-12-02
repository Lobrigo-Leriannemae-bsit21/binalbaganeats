<?php

namespace App\Services;

use App\Enums\BuyForMePayment;
use App\Enums\BuyForMeSettlement;
use App\Enums\BuyForMeStatus;
use App\Exceptions\BuyForMeException;
use App\Models\BuyForMeRequest;
use App\Models\DeliveryZone;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Every Buy-for-Me action goes through here, so the customer pages, the rider pages, the development
 * command and the admin app all follow the same rules.
 *
 * The CUSTOMER sets a budget for the items and chooses how to pay:
 *  GCash:  Open -> Accepted -> Awaiting Advance Payment -> Purchasing -> On the Way -> Delivered
 *          (the customer sends the payment first; the rider returns any change on delivery)
 *  COD:    Open -> Accepted -> Purchasing -> On the Way -> Delivered
 *          (the rider buys with their own money; the customer pays the actual cost + delivery fee on arrival,
 *           and the rider returns any change)
 * Cancelled is possible until the customer submits a payment (GCash) or until a rider accepts (COD).
 *
 * Requests made before the budget existed have no budget: the rider gives an estimate the old way.
 */
class BuyForMeService
{
    public function __construct(
        private readonly CustomerNotifier $notifier,
        private readonly RiderNotifier $riderNotifier,
        private readonly RiderWorkload $workload,
        private readonly BuyForMeNotices $notices,
    ) {
    }

    // ---------------------------------------------------------------- customer

    /** @param array<string, mixed> $data Validated form data. */
    public function create(User $customer, array $data): BuyForMeRequest
    {
        $payment = BuyForMePayment::tryFrom((string) ($data['payment_method'] ?? ''))
            ?? throw new BuyForMeException('Choose how you will pay.');

        $budgetCents = (int) round(((float) ($data['maximum_budget'] ?? 0)) * 100);
        $min = (int) config('buyforme.min_budget', 20);
        $max = (int) config('buyforme.max_budget', 5000);
        $codMax = (int) config('buyforme.max_cod_budget', 1000);

        if ($budgetCents < $min * 100 || $budgetCents > $max * 100) {
            throw new BuyForMeException('The budget must be between ₱'.number_format($min).' and ₱'.number_format($max).'.');
        }

        if ($payment === BuyForMePayment::Cod && $budgetCents > $codMax * 100) {
            throw new BuyForMeException('For Cash on Delivery the budget can be at most ₱'.number_format($codMax).'. Choose GCash for a bigger budget.');
        }

        return DB::transaction(function () use ($customer, $data, $payment, $budgetCents) {
            // Lock the customer row so two simultaneous submissions cannot exceed the limit.
            $locked = User::query()->whereKey($customer->id)->lockForUpdate()->first();

            if (blank($locked?->facebook_url)) {
                throw new BuyForMeException('Add your Facebook name to your account before you make a request.');
            }

            $limit = (int) config('buyforme.max_open_requests', 3);

            $open = BuyForMeRequest::query()
                ->where('customer_id', $customer->id)
                ->whereIn('request_status', BuyForMeStatus::activeValues())
                ->count();

            if ($open >= $limit) {
                throw new BuyForMeException("You can have at most {$limit} open requests at a time. Please wait for one to finish.");
            }

            $zone = DeliveryZone::query()->active()->find((int) $data['delivery_zone_id']);

            if (! $zone) {
                throw new BuyForMeException('The selected delivery zone is no longer available. Please choose another.');
            }

            $budget = $this->money($budgetCents);

            $request = BuyForMeRequest::create([
                'request_code' => 'TMP-'.Str::random(20), // replaced below once the id is known
                'customer_id' => $customer->id,
                'delivery_zone_id' => $zone->id,
                'establishment_name' => $data['establishment_name'],
                'items_summary' => $data['items_summary'],
                'delivery_address' => $data['delivery_address'],
                'maximum_budget' => $budget,
                'estimated_expense' => $budget, // the customer's budget is the estimate
                'delivery_fee' => $zone->delivery_fee, // fee captured now, like an order
                'payment_method' => $payment,
                'request_status' => BuyForMeStatus::Open,
                'settlement_status' => BuyForMeSettlement::Unassigned,
            ]);

            $request->update(['request_code' => sprintf('BFM-%06d', $request->id)]);

            $request->statusHistories()->create([
                'status' => BuyForMeStatus::Open->value,
                'updated_by' => $customer->id,
            ]);

            // Riders in the customer's barangay are alerted once the request is safely saved.
            DB::afterCommit(fn () => $this->riderNotifier->requestAvailable($request));

            return $request;
        });
    }

    /**
     * Free until the customer submits a payment (GCash), or until a rider accepts (COD, because the
     * rider then starts buying with their own money). After that the customer must contact support.
     *
     * @throws BuyForMeException
     */
    public function cancelByCustomer(BuyForMeRequest $request, User $customer): void
    {
        DB::transaction(function () use ($request, $customer) {
            $locked = $this->lock($request);

            if ((int) $locked->customer_id !== (int) $customer->id) {
                throw new BuyForMeException('You cannot change this request.');
            }

            $advanceIn = in_array($locked->settlement_status, [
                BuyForMeSettlement::AdvanceSubmitted,
                BuyForMeSettlement::PartiallyPaid,
                BuyForMeSettlement::FullyPaid,
            ], true);

            if ($advanceIn || ! $locked->request_status->customerCancellable()) {
                throw new BuyForMeException(
                    'This request can no longer be cancelled in the app. If you need help, please contact the BinalbaganEats team.'
                );
            }

            $this->moveTo($locked, BuyForMeStatus::Cancelled, $customer);
        });
    }

    /**
     * Stores the customer's GCash reference and screenshot (private disk).
     * Allowed only while the rider is waiting for the payment. The rider is notified.
     *
     * @throws BuyForMeException
     */
    public function submitAdvance(BuyForMeRequest $request, User $customer, string $reference, UploadedFile $proof): void
    {
        $newPath = $proof->store('buyforme-proofs', 'local');
        $oldPath = null;

        try {
            DB::transaction(function () use ($request, $customer, $reference, $newPath, &$oldPath) {
                $locked = $this->lock($request);

                if ((int) $locked->customer_id !== (int) $customer->id) {
                    throw new BuyForMeException('You cannot change this request.');
                }

                if ($locked->request_status !== BuyForMeStatus::AwaitingAdvance
                    || $locked->settlement_status !== BuyForMeSettlement::AwaitingAdvance) {
                    throw new BuyForMeException('This request is not waiting for a payment.');
                }

                $oldPath = $locked->advance_proof;

                $locked->update([
                    'gcash_reference_number' => $reference,
                    'advance_proof' => $newPath,
                    'settlement_status' => BuyForMeSettlement::AdvanceSubmitted,
                ]);
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete($newPath);

            throw (BuyForMeException::fromDuplicateReference($e) ?? $e);
        }

        if ($oldPath) {
            Storage::disk('local')->delete($oldPath);
        }

        $this->riderNotifier->advanceSubmitted($request->fresh(['rider']));
    }

    // ------------------------------------------------------------------- rider

    /**
     * First rider to accept gets it. The rider must serve the request's barangay and have room for another job.
     *
     * GCash: the request moves on to "Awaiting Advance Payment" and the payment amount is worked out now
     *        (the rider needs a GCash number, because the customer sends the money there).
     * COD:   the request moves on to "Purchasing": the rider buys with their own money.
     * An old request that has no budget stays at "Accepted", and the rider gives an estimate.
     */
    public function acceptByRider(BuyForMeRequest $request, User $rider): BuyForMeRequest
    {
        return DB::transaction(function () use ($request, $rider) {
            // The rider row is locked first (as for food deliveries), so the job limit cannot be exceeded.
            User::query()->whereKey($rider->id)->lockForUpdate()->first();

            $locked = $this->lock($request);

            if (! $rider->isRider() || ! $rider->isApproved()) {
                throw new BuyForMeException('Only approved riders can accept requests.');
            }

            if ($locked->request_status !== BuyForMeStatus::Open || $locked->rider_id !== null) {
                throw new BuyForMeException('This request was already taken or is no longer open.');
            }

            if (! $rider->serviceZones()->whereKey($locked->delivery_zone_id)->exists()) {
                throw new BuyForMeException('This request is outside the barangays you serve.');
            }

            if (! $locked->isCod() && blank($rider->gcash_number)) {
                throw new BuyForMeException('Add your GCash number in your profile first, so the customer knows where to send the payment.');
            }

            if (! $this->workload->hasRoom($rider)) {
                throw new BuyForMeException(
                    'You already have '.$this->workload->limit().' active jobs. Finish one before you accept another.'
                );
            }

            $budgetCents = $locked->budgetCents();

            // An older request with no budget: the rider gives an estimate next, as before.
            if ($budgetCents === null) {
                $this->moveTo($locked, BuyForMeStatus::Accepted, $rider, ['rider_id' => $rider->id]);

                DB::afterCommit(fn () => $this->riderNotifier->retireAlerts('bfm:'.$locked->id));

                return $locked;
            }

            // The customer notice is sent once below, so the two steps do not each send their own.
            $this->moveTo($locked, BuyForMeStatus::Accepted, $rider, ['rider_id' => $rider->id], false);

            if ($locked->isCod()) {
                $this->moveTo($locked, BuyForMeStatus::Purchasing, $rider, [
                    'settlement_status' => BuyForMeSettlement::PayOnDelivery,
                ], false);
            } else {
                $totalCents = $budgetCents + $locked->feeCents();

                // The payment is a share of the budget + delivery fee, rounded UP to a whole peso.
                $percent = max(1, min(100, (int) config('buyforme.advance_percent', 100)));
                $advancePesos = intdiv($totalCents * $percent + 9999, 10000);

                $this->moveTo($locked, BuyForMeStatus::AwaitingAdvance, $rider, [
                    'advance_amount' => $this->money($advancePesos * 100),
                    'settlement_status' => BuyForMeSettlement::AwaitingAdvance,
                ], false);
            }

            DB::afterCommit(function () use ($locked, $rider) {
                $this->riderNotifier->retireAlerts('bfm:'.$locked->id);
                $this->notices->accepted($locked->fresh(['customer']), $rider);
            });

            return $locked;
        });
    }

    /**
     * Only for OLD requests that have no budget: the rider confirms the estimated cost and the payment is worked out.
     *
     * @throws BuyForMeException
     */
    public function confirmEstimate(BuyForMeRequest $request, User $rider, string|float|int $estimatedPesos): BuyForMeRequest
    {
        $estimateCents = (int) round(((float) $estimatedPesos) * 100);
        $maxPesos = (int) config('buyforme.max_estimate', 100000);

        if ($estimateCents <= 0 || $estimateCents > $maxPesos * 100) {
            throw new BuyForMeException('Enter an estimate between ₱1 and ₱'.number_format($maxPesos).'.');
        }

        return DB::transaction(function () use ($request, $rider, $estimateCents) {
            $locked = $this->lock($request);
            $this->assertRider($locked, $rider);

            if ($locked->estimated_expense !== null) {
                throw new BuyForMeException('The customer already set a budget for this request, so there is no estimate to confirm.');
            }

            if ($locked->request_status !== BuyForMeStatus::Accepted) {
                throw new BuyForMeException('The estimate can only be confirmed right after accepting the request.');
            }

            if (blank($rider->gcash_number)) {
                throw new BuyForMeException('Add your GCash number first, so the customer knows where to send the payment.');
            }

            $totalCents = $estimateCents + $locked->feeCents();

            $percent = max(1, min(100, (int) config('buyforme.advance_percent', 100)));
            $advancePesos = intdiv($totalCents * $percent + 9999, 10000);

            $this->moveTo($locked, BuyForMeStatus::AwaitingAdvance, $rider, [
                'estimated_expense' => $this->money($estimateCents),
                'advance_amount' => $this->money($advancePesos * 100),
                'settlement_status' => BuyForMeSettlement::AwaitingAdvance,
            ]);

            return $locked;
        });
    }

    /** Rider checked their own GCash account and received the payment. */
    public function confirmAdvance(BuyForMeRequest $request, User $rider): BuyForMeRequest
    {
        return DB::transaction(function () use ($request, $rider) {
            $locked = $this->lock($request);
            $this->assertRider($locked, $rider);

            if ($locked->request_status !== BuyForMeStatus::AwaitingAdvance
                || $locked->settlement_status !== BuyForMeSettlement::AdvanceSubmitted) {
                throw new BuyForMeException('There is no submitted payment to confirm.');
            }

            $this->moveTo($locked, BuyForMeStatus::Purchasing, $rider, [
                'settlement_status' => BuyForMeSettlement::PartiallyPaid,
                'advance_confirmed_at' => now(),
            ]);

            return $locked;
        });
    }

    /** Rider did not receive the money. The customer can submit their details again. */
    public function rejectAdvance(BuyForMeRequest $request, User $rider): BuyForMeRequest
    {
        $oldProof = null;

        $locked = DB::transaction(function () use ($request, $rider, &$oldProof) {
            $locked = $this->lock($request);
            $this->assertRider($locked, $rider);

            if ($locked->request_status !== BuyForMeStatus::AwaitingAdvance
                || $locked->settlement_status !== BuyForMeSettlement::AdvanceSubmitted) {
                throw new BuyForMeException('There is no submitted payment to reject.');
            }

            $oldProof = $locked->advance_proof;

            $locked->update([
                'gcash_reference_number' => null,
                'advance_proof' => null,
                'settlement_status' => BuyForMeSettlement::AwaitingAdvance,
            ]);

            DB::afterCommit(fn () => $this->notifier->buyForMeAdvanceRejected($locked));

            return $locked;
        });

        if ($oldProof) {
            Storage::disk('local')->delete($oldProof);
        }

        return $locked;
    }

    /**
     * Rider records what they actually spent. It may be at most "overrun_percent" above the customer's budget.
     * The receipt photo is stored on the private disk (the rider app requires it).
     */
    public function recordPurchase(BuyForMeRequest $request, User $rider, string|float|int $actualPesos, ?UploadedFile $receipt = null): BuyForMeRequest
    {
        $actualCents = (int) round(((float) $actualPesos) * 100);

        if ($actualCents <= 0) {
            throw new BuyForMeException('Enter the actual amount spent.');
        }

        $receiptPath = $receipt?->store('buyforme-receipts', 'local');

        try {
            return DB::transaction(function () use ($request, $rider, $actualCents, $receiptPath) {
                $locked = $this->lock($request);
                $this->assertRider($locked, $rider);

                if ($locked->request_status !== BuyForMeStatus::Purchasing) {
                    throw new BuyForMeException('Purchases can only be recorded once the request is at the buying stage.');
                }

                $budgetCents = $locked->budgetCents() ?? 0;
                $percent = max(0, (int) config('buyforme.overrun_percent', 10));
                $capCents = intdiv($budgetCents * (100 + $percent), 100);

                if ($actualCents > $capCents) {
                    throw new BuyForMeException(
                        'The actual cost can be at most ₱'.number_format($capCents / 100, 2)
                        ." ({$percent}% above the customer’s ₱".number_format($budgetCents / 100, 2).' budget). '
                        .'Contact the customer, then ask an admin to adjust the amount.'
                    );
                }

                $this->moveTo($locked, BuyForMeStatus::OnTheWay, $rider, [
                    'actual_expense' => $this->money($actualCents),
                    'receipt_image' => $receiptPath,
                ]);

                return $locked;
            });
        } catch (Throwable $e) {
            if ($receiptPath) {
                Storage::disk('local')->delete($receiptPath);
            }

            throw $e;
        }
    }

    /** Rider delivered the items and settled the balance (or returned the change). */
    public function completeDelivery(BuyForMeRequest $request, User $rider): BuyForMeRequest
    {
        return DB::transaction(function () use ($request, $rider) {
            $locked = $this->lock($request);
            $this->assertRider($locked, $rider);

            $this->moveTo($locked, BuyForMeStatus::Delivered, $rider, [
                'settlement_status' => BuyForMeSettlement::FullyPaid,
            ]);

            return $locked;
        });
    }

    // ----------------------------------------------------------------- helpers

    private function lock(BuyForMeRequest $request): BuyForMeRequest
    {
        return BuyForMeRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
    }

    private function assertRider(BuyForMeRequest $locked, User $rider): void
    {
        if (! $rider->isRider() || (int) $locked->rider_id !== (int) $rider->id) {
            throw new BuyForMeException('This request is not assigned to you.');
        }
    }

    /** Validates the status order, saves the change, writes the history and notifies the people involved. */
    private function moveTo(BuyForMeRequest $locked, BuyForMeStatus $next, ?User $actor, array $extra = [], bool $notifyCustomer = true): void
    {
        if (! $locked->request_status->canTransitionTo($next)) {
            throw new BuyForMeException(
                "A request that is {$locked->request_status->label()} cannot change to {$next->label()}."
            );
        }

        $locked->update(array_merge($extra, ['request_status' => $next]));

        $locked->statusHistories()->create([
            'status' => $next->value,
            'updated_by' => $actor?->id,
        ]);

        // Notify only after the change is safely saved.
        DB::afterCommit(function () use ($locked, $next, $actor, $notifyCustomer) {
            if ($notifyCustomer) {
                $this->notifier->buyForMeStatusChanged($locked, $next, $actor);
            }

            if ($next === BuyForMeStatus::Cancelled && $locked->rider_id && ($rider = User::query()->find($locked->rider_id))) {
                $this->riderNotifier->requestCancelled($locked, $rider);
            }
        });
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }
}