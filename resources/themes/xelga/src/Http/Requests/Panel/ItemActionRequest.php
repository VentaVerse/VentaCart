<?php

namespace Themes\Xelga\Http\Requests\Panel;

use Themes\Xelga\Http\Requests\EditorRequest;

/** Duplicating or deleting a panel item: nothing to send but the address. */
class ItemActionRequest extends EditorRequest
{
    public function rules(): array
    {
        return [];
    }
}
