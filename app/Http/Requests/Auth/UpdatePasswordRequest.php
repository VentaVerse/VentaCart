<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * A signed-in admin changing their own password, from the account menu's
 * Change password dialog or from the profile page.
 *
 * The dialog reads its errors from the default error bag and the profile
 * page from its own updatePassword bag (that page holds more than one form,
 * so the bags keep each form's errors under it). The dialog's form names
 * itself in _form, which picks the bag.
 */
class UpdatePasswordRequest extends FormRequest
{
    /** The account menu's Change password form, as the admin layout names it. */
    public const DIALOG_FORM = 'account-password-form';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->errorBag = $this->input('_form') === self::DIALOG_FORM ? 'default' : 'updatePassword';
    }
}
