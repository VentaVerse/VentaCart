{{-- The palette is a dialog holding a combobox. Both halves are stated:
     the panel is the dialog (named, focus-holding, Escape-closing), and
     the input owns the result list through aria-activedescendant, so
     Down and Up move the selection without moving focus off the field
     the person is still typing into. --}}
<div x-data="vPalette(@js(array_merge(\App\Support\AdminNav::paletteEntries(Auth::user()), \App\Support\SettingsNav::paletteEntries(Auth::user()))), @js(route('admin.palette.search')))"
     x-show="open" x-cloak
     x-on:keydown.escape.window="open = false"
     class="palette">
    <div class="palette__scrim" @click="open = false" aria-hidden="true"></div>
    <div class="palette__panel"
         x-dialog="open" tabindex="-1"
         role="dialog" aria-modal="true" aria-label="Command palette">
        <div class="palette__search">
            <x-admin.icon name="search" />
            <input x-ref="input" x-model="q" @input="search()" data-v-dialog-initial
                   @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="go()"
                   type="text" placeholder="Jump to a page, or search products, orders, customers&hellip;"
                   aria-label="Search the admin"
                   role="combobox" aria-expanded="true" aria-controls="palette-results" aria-autocomplete="list"
                   :aria-activedescendant="results.length ? 'palette-option-' + selected : null"
                   class="palette__input">
        </div>
        <ul id="palette-results" role="listbox" aria-label="Results" class="palette__results">
            <template x-for="(r, i) in results" :key="i">
                <li role="option" :id="'palette-option-' + i" :aria-selected="selected === i">
                    <a :href="r.url" @mouseenter="selected = i" tabindex="-1"
                       class="palette__item" :class="selected === i && 'is-active'">
                        <span x-text="r.label"></span>
                        <span class="palette__sub" x-text="r.sub"></span>
                    </a>
                </li>
            </template>
            <li x-show="results.length === 0" class="palette__empty">Nothing matches.</li>
        </ul>
    </div>
</div>
