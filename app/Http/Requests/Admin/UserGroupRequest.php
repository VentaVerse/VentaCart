<?php

namespace App\Http\Requests\Admin;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A user group's name, description and levels, from the user group page. Each root's level is
 * posted as perm[{root}] = none, read or rw (the kit's permission matrix); a key the catalog does
 * not know is ignored by the controller.
 */
class UserGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route is the Administrator's alone (config/admin-permissions.php 'super_admin_only').
        return $this->user()?->isSuperAdmin() === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $group = $this->route()?->parameter('user_group');

        return [
            'name' => ['required', 'string', 'max:255', Rule::unique(Role::class, 'name')->ignore($group instanceof Role ? $group->getKey() : null)],
            'description' => ['nullable', 'string', 'max:1000'],
            'perm' => ['sometimes', 'array', 'max:1000'],
            'perm.*' => ['string', Rule::in(['none', 'read', 'rw'])],
        ];
    }

    /** @return array<string, string> root => none|read|rw */
    public function levels(): array
    {
        return array_filter((array) $this->validated('perm', []), 'is_string');
    }
}
