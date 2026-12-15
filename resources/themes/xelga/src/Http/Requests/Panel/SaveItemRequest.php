<?php

namespace Themes\Xelga\Http\Requests\Panel;

use Illuminate\Contracts\Validation\Validator;
use Themes\Xelga\Http\Requests\EditorRequest;
use Themes\Xelga\Panel\ItemSettings;
use Themes\Xelga\Panel\PanelItems;
use Themes\Xelga\Panel\PanelTypes;

/**
 * Saving one panel item (new or changed): a name no other item of the type
 * has, and settings the type's checks accept (see ItemSettings).
 */
class SaveItemRequest extends EditorRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:40'],
            'settings' => ['present', 'array'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Enter a name',
            'name.max' => 'Use 40 characters or fewer',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $type = (string) $this->route('type');
            $type = PanelTypes::get($type) !== null ? $type : null;
            if ($type === null) {
                $v->errors()->add('type', 'This kind of item does not exist.');

                return;
            }
            $id = $this->route('id');
            $own = $id !== null ? (int) $id : null;
            $name = trim((string) $this->input('name'));
            if ($name !== '' && ! $v->errors()->has('name') && app(PanelItems::class)->nameTaken($type, $name, $own)) {
                $v->errors()->add('name', 'Another ' . PanelTypes::get($type)['one'] . ' is already called ' . $name);
            }
            [, $errors] = app(ItemSettings::class)->clean($type, $this->input('settings'), $own);
            foreach ($errors as $key => $message) {
                $v->errors()->add($key, $message);
            }
        });
    }

    /** @return array{0: string, 1: array} the trimmed name and the clean settings */
    public function item(): array
    {
        $id = $this->route('id');
        [$settings] = app(ItemSettings::class)->clean((string) $this->route('type'), $this->input('settings'), $id !== null ? (int) $id : null);

        return [trim((string) $this->input('name')), $settings];
    }
}
