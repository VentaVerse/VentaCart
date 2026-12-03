{{-- One pickup address, for adding one ($address new) and for one on file. A record in the
     Fulfillment settings pane, under a link back to the list: Save in the header and the save
     bar, Delete in the header's overflow menu while another address is left. The region levels
     cascade from the store's address lists; the country is fixed, since every courier this
     module books with collects in one country. --}}
@php
    $editing = $address->exists;
    $formId = 'pickup-address-form';
    $list = route('admin.fulfillment.pickup-addresses.index');
    $heading = $editing ? $address->label : 'New pickup address';
    $saveLabel = $editing ? 'Save' : 'Create address';
    $action = $editing
        ? route('admin.fulfillment.pickup-addresses.update', $address)
        : route('admin.fulfillment.pickup-addresses.store');
    $failed = $errors->any();

    // The cascade's starting state: old() first so a failed save keeps every dropdown where it
    // was left, then the record, then empty.
    $cascade = [
        'levels' => $levels,
        'values' => collect($levels)
            ->mapWithKeys(fn ($level) => [
                $level['key'] => (string) old($level['key'], $address->{$level['key']} ?? ''),
            ])
            ->all(),
    ];
@endphp
<x-courier-fulfillment::space :title="$heading" active="pickup-addresses" :heading="$heading" :back="['Pickup Addresses', $list]">
    @if ($country)
        <x-slot:actions>
            @if ($editing && ! $defaultLocked)
                <x-ui.row-menu :label="'More actions for '.$address->label" id="pickup-more">
                    <form method="POST" action="{{ route('admin.fulfillment.pickup-addresses.destroy', $address) }}">
                        @csrf
                        @method('DELETE')
                        <x-ui.menu-item icon="trash" type="submit" danger
                            :data-confirm="'Delete '.$address->label.'?'"
                            :data-confirm-text="$address->is_default ? 'The oldest remaining address becomes the default.' : 'Bookings already made keep the address they left from.'"
                            data-confirm-label="Delete">Delete</x-ui.menu-item>
                    </form>
                </x-ui.row-menu>
            @endif
            <x-ui.save-actions :form="$formId" :save-label="$saveLabel" />
        </x-slot:actions>
        <x-slot:savebar>
            <x-ui.savebar :form="$formId" :cancel="$editing ? null : $list" :save-label="$saveLabel" />
        </x-slot:savebar>
    @endif

    @if (! $country)
        <x-ui.banner state="warn" data-country-missing>
            <strong>Nothing can be saved.</strong> {{ $countryMissingMessage }}
            <x-slot:action>
                <x-ui.button size="row" :href="route('admin.localization.index')">Localization</x-ui.button>
            </x-slot:action>
        </x-ui.banner>
    @else
        @if ($failed)
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        @endif
        <form id="{{ $formId }}" method="POST" action="{{ $action }}" novalidate autocomplete="off"
              data-save-mode="page" @if ($failed) data-start-dirty @endif>
            @csrf
            @if ($editing)
                @method('PUT')
            @endif

            <div x-data="pickupAddressCascade(@js($cascade))">
                <x-ui.settings-sheet title="Address">
                    <x-ui.input name="label" label="Name" required maxlength="100" placeholder="Main warehouse" :value="$address->label" />
                    {{-- Fixed, and a real foreign key underneath: the country is stamped on the
                         server, so nothing is posted from here. --}}
                    <x-ui.field for="country_display" label="Country" :help="'Every courier this module books with collects in '.$country->name.'.'">
                        <p id="country_display" class="fq-fixed">{{ $country->name }}</p>
                    </x-ui.field>
                    @foreach ($levels as $level)
                        @php $levelError = $errors->first($level['key']) ?: null; @endphp
                        <div class="field" x-show="isVisible('{{ $level['key'] }}')">
                            <span class="label"><label for="pa-{{ $level['key'] }}">{{ $level['label'] }}</label>@if ($level['required'])<span class="req" aria-hidden="true">*</span>@endif</span>
                            <select id="pa-{{ $level['key'] }}" name="{{ $level['key'] }}" class="select" @if ($levelError) aria-invalid="true" @endif
                                x-model="values.{{ $level['key'] }}"
                                x-on:change="onFieldChange('{{ $level['key'] }}')"
                                x-bind:disabled="loading['{{ $level['key'] }}']">
                                <option value="">{{ $level['required'] ? 'Choose' : 'None' }}</option>
                                <template x-for="option in options['{{ $level['key'] }}']" :key="option.id">
                                    <option :value="option.name" x-text="option.name"></option>
                                </template>
                            </select>
                            @if ($levelError)
                                <p class="field__error"><x-ui.icon name="alert" />{{ $levelError }}</p>
                            @endif
                        </div>
                    @endforeach
                    <x-ui.input name="address_1" label="Address" required maxlength="500" placeholder="Unit, street, building" :value="$address->address_1" />
                    <x-ui.input name="postcode" label="Postal code" required maxlength="32" inputmode="numeric" mono :value="$address->postcode" />
                </x-ui.settings-sheet>
            </div>

            <x-ui.settings-sheet title="Contact" line="Who the rider calls at pickup.">
                <x-ui.input name="contact_name" label="Contact name" required maxlength="150" :value="$address->contact_name" />
                <x-ui.input name="contact_phone" label="Mobile number" required maxlength="30" inputmode="tel" placeholder="09170000000" mono :value="$address->contact_phone" />
            </x-ui.settings-sheet>

            {{-- With one address on file there is no choice: it holds the default either way,
                 so the state is stated rather than offered as a control that changes nothing. --}}
            <x-ui.settings-sheet title="Default">
                @if ($defaultLocked)
                    <div class="set-sheet__row"><span>Parcels leave from here</span><x-ui.badge state="good">Default</x-ui.badge></div>
                @else
                    <x-ui.switch name="is_default" label="Parcels leave from here unless another address is picked at booking" :checked="(bool) $address->is_default" />
                @endif
            </x-ui.settings-sheet>
        </form>
    @endif

    @push('scripts')
    <script>
        /**
         * The deep-address cascade, driven entirely by the level manifest the
         * controller built from config('localization.deep_address'). It is the
         * storefront address form's own logic, kept field-for-field:
         * same paramFrom contract, same "walk the parent list in reverse so
         * the finer parent wins" rule, same restore-on-load pass. Only the
         * endpoint differs, and only because the admin has its own
         * authenticated route over the same service.
         *
         * syncSelect is load-bearing, not decoration: Alpine's x-model on a
         * <select> does not re-apply itself when x-for adds the options
         * asynchronously, so a saved value would render as a blank dropdown.
         * Save, clear, wait a tick, restore.
         */
        function pickupAddressCascade(config) {
            return {
                levels: config.levels,
                values: config.values,
                options: {},
                loading: {},

                init() {
                    this.levels.forEach((level) => {
                        this.options[level.key] = [];
                        this.loading[level.key] = false;
                    });

                    const root = this.levels.find((level) => !level.paramFrom);
                    if (root) {
                        // Once the saved values are restored, they count as loaded, so the save
                        // bar does not rise on a page nobody touched.
                        this.loadLevel(root, true).then(() => this.$nextTick(() => {
                            this.levels.forEach((level) => {
                                this.$el.dispatchEvent(new CustomEvent('ui:rebase', { bubbles: true, detail: { name: level.key } }));
                            });
                        }));
                    }
                },

                // A conditional level (PH districts exist for Manila only)
                // shows only once it has something to offer.
                isVisible(key) {
                    const level = this.levels.find((l) => l.key === key);
                    if (!level || !level.conditional) return true;
                    return (this.options[key] || []).length > 0;
                },

                async syncSelect(key) {
                    const saved = this.values[key];
                    if (!saved) return;
                    this.values[key] = '';
                    await this.$nextTick();
                    this.values[key] = saved;
                },

                async onFieldChange(key, clear = true) {
                    const index = this.levels.findIndex((level) => level.key === key);

                    if (clear) {
                        for (let i = index + 1; i < this.levels.length; i++) {
                            const downstream = this.levels[i];
                            this.values[downstream.key] = '';
                            this.options[downstream.key] = [];
                        }
                    }

                    if (!this.values[key]) return;

                    for (const level of this.levels) {
                        if (!level.paramFrom) continue;
                        if (!level.paramFrom.split('|').includes(key)) continue;
                        await this.loadLevel(level, !clear);
                    }
                },

                async loadLevel(level, restore = false) {
                    let url = level.endpoint;

                    if (level.paramFrom) {
                        const parentId = this.parentIdFor(level);
                        if (!parentId) return;
                        url = `${level.endpoint}?${level.paramName}=${encodeURIComponent(parentId)}`;
                    }

                    this.loading[level.key] = true;
                    try {
                        const response = await fetch(url, { headers: { 'Accept': 'application/json' } });
                        this.options[level.key] = await response.json();
                        if (restore && this.values[level.key]) {
                            await this.$nextTick();
                            await this.syncSelect(level.key);
                            await this.onFieldChange(level.key, false);
                        }
                    } catch (e) {
                        this.options[level.key] = [];
                    } finally {
                        this.loading[level.key] = false;
                    }
                },

                // Reverse order so the finer parent wins: a PH barangay hangs
                // off its district when one was chosen, off the city otherwise.
                parentIdFor(level) {
                    const sources = level.paramFrom.split('|');
                    for (const source of [...sources].reverse()) {
                        const value = this.values[source];
                        if (!value) continue;
                        const match = (this.options[source] || []).find((option) => option.name === value);
                        if (match) return match.id;
                    }
                    return null;
                },
            };
        }
    </script>
    @endpush
</x-courier-fulfillment::space>
