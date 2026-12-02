<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\Order;
use App\Models\User;
use App\Notifications\CustomerNotice;
use App\Notifications\PortalNotice;
use Illuminate\Notifications\Notification;
use Throwable;

/** Notices that follow an administrator's action. A failure here is logged but never undoes the action. */
class AdminActionNotifier
{
    public function refundDue(Order $order, int $cents): void
    {
        $order->loadMissing('customer');

        $this->send($order->customer, new CustomerNotice(
            'Refund for '.$order->order_number,
            'Your GCash payment of ₱'.number_format($cents / 100, 2).' will be returned to you by the vendor. If you do not receive it, please contact support.',
            route('orders.show', $order, false),
            'bi-cash-coin',
            'payment'
        ));
    }

    public function refundReturned(Order $order): void
    {
        $order->loadMissing('customer');

        $this->send($order->customer, new CustomerNotice(
            'Refund returned',
            'Your GCash payment of ₱'.number_format((float) $order->total_amount, 2)." for {$order->order_number} was marked as returned. If you did not receive it, please contact support.",
            route('orders.show', $order, false),
            'bi-cash-coin',
            'payment'
        ));
    }

    /** Tells the vendor an administrator reviewed one of their GCash payments. */
    public function paymentReviewedForVendor(Order $order, bool $verified): void
    {
        $order->loadMissing('vendor');

        $this->send($order->vendor, new PortalNotice(
            $verified ? 'Payment verified by an administrator' : 'Payment rejected by an administrator',
            'An administrator '.($verified ? 'verified' : 'rejected')." the GCash payment for {$order->order_number}."
                .($verified ? ' You can start preparing it.' : ' The customer was asked to send their details again.'),
            route('vendor.orders.show', $order->id, false),
            $verified ? 'bi-patch-check' : 'bi-exclamation-triangle',
            'payment'
        ));
    }

    /** To the rider who is now responsible for a delivery. */
    public function riderAssigned(Order $order, Delivery $delivery, User $rider, bool $reassigned): void
    {
        $this->send($rider, new PortalNotice(
            $reassigned ? 'A delivery was assigned to you' : 'You were assigned a delivery',
            "An administrator gave you {$order->order_number}. Open it to see what to do next.",
            route('rider.deliveries.show', $delivery->id, false),
            'bi-bicycle',
            'order'
        ));
    }

    /** To the rider who no longer has a delivery. */
    public function riderRemoved(Order $order, User $rider): void
    {
        $this->send($rider, new PortalNotice(
            'Delivery taken off you',
            "An administrator moved {$order->order_number} to another rider. You do not need to deliver it.",
            route('rider.deliveries.index', ['tab' => 'mine'], false),
            'bi-arrow-left-right',
            'order'
        ));
    }

    public function customerRiderChanged(Order $order, User $rider): void
    {
        $order->loadMissing('customer');

        $this->send($order->customer, new CustomerNotice(
            'Your rider changed',
            "{$rider->name} will now bring {$order->order_number} to you.",
            route('orders.track', $order, false),
            'bi-arrow-left-right',
            'order'
        ));
    }

    private function send(?User $user, Notification $notice): void
    {
        if (! $user) {
            return;
        }

        try {
            $user->notify($notice);
        } catch (Throwable $e) {
            report($e);
        }
    }
}