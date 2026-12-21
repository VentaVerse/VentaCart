<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Settings > API, Keys tab: making and deleting the keys other programs call
 * the store's API with. The page itself is the `api` settings section.
 */
class ApiKeyController extends Controller
{
    /**
     * Mint a key and show it once.
     *
     * The secret is flashed rather than stored, because only its hash is kept:
     * there is no second chance to read it and the screen has to say so.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:60'],
            'abilities' => ['sometimes', 'array'],
        ]);

        $abilities = ApiKey::clean((array) ($data['abilities'] ?? []));

        // A key permitted nothing can do nothing, and would look like a
        // working key in the list. Refuse it rather than issue a decoration.
        if ($abilities === []) {
            return $this->keysTab()->withInput()->with('error', 'Choose at least one permission for this key.');
        }

        [$key, $secret] = ApiKey::issue($data['label'], $abilities);

        return $this->keysTab()
            ->with('success', 'API key created. Copy it now, it will not be shown again.')
            ->with('new_api_key', $secret)
            ->with('new_api_key_label', $key->label);
    }

    public function destroy(ApiKey $apiKey): RedirectResponse
    {
        $label = $apiKey->label;
        $apiKey->delete();

        return $this->keysTab()->with('success', "API key \"{$label}\" deleted. Anything using it will stop working immediately.");
    }

    private function keysTab(): RedirectResponse
    {
        return redirect()->route('admin.settings.section', ['section' => 'api']);
    }
}
