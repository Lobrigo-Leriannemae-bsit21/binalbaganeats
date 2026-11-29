<?php

namespace App\Http\Requests\Vendor;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RenameCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // vendor-only route middleware protects it
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('new_name'))) {
            $this->merge(['new_name' => trim((string) preg_replace('/\s+/', ' ', $this->input('new_name')))]);
        }
    }

    public function rules(): array
    {
        return [
            // The category being renamed must be one of THIS vendor's own categories.
            'category' => [
                'required',
                'string',
                'max:100',
                Rule::exists('menu_items', 'category')->where('vendor_id', $this->user()->id),
            ],
            'new_name' => ['required', 'string', 'min:2', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'category.exists' => 'That category was not found on your menu.',
            'new_name.required' => 'Please enter a new name for the category.',
            'new_name.min' => 'The category name must be at least 2 characters.',
            'new_name.max' => 'The category name cannot be longer than 100 characters.',
        ];
    }
}