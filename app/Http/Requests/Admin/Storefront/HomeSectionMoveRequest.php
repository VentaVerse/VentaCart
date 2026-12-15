<?php

namespace App\Http\Requests\Admin\Storefront;

use Illuminate\Foundation\Http\FormRequest;

/** Moving one section of the home page list one place up or down. */
class HomeSectionMoveRequest extends FormRequest
{
    public function authorize(): bool
    {
        // home-page.edit is checked by the admin middleware.
        return true;
    }

    public function rules(): array
    {
        return [
            'direction' => ['required', 'string', 'in:up,down'],
        ];
    }
}
