<?php

namespace Extensions\CourierFulfillment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Cancelling several queue orders at once, from the queue's bulk bar.
 *
 * Only the ids are taken: which orders may be cancelled, and to which status,
 * is decided per order by the controller under a row lock, exactly as the
 * single Cancel order decides it. A page holds at most 50 rows, so 100 ids is
 * room enough while keeping one request's work bounded.
 *
 * Authorization is the route group's own, the same gate the single cancel
 * carries.
 */
class BulkCancelOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return [
            'ids.required' => 'Select at least one order.',
            'ids.min' => 'Select at least one order.',
            'ids.max' => 'Select at most 100 orders at a time.',
        ];
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_values(array_unique(array_map('intval', (array) $this->validated('ids'))));
    }
}
