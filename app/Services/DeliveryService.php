<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\DeliveryException;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Every delivery action goes through here, so the rider pages and (later) the admin screens
 * follow the same rules.
 *
 * Delivery:  Ready for Pickup -> Accepted -> Picked Up -> On the Way -> Delivered
 * Order:     stays "Ready for Pickup" until the rider starts the delivery, then On the Way, then Delivered.
 * A rider may release an accepted delivery until it is picked up.
 *
 * Rows are always locked in the same order (rider, order, delivery) to avoid deadlocks.
 */
class DeliveryService
{
    private const GONE = 'This delivery is no longer available.';

    public function __construct(
        private readonly OrderStatusService $statuses,
        private readonly RiderWorkload $workload,
        private readonly CustomerNotifier $notifier,
        private readonly VendorNotifier $vendorNotifier,
        private readonly RiderNotifier $riderNotifier,
    ) {
    }

    /** First rider to accept gets it. The rider must serve the barangay and have room for another job. */
    public function accept(Delivery $delivery, User $rider): Delivery
    {
        return DB::transaction(function () use ($delivery, $rider) {
            // The rider row is locked first, so two accepts at the same moment cannot exceed the limit.
            User::query()->whereKey($rider->id)->lockForUpdate()->first();

            [$locked, $order] = $this->lockPair($delivery);

            if (! $rider->isRider() || ! $rider->isApproved()) {
                throw new DeliveryException('Only approved riders can accept deliveries.');
            }

            // Already accepted by this same rider (for example a double tap): nothing more to do.
            if ((int) $locked->rider_id === (int) $rider->id && $locked->delivery_status !== DeliveryStatus::ReadyForPickup) {
                return $locked;
            }

            if ($locked->rider_id !== null
                || $locked->delivery_status !== DeliveryStatus::ReadyForPickup
                || $order->order_status !== OrderStatus::ReadyForPickup) {
                throw new DeliveryException(self::GONE);
            }

            // Not revealing whether the order exists in a barangay this rider does not serve.
            if (! $rider->serviceZones()->whereKey($order->delivery_zone_id)->exists()) {
                throw new DeliveryException(self::GONE);
            }

            if (! $this->workload->hasRoom($rider)) {
                throw new DeliveryException(
                    'You already have '.$this->workload->limit().' active jobs. Finish one before you accept another.'
                );
            }

            $locked->update([
                'rider_id' => $rider->id,
                'delivery_status' => DeliveryStatus::Accepted,
                'assigned_at' => now(),
            ]);

            $order->statusHistories()->create(['status' => 'Rider assigned', 'updated_by' => $rider->id]);

            DB::afterCommit(function () use ($order, $rider) {
                $this->notifier->riderAssigned($order, $rider);
                $this->vendorNotifier->riderAssigned($order, $rider);
                $this->riderNotifier->retireAlerts('order:'.$order->id);
            });

            return $locked;
        });
    }

    /** Back to the pool. Only before the rider has picked the order up. */
    public function release(Delivery $delivery, User $rider): Delivery
    {
        return DB::transaction(function () use ($delivery, $rider) {
            [$locked, $order] = $this->lockPair($delivery);
            $this->assertMine($locked, $rider);

            if ($locked->delivery_status !== DeliveryStatus::Accepted) {
                throw new DeliveryException(
                    'You can only release a delivery before you pick it up. If there is a problem, please contact the BinalbaganEats team.'
                );
            }

            $locked->update([
                'rider_id' => null,
                'delivery_status' => DeliveryStatus::ReadyForPickup,
                'assigned_at' => null,
            ]);

            $order->statusHistories()->create(['status' => 'Rider released', 'updated_by' => $rider->id]);

            DB::afterCommit(function () use ($order, $rider) {
                $this->notifier->riderReleased($order);
                $this->riderNotifier->deliveryAvailable($order, $rider->id); // back in the pool for the others
            });

            return $locked;
        });
    }

