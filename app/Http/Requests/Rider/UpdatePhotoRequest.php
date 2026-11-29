<?php

namespace App\Http\Requests\Rider;

use App\Support\RiderRules;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePhotoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['photo' => RiderRules::photo()];
    }

    public function messages(): array
    {
        return RiderRules::messages(['photo' => 'Profile photo']);
    }
}