<?php

namespace App\Http\Requests\Admin;

use App\Support\PlatformSettings;
use Illuminate\Foundation\Http\FormRequest;

class UpdateRulesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // auth / approved / role:admin middleware protects the route
    }

    /** Every rule must be a valid number in its allowed range, and the administrator's password is required. */
    public function rules(): array
    {
        $rules = ['current_password' => ['required', 'current_password']];

        foreach (PlatformSettings::definitions() as $key => $definition) {
            $rules[PlatformSettings::field($key)] = $definition['type'] === 'int'
                ? ['required', 'integer', 'min:'.$definition['min'], 'max:'.$definition['max']]
                : ['required', 'numeric', 'min:'.$definition['min'], 'max:'.$definition['max'], 'decimal:0,2'];
        }

        return $rules;
    }

    public function messages(): array
    {
        $messages = [
            'current_password.required' => 'Enter your password to save these changes.',
            'current_password.current_password' => 'That is not your password.',
        ];

        foreach (PlatformSettings::definitions() as $key => $definition) {
            $field = PlatformSettings::field($key);
            $label = $definition['label'];
            $range = 'between '.$definition['min'].' and '.$definition['max'];
            $kind = $definition['type'] === 'int' ? 'a whole number' : 'a number with at most two decimals';

            foreach (['required', 'integer', 'numeric', 'min', 'max', 'decimal'] as $rule) {
                $messages["{$field}.{$rule}"] = "{$label} must be {$kind} {$range}.";
            }
        }

        return $messages;
    }
}