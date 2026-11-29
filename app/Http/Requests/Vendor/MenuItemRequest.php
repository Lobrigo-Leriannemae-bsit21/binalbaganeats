<?php

namespace App\Http\Requests\Vendor;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Used for both adding and editing a menu item. */
class MenuItemRequest extends FormRequest
{
    /** Value of the category drop-down that means "I will type a new category". */
    public const OTHER = '__other__';

    public function authorize(): bool
    {
        // When editing, the item must belong to the signed-in vendor. Anything else is a 404,
        // so another vendor's item ids are never confirmed to exist.
        $id = $this->route('menuItem');

        if ($id !== null) {
            abort_unless($this->user()->menuItems()->whereKey($id)->exists(), 404);
        }

        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['item_name', 'category_choice', 'category_other'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim((string) preg_replace('/\s+/', ' ', $this->input($field)))]);
            }
        }

        if (is_string($this->input('description'))) {
            $this->merge(['description' => trim($this->input('description'))]);
        }
    }

    /**
     * There is deliberately NO vendor_id rule: the owner always comes from the signed-in vendor,
     * so nothing the browser sends can move an item to another store.
     */
    public function rules(): array
    {
        return [
            'item_name' => [
                'required',
                'string',
                'min:2',
                'max:255',
                Rule::unique('menu_items', 'item_name')
                    ->where('vendor_id', $this->user()->id)
                    ->ignore($this->route('menuItem')),
            ],
            'category_choice' => ['required', 'string', 'max:100'],
            'category_other' => ['nullable', 'required_if:category_choice,'.self::OTHER, 'string', 'min:2', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price' => ['required', 'numeric', 'min:1', 'max:99999.99', 'decimal:0,2'],
            'prep_time' => ['required', 'integer', 'min:1', 'max:180'],
            'is_available' => ['nullable', 'boolean'],
            'menu_image' => [
                'nullable',
                'file',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:4096',
                'dimensions:max_width=6000,max_height=6000',
            ],
            'remove_image' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'item_name.required' => 'Please enter the item name.',
            'item_name.unique' => 'You already have a menu item with this name.',
            'category_choice.required' => 'Please choose a category.',
            'category_other.required_if' => 'Type the name of your new category.',
            'category_other.min' => 'The category name must be at least 2 characters.',
            'price.required' => 'Please enter the price.',
            'price.numeric' => 'The price must be a number, like 120 or 120.50.',
            'price.min' => 'The price must be at least ₱1.',
            'price.max' => 'The price cannot be more than ₱99,999.99.',
            'price.decimal' => 'Use at most two decimal places, like 120 or 120.50.',
            'prep_time.required' => 'Please enter the preparation time.',
            'prep_time.integer' => 'The preparation time must be a whole number of minutes.',
            'prep_time.min' => 'The preparation time must be at least 1 minute.',
            'prep_time.max' => 'The preparation time cannot be more than 180 minutes.',
            'menu_image.image' => 'The file must be an image.',
            'menu_image.mimes' => 'The image must be a JPG, PNG or WEBP file.',
            'menu_image.max' => 'The image must not be larger than 4 MB.',
            'menu_image.dimensions' => 'The image is too large. Please use one under 6000 × 6000 pixels.',
            'menu_image.uploaded' => 'The upload failed. The file may be too large for the server.',
        ];
    }

    /** The category the vendor picked or typed. */
    public function categoryName(): string
    {
        return $this->validated('category_choice') === self::OTHER
            ? (string) $this->validated('category_other')
            : (string) $this->validated('category_choice');
    }

    /**
     * Only the fields a menu item may receive from the form. The category and image
     * are handled separately by the controller.
     *
     * @return array<string, mixed>
     */
    public function menuData(): array
    {
        $data = $this->validated();

        return [
            'item_name' => $data['item_name'],
            'description' => $data['description'] ?? null,
            'price' => $data['price'],
            'prep_time' => (int) $data['prep_time'],
            'is_available' => $this->boolean('is_available'),
        ];
    }
}