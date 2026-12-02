<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SukiPointStatus;
use App\Enums\SukiPointType;
use App\Exceptions\OrderException;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Payment;
use App\Models\SukiPointTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The ONE place an order's status changes. It enforces the allowed order of statuses and the
 * GCash rule, writes the status history, hands the order to the riders, finalizes or releases
 * Suki Points, and notifies the people involved.
 * Customers (cancel), vendors, riders and administrators all use it.
 */
class OrderStatusService
{
    public function __construct(
        private readonly SukiPointService $suki,
        private readonly CustomerNotifier $notifier,
        private readonly VendorNotifier $vendorNotifier,
        private readonly RiderNotifier $riderNotifier,
    ) {
    }

    /**
     * @param  bool  $adminOverride  Only AdminOrderService passes true. It lets an administrator CANCEL an order
     *                               at any unfinished stage (for example "On the Way"). It never allows any other change.
     *
     * @throws OrderException
     */
    public function transition(Order $order, OrderStatus $next, ?User $actor = null, bool $adminOverride = false): Order
    {
        return DB::transaction(function () use ($order, $next, $actor, $adminOverride) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $allowed = $locked->order_status->canTransitionTo($next)
                || ($adminOverride && $next === OrderStatus::Cancelled && ! $locked->order_status->isFinal());

            if (! $allowed) {
                throw new OrderException(
                    "An order that is {$locked->order_status->label()} cannot change to {$next->label()}."
                );
            }

            $this->assertPaymentAllows($locked, $next);

            $locked->update(['order_status' => $next]);

            $locked->statusHistories()->create([
                'status' => $next->value,
                'updated_by' => $actor?->id,
            ]);

            match ($next) {
                OrderStatus::Delivered => $this->suki->finalizeForOrder($locked),
                OrderStatus::Declined, OrderStatus::Cancelled => $this->suki->releasePendingForOrder($locked),
                default => null,
            };

            // Ready for pickup: the delivery appears in the riders' open list.
            if ($next === OrderStatus::ReadyForPickup) {
                Delivery::query()->firstOrCreate(
                    ['order_id' => $locked->id],
                    ['delivery_status' => DeliveryStatus::ReadyForPickup],
                );
            }

            // A cancelled or declined order needs no delivery (and must not count against a rider's limit).
            $heldBy = null;

            if (in_array($next, [OrderStatus::Declined, OrderStatus::Cancelled], true)) {
                $heldBy = Delivery::query()->where('order_id', $locked->id)->value('rider_id');
                Delivery::query()->where('order_id', $locked->id)->delete();
            }

            $earned = $next === OrderStatus::Delivered
                ? (int) SukiPointTransaction::query()
                    ->where('order_id', $locked->id)
                    ->where('type', SukiPointType::Earned->value)
                    ->where('status', SukiPointStatus::Approved->value)
                    ->sum('points_amount')
                : 0;

            $byCustomer = $actor !== null && (int) $actor->id === (int) $locked->customer_id;
            $byVendor = $actor !== null && (int) $actor->id === (int) $locked->vendor_id;

            // Notify only after the change is safely saved.
            DB::afterCommit(function () use ($locked, $next, $actor, $earned, $byCustomer, $byVendor, $heldBy) {
                $this->notifier->orderStatusChanged($locked, $next, $actor);

                if ($earned > 0) {
                    $this->notifier->pointsEarned($locked, $earned);
                }

                if ($next === OrderStatus::Cancelled && ! $byVendor) {
                    $this->vendorNotifier->orderCancelled($locked, $byCustomer);
                }

                if ($next === OrderStatus::ReadyForPickup) {
                    $this->riderNotifier->deliveryAvailable($locked);
                }

                if (in_array($next, [OrderStatus::Declined, OrderStatus::Cancelled], true)) {
                    $this->riderNotifier->retireAlerts('order:'.$locked->id);

                    if ($heldBy && ($rider = User::query()->find($heldBy))) {
                        $this->riderNotifier->deliveryCancelled($locked, $rider);
                    }
                }
            });

            return $locked;
        });
    }

    /** Nobody starts cooking for a GCash order whose payment has not been verified. */
    private function assertPaymentAllows(Order $order, OrderStatus $next): void
    {
        if ($next !== OrderStatus::Preparing) {
            return;
        }

        $payment = Payment::query()->where('order_id', $order->id)->first();

        if ($payment
            && $payment->payment_method === PaymentMethod::Gcash
            && $payment->payment_status !== PaymentStatus::Verified) {
            throw new OrderException('Verify the customer’s GCash payment before you start preparing this order.');
        }
    }
}