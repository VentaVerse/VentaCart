<?php

namespace App\Http\Requests\Storefront;

use Illuminate\Foundation\Http\FormRequest;

/** Tick or untick cart lines: which lines, and whether they are ticked. */
class CartSelectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*' => ['required', 'integer', 'min:1', 'distinct'],
            'selected' => ['required', 'boolean'],
        ];
    }

    /** @return list<int> */
    public function lineIds(): array
    {
        return array_values(array_map('intval', $this->validated('items')));
    }
}
