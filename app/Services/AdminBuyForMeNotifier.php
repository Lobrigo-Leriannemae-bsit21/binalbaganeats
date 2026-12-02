<?php

namespace App\Services;

use App\Models\BuyForMeRequest;
use App\Models\User;
use App\Notifications\CustomerNotice;
use App\Notifications\PortalNotice;
use Illuminate\Notifications\Notification;
use Throwable;

/** Notices that follow an administrator's action on a Buy-for-Me request. A failure is logged but never undoes the action. */
class AdminBuyForMeNotifier
{
    public function cancelledForCustomer(BuyForMeRequest $request, string $reason, int $advanceCents): void
    {
        $request->loadMissing('customer');

        $money = $advanceCents > 0
            ? ' You had sent an advance of '.$this->peso($advanceCents).'. It will be settled with you outside the app. If you have not heard from us soon, please contact support.'
            : '';

        $this->send($request->customer, new CustomerNotice(
            'Request cancelled by an administrator',
            "{$request->request_code} was cancelled. Reason: ".$this->sentence($reason).$money,
            route('buyforme.show', $request, false),
            'bi-x-circle',
            'buyforme'
        ));
    }

    public function cancelledForRider(BuyForMeRequest $request, User $rider, string $reason, int $advanceCents): void
    {
        $money = $advanceCents > 0
            ? ' The customer had sent an advance of '.$this->peso($advanceCents).'. The BinalbaganEats team will contact you to settle it.'
            : '';

        $this->send($rider, new PortalNotice(
            'Request cancelled',
            "An administrator cancelled {$request->request_code}. You do not need to buy anything for it. Reason: ".$this->sentence($reason).$money,
            route('rider.buyforme.index', ['tab' => 'mine'], false),
            'bi-x-circle',
            'order'
        ));
    }

    public function expenseForCustomer(BuyForMeRequest $request, int $actualCents, string $reason, bool $moved): void
    {
        $request->loadMissing('customer');

        $this->send($request->customer, new CustomerNotice(
            $moved ? 'Your items are on the way!' : 'Cost updated by an administrator',
            "For {$request->request_code}, an administrator recorded the cost of the items as ".$this->peso($actualCents)
                .' after agreeing it with you. Reason: '.$this->sentence($reason),
            route('buyforme.show', $request, false),
            $moved ? 'bi-bicycle' : 'bi-receipt',
            'buyforme'
        ));
    }

    public function expenseForRider(BuyForMeRequest $request, User $rider, int $actualCents, string $reason, bool $moved): void
    {
        $this->send($rider, new PortalNotice(
            'Cost recorded by an administrator',
            "An administrator recorded ".$this->peso($actualCents)." as the actual cost of the items for {$request->request_code}."
                .($moved ? ' The request is now on the way, so you can deliver it.' : '').' Reason: '.$this->sentence($reason),
            route('rider.buyforme.show', $request->id, false),
            'bi-receipt',
            'payment'
        ));
    }

    public function refundReturned(BuyForMeRequest $request): void
    {
        $request->loadMissing('customer');

        $this->send($request->customer, new CustomerNotice(
            'Advance returned',
            'Your advance of '.$this->peso($request->advanceCents())." for {$request->request_code} was marked as returned. If you did not receive it, please contact support.",
            route('buyforme.show', $request, false),
            'bi-cash-coin',
            'payment'
        ));
    }

    private function peso(int $cents): string
    {
        return '₱'.number_format($cents / 100, 2);
    }

    /** Makes sure a reason ends with exactly one full stop. */
    private function sentence(string $text): string
    {
        return rtrim(trim($text), '.').'.';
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