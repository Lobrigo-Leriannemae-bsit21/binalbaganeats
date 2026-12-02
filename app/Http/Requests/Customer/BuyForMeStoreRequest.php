<?php

namespace App\Http\Requests\Customer;

use App\Enums\BuyForMePayment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BuyForMeStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // auth / approved / role:customer middleware protects the route
    }

    protected function prepareForValidation(): void
    {
        foreach (['establishment_name', 'delivery_address'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim(preg_replace('/\s+/', ' ', $this->input($field)))]);
            }
        }

        if (is_string($this->input('items_summary'))) {
            $this->merge(['items_summary' => trim(str_replace("\r\n", "\n", $this->input('items_summary')))]);
        }
    }

    private function limits(): array
    {
        $cod = $this->input('payment_method') === BuyForMePayment::Cod->value;

        return [
            (int) config('buyforme.min_budget', 20),
            $cod ? (int) config('buyforme.max_cod_budget', 1000) : (int) config('buyforme.max_budget', 5000),
            $cod,
        ];
    }

    public function rules(): array
    {
        [$min, $max] = $this->limits();

        return [
            'establishment_name' => ['required', 'string', 'min:2', 'max:255'],
            'items_summary' => ['required', 'string', 'min:5', 'max:2000'],
            'delivery_address' => ['required', 'string', 'min:10', 'max:255'],
            'delivery_zone_id' => [
                'required',
                'integer',
                Rule::exists('delivery_zones', 'id')->where('is_active', true),
            ],
            'maximum_budget' => ['required', 'numeric', "min:{$min}", "max:{$max}", 'decimal:0,2'],
            'payment_method' => ['required', Rule::enum(BuyForMePayment::class)],
            'form_token' => ['required', 'string'],
        ];
    }

    public function messages(): array
    {
        [$min, $max, $cod] = $this->limits();

        return [
            'establishment_name.required' => 'Tell us where the items should be bought.',
            'items_summary.required' => 'Describe what you would like us to buy.',
            'items_summary.min' => 'Please describe the items in a little more detail.',
            'delivery_address.min' => 'Please enter a complete delivery address (at least 10 characters).',
            'delivery_zone_id.required' => 'Please choose your barangay.',
            'delivery_zone_id.exists' => 'That barangay is not available. Please choose another.',
            'maximum_budget.required' => 'Enter your budget for the items.',
            'maximum_budget.numeric' => 'The budget must be a number, like 300 or 300.50.',
            'maximum_budget.min' => 'The budget must be at least ₱'.number_format($min).'.',
            'maximum_budget.max' => $cod
                ? 'For Cash on Delivery the budget can be at most ₱'.number_format($max).'. Choose GCash for a bigger budget.'
                : 'The budget can be at most ₱'.number_format($max).'.',
            'maximum_budget.decimal' => 'Use at most two decimal places.',
            'payment_method.required' => 'Choose how you will pay.',
            'payment_method.enum' => 'Choose GCash or Cash on Delivery.',
        ];
    }
}