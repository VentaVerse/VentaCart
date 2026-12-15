{{-- Branding: the store's logo, browser icon and accent color. Each mark is chosen from the
     media library (or, for the browser icon, uploaded as an ICO or SVG file) and saved through the
     store identity
     endpoint, which keeps its own copy of the file. Removing one happens in place, with no page
     load, so a choice made for the other mark is not lost. The accent color is a hex code with a
     color picker beside it; the picker only fills in the code, which is what is saved. --}}
@php
    $formId = 'branding-form';
    $storeName = \App\Support\StoreIdentity::name();
    $marks = [
        [
            'key' => 'logo', 'label' => 'Logo', 'title' => 'Logo',
            'help' => 'A PNG, JPG or WebP image, up to '.\App\Support\IdentityAsset::LOGO_MAX_KB.' KB.',
            'pick' => ['png', 'jpg', 'jpeg', 'webp'], 'upload' => null,
            'url' => \App\Support\StoreIdentity::logoUrl(),
        ],
        [
            'key' => 'favicon', 'label' => 'Browser icon', 'title' => 'Browser icon',
            'help' => 'A square PNG from the library, or an ICO or SVG file, up to '.\App\Support\IdentityAsset::FAVICON_MAX_KB.' KB.',
            'pick' => ['png'], 'upload' => 'image/svg+xml,image/x-icon,image/vnd.microsoft.icon,.ico,.svg',
            'url' => \App\Support\StoreIdentity::faviconUrl(),
        ],
    ];
    $accentError = $errors->first('accent_color') ?: null;
    $accent = old('accent_color', \App\Support\StoreIdentity::accentColor());
@endphp
<x-admin.settings-shell active="branding">
    <x-slot:actions><x-ui.save-actions :form="$formId" /></x-slot:actions>

    <x-ui.form :id="$formId" :action="route('admin.settings.identity.update')" enctype="multipart/form-data" autocomplete="off">
        @foreach ($marks as $mark)
            <x-ui.settings-sheet :title="$mark['title']" :id="'sheet-'.$mark['key']">
                <div class="set-sheet__row set-mark"
                     x-data="{ url: @js($mark['url']), arm: false, busy: false,
                        async remove() {
                            if (!this.arm) { this.arm = true; setTimeout(() => this.arm = false, 4000); return; }
                            this.busy = true;
                            const r = await vPost(@js(route('admin.settings.identity.remove', $mark['key'])));
                            if (r.ok) { this.url = null; }
                            this.busy = false; this.arm = false;
                        } }">
                    <span class="set-mark__now">
                        <span class="set-mark__pic" :class="!url && 'is-empty'">
                            <template x-if="url"><img :src="url" alt="{{ $storeName }} {{ strtolower($mark['label']) }}"></template>
                            <template x-if="!url"><span>None set</span></template>
                        </span>
                        <span class="set-mark__what">Saved {{ strtolower($mark['label']) }}</span>
                    </span>
                    <template x-if="url">
                        <button type="button" class="btn btn--row" :class="arm ? 'btn--danger-confirm' : 'btn--ghost'" :disabled="busy" @click="remove()"
                            aria-label="Remove {{ strtolower($mark['label']) }}" x-text="arm ? 'Really remove?' : 'Remove'">Remove</button>
                    </template>
                </div>
                <div class="set-sheet__pad">
                    <x-media-picker :name="$mark['key'].'_media'" :kind="$mark['key']" root="media" :accept="$mark['pick']" trigger="Choose from library" />
                    @error($mark['key'].'_media')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                    @if ($mark['upload'] !== null)
                        <label class="label" for="f-{{ $mark['key'] }}-file">Or upload an ICO or SVG file</label>
                        <input type="file" id="f-{{ $mark['key'] }}-file" name="{{ $mark['key'] }}" accept="{{ $mark['upload'] }}" class="set-mark__file">
                        @error($mark['key'])<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                    @endif
                    <p class="note">{{ $mark['help'] }}</p>
                </div>
            </x-ui.settings-sheet>
        @endforeach

        <x-ui.settings-sheet title="Accent color" id="sheet-accent" line="The color the storefront uses for buttons, links and highlights.">
            <div class="set-sheet__pad">
                <x-ui.field for="f-accent-color" label="Accent color" :error="$accentError" error-id="f-accent-color-error">
                    <span class="set-accent">
                        <input type="color" class="set-accent__swatch" value="{{ preg_match('/^#[0-9a-fA-F]{6}$/', (string) $accent) ? strtolower($accent) : \App\Support\StoreIdentity::DEFAULT_ACCENT_COLOR }}"
                            aria-label="Pick the accent color" data-dirty-ignore x-data
                            @input="const hex = document.getElementById('f-accent-color'); hex.value = $el.value.toLowerCase(); hex.dispatchEvent(new Event('input', { bubbles: true }))">
                        <input type="text" class="input mono set-accent__hex" id="f-accent-color" name="accent_color" value="{{ $accent }}"
                            maxlength="7" placeholder="{{ \App\Support\StoreIdentity::DEFAULT_ACCENT_COLOR }}" spellcheck="false" x-data
                            @input="if (/^#[0-9a-fA-F]{6}$/.test($el.value)) $el.previousElementSibling.value = $el.value.toLowerCase()"
                            @if ($accentError) aria-invalid="true" aria-describedby="f-accent-color-error" @endif>
                    </span>
                </x-ui.field>
                <p class="note">A hex code such as {{ \App\Support\StoreIdentity::DEFAULT_ACCENT_COLOR }}. Leave it blank for the default.</p>
            </div>
        </x-ui.settings-sheet>
    </x-ui.form>
</x-admin.settings-shell>
