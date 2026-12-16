<?php

namespace App\Http\Requests\Admin\Storefront;

use App\Models\HomeSection;
use App\Support\HomePage;
use App\Support\Media\MediaImage;
use App\Support\RichText;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * One section of the home page list, as the add and edit forms send it. The
 * type is chosen when the section is added and never changes; only the fields
 * of that type are read, and the rest of the request is ignored.
 */
class HomeSectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route's permission (home-page.create or home-page.edit) is
        // checked by the admin middleware before the request reaches here.
        return true;
    }

    /** The section's type: the stored one when editing, the requested one when adding. */
    public function sectionType(): string
    {
        $section = $this->route()?->parameter('section');

        return $section instanceof HomeSection ? $section->type : (string) $this->input('type');
    }

    protected function prepareForValidation(): void
    {
        $trim = fn ($value) => is_string($value) ? trim($value) : $value;

        $merge = [];
        foreach (['heading', 'starts_at', 'ends_at'] as $field) {
            $merge[$field] = $trim($this->input($field));
        }

        // Rows the form drew but left blank (a new slide with nothing chosen
        // yet) are not slides.
        if (is_array($this->input('slides'))) {
            $merge['slides'] = array_values(array_filter(
                array_map(fn ($slide) => is_array($slide) ? array_map($trim, $slide) : $slide, $this->input('slides')),
                fn ($slide) => ! is_array($slide) || array_filter($slide, fn ($v) => $v !== null && $v !== '') !== []
            ));
        }

        $this->merge($merge);
    }

    public function rules(): array
    {
        $type = $this->sectionType();
        $section = $this->route()?->parameter('section');

        $rules = [
            'heading' => ['nullable', 'string', 'max:255'],
            'is_enabled' => ['nullable', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => array_merge(['nullable', 'date'], $this->filled('starts_at') ? ['after:starts_at'] : []),
        ];

        if (! $section instanceof HomeSection) {
            $rules['type'] = ['required', 'string', Rule::in(array_keys(HomeSection::TYPES))];
        }

        return $rules + match ($type) {
            HomeSection::TYPE_SLIDER => $this->sliderRules($section),
            HomeSection::TYPE_PRODUCTS => $this->productRules(),
            HomeSection::TYPE_CATEGORIES => $this->categoryRules(),
            HomeSection::TYPE_BRANDS => $this->brandRules(),
            HomeSection::TYPE_TEXT => ['body' => ['required', 'string', 'max:65000']],
            default => [],
        };
    }

    public function messages(): array
    {
        return [
            'ends_at.after' => 'Show until must be later than show from.',
            'slides.required' => 'Add at least one slide.',
            'slides.min' => 'Add at least one slide.',
            'slides.max' => 'A slider holds at most :max slides.',
            'slides.*.image.required' => 'Choose an image for this slide.',
            'product_ids.required' => 'Pick at least one product.',
            'product_ids.max' => 'A row holds at most :max hand-picked products.',
            'product_ids.*.exists' => 'One of the picked products no longer exists.',
            'category_id.required' => 'Choose the category to show.',
            'category_ids.max' => 'A row holds at most :max categories.',
            'category_ids.*.exists' => 'One of the picked categories no longer exists.',
            'brand_ids.max' => 'A row holds at most :max brands.',
            'brand_ids.*.exists' => 'One of the picked brands no longer exists.',
            'body.required' => 'Write the text to show.',
        ];
    }

    public function attributes(): array
    {
        return [
            'starts_at' => 'show from',
            'ends_at' => 'show until',
            'slides.*.heading' => 'slide heading',
            'slides.*.text' => 'slide text',
            'slides.*.link' => 'slide link',
            'slides.*.button' => 'button label',
        ];
    }

    /**
     * The section's columns from the validated input, ready to fill the model
     * (theme and position are set by the controller).
     *
     * @return array<string, mixed>
     */
    public function sectionData(): array
    {
        $data = $this->validated();
        $type = $this->sectionType();

        return [
            'type' => $type,
            'heading' => ($data['heading'] ?? null) ?: null,
            'is_enabled' => $this->boolean('is_enabled'),
            'starts_at' => ! empty($data['starts_at']) ? Carbon::parse($data['starts_at']) : null,
            'ends_at' => ! empty($data['ends_at']) ? Carbon::parse($data['ends_at']) : null,
            'settings' => $this->settingsFor($type, $data),
        ];
    }

    /** @return array<string, mixed> */
    private function settingsFor(string $type, array $data): array
    {
        return match ($type) {
            HomeSection::TYPE_SLIDER => ['slides' => array_map(fn (array $slide) => [
                'image' => $slide['image'],
                'heading' => ($slide['heading'] ?? null) ?: null,
                'text' => ($slide['text'] ?? null) ?: null,
                'link' => ($slide['link'] ?? null) ?: null,
                'button' => ($slide['button'] ?? null) ?: null,
            ], array_values($data['slides'] ?? []))],
            HomeSection::TYPE_PRODUCTS => [
                'source' => $data['source'],
                'limit' => (int) ($data['limit'] ?? HomeSection::LIMIT_DEFAULT),
                'category_id' => $data['source'] === 'category' ? (int) $data['category_id'] : null,
                'product_ids' => $data['source'] === 'hand_picked'
                    ? array_values(array_unique(array_map('intval', $data['product_ids'] ?? [])))
                    : [],
            ],
            HomeSection::TYPE_CATEGORIES => [
                'category_ids' => array_values(array_unique(array_map('intval', $data['category_ids'] ?? []))),
            ],
            HomeSection::TYPE_BRANDS => [
                'brand_ids' => array_values(array_unique(array_map('intval', $data['brand_ids'] ?? []))),
            ],
            // The same rule as every rich text field: raw HTML only for an
            // admin allowed to write code, the allow-list for everyone else.
            HomeSection::TYPE_TEXT => [
                'body' => RichText::writerMayUseRawHtml() ? $data['body'] : (string) RichText::sanitize($data['body']),
            ],
            default => [],
        };
    }

    private function sliderRules(?HomeSection $section): array
    {
        // Images the section already holds pass even if the library has
        // since stopped listing them, as other image fields allow.
        $held = $section instanceof HomeSection
            ? array_values(array_filter(array_column((array) $section->setting('slides', []), 'image'), 'is_string'))
            : [];

        return [
            'slides' => ['required', 'array', 'min:1', 'max:'.HomeSection::SLIDES_MAX],
            'slides.*' => ['array:image,heading,text,link,button'],
            'slides.*.image' => ['required', 'string', 'max:255', new MediaImage($held)],
            'slides.*.heading' => ['nullable', 'string', 'max:120'],
            'slides.*.text' => ['nullable', 'string', 'max:300'],
            'slides.*.link' => ['nullable', 'string', 'max:2048', $this->linkRule()],
            'slides.*.button' => ['nullable', 'string', 'max:40'],
        ];
    }

    private function productRules(): array
    {
        return [
            'source' => ['required', 'string', Rule::in(array_keys(HomeSection::SOURCES))],
            'limit' => ['required', 'integer', 'min:'.HomeSection::LIMIT_MIN, 'max:'.HomeSection::LIMIT_MAX],
            // The form sends every source's fields; only the chosen source's are checked and kept.
            'category_id' => ['exclude_unless:source,category', 'required', 'integer', 'exists:categories,id'],
            'product_ids' => ['exclude_unless:source,hand_picked', 'required', 'array', 'max:'.HomeSection::PICKS_MAX],
            'product_ids.*' => ['exclude_unless:source,hand_picked', 'integer', 'distinct', 'exists:products,id'],
        ];
    }

    private function categoryRules(): array
    {
        return [
            'category_ids' => ['nullable', 'array', 'max:'.HomeSection::PICKS_MAX],
            'category_ids.*' => ['integer', 'distinct', 'exists:categories,id'],
        ];
    }

    private function linkRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value !== null && $value !== '' && ! HomePage::isSafeLink($value)) {
                $fail('Enter a path on this store starting with / (such as /sale), or a full address starting with https://.');
            }
        };
    }

    private function brandRules(): array
    {
        return [
            'brand_ids' => ['nullable', 'array', 'max:'.HomeSection::PICKS_MAX],
            'brand_ids.*' => ['integer', 'distinct', 'exists:brands,id'],
        ];
    }
}
