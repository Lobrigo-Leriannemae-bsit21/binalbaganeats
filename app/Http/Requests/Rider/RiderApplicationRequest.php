<?php

namespace App\Http\Requests\Rider;

use App\Enums\RiderDocumentType;
use App\Support\RiderRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RiderApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }

        $this->merge(RiderRules::clean($this->all(), [
            'name', 'address', 'gcash_number', 'gcash_name', 'vehicle_brand_model', 'vehicle_color',
        ]));
    }

    /**
     * There is deliberately NO "role" or "status" rule. The service fixes them in code,
     * so nothing the browser sends can change them.
     */
    public function rules(): array
    {
        $rules = [
            // A. Personal information
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'date_of_birth' => array_merge(['required'], RiderRules::dateOfBirth()),
            'phone' => ['required', 'string', 'regex:/^(09|\+639)\d{9}$/'],
            'address' => ['required', 'string', 'min:10', 'max:255'],
            'profile_photo' => RiderRules::photo(),
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],

            // D. Barangays
            'service_zones' => ['required', 'array', 'min:1', 'max:50'],
            'service_zones.*' => ['integer', 'distinct', Rule::exists('delivery_zones', 'id')->where('is_active', true)],

            // Both or neither. Needed later to receive Buy-for-Me advance payments.
            'gcash_number' => ['nullable', 'required_with:gcash_name', 'string', 'regex:/^(09|\+639)\d{9}$/'],
            'gcash_name' => ['nullable', 'required_with:gcash_number', 'string', 'max:255'],
        ];

        // B. Vehicle information
        $rules += RiderRules::vehicle();

        // C. Documents. The authorization letter is required only when the motorcycle is not in the rider's name.
        foreach (RiderDocumentType::cases() as $type) {
            $rules[$type->value] = $type === RiderDocumentType::AuthorizationLetter
                ? array_merge(
                    [Rule::requiredIf(fn () => $this->input('vehicle_in_own_name') === '0')],
                    RiderRules::document($type, false)
                )
                : RiderRules::document($type);
        }

        return $rules;
    }

    public function messages(): array
    {
        $labels = ['profile_photo' => 'Profile photo'];

        foreach (RiderDocumentType::cases() as $type) {
            $labels[$type->value] = $type->label();
        }

        return array_merge(
            [
                'name.required' => 'Please enter your full name.',
                'address.required' => 'Please enter your complete address.',
                'address.min' => 'Please enter your complete address (at least 10 characters).',
                'phone.regex' => 'Enter a valid Philippine mobile number, for example 09171234567.',
                'email.unique' => 'An account with this email already exists.',
                'service_zones.required' => 'Choose at least one barangay you are willing to serve.',
                'service_zones.min' => 'Choose at least one barangay you are willing to serve.',
                'service_zones.*.exists' => 'One of the barangays you chose is not available.',
                'gcash_number.regex' => 'Enter a valid Philippine mobile number, for example 09171234567.',
                'gcash_number.required_with' => 'Enter your GCash number, or clear both GCash fields.',
                'gcash_name.required_with' => 'Enter the name on your GCash account, or clear both GCash fields.',
                'authorization_letter.required' => 'Authorization letter: upload it, because the motorcycle is not registered in your name.',
            ],
            RiderRules::dateOfBirthMessages(),
            RiderRules::vehicleMessages(),
            RiderRules::messages($labels),
        );
    }
}