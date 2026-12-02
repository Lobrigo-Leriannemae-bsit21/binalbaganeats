<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\OrderException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** A vendor verifies or rejects the GCash payment of one of THEIR orders. An administrator may do it for any order. */
class PaymentReviewService
{
    public function __construct(
        private readonly CustomerNotifier $notifier,
        private readonly AdminActionNotifier $adminNotifier,
    ) {
    }

    /** @throws OrderException */
    public function review(Order $order, User $actor, bool $verified): void
    {
        DB::transaction(function () use ($order, $actor, $verified) {
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            $byAdmin = $actor->isAdmin();

            if (! $byAdmin && (int) $locked->vendor_id !== (int) $actor->id) {
                throw new OrderException('You cannot change this order.');
            }

            $payment = Payment::query()->where('order_id', $locked->id)->lockForUpdate()->firstOrFail();

            if ($payment->payment_method !== PaymentMethod::Gcash) {
                throw new OrderException('Only GCash payments are reviewed here. Cash on Delivery is collected by the rider.');
            }

            if ($locked->order_status->isFinal()) {
                throw new OrderException('This order is already closed.');
            }

            if ($payment->payment_status !== PaymentStatus::Submitted) {
                throw new OrderException(
                    $payment->payment_status === PaymentStatus::Verified
                        ? 'This payment was already verified.'
                        : 'There is no submitted payment to review.'
                );
            }

            $payment->update([
                'payment_status' => $verified ? PaymentStatus::Verified : PaymentStatus::Rejected,
                'verified_by' => $verified ? $actor->id : null,
                'verified_at' => $verified ? now() : null,
            ]);

            // An audit trail that the customer also sees on their order page.
            $label = $verified ? 'Payment verified' : 'Payment rejected';

            $locked->statusHistories()->create([
                'status' => $byAdmin ? $label.' by admin' : $label,
                'updated_by' => $actor->id,
            ]);

            DB::afterCommit(function () use ($locked, $verified, $byAdmin) {
                $this->notifier->paymentReviewed($locked, $verified);

                if ($byAdmin) {
                    $this->adminNotifier->paymentReviewedForVendor($locked, $verified);
                }
            });
        });
    }
}