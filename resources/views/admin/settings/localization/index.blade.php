{{-- Localization, in the settings pane, in three tabs (the open one is in the address, ?tab=):
     - Countries: every country with its codes, sort and zone count, and its on switch; a search
       narrows the list as you type. The switches save together from the header. Edit opens one
       shared editor for the country's name, codes and sort.
     - Zones: the zones of one country (chosen above the list), each with its code and on switch,
       saved together; Edit opens one shared editor, Delete asks first. A short form adds a zone.
     - Geo zones: each geo zone with its description, entry count and sort, and its on switch,
       saved together; its name opens its page, and Delete asks first. A short form adds one.
     Each tab's switches are their own form, with its own header Save that shows only while that
     form has changes. The country list holds every country, so its rows carry no script of
     their own: one editor serves them all and the dimmed state of a switched-off row is drawn
     by CSS. --}}
@php
    $tabs = ['countries' => 'Countries', 'zones' => 'Zones', 'geo-zones' => 'Geo zones'];
    $open = array_key_exists($tab, $tabs) ? $tab : 'countries';
    $enabledCount = $countries->where('is_active', true)->count();
    $list = route('admin.localization.index');
@endphp
<x-admin.settings-shell active="localization" line="The countries and zones the store ships to, and the geo zones that scope rates and rules.">
    <x-slot:actions>
        <x-ui.button type="submit" variant="primary" form="countries-form" class="tab-save">Save</x-ui.button>
        @if ($zones->isNotEmpty())
            <x-ui.button type="submit" variant="primary" form="zones-form" class="tab-save">Save</x-ui.button>
        @endif
        @if ($geoZones->isNotEmpty())
            <x-ui.button type="submit" variant="primary" form="geo-zones-form" class="tab-save">Save</x-ui.button>
        @endif
    </x-slot:actions>

    <div class="set-wide" x-data="{ edit: { url: '', name: '', iso2: '', iso3: '', phone: '', sort: 0, code: '', active: true } }">
        <div class="tabs" role="tablist" aria-label="Localization sections" data-tabs="tab">
            @foreach ($tabs as $key => $label)
                <button type="button" class="tab" role="tab" id="loc-tab-{{ $key }}" aria-controls="loc-panel-{{ $key }}" data-tab="{{ $key }}"
                    aria-selected="{{ $key === $open ? 'true' : 'false' }}" tabindex="{{ $key === $open ? '0' : '-1' }}">{{ $label }}</button>
            @endforeach
        </div>

        {{-- Countries --}}
        <div role="tabpanel" id="loc-panel-countries" aria-labelledby="loc-tab-countries" @if ($open !== 'countries') hidden @endif
            x-data="{ q: '', enabled: {{ $enabledCount }},
                recount() { this.enabled = this.$root.querySelectorAll('input[name$=\'[is_active]\'][type=checkbox]:checked').length; } }">
            <div class="ltools">
                <label class="lsearch">
                    <span class="sr-only">Search countries</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" x-model="q" placeholder="Country name or code" maxlength="100" autocomplete="off">
                </label>
                <span class="ltools__count"><span class="mono" x-text="enabled">{{ $enabledCount }}</span> of {{ number_format($countries->count()) }} on</span>
            </div>
            <x-ui.form id="countries-form" mode="supplied" method="PUT" :action="route('admin.localization.update-all-countries')">
                <x-ui.table caption="Countries" :rows="false" class="table-countries">
                    <x-slot:head>
                        <tr>
                            <th>Country</th>
                            <th class="hide-phone col-code">ISO2</th>
                            <th class="hide-phone col-code">ISO3</th>
                            <th class="hide-phone col-code">Phone</th>
                            <th class="hide-phone num col-sort">Sort</th>
                            <th class="num col-count">Zones</th>
                            <th class="col-status">On</th>
                            <th class="col-menu"><span class="sr-only">Actions</span></th>
                        </tr>
                    </x-slot:head>
                    @foreach ($countries as $country)
                        @php
                            $countryEdit = [
                                'url' => route('admin.localization.update-country', $country),
                                'name' => $country->name,
                                'iso2' => $country->iso2,
                                'iso3' => $country->iso3,
                                'phone' => $country->phone_code,
                                'sort' => $country->sort_order,
                            ];
                        @endphp
                        <tr data-country="{{ $country->iso2 }}"
                            x-show="!q || @js(mb_strtolower($country->name)).includes(q.toLowerCase()) || @js(strtolower($country->iso2)).includes(q.toLowerCase())">
                            <td>{{ $country->name }}</td>
                            <td class="hide-phone col-code"><span class="mono">{{ $country->iso2 }}</span></td>
                            <td class="hide-phone col-code"><span class="mono">{{ $country->iso3 }}</span></td>
                            <td class="hide-phone col-code"><span class="mono">{{ $country->phone_code ? '+'.$country->phone_code : '' }}</span></td>
                            <td class="hide-phone num col-sort"><span class="mono">{{ $country->sort_order }}</span></td>
                            <td class="num"><span class="mono">{{ number_format($country->zones_count) }}</span></td>
                            <td class="col-status">
                                <label class="switch">
                                    <input type="hidden" name="rows[{{ $country->id }}][is_active]" value="0">
                                    <input type="checkbox" role="switch" name="rows[{{ $country->id }}][is_active]" value="1" @checked($country->is_active)
                                        x-on:change="recount()" aria-label="{{ $country->name }} enabled">
                                    <span class="switch__track" aria-hidden="true"></span>
                                </label>
                            </td>
                            <td class="col-menu">
                                <button type="button" class="btn btn--ghost btn--row btn--icon rowmenu" aria-label="Edit {{ $country->name }}"
                                    data-open="country-editor" x-on:click="edit = @js($countryEdit)"><x-ui.icon name="pencil" /></button>
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
            </x-ui.form>
        </div>

        {{-- Zones --}}
        <div role="tabpanel" id="loc-panel-zones" aria-labelledby="loc-tab-zones" @if ($open !== 'zones') hidden @endif>
            <div class="ltools">
                <label class="lfilter">
                    <span class="sr-only">Country whose zones are listed</span>
                    <select class="select" x-on:change="window.location.href = @js($list.'?tab=zones&country=') + encodeURIComponent($event.target.value)">
                        @foreach ($countryList as $code => $name)
                            <option value="{{ $code }}" @selected($selectedCountry === $code)>{{ $name }}</option>
                        @endforeach
                    </select>
                </label>
                <span class="ltools__count"><span class="mono">{{ number_format($zones->count()) }}</span> {{ \Illuminate\Support\Str::plural('zone', $zones->count()) }}</span>
            </div>
            @if ($zones->isEmpty())
                <section class="sheet" aria-label="Zones">
                    <x-ui.empty icon="list" title="No zones for this country" line="Add the first one below." />
                </section>
            @else
                <x-ui.form id="zones-form" mode="supplied" method="PUT" :action="route('admin.localization.update-all-zones')">
                    <input type="hidden" name="country" value="{{ $selectedCountry }}">
                    <x-ui.table caption="Zones" :rows="false" class="table-zones">
                        <x-slot:head>
                            <tr>
                                <th>Zone</th>
                                <th class="col-code">Code</th>
                                <th class="col-status">On</th>
                                <th class="col-menu"><span class="sr-only">Actions</span></th>
                            </tr>
                        </x-slot:head>
                        @foreach ($zones as $zone)
                            @php
                                $zoneEdit = [
                                    'url' => route('admin.localization.update-zone', $zone),
                                    'name' => $zone->name,
                                    'code' => $zone->code,
                                    'active' => (bool) $zone->is_active,
                                ];
                            @endphp
                            <tr data-zone="{{ $zone->id }}">
                                <td>{{ $zone->name }}</td>
                                <td class="col-code"><span class="mono">{{ $zone->code }}</span></td>
                                <td class="col-status">
                                    <label class="switch">
                                        <input type="hidden" name="rows[{{ $zone->id }}][is_active]" value="0">
                                        <input type="checkbox" role="switch" name="rows[{{ $zone->id }}][is_active]" value="1" @checked($zone->is_active) aria-label="{{ $zone->name }} enabled">
                                        <span class="switch__track" aria-hidden="true"></span>
                                    </label>
                                </td>
                                <td class="col-menu">
                                    <x-ui.row-menu :label="'Actions for '.$zone->name" :id="'zone-menu-'.$zone->id">
                                        <x-ui.menu-item icon="pencil" data-open="zone-editor" x-on:click="edit = {{ \Illuminate\Support\Js::from($zoneEdit) }}">Edit</x-ui.menu-item>
                                        <hr class="menu__sep">
                                        <x-ui.menu-item icon="trash" type="submit" danger :form="'zone-delete-'.$zone->id"
                                            :data-confirm="'Delete '.$zone->name.'?'"
                                            data-confirm-text="Addresses already using it keep their text; new addresses lose the option. This cannot be undone."
                                            data-confirm-label="Delete">Delete</x-ui.menu-item>
                                    </x-ui.row-menu>
                                </td>
                            </tr>
                        @endforeach
                    </x-ui.table>
                </x-ui.form>
            @endif

            <x-ui.form id="zone-add-form" mode="beside" :action="route('admin.localization.store-zone')" save-label="Add zone" save-variant="secondary" autocomplete="off" class="set-add">
                <input type="hidden" name="country_id" value="{{ $selectedCountry }}">
                <x-ui.settings-sheet title="Add zone" id="zone-add-title">
                    <x-ui.input name="name" id="add-zone-name" label="Name" required maxlength="255" />
                    <x-ui.input name="code" id="add-zone-code" label="Code" maxlength="10" mono />
                </x-ui.settings-sheet>
            </x-ui.form>
        </div>

        {{-- Geo zones --}}
        <div role="tabpanel" id="loc-panel-geo-zones" aria-labelledby="loc-tab-geo-zones" @if ($open !== 'geo-zones') hidden @endif>
            @if ($geoZones->isEmpty())
                <section class="sheet" aria-label="Geo zones">
                    <x-ui.empty icon="pin" title="No geo zones yet" line="Shipping rates and payment rules scope themselves to geo zones." />
                </section>
            @else
                <x-ui.form id="geo-zones-form" mode="supplied" method="PUT" :action="route('admin.localization.update-all-geo-zones')">
                    <x-ui.table caption="Geo zones" :rows="false" class="table-geo-zones">
                        <x-slot:head>
                            <tr>
                                <th>Geo zone</th>
                                <th class="num col-count">Entries</th>
                                <th class="hide-phone num col-sort">Sort</th>
                                <th class="col-status">On</th>
                                <th class="col-menu"><span class="sr-only">Actions</span></th>
                            </tr>
                        </x-slot:head>
                        @foreach ($geoZones as $gz)
                            @php $gzEdit = route('admin.localization.edit-geo-zone', $gz); @endphp
                            <tr data-geo-zone="{{ $gz->id }}">
                                <td class="who">
                                    <a class="rowlink" href="{{ $gzEdit }}">{{ $gz->name }}</a>
                                    @if (filled($gz->description))<span class="who__desc">{{ $gz->description }}</span>@endif
                                </td>
                                <td class="num"><span class="mono">{{ number_format($gz->entries_count) }}</span></td>
                                <td class="hide-phone num col-sort"><span class="mono">{{ $gz->sort_order }}</span></td>
                                <td class="col-status">
                                    <label class="switch">
                                        <input type="hidden" name="rows[{{ $gz->id }}][is_active]" value="0">
                                        <input type="checkbox" role="switch" name="rows[{{ $gz->id }}][is_active]" value="1" @checked($gz->is_active) aria-label="{{ $gz->name }} enabled">
                                        <span class="switch__track" aria-hidden="true"></span>
                                    </label>
                                </td>
                                <td class="col-menu">
                                    <x-ui.row-menu :label="'Actions for '.$gz->name" :id="'geo-zone-menu-'.$gz->id">
                                        <x-ui.menu-item icon="pencil" :href="$gzEdit">Edit</x-ui.menu-item>
                                        <hr class="menu__sep">
                                        <x-ui.menu-item icon="trash" type="submit" danger :form="'geo-zone-delete-'.$gz->id"
                                            :data-confirm="'Delete '.$gz->name.'?'"
                                            data-confirm-text="Shipping rates linked to it lose their zone reference. This cannot be undone."
                                            data-confirm-label="Delete">Delete</x-ui.menu-item>
                                    </x-ui.row-menu>
                                </td>
                            </tr>
                        @endforeach
                    </x-ui.table>
                </x-ui.form>
            @endif

            <x-ui.form id="geo-zone-add-form" mode="beside" :action="route('admin.localization.store-geo-zone')" save-label="Add geo zone" save-variant="secondary" autocomplete="off" class="set-add">
                <x-ui.settings-sheet title="Add geo zone" id="geo-zone-add-title" line="Its countries and zones are added on its own page next.">
                    <x-ui.input name="name" id="add-geo-zone-name" label="Name" required maxlength="255" />
                    <x-ui.input name="description" id="add-geo-zone-description" label="Description" maxlength="255" />
                </x-ui.settings-sheet>
            </x-ui.form>
        </div>

        {{-- The shared editors, filled from the row whose Edit was pressed. --}}
        <x-ui.modal id="country-editor" title="Edit country">
            <form method="POST" id="country-edit-form" x-bind:action="edit.url" class="loc-edit">
                @csrf
                @method('PUT')
                <div class="field">
                    <span class="label"><label for="country-edit-name">Name</label><span class="req" aria-hidden="true">*</span></span>
                    <input class="input" type="text" id="country-edit-name" name="name" x-model="edit.name" required maxlength="255">
                </div>
                <div class="grid loc-edit__codes">
                    <div class="field">
                        <span class="label"><label for="country-edit-iso2">ISO2</label><span class="req" aria-hidden="true">*</span></span>
                        <input class="input mono" type="text" id="country-edit-iso2" name="iso2" x-model="edit.iso2" required maxlength="2" placeholder="US">
                    </div>
                    <div class="field">
                        <span class="label"><label for="country-edit-iso3">ISO3</label><span class="req" aria-hidden="true">*</span></span>
                        <input class="input mono" type="text" id="country-edit-iso3" name="iso3" x-model="edit.iso3" required maxlength="3" placeholder="USA">
                    </div>
                    <div class="field">
                        <span class="label"><label for="country-edit-phone">Phone code</label></span>
                        <input class="input mono" type="text" id="country-edit-phone" name="phone_code" x-model="edit.phone" maxlength="10" placeholder="1">
                    </div>
                    <div class="field">
                        <span class="label"><label for="country-edit-sort">Sort order</label></span>
                        <input class="input mono" type="number" id="country-edit-sort" name="sort_order" x-model="edit.sort">
                    </div>
                </div>
            </form>
            <x-slot:foot>
                <x-ui.button data-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" form="country-edit-form">Save</x-ui.button>
            </x-slot:foot>
        </x-ui.modal>

        <x-ui.modal id="zone-editor" title="Edit zone">
            <form method="POST" id="zone-edit-form" x-bind:action="edit.url" class="loc-edit">
                @csrf
                @method('PUT')
                <input type="hidden" name="is_active" x-bind:value="edit.active ? '1' : '0'">
                <div class="field">
                    <span class="label"><label for="zone-edit-name">Name</label><span class="req" aria-hidden="true">*</span></span>
                    <input class="input" type="text" id="zone-edit-name" name="name" x-model="edit.name" required maxlength="255">
                </div>
                <div class="field">
                    <span class="label"><label for="zone-edit-code">Code</label></span>
                    <input class="input mono" type="text" id="zone-edit-code" name="code" x-model="edit.code" maxlength="10">
                </div>
            </form>
            <x-slot:foot>
                <x-ui.button data-close>Cancel</x-ui.button>
                <x-ui.button type="submit" variant="primary" form="zone-edit-form">Save</x-ui.button>
            </x-slot:foot>
        </x-ui.modal>
    </div>

    {{-- The row menus' delete forms, outside the tables' forms. --}}
    @foreach ($zones as $zone)
        <form id="zone-delete-{{ $zone->id }}" method="POST" action="{{ route('admin.localization.destroy-zone', $zone) }}" hidden>
            @csrf
            @method('DELETE')
        </form>
    @endforeach
    @foreach ($geoZones as $gz)
        <form id="geo-zone-delete-{{ $gz->id }}" method="POST" action="{{ route('admin.localization.destroy-geo-zone', $gz) }}" hidden>
            @csrf
            @method('DELETE')
        </form>
    @endforeach
</x-admin.settings-shell>
