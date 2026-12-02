<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\AdminActionException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Administrator actions on orders. Reasons are saved as notes in "order_flags", because the status
 * history column is too short to hold them.
 *
 * Refunds: the app cannot move money. A refund is "due" when a GCash payment (submitted or verified)
 * belongs to a cancelled or declined order. It stays on the refund list until an administrator marks it
 * returned (which writes a "Refund returned" history row).
 */
class AdminOrderService
{
    public const REFUND_RETURNED = 'Refund returned';

    public function __construct(
        private readonly OrderStatusService $statuses,
        private readonly AdminActionNotifier $notifier,
    ) {
    }

    /** Cancelled or declined orders whose GCash money may still have to go back to the customer. */
    public function refundsDue(): Builder
    {
        return Order::query()
            ->whereIn('order_status', [OrderStatus::Cancelled->value, OrderStatus::Declined->value])
            ->whereHas('payment', fn (Builder $query) => $query
                ->where('payment_method', PaymentMethod::Gcash->value)
                ->whereIn('payment_status', [PaymentStatus::Submitted->value, PaymentStatus::Verified->value]))
            ->whereDoesntHave('statusHistories', fn (Builder $query) => $query->where('status', self::REFUND_RETURNED));
    }

    /**
     * Cancels an order at any unfinished stage. Held Suki Points are returned, a rider's delivery is removed,
     * and the customer, vendor and rider are told.
     *
     * @return int Centavos of GCash money the vendor must return (0 if none).
     *
     * @throws AdminActionException
     */
    public function cancel(Order $order, User $admin, string $reason): int
    {
        return DB::transaction(function () use ($order, $admin, $reason) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->order_status->isFinal()) {
                throw new AdminActionException('This order is already '.strtolower($locked->order_status->label()).'.');
            }

            $payment = Payment::query()->where('order_id', $locked->id)->first();

            $moneyIn = $payment !== null
                && $payment->payment_method === PaymentMethod::Gcash
                && in_array($payment->payment_status, [PaymentStatus::Submitted, PaymentStatus::Verified], true);

            $cents = $moneyIn ? (int) round(((float) $locked->total_amount) * 100) : 0;

            $this->statuses->transition($locked, OrderStatus::Cancelled, $admin, true);

            $locked->flags()->create([
                'flagged_by' => $admin->id,
                'flag_reason' => 'Cancelled by an administrator: '.$reason,
            ]);

            if ($cents > 0) {
                DB::afterCommit(fn () => $this->notifier->refundDue($locked, $cents));
            }

            return $cents;
        });
    }

    /** Adds a note to an order. */
    public function flag(Order $order, User $admin, string $reason): void
    {
        $order->flags()->create(['flagged_by' => $admin->id, 'flag_reason' => $reason]);
    }

    /**
     * Confirms the vendor returned the customer's GCash money. Repeating it is harmless.
     *
     * @throws AdminActionException
     */
    public function markRefundReturned(Order $order, User $admin): void
    {
        DB::transaction(function () use ($order, $admin) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->order_status, [OrderStatus::Cancelled, OrderStatus::Declined], true)) {
                throw new AdminActionException('Only cancelled or declined orders have a refund.');
            }

            $payment = Payment::query()->where('order_id', $locked->id)->first();

            $moneyIn = $payment !== null
                && $payment->payment_method === PaymentMethod::Gcash
                && in_array($payment->payment_status, [PaymentStatus::Submitted, PaymentStatus::Verified], true);

            if (! $moneyIn) {
                throw new AdminActionException('There is no GCash payment to return for this order.');
            }

            if ($locked->statusHistories()->where('status', self::REFUND_RETURNED)->exists()) {
                return; // already done (for example a double click)
            }

            $locked->statusHistories()->create(['status' => self::REFUND_RETURNED, 'updated_by' => $admin->id]);

            DB::afterCommit(fn () => $this->notifier->refundReturned($locked));
        });
    }
}