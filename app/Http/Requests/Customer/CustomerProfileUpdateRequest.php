<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

/** A customer's own profile: name, phone and Facebook name. */
class CustomerProfileUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => trim(preg_replace('/\s+/', ' ', $this->input('name')))]);
        }
        if (is_string($this->input('facebook_url'))) {
            $this->merge(['facebook_url' => trim(preg_replace('/\s+/', ' ', $this->input('facebook_url')))]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'phone' => ['required', 'string', 'regex:/^(09|\+639)\d{9}$/'],
            'facebook_url' => ['required', 'string', 'min:2', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a valid Philippine mobile number, for example 09171234567.',
            'facebook_url.required' => 'Add your Facebook name. It helps riders and the BinalbaganEats team trust each other.',
        ];
    }
}
