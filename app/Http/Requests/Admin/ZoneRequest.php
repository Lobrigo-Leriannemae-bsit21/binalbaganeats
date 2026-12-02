<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Used for both adding and editing a delivery zone. */
class ZoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // auth / approved / role:admin middleware protects the route
    }

    protected function prepareForValidation(): void
    {
        foreach (['zone_name', 'distance_range'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim((string) preg_replace('/\s+/', ' ', $this->input($field)))]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'zone_name' => [
                'required', 'string', 'min:2', 'max:255',
                Rule::unique('delivery_zones', 'zone_name')->ignore($this->route('zone')),
            ],
            'distance_range' => ['nullable', 'string', 'max:50'],
            'delivery_fee' => ['required', 'numeric', 'min:0', 'max:1000', 'decimal:0,2'],
            'estimated_travel_time' => ['required', 'integer', 'min:1', 'max:240'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'zone_name.required' => 'Please enter the barangay or zone name.',
            'zone_name.min' => 'The name must be at least 2 characters.',
            'zone_name.unique' => 'A zone with this name already exists.',
            'distance_range.max' => 'The distance text must not be longer than 50 characters.',
            'delivery_fee.required' => 'Please enter the delivery fee.',
            'delivery_fee.numeric' => 'The fee must be a number, like 30 or 30.50.',
            'delivery_fee.min' => 'The fee cannot be negative.',
            'delivery_fee.max' => 'The fee cannot be more than ₱1,000.',
            'delivery_fee.decimal' => 'Use at most two decimal places.',
            'estimated_travel_time.required' => 'Please enter the travel time in minutes.',
            'estimated_travel_time.integer' => 'The travel time must be a whole number of minutes.',
            'estimated_travel_time.min' => 'The travel time must be at least 1 minute.',
            'estimated_travel_time.max' => 'The travel time cannot be more than 240 minutes.',
        ];
    }
}