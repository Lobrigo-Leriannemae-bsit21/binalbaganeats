<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\OrderStatus;
use App\Exceptions\AdminActionException;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Administrator fixes for stuck deliveries. Reasons are saved as notes in "order_flags".
 *
 * - assign / reassign: give a delivery to any APPROVED rider who has room for another job. The delivery keeps
 *   its progress (a rider who had picked the food up is replaced by a rider who continues from "Picked Up"),
 *   and the physical hand-over is arranged by the administrator.
 * - release: put an accepted delivery back in the pool. Only before pickup.
 *
 * Rows are locked in the same order as DeliveryService (rider, order, delivery) to avoid deadlocks.
 */
class AdminDeliveryService
{
    public function __construct(
        private readonly RiderWorkload $workload,
        private readonly CustomerNotifier $customerNotifier,
        private readonly RiderNotifier $riderNotifier,
        private readonly AdminActionNotifier $notifier,
    ) {
    }

    /** @throws AdminActionException */
    public function assign(Delivery $delivery, User $newRider, User $admin, string $reason): Delivery
    {
        return DB::transaction(function () use ($delivery, $newRider, $admin, $reason) {
            $rider = User::query()->whereKey($newRider->id)->lockForUpdate()->first();

            [$locked, $order] = $this->lockPair($delivery);

            if (! $rider || ! $rider->isRider() || ! $rider->isApproved()) {
                throw new AdminActionException('Choose an approved rider.');
            }

            if ($locked->delivery_status === DeliveryStatus::Delivered
                || ! in_array($order->order_status, [OrderStatus::ReadyForPickup, OrderStatus::OnTheWay], true)) {
                throw new AdminActionException('This delivery can no longer be changed.');
            }

            if ($locked->rider_id !== null && (int) $locked->rider_id === (int) $rider->id) {
                throw new AdminActionException("This delivery is already with {$rider->name}.");
            }

            if (! $this->workload->hasRoom($rider)) {
                throw new AdminActionException(
                    "{$rider->name} already has {$this->workload->limit()} active jobs. Choose another rider."
                );
            }

            $oldRider = $locked->rider_id ? User::query()->find($locked->rider_id) : null;

            $locked->update([
                'rider_id' => $rider->id,
                'assigned_at' => now(),
                // A delivery that was waiting for a rider starts at "Accepted"; any other progress is kept.
                'delivery_status' => $locked->delivery_status === DeliveryStatus::ReadyForPickup
                    ? DeliveryStatus::Accepted
                    : $locked->delivery_status,
            ]);

            $order->statusHistories()->create([
                'status' => $oldRider ? 'Rider reassigned' : 'Rider assigned by admin',
                'updated_by' => $admin->id,
            ]);

            $order->flags()->create([
                'flagged_by' => $admin->id,
                'flag_reason' => ($oldRider
                    ? "Delivery moved from {$oldRider->name} to {$rider->name}."
                    : "Delivery assigned to {$rider->name}.").' Reason: '.$reason,
            ]);

            DB::afterCommit(function () use ($order, $locked, $rider, $oldRider) {
                $this->notifier->riderAssigned($order, $locked, $rider, $oldRider !== null);

                if ($oldRider) {
                    $this->notifier->riderRemoved($order, $oldRider);
                    $this->notifier->customerRiderChanged($order, $rider);
                } else {
                    $this->customerNotifier->riderAssigned($order, $rider);
                    $this->riderNotifier->retireAlerts('order:'.$order->id);
                }
            });

            return $locked;
        });
    }

    /** @throws AdminActionException */
    public function release(Delivery $delivery, User $admin, string $reason): Delivery
    {
        return DB::transaction(function () use ($delivery, $admin, $reason) {
            [$locked, $order] = $this->lockPair($delivery);

            if ($locked->rider_id === null) {
                throw new AdminActionException('This delivery is already waiting for a rider.');
            }

            if ($locked->delivery_status !== DeliveryStatus::Accepted) {
                throw new AdminActionException(
                    'The rider already picked up the order, so it cannot go back to the pool. Reassign it to another rider instead.'
                );
            }

            $oldRider = User::query()->find($locked->rider_id);

            $locked->update([
                'rider_id' => null,
                'delivery_status' => DeliveryStatus::ReadyForPickup,
                'assigned_at' => null,
            ]);

            $order->statusHistories()->create(['status' => 'Rider released by admin', 'updated_by' => $admin->id]);

            $order->flags()->create([
                'flagged_by' => $admin->id,
                'flag_reason' => 'Delivery released back to the pool'.($oldRider ? " (was with {$oldRider->name})" : '').'. Reason: '.$reason,
            ]);

            DB::afterCommit(function () use ($order, $oldRider) {
                if ($oldRider) {
                    $this->notifier->riderRemoved($order, $oldRider);
                }

                $this->customerNotifier->riderReleased($order);
                $this->riderNotifier->deliveryAvailable($order, $oldRider?->id);
            });

            return $locked;
        });
    }

    /** @return array{0: Delivery, 1: Order} The delivery and its order, both locked (order first). */
    private function lockPair(Delivery $delivery): array
    {
        $order = Order::query()->whereKey($delivery->order_id)->lockForUpdate()->firstOrFail();
        $locked = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();

        return [$locked, $order];
    }
}