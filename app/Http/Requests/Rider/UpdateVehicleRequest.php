<?php

namespace App\Http\Requests\Rider;

use App\Enums\RiderDocumentType;
use App\Support\RiderRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateVehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // auth / approved / role:rider middleware protects the route
    }

    protected function prepareForValidation(): void
    {
        $this->merge(RiderRules::clean($this->all(), ['vehicle_brand_model', 'vehicle_color']));
    }

    public function rules(): array
    {
        $rider = $this->user();
        $hasProfile = $rider->riderProfile !== null;
        $hasLetter = $rider->riderDocuments()->where('type', RiderDocumentType::AuthorizationLetter->value)->exists();

        return RiderRules::vehicle() + [
            // The date of birth is only asked once, when the rider has no profile yet.
            'date_of_birth' => array_merge(
                [Rule::requiredIf(! $hasProfile), 'nullable'],
                RiderRules::dateOfBirth()
            ),
            // Needed when the motorcycle is not in the rider's name and no letter is on file yet.
            'authorization_letter' => array_merge(
                [Rule::requiredIf(fn () => $this->input('vehicle_in_own_name') === '0' && ! $hasLetter)],
                RiderRules::document(RiderDocumentType::AuthorizationLetter, false)
            ),
        ];
    }

    public function messages(): array
    {
        return array_merge(
            RiderRules::vehicleMessages(),
            RiderRules::dateOfBirthMessages(),
            RiderRules::messages(['authorization_letter' => 'Authorization letter']),
            ['authorization_letter.required' => 'Authorization letter: upload it, because the motorcycle is not registered in your name.']
        );
    }
}