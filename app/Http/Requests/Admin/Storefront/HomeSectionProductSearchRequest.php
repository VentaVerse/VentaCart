<?php

namespace App\Http\Requests\Admin\Storefront;

use Illuminate\Foundation\Http\FormRequest;

/** What the product row's picker typed: part of a product name or SKU. */
class HomeSectionProductSearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        // home-page.view is checked by the admin middleware.
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->query('q'))) {
            $this->merge(['q' => trim($this->query('q'))]);
        }
    }

    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'min:1', 'max:100'],
        ];
    }
}