    public function pickUp(Delivery $delivery, User $rider): Delivery
    {
        return DB::transaction(function () use ($delivery, $rider) {
            [$locked, $order] = $this->lockPair($delivery);
            $this->assertMine($locked, $rider);

            if ($locked->delivery_status === DeliveryStatus::PickedUp) {
                return $locked; // already done (for example a double tap)
            }

            $this->assertForward($locked, DeliveryStatus::PickedUp);
            $this->assertOrderStatus($order, OrderStatus::ReadyForPickup);

            $locked->update(['delivery_status' => DeliveryStatus::PickedUp]);

            $order->statusHistories()->create(['status' => 'Order picked up', 'updated_by' => $rider->id]);

            DB::afterCommit(fn () => $this->vendorNotifier->orderPickedUp($order, $rider));

            return $locked;
        });
    }

    /** The rider leaves for the customer: the order becomes "On the Way" and the customer is notified. */
    public function startDelivery(Delivery $delivery, User $rider): Delivery
    {
        return DB::transaction(function () use ($delivery, $rider) {
            [$locked, $order] = $this->lockPair($delivery);
            $this->assertMine($locked, $rider);

            if ($locked->delivery_status === DeliveryStatus::OnTheWay) {
                return $locked;
            }

            $this->assertForward($locked, DeliveryStatus::OnTheWay);
            $this->assertOrderStatus($order, OrderStatus::ReadyForPickup);

            $this->statuses->transition($order, OrderStatus::OnTheWay, $rider);

            $locked->update(['delivery_status' => DeliveryStatus::OnTheWay]);

            return $locked;
        });
    }

    /**
     * Completes the delivery. For Cash on Delivery the rider must confirm the cash first.
     * The order becomes Delivered, Suki Points are finalized and the customer is notified.
     */
    public function complete(Delivery $delivery, User $rider, bool $cashCollected): Delivery
    {
        return DB::transaction(function () use ($delivery, $rider, $cashCollected) {
            [$locked, $order] = $this->lockPair($delivery);
            $this->assertMine($locked, $rider);

            if ($locked->delivery_status === DeliveryStatus::Delivered) {
                return $locked; // already completed (for example a double tap)
            }

            $this->assertForward($locked, DeliveryStatus::Delivered);
            $this->assertOrderStatus($order, OrderStatus::OnTheWay);

            $payment = Payment::query()->where('order_id', $order->id)->lockForUpdate()->first();

            if ($payment && $payment->payment_method === PaymentMethod::Cod) {
                if (! $cashCollected) {
                    throw new DeliveryException(
                        'Confirm that you collected ₱'.number_format((float) $order->total_amount, 2)
                        .' in cash from the customer before you complete this delivery.'
                    );
                }

                $payment->update([
                    'payment_status' => PaymentStatus::Paid,
                    'verified_by' => $rider->id,
                    'verified_at' => now(),
                ]);

                $order->statusHistories()->create(['status' => 'Cash collected', 'updated_by' => $rider->id]);
            }

            $locked->update([
                'delivery_status' => DeliveryStatus::Delivered,
                'delivered_at' => now(),
            ]);

            // Marks the order Delivered, finalizes Suki Points and notifies the customer.
            $this->statuses->transition($order, OrderStatus::Delivered, $rider);

            return $locked;
        });
    }

    // ----------------------------------------------------------------- helpers

    /** @return array{0: Delivery, 1: Order} The delivery and its order, both locked (order first). */
    private function lockPair(Delivery $delivery): array
    {
        try {
            $order = Order::query()->whereKey($delivery->order_id)->lockForUpdate()->firstOrFail();
            $locked = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
        } catch (ModelNotFoundException) {
            throw new DeliveryException(self::GONE);
        }

        return [$locked, $order];
    }

    private function assertMine(Delivery $locked, User $rider): void
    {
        if (! $rider->isRider() || (int) $locked->rider_id !== (int) $rider->id) {
            throw new DeliveryException('This delivery is not assigned to you.');
        }
    }

    private function assertForward(Delivery $locked, DeliveryStatus $next): void
    {
        if (! $locked->delivery_status->canTransitionTo($next)) {
            throw new DeliveryException(
                "This delivery is “{$locked->delivery_status->label()}”, so that step is not available."
            );
        }
    }

    private function assertOrderStatus(Order $order, OrderStatus $expected): void
    {
        if ($order->order_status !== $expected) {
            throw new DeliveryException(
                "This order is “{$order->order_status->label()}” and can’t be changed right now."
            );
        }
    }
}