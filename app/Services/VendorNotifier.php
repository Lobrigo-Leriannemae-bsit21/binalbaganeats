<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\User;
use App\Notifications\PortalNotice;
use Illuminate\Support\Str;
use Throwable;

/**
 * Builds and sends the vendor's notifications. A failure here is logged but never
 * interrupts the order that caused it.
 */
class VendorNotifier
{
    public function newOrder(Order $order): void
    {
        $payment = $order->payment()->first();
        $items = (int) $order->items()->sum('quantity');
        $gcash = $payment?->payment_method === PaymentMethod::Gcash;

        $this->send(
            $order->vendor,
            'New order '.$order->order_number,
            $items.' '.Str::plural('item', $items).' · ₱'.number_format((float) $order->subtotal, 2).' food total. '
                .($gcash ? 'Paid by GCash: check your account, then verify the payment.' : 'Cash on Delivery.'),
            route('vendor.orders.show', $order->id, false),
            'bi-bag-plus',
            'order'
        );
    }

    /** The customer sent (or re-sent) their GCash reference and screenshot. */
    public function paymentSubmitted(Order $order): void
    {
        $this->send(
            $order->vendor,
            'GCash payment submitted',
            "The customer sent GCash details for {$order->order_number}. Check your GCash account, then verify the payment.",
            route('vendor.orders.show', $order->id, false),
            'bi-phone',
            'payment'
        );
    }

    public function orderCancelled(Order $order, bool $byCustomer): void
    {
        $payment = $order->payment()->first();

        $moneyMayBeIn = $payment?->payment_method === PaymentMethod::Gcash
            && in_array($payment->payment_status, [PaymentStatus::Submitted, PaymentStatus::Verified], true);

        $this->send(
            $order->vendor,
            'Order cancelled',
            ($byCustomer ? "The customer cancelled {$order->order_number}." : "{$order->order_number} was cancelled.")
                .($moneyMayBeIn ? ' If you already received their GCash payment, please return it.' : ''),
            route('vendor.orders.show', $order->id, false),
            'bi-x-circle',
            'order'
        );
    }

    /** A rider accepted the delivery of the vendor's order. */
    public function riderAssigned(Order $order, User $rider): void
    {
        $this->send(
            $order->vendor,
            'Rider on the way',
            "{$rider->name} accepted the delivery of {$order->order_number} and will pick it up.",
            route('vendor.orders.show', $order->id, false),
            'bi-bicycle',
            'order'
        );
    }

    public function orderPickedUp(Order $order, User $rider): void
    {
        $this->send(
            $order->vendor,
            'Order picked up',
            "{$rider->name} picked up {$order->order_number}.",
            route('vendor.orders.show', $order->id, false),
            'bi-bag-check',
            'order'
        );
    }

    private function send(?User $vendor, string $title, string $message, string $url, string $icon, string $category): void
    {
        if (! $vendor) {
            return;
        }

        try {
            $vendor->notify(new PortalNotice($title, $message, $url, $icon, $category));
        } catch (Throwable $e) {
            report($e); // never let a notification problem break the order flow
        }
    }
}