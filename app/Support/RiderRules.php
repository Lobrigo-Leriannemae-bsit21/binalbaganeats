<?php

namespace App\Support;

use App\Enums\RiderDocumentType;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Validation rules and messages shared by the rider application and the verification page. */
final class RiderRules
{
    /** Trims and tidies text fields, and writes the plate number in capitals. */
    public static function clean(array $input, array $textFields): array
    {
        $out = [];

        foreach ($textFields as $field) {
            if (isset($input[$field]) && is_string($input[$field])) {
                $out[$field] = trim((string) preg_replace('/\s+/', ' ', $input[$field]));
            }
        }

        if (isset($input['plate_number']) && is_string($input['plate_number'])) {
            $out['plate_number'] = Str::upper(trim((string) preg_replace('/\s+/', ' ', $input['plate_number'])));
        }

        return $out;
    }

    /** @return array<int, string> */
    public static function dateOfBirth(): array
    {
        $age = max(16, (int) config('rider.minimum_age', 18));

        return [
            'date_format:Y-m-d',
            'after_or_equal:1930-01-01',
            'before_or_equal:'.now()->subYears($age)->toDateString(),
        ];
    }

    /** @return array<string, array<int, mixed>> */
    public static function vehicle(): array
    {
        return [
            'vehicle_type' => ['required', 'string', Rule::in(config('rider.vehicle_types', []))],
            'vehicle_brand_model' => ['required', 'string', 'min:2', 'max:100'],
            'plate_number' => ['required', 'string', 'regex:/^[A-Z0-9][A-Z0-9 -]{2,13}[A-Z0-9]$/'],
            'vehicle_color' => ['required', 'string', 'min:3', 'max:50'],
            'vehicle_in_own_name' => ['required', 'in:0,1'],
        ];
    }

    /** @return array<int, string> An image only (no PDF), checked by its real content. */
    public static function photo(bool $required = true): array
    {
        return [
            $required ? 'required' : 'nullable',
            'file',
            'image',
            'mimes:jpg,jpeg,png,webp',
            'max:'.(int) config('rider.photo_max_kb', 3072),
            'dimensions:max_width=8000,max_height=8000',
        ];
    }

    /** @return array<int, string> */
    public static function document(RiderDocumentType $type, bool $required = true): array
    {
        $rules = [$required ? 'required' : 'nullable', 'file'];

        if ($type->imageOnly()) {
            $rules[] = 'image';
            $rules[] = 'mimes:jpg,jpeg,png,webp';
            $rules[] = 'dimensions:max_width=8000,max_height=8000';
        } else {
            $rules[] = 'mimes:jpg,jpeg,png,webp,pdf';
        }

        $rules[] = 'max:'.(int) config('rider.document_max_kb', 5120);

        return $rules;
    }

    /**
     * Friendly messages for upload fields. $fields is field name => label.
     *
     * @param  array<string, string>  $fields
     * @return array<string, string>
     */
    public static function messages(array $fields): array
    {
        $docMb = rtrim(rtrim(number_format(config('rider.document_max_kb', 5120) / 1024, 1), '0'), '.');
        $photoMb = rtrim(rtrim(number_format(config('rider.photo_max_kb', 3072) / 1024, 1), '0'), '.');

        $messages = [];

        foreach ($fields as $field => $label) {
            $isPhoto = str_contains($label, 'photo');
            $mb = $isPhoto ? $photoMb : $docMb;

            $messages["{$field}.required"] = "{$label}: please choose a file to upload.";
            $messages["{$field}.file"] = "{$label}: please choose a valid file.";
            $messages["{$field}.image"] = "{$label}: the file must be an image (JPG, PNG or WEBP).";
            $messages["{$field}.mimes"] = $isPhoto
                ? "{$label}: the file must be a JPG, PNG or WEBP image."
                : "{$label}: the file must be a JPG, PNG, WEBP or PDF.";
            $messages["{$field}.max"] = "{$label}: the file must not be larger than {$mb} MB.";
            $messages["{$field}.uploaded"] = "{$label}: the upload failed. The file may be too large for the server.";
            $messages["{$field}.dimensions"] = "{$label}: the image is too large. Please use a smaller photo.";
        }

        return $messages;
    }

    /** @return array<string, string> */
    public static function vehicleMessages(): array
    {
        return [
            'vehicle_type.required' => 'Please choose your vehicle type.',
            'vehicle_type.in' => 'Please choose a vehicle type from the list.',
            'vehicle_brand_model.required' => 'Please enter the motorcycle’s brand and model.',
            'plate_number.required' => 'Please enter the plate number.',
            'plate_number.regex' => 'Enter a valid plate number, for example ABC 1234 (letters, numbers, spaces or dashes).',
            'vehicle_color.required' => 'Please enter the motorcycle’s colour.',
            'vehicle_in_own_name.required' => 'Please tell us if the motorcycle is registered in your name.',
            'vehicle_in_own_name.in' => 'Please choose Yes or No.',
        ];
    }

    /** @return array<string, string> */
    public static function dateOfBirthMessages(): array
    {
        $age = (int) config('rider.minimum_age', 18);

        return [
            'date_of_birth.required' => 'Please enter your date of birth.',
            'date_of_birth.date_format' => 'Enter your date of birth as a valid date.',
            'date_of_birth.before_or_equal' => "You must be at least {$age} years old to be a rider.",
            'date_of_birth.after_or_equal' => 'Please check your date of birth.',
        ];
    }
}