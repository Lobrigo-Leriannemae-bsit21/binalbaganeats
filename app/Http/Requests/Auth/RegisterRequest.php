<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
        if (is_string($this->input('facebook_url'))) {
            $this->merge(['facebook_url' => trim(preg_replace('/\s+/', ' ', $this->input('facebook_url')))]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Note: there is deliberately NO "role" or "status" rule. Any such value sent
     * by the browser is ignored because the controller only reads whitelisted fields.
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'regex:/^(09|\+639)\d{9}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'facebook_url' => ['required', 'string', 'min:2', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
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