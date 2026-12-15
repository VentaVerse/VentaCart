<?php

namespace App\Http\Requests\Admin;

use App\Support\Maintenance;
use Illuminate\Foundation\Http\FormRequest;

/** Settings > Maintenance: the switch, and the words shoppers read while it is on. */
class MaintenanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route sits behind the admin middleware and its settings permission.
        return true;
    }

    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'heading' => ['nullable', 'string', 'max:' . Maintenance::HEADING_MAX],
            'message' => ['nullable', 'string', 'max:' . Maintenance::MESSAGE_MAX],
        ];
    }

    /** @return array{enabled: string, heading: string, message: string} */
    public function values(): array
    {
        $clean = fn (?string $text) => trim(preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', '', (string) $text) ?? '');

        return [
            'enabled' => $this->boolean('enabled') ? '1' : '0',
            'heading' => $clean($this->input('heading')),
            'message' => $clean($this->input('message')),
        ];
    }
}
