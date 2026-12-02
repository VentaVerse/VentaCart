{{-- One geo zone, in the settings pane: its name, sort, description and on switch, then its
     entries (each a country, optionally narrowed to one of its zones), all in one form saved from
     the header or the save bar. Naming the zone and choosing its entries are one piece of work,
     so they are one save. A country's zones are fetched when it is chosen. --}}
@php
    $formId = 'geo-zone-form';
    $list = route('admin.localization.index', ['tab' => 'geo-zones']);
@endphp
<x-admin.settings-shell :title="$geoZone->name" active="localization" :heading="$geoZone->name"
    line="One save commits the whole page: the zone and its entries together." :back="['Geo zones', $list]">
    <x-slot:actions>
        <x-ui.row-menu :label="'More actions for '.$geoZone->name" id="geo-zone-more">
            <x-ui.menu-item icon="trash" type="submit" danger form="geo-zone-delete"
                :data-confirm="'Delete '.$geoZone->name.'?'"
                data-confirm-text="Shipping rates linked to it lose their zone reference. This cannot be undone."
                data-confirm-label="Delete">Delete</x-ui.menu-item>
        </x-ui.row-menu>
        <x-ui.save-actions :form="$formId" />
    </x-slot:actions>
    <x-slot:savebar>
        <x-ui.savebar :form="$formId" />
    </x-slot:savebar>
    @if ($errors->any())
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <x-ui.form :id="$formId" mode="page" method="PUT" :action="route('admin.localization.update-geo-zone', $geoZone)" autocomplete="off">
        <div x-data="geoZoneEntries(@js(old('entries') !== null ? collect(old('entries'))->values() : $entries))">
            <x-ui.settings-sheet title="Zone" id="geo-zone-title">
                <x-ui.input name="name" id="geo-zone-name" label="Name" :value="$geoZone->name" required maxlength="255" />
                <x-ui.input name="sort_order" id="geo-zone-sort" type="number" label="Sort order" :value="$geoZone->sort_order" min="0" mono />
                <x-ui.input name="description" id="geo-zone-description" label="Description" :value="$geoZone->description" maxlength="255" />
                <x-ui.switch name="is_active" id="geo-zone-active" label="Enabled" :checked="(bool) $geoZone->is_active" />
            </x-ui.settings-sheet>

            <x-ui.settings-sheet title="Entries" id="geo-zone-entries-title" line="An entry is one country, optionally narrowed to one of its zones.">
                <x-slot:tools>
                    <x-ui.button size="row" icon="plus" x-on:click="add()">Add entry</x-ui.button>
                </x-slot:tools>
                <template x-for="(entry, idx) in entries" :key="entry.uid">
                    <div class="set-sheet__row gz-entry">
                        <input type="hidden" x-bind:name="'entries[' + idx + '][country_id]'" x-bind:value="entry.country_id || ''">
                        <input type="hidden" x-bind:name="'entries[' + idx + '][zone_id]'" x-bind:value="entry.zone_id || ''">
                        <select class="select select--row" aria-label="Country" x-on:change="setCountry(idx, $event.target.value)">
                            <option value="">Choose a country</option>
                            @foreach ($countries as $c)
                                <option value="{{ $c->id }}" x-bind:selected="entry.country_id == {{ $c->id }}">{{ $c->name }}</option>
                            @endforeach
                        </select>
                        <select class="select select--row" aria-label="Zone or state"
                            x-bind:disabled="!entry.zones || entry.zones.length === 0"
                            x-on:change="entry.zone_id = $event.target.value || null; touch()">
                            <option value="">All zones</option>
                            <template x-for="z in (entry.zones || [])" :key="z.id">
                                <option x-bind:value="z.id" x-bind:selected="entry.zone_id == z.id" x-text="z.name"></option>
                            </template>
                        </select>
                        <x-ui.button size="row" variant="danger" icon="x" label="Remove entry" x-on:click="remove(idx)" />
                    </div>
                </template>
                <div class="set-sheet__pad" x-show="entries.length === 0">
                    <p class="note">No entries yet. This zone matches no address until an entry names a country.</p>
                </div>
            </x-ui.settings-sheet>
        </div>
    </x-ui.form>

    <form id="geo-zone-delete" method="POST" action="{{ route('admin.localization.destroy-geo-zone', $geoZone) }}" hidden>
        @csrf
        @method('DELETE')
    </form>

    @push('scripts')
        <script>
            document.addEventListener('alpine:init', () => {
                Alpine.data('geoZoneEntries', (initial) => ({
                    entries: initial.map((e, i) => ({ ...e, uid: 'e' + i, zones: [] })),
                    _uid: initial.length,

                    init() {
                        this.entries.forEach((entry, idx) => {
                            if (entry.country_id) this.loadZones(idx, entry.country_id, entry.zone_id);
                        });
                    },

                    // The entries' hidden fields change without an input event, so the form is
                    // told once they have been drawn; the save bar and the leave guard follow.
                    touch() {
                        this.$nextTick(() => this.$root.closest('form')?.dispatchEvent(new Event('input', { bubbles: true })));
                    },

                    add() {
                        this.entries.push({ uid: 'e' + (++this._uid), country_id: null, zone_id: null, zones: [] });
                        this.touch();
                    },

                    remove(idx) {
                        this.entries.splice(idx, 1);
                        this.touch();
                    },

                    async setCountry(idx, countryId) {
                        this.entries[idx].country_id = countryId || null;
                        this.entries[idx].zone_id = null;
                        this.entries[idx].zones = [];
                        this.touch();
                        if (countryId) await this.loadZones(idx, countryId, null);
                    },

                    async loadZones(idx, countryId, preselect) {
                        try {
                            const res = await fetch(@js(route('admin.address.zones')) + '?country_id=' + encodeURIComponent(countryId));
                            if (!res.ok) throw new Error(res.status);
                            this.entries[idx].zones = await res.json();
                            if (preselect) this.$nextTick(() => { this.entries[idx].zone_id = preselect; });
                        } catch (e) {
                            // Say so instead of silently leaving an empty select.
                            Alpine.store('toasts').push('Could not load zones for that country. Check the connection and retry.', 'bad');
                        }
                    },
                }));
            });
        </script>
    @endpush
</x-admin.settings-shell>
