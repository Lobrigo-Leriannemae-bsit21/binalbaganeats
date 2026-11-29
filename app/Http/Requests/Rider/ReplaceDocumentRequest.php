<?php

namespace App\Http\Requests\Rider;

use App\Enums\RiderDocumentType;
use App\Support\RiderRules;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class ReplaceDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** The route only allows the six real document types. */
    public function documentType(): RiderDocumentType
    {
        return RiderDocumentType::from((string) $this->route('type'));
    }

    public function rules(): array
    {
        return ['document' => RiderRules::document($this->documentType())];
    }

    public function messages(): array
    {
        return RiderRules::messages(['document' => $this->documentType()->label()]);
    }

    /** Several upload forms share one page, so the problem is shown as one message at the top. */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            redirect()->route('rider.verification.show')->with('error', $validator->errors()->first())
        );
    }
}