<?php

namespace App\Http\Requests\Rider;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateServiceZonesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'zones' => ['required', 'array', 'min:1', 'max:50'],
            'zones.*' => ['integer', 'distinct', Rule::exists('delivery_zones', 'id')->where('is_active', true)],
        ];
    }

    public function messages(): array
    {
        return [
            'zones.required' => 'Choose at least one barangay you can deliver to.',
            'zones.min' => 'Choose at least one barangay you can deliver to.',
            'zones.*.exists' => 'One of the barangays you chose is not available.',
        ];
    }
}