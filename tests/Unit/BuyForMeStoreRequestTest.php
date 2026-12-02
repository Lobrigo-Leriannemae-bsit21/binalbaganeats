<?php

namespace Tests\Unit;

use App\Http\Requests\Customer\BuyForMeStoreRequest;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class BuyForMeStoreRequestTest extends TestCase
{
    public function test_payment_method_is_required_and_budget_limit_depends_on_payment_method(): void
    {
        $request = new BuyForMeStoreRequest;
        $request->merge(['payment_method' => 'cod']);
        $codRules = $request->rules();

        $this->assertTrue(Validator::make([], ['payment_method' => $codRules['payment_method']])->fails());
        $this->assertTrue(Validator::make(['payment_method' => 'invalid'], ['payment_method' => $codRules['payment_method']])->fails());
        $this->assertTrue(Validator::make(['maximum_budget' => 1000.01], ['maximum_budget' => $codRules['maximum_budget']])->fails());

        $request->merge(['payment_method' => 'gcash']);
        $gcashRules = $request->rules();

        $this->assertTrue(Validator::make(['maximum_budget' => 1000.01], ['maximum_budget' => $gcashRules['maximum_budget']])->passes());
    }
}
