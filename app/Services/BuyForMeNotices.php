<?php

namespace App\Services;

use App\Models\BuyForMeRequest;
use App\Models\User;
use App\Notifications\CustomerNotice;
use Throwable;

/** Notices specific to the budget-based Buy-for-Me flow. A failure here is logged but never undoes anything. */
class BuyForMeNotices
{
    public function accepted(BuyForMeRequest $request, User $rider): void
    {
        $request->loadMissing('customer');

        $peso = fn (int $cents) => '₱'.number_format($cents / 100, 2);

        if ($request->isCod()) {
            $title = 'Rider accepted your request';
            $message = "{$rider->name} accepted {$request->request_code} and is buying your items with their own money. "
                .'You pay on delivery: the actual cost of the items plus the '.$peso($request->feeCents()).' delivery fee '
                .'(about '.$peso((int) $request->estimatedTotalCents()).' if the items cost your whole budget). Any change is returned to you.';
        } else {
            $title = 'Send your payment to your rider';
            $message = "{$rider->name} accepted {$request->request_code}. Please send ".$peso($request->advanceCents())
                .' by GCash so they can buy your items. If the items cost less, your change is returned on delivery.';
        }

        try {
            $request->customer?->notify(new CustomerNotice(
                $title,
                $message,
                route('buyforme.show', $request, false),
                $request->isCod() ? 'bi-person-check' : 'bi-phone',
                'buyforme'
            ));
        } catch (Throwable $e) {
            report($e);
        }
    }
}