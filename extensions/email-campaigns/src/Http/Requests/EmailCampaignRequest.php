<?php

namespace Extensions\EmailCampaigns\Http\Requests;

use Extensions\EmailCampaigns\Audiences\AudienceRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The Email page's send: who it goes to, the subject and the message. */
class EmailCampaignRequest extends FormRequest
{
    /** Hand-picked customers or products one send may name. */
    public const PICKS_MAX = 1000;

    public function authorize(): bool
    {
        // The routes sit behind the admin middleware and the marketing permission.
        return true;
    }

    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:500000'],
            'audience_type' => ['required', Rule::in(array_keys(AudienceRegistry::all()))],
            'group_id' => ['required_if:audience_type,group', 'nullable', 'integer', 'exists:customer_groups,id'],
            'customer_ids' => ['required_if:audience_type,selected', 'nullable', 'array', 'max:' . self::PICKS_MAX],
            'customer_ids.*' => ['integer', 'distinct', 'exists:customers,id'],
            'product_ids' => ['required_if:audience_type,products', 'nullable', 'array', 'max:' . self::PICKS_MAX],
            'product_ids.*' => ['integer', 'distinct', 'exists:products,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'group_id.required_if' => 'Choose a customer group.',
            'customer_ids.required_if' => 'Add at least one customer.',
            'product_ids.required_if' => 'Add at least one product.',
        ];
    }

    /** @return array<string, mixed>|null the audience_params column value */
    public function audienceParams(): ?array
    {
        return self::paramsFor($this->input('audience_type'), $this->all());
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>|null
     */
    public static function paramsFor(mixed $type, array $input): ?array
    {
        $ids = fn (string $key) => array_values(array_unique(array_map('intval', (array) ($input[$key] ?? []))));

        return match ($type) {
            'group' => ['group_id' => (int) ($input['group_id'] ?? 0)],
            'selected' => ['customer_ids' => $ids('customer_ids')],
            'products' => ['product_ids' => $ids('product_ids')],
            default => null,
        };
    }
}
