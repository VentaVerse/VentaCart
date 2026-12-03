{{-- The fields a menu item needs, by kind. Shared by Add an item and the item page; the parent's
     vMenuItemFields holds the chosen kind in `kind`, and the fields for other kinds hide. Choosing
     a category, page or store page fills an empty label with its name. --}}
@props(['item' => null, 'categories' => [], 'pages' => [], 'system' => [], 'types' => []])
@php
    $cfg = $item?->config ?? [];
    $p = $item ? 'f-item-' : 'f-add-';
    $categoryOptions = collect($categories)->mapWithKeys(fn ($c) => [$c['id'] => $c['label']])->all();
    $pageOptions = collect($pages)->mapWithKeys(fn ($pg) => [$pg->id => $pg->title])->all();
    $systemOptions = collect($system)->map(fn ($s) => $s['label'])->all();
    $onOff = ['no' => 'Off', 'yes' => 'On'];
    $accent = (string) old('accent', $cfg['accent'] ?? '');
@endphp
<div class="stack mitem">
    <div class="grid grid--2">
        <x-ui.select name="type" :id="$p.'type'" label="Kind" required :options="$types" :value="$item?->type ?? 'category'" x-model="kind" />
        <div x-show="kind !== 'separator'">
            <x-ui.input name="label" :id="$p.'label'" label="Label" required maxlength="255" :value="$item?->label" x-ref="label" />
        </div>
    </div>

    <div class="stack" x-show="kind === 'category'" x-cloak>
        <x-ui.select name="category_id" :id="$p.'category'" label="Category" :options="$categoryOptions" :value="$item?->category_id" placeholder="Choose a category" x-on:change="fillLabel($event)" />
        <div class="grid grid--2">
            <x-ui.select name="dropdown" :id="$p.'dropdown'" label="Dropdown" :options="['subcategories' => 'Subcategories', 'none' => 'None']" :value="$cfg['dropdown'] ?? 'subcategories'" />
            <x-ui.select name="depth" :id="$p.'depth'" label="Levels shown" :options="[1 => '1', 2 => '2', 3 => '3']" :value="(string) ($cfg['depth'] ?? 2)" />
            <x-ui.select name="mega" :id="$p.'mega'" label="Mega menu" :options="$onOff" :value="$cfg['mega'] ?? 'no'"
                help="Subcategories in columns with room for a banner and a brands column." />
            <x-ui.select name="brands" :id="$p.'brands'" label="Brands column" :options="$onOff" :value="$cfg['brands'] ?? 'no'" />
        </div>
        <x-media-picker name="banner" :value="old('banner', $cfg['banner'] ?? '')" root="banners" kind="banners" label="Mega menu banner" />
        <x-ui.input name="banner_url" :id="$p.'banner-url'" label="Banner link" mono maxlength="500" :value="$cfg['banner_url'] ?? ''"
            help="Where the banner leads: a path such as /sale, or a full https:// address." />
    </div>

    <div x-show="kind === 'page'" x-cloak>
        <x-ui.select name="page_id" :id="$p.'page'" label="Page" :options="$pageOptions" :value="$item?->page_id" placeholder="Choose a page" x-on:change="fillLabel($event)" />
    </div>

    <div x-show="kind === 'custom'" x-cloak>
        <x-ui.input name="url" :id="$p.'url'" label="Link" mono maxlength="255" placeholder="/sale" :value="$item?->url"
            help="A path such as /sale, or a full https:// address." />
    </div>

    <div x-show="kind === 'system'" x-cloak>
        <x-ui.select name="system_page" :id="$p.'system'" label="Store page" :options="$systemOptions" :value="$cfg['page'] ?? ''" x-on:change="fillLabel($event)" />
    </div>

    <div x-show="kind === 'html'" x-cloak>
        {{-- Printed on the storefront unescaped, so only a super admin may change it. Anyone else
             sees it read-only rather than meeting a refusal after saving. --}}
        @php $htmlError = $errors->first('html') ?: null; @endphp
        @can(\App\Support\AdminPermissions::STOREFRONT_CODE)
            <x-ui.field :for="$p.'html'" label="HTML" :error="$htmlError" :error-id="$p.'html-error'">
                <textarea class="input textarea mono" id="{{ $p }}html" name="html" rows="6">{{ old('html', $cfg['html'] ?? '') }}</textarea>
            </x-ui.field>
        @else
            <x-ui.field :for="$p.'html'" label="HTML" :error="$htmlError" :error-id="$p.'html-error'">
                <textarea class="input textarea mono" id="{{ $p }}html" name="html" rows="6" readonly>{{ $cfg['html'] ?? '' }}</textarea>
            </x-ui.field>
            <p class="note note--under">Only a super admin can change custom HTML.</p>
        @endcan
    </div>

    <div class="grid grid--2 mitem__look" x-show="kind !== 'separator' && kind !== 'title'">
        @php $accentError = $errors->first('accent') ?: null; @endphp
        <x-ui.field :for="$p.'accent'" label="Accent color" help="A color of its own for this item, such as a red Sale." :error="$accentError" :error-id="$p.'accent-error'">
            <span class="swatchrow" x-data="{ accent: @js($accent) }">
                <input type="color" value="{{ $accent ?: '#C0873A' }}" class="swatch" :class="{ 'is-empty': !/^#[0-9a-fA-F]{6}$/.test(accent) }"
                       aria-label="Pick an accent color" x-effect="if (/^#[0-9a-fA-F]{6}$/.test(accent)) $el.value = accent.toLowerCase()"
                       @input="accent = $event.target.value.toUpperCase()">
                <input type="text" class="input mono swatchrow__hex" id="{{ $p }}accent" name="accent" x-model="accent" value="{{ $accent }}" maxlength="7" placeholder="None"
                       @if ($accentError) aria-invalid="true" aria-describedby="{{ $p }}accent-error" @endif>
                <x-ui.button variant="ghost" size="row" x-show="accent !== ''" x-on:click="accent = ''">Clear</x-ui.button>
            </span>
        </x-ui.field>
        <div class="mitem__switch">
            <x-ui.switch name="new_tab" :id="$p.'new-tab'" label="Open in a new tab" :checked="(bool) $item?->new_tab" />
        </div>
    </div>
</div>
