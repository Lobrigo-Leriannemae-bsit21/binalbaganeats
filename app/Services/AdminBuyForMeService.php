<?php

namespace App\Services;

use App\Enums\BuyForMeSettlement;
use App\Enums\BuyForMeStatus;
use App\Exceptions\AdminActionException;
use App\Models\BuyForMeRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Administrator actions on Buy-for-Me requests.
 *
 * There is no notes table for requests, so a reason is kept in the notifications the customer and rider receive,
 * and in the log file.
 *
 * Advances: the app cannot move money. An advance is "to settle" when the customer sent it (submitted or confirmed)
 * and the request was cancelled. It stays on the list until an administrator marks it returned.
 */
class AdminBuyForMeService
{
    public const REFUND_RETURNED = 'Refund returned';

    public const EXPENSE_SET = 'Expense set by admin';

    public function __construct(
        private readonly AdminBuyForMeNotifier $notifier,
        private readonly RiderNotifier $riderNotifier,
    ) {
    }

    /** Cancelled requests whose advance may still have to be settled. @return Builder<BuyForMeRequest> */
    public function refundsDue(): Builder
    {
        return BuyForMeRequest::query()
            ->where('request_status', BuyForMeStatus::Cancelled->value)
            ->whereNotNull('advance_amount')
            ->whereIn('settlement_status', [
                BuyForMeSettlement::AdvanceSubmitted->value,
                BuyForMeSettlement::PartiallyPaid->value,
            ])
            ->whereDoesntHave('statusHistories', fn (Builder $query) => $query->where('status', self::REFUND_RETURNED));
    }

    /**
     * Cancels a request at any unfinished stage.
     *
     * @return int Centavos of advance that must be settled outside the app (0 if none).
     *
     * @throws AdminActionException
     */
    public function cancel(BuyForMeRequest $request, User $admin, string $reason): int
    {
        return DB::transaction(function () use ($request, $admin, $reason) {
            $locked = $this->lock($request);

            if ($locked->request_status->isFinal()) {
                throw new AdminActionException('This request is already '.strtolower($locked->request_status->label()).'.');
            }

            $advanceIn = $locked->advance_amount !== null
                && in_array($locked->settlement_status, [BuyForMeSettlement::AdvanceSubmitted, BuyForMeSettlement::PartiallyPaid], true);

            $cents = $advanceIn ? $locked->advanceCents() : 0;
            $riderId = $locked->rider_id;

            $locked->update(['request_status' => BuyForMeStatus::Cancelled]);

            $locked->statusHistories()->create([
                'status' => BuyForMeStatus::Cancelled->value,
                'updated_by' => $admin->id,
            ]);

            Log::info('Administrator cancelled a Buy-for-Me request', [
                'request' => $locked->request_code, 'admin_id' => $admin->id, 'reason' => $reason, 'advance_cents' => $cents,
            ]);

            DB::afterCommit(function () use ($locked, $reason, $cents, $riderId) {
                $this->notifier->cancelledForCustomer($locked, $reason, $cents);
                $this->riderNotifier->retireAlerts('bfm:'.$locked->id);

                if ($riderId && ($rider = User::query()->find($riderId))) {
                    $this->notifier->cancelledForRider($locked, $rider, $reason, $cents);
                }
            });

            return $cents;
        });
    }

    /**
     * Sets the actual cost of the items, with no 10% limit, after the customer agreed to it.
     * While the rider is buying, this records the purchase for them (the request moves to On the Way, with no receipt photo).
     * While the request is on the way, it corrects the amount.
     *
     * @throws AdminActionException
     */
    public function setActualExpense(BuyForMeRequest $request, User $admin, string|float|int $pesos, string $reason): BuyForMeRequest
    {
        $cents = (int) round(((float) $pesos) * 100);
        $maxPesos = (int) config('buyforme.max_estimate', 100000);

        if ($cents <= 0 || $cents > $maxPesos * 100) {
            throw new AdminActionException('Enter an amount between ₱1 and ₱'.number_format($maxPesos).'.');
        }

        return DB::transaction(function () use ($request, $admin, $cents, $reason) {
            $locked = $this->lock($request);

            if (! in_array($locked->request_status, [BuyForMeStatus::Purchasing, BuyForMeStatus::OnTheWay], true)) {
                throw new AdminActionException('The actual cost can only be set while the rider is buying the items or delivering them.');
            }

            $moved = $locked->request_status === BuyForMeStatus::Purchasing;
            $current = $locked->actual_expense !== null ? (int) round(((float) $locked->actual_expense) * 100) : null;

            if (! $moved && $current === $cents) {
                throw new AdminActionException('The actual cost is already ₱'.number_format($cents / 100, 2).'.');
            }

            $locked->update(array_filter([
                'actual_expense' => number_format($cents / 100, 2, '.', ''),
                'request_status' => $moved ? BuyForMeStatus::OnTheWay : null,
            ], fn ($value) => $value !== null));

            $locked->statusHistories()->create(['status' => self::EXPENSE_SET, 'updated_by' => $admin->id]);

            if ($moved) {
                $locked->statusHistories()->create(['status' => BuyForMeStatus::OnTheWay->value, 'updated_by' => $admin->id]);
            }

            Log::info('Administrator set the actual cost of a Buy-for-Me request', [
                'request' => $locked->request_code, 'admin_id' => $admin->id, 'actual_cents' => $cents, 'reason' => $reason,
            ]);

            DB::afterCommit(function () use ($locked, $cents, $reason, $moved) {
                $this->notifier->expenseForCustomer($locked, $cents, $reason, $moved);

                if ($locked->rider_id && ($rider = User::query()->find($locked->rider_id))) {
                    $this->notifier->expenseForRider($locked, $rider, $cents, $reason, $moved);
                }
            });

            return $locked;
        });
    }

    /**
     * Confirms the advance was settled with the customer. Repeating it is harmless.
     *
     * @throws AdminActionException
     */
    public function markRefundReturned(BuyForMeRequest $request, User $admin): void
    {
        DB::transaction(function () use ($request, $admin) {
            $locked = $this->lock($request);

            $advanceIn = $locked->advance_amount !== null
                && in_array($locked->settlement_status, [BuyForMeSettlement::AdvanceSubmitted, BuyForMeSettlement::PartiallyPaid], true);

            if ($locked->request_status !== BuyForMeStatus::Cancelled || ! $advanceIn) {
                throw new AdminActionException('Only a cancelled request with a paid advance has something to settle.');
            }

            if ($locked->statusHistories()->where('status', self::REFUND_RETURNED)->exists()) {
                return; // already done (for example a double click)
            }

            $locked->statusHistories()->create(['status' => self::REFUND_RETURNED, 'updated_by' => $admin->id]);

            DB::afterCommit(fn () => $this->notifier->refundReturned($locked));
        });
    }

    private function lock(BuyForMeRequest $request): BuyForMeRequest
    {
        return BuyForMeRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
    }
}