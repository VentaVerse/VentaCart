{{-- Shipping: the rate chain in the order checkout runs it, each method a row of the extensions
     list (its place in the chain, its name, what it does and its current setup, its status, and
     the same main button and row menu as the Extensions list), with Fulfillment last as the
     courier hub. A matching free shipping rule replaces every paid method below it. Under the
     list, the rate tester runs the whole chain for an address and cart, as checkout would. --}}
@php
    $tones = ['success' => 'good', 'warning' => 'warn', 'danger' => 'bad', 'neutral' => 'neutral'];
    $rateTest = session('rate_test');
@endphp
<x-admin.page title="Shipping" line="The rate chain in the order checkout runs it. A matching free shipping rule replaces every paid method below it." :styles="['resources/css/pages/settings.css']">
    @if ($noMethodEnabled)
        <x-slot:banners>
            <x-ui.banner state="warn" data-no-shipping-method><strong>No shipping method is enabled.</strong> The storefront cannot check out until a method below is turned back on or a free shipping rule is active.</x-ui.banner>
        </x-slot:banners>
    @endif

    <x-ui.table caption="Shipping methods" class="ex-list ship-chain" data-shipping>
        <x-slot:head>
            <tr>
                <th class="ship-step"><span class="sr-only">Order</span></th>
                <th>Method</th>
                <th class="hide-phone ex-col-state">Status</th>
                <th class="ex-col-act"><span class="sr-only">Actions</span></th>
            </tr>
        </x-slot:head>
        @foreach ($chain as $i => $module)
            @php $badge = $tones[$module['state_tone'] ?? 'neutral'] ?? 'neutral'; @endphp
            <tr data-extension="{{ $module['name'] }}" @class(['is-off' => in_array($module['state'], ['disabled', 'not_installed'], true)])>
                <td class="ship-step">
                    @if ($module['name'] === 'courier-fulfillment')
                        <span class="ship-step__mark" aria-hidden="true"><x-ui.icon name="truck" /></span>
                    @else
                        <span class="ship-step__mark mono">{{ $i + 1 }}</span>
                    @endif
                </td>
                <td class="who ex-who">
                    @if ($module['configure'])
                        <a class="rowlink" href="{{ $module['configure'] }}">{{ $module['title'] }}</a>
                    @else
                        <span class="ex-name">{{ $module['title'] }}</span>
                    @endif
                    @if (filled($module['description'] ?? null))
                        <span class="who__sub ex-desc">{{ $module['description'] }}</span>
                    @endif
                    @if (filled($module['summary'] ?? null))
                        <span class="who__sub" data-summary>{{ $module['summary'] }}</span>
                    @endif
                    <span class="ex-phone ex-phone-badge"><x-ui.badge :state="$badge">{{ $module['state_label'] }}</x-ui.badge></span>
                </td>
                <td class="hide-phone ex-col-state"><x-ui.badge :state="$badge">{{ $module['state_label'] }}</x-ui.badge></td>
                <td class="ex-col-act">@include('admin.extensions.partials.row-actions')</td>
            </tr>
        @endforeach
    </x-ui.table>

    <section class="sheet ship-tester" aria-labelledby="rate-tester-title">
        <div class="sheet__head">
            <h2 class="sheet__title" id="rate-tester-title">Rate tester</h2>
        </div>
        <p class="note ship-tester__line">Runs the whole chain for an address and cart, exactly as checkout would.</p>
        <form action="{{ route('admin.shipping-settings.test') }}" method="POST"
              x-data="rateTester({
                  providers: @js($addressProviders),
                  zonesUrl: @js(route('admin.address.zones')),
                  initial: {
                      country_id: '{{ old('country_id', $rateTest['input']['country_id'] ?? $defaultCountryId) }}',
                      state: @js(old('province', $rateTest['input']['province'] ?? 'Metro Manila')),
                      city: @js(old('city', $rateTest['input']['city'] ?? 'Quezon City')),
                      district: @js(old('district', $rateTest['input']['district'] ?? '')),
                      barangay: @js(old('barangay', $rateTest['input']['barangay'] ?? '')),
                  },
              })" x-init="init()">
            @csrf
            <div class="grid grid--3">
                <div class="field">
                    <span class="label"><label for="rt-country">Country</label><span class="req" aria-hidden="true">*</span></span>
                    <select id="rt-country" name="country_id" x-model="addr.country_id" @change="onCountry()" class="select">
                        @foreach ($countries as $country)
                            <option value="{{ $country->id }}">{{ $country->name }}</option>
                        @endforeach
                    </select>
                </div>
                {{-- The storefront's own address cascade, for a country that has one. --}}
                <div class="field" x-show="dd.hasProvider">
                    <span class="label"><label for="rt-province">Province</label></span>
                    <select id="rt-province" name="province" x-model="addr.state" @change="onProvince()" class="select">
                        <option value="">Select province</option>
                        <template x-for="p in (dd.provinces || [])" :key="p.id"><option :value="p.name" x-text="p.name"></option></template>
                    </select>
                </div>
                <div class="field" x-show="dd.hasProvider && (dd.cities || []).length > 0">
                    <span class="label"><label for="rt-city">City or municipality</label></span>
                    <select id="rt-city" name="city" x-model="addr.city" @change="onCity()" class="select">
                        <option value="">Select city</option>
                        <template x-for="c in (dd.cities || [])" :key="c.id"><option :value="c.name" x-text="c.name"></option></template>
                    </select>
                </div>
                <div class="field" x-show="dd.hasProvider && (dd.districts || []).length > 0">
                    <span class="label"><label for="rt-district">District</label></span>
                    <select id="rt-district" name="district" x-model="addr.district" @change="onDistrict()" class="select">
                        <option value="">Select district</option>
                        <template x-for="d in (dd.districts || [])" :key="d.id"><option :value="d.name" x-text="d.name"></option></template>
                    </select>
                </div>
                <div class="field" x-show="dd.hasProvider && (dd.barangays || []).length > 0">
                    <span class="label"><label for="rt-barangay">Barangay</label></span>
                    <select id="rt-barangay" name="barangay" x-model="addr.barangay" class="select">
                        <option value="">Select barangay</option>
                        <template x-for="b in (dd.barangays || [])" :key="b.id"><option :value="b.name" x-text="b.name"></option></template>
                    </select>
                </div>
                {{-- Any other country: its zones as a select, or free text, and the city as text. --}}
                <div class="field" x-show="!dd.hasProvider && addr.country_id">
                    <span class="label"><label for="rt-state">State or province</label></span>
                    <template x-if="(dd.zones || []).length > 0">
                        <select id="rt-state" name="province" x-model="addr.state" class="select">
                            <option value="">Select state or province</option>
                            <template x-for="z in (dd.zones || [])" :key="z.id"><option :value="z.name" x-text="z.name"></option></template>
                        </select>
                    </template>
                    <template x-if="(dd.zones || []).length === 0">
                        <input id="rt-state" type="text" name="province" x-model="addr.state" class="input">
                    </template>
                </div>
                <div class="field" x-show="!dd.hasProvider && addr.country_id">
                    <span class="label"><label for="rt-city-text">City</label></span>
                    <input id="rt-city-text" type="text" name="city" x-model="addr.city" class="input">
                </div>
                <x-ui.input name="postcode" label="Postcode" mono :value="$rateTest['input']['postcode'] ?? ''" id="rt-postcode" />
                {{-- Guests are the default group, so only real groups are offered, Default first. --}}
                <x-ui.select name="customer_group_id" label="Customer group" id="rt-group"
                    :options="$customerGroups->pluck('name', 'id')->all()" :value="$rateTest['input']['customer_group_id'] ?? $defaultGroupId" />
                <x-ui.input name="weight" type="number" label="Weight (kg)" required step="0.01" min="0.01" max="1000" mono num id="rt-weight"
                    :value="$rateTest['input']['weight'] ?? '1.5'" />
                <x-ui.input name="subtotal" type="number" label="Subtotal" required step="0.01" min="0" mono num id="rt-subtotal"
                    :value="$rateTest['input']['subtotal'] ?? '2500'" />
                <x-ui.input name="quantity" type="number" label="Quantity" min="1" max="999" mono num id="rt-quantity"
                    :value="$rateTest['input']['quantity'] ?? ''" />
            </div>
            <div class="form-acts ship-tester__acts">
                <x-ui.button type="submit" variant="primary">Test rates</x-ui.button>
            </div>
        </form>

        @if ($rateTest)
            <div class="ship-tester__result" data-rate-result>
                <p class="note">{{ $rateTest['explanation'] }}</p>
                @if ($rateTest['quotes'])
                    <div class="tscroll">
                        <table class="table">
                            <caption class="sr-only">Rates</caption>
                            <thead>
                                <tr><th>Method</th><th>Service type</th><th class="num">Cost</th><th><span class="sr-only">Result</span></th></tr>
                            </thead>
                            <tbody>
                                @foreach ($rateTest['quotes'] as $quote)
                                    <tr>
                                        <td>{{ $quote['name'] }}</td>
                                        <td><span class="rowsub">{{ $quote['service_type'] === 'free_shipping' ? 'Free shipping' : ($quote['service_type'] ?? '-') }}</span></td>
                                        <td class="num"><span class="mono">{{ store_money($quote['service_type'] === 'free_shipping' ? 0 : ($quote['cost'] ?? 0)) }}</span></td>
                                        <td>
                                            @if ($quote['key'] === $rateTest['winner'])
                                                <x-ui.badge state="good">Winner</x-ui.badge>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif
    </section>
@push('scripts')
<script>
    // The storefront's own deep-address cascade (the same provider manifest
    // checkout uses), simplified to one address for the rate tester.
    function rateTester(cfg) {
        return {
            providers: cfg.providers,
            addr: { country_id: cfg.initial.country_id, state: cfg.initial.state, city: cfg.initial.city, district: cfg.initial.district, barangay: cfg.initial.barangay },
            dd: { zones: [], provinces: [], cities: [], districts: [], barangays: [], hasProvider: false },

            async syncSelect(prop) {
                const saved = this.addr[prop];
                if (!saved) return;
                this.addr[prop] = '';
                await this.$nextTick();
                this.addr[prop] = saved;
            },

            async onCountry(preserve) {
                if (!preserve) { this.addr.state = ''; this.addr.city = ''; this.addr.district = ''; this.addr.barangay = ''; }
                Object.assign(this.dd, { zones: [], provinces: [], cities: [], districts: [], barangays: [], hasProvider: false });
                if (!this.addr.country_id) return;

                const provider = this.providers[this.addr.country_id];
                if (provider) {
                    this.dd.hasProvider = true;
                    const rootField = provider.fields.find(f => !f.paramFrom);
                    if (rootField) {
                        this.dd.provinces = await (await fetch(rootField.endpoint)).json();
                        if (preserve && this.addr.state) {
                            await this.$nextTick();
                            await this.syncSelect('state');
                            await this.onProvince(true);
                        }
                    }
                } else {
                    this.dd.zones = await (await fetch(cfg.zonesUrl + '?country_id=' + this.addr.country_id)).json();
                    if (preserve && this.addr.state) { await this.$nextTick(); await this.syncSelect('state'); }
                }
            },

            async onProvince(preserve) {
                if (!preserve) { this.addr.city = ''; this.addr.district = ''; this.addr.barangay = ''; }
                Object.assign(this.dd, { cities: [], districts: [], barangays: [] });
                const province = (this.dd.provinces || []).find(p => p.name === this.addr.state);
                const provider = this.providers[this.addr.country_id];
                const cityField = provider?.fields.find(f => f.key === 'city');
                if (!province || !cityField) return;
                this.dd.cities = await (await fetch(cityField.endpoint + '?' + cityField.paramName + '=' + province.id)).json();
                if (preserve && this.addr.city) { await this.$nextTick(); await this.syncSelect('city'); await this.onCity(true); }
            },

            async onCity(preserve) {
                if (!preserve) { this.addr.district = ''; this.addr.barangay = ''; }
                Object.assign(this.dd, { districts: [], barangays: [] });
                const city = (this.dd.cities || []).find(c => c.name === this.addr.city);
                const provider = this.providers[this.addr.country_id];
                if (!city || !provider) return;
                const distField = provider.fields.find(f => f.key === 'district');
                if (distField) {
                    this.dd.districts = await (await fetch(distField.endpoint + '?' + distField.paramName + '=' + city.id)).json();
                    if (this.dd.districts.length > 0) {
                        if (preserve && this.addr.district) { await this.$nextTick(); await this.syncSelect('district'); await this.onDistrict(true); }
                        return;
                    }
                }
                const brgyField = provider.fields.find(f => f.key === 'barangay');
                if (brgyField) {
                    this.dd.barangays = await (await fetch(brgyField.endpoint + '?' + brgyField.paramName + '=' + city.id)).json();
                    if (preserve && this.addr.barangay) { await this.$nextTick(); await this.syncSelect('barangay'); }
                }
            },

            async onDistrict(preserve) {
                if (!preserve) { this.addr.barangay = ''; }
                this.dd.barangays = [];
                const district = (this.dd.districts || []).find(d => d.name === this.addr.district);
                const provider = this.providers[this.addr.country_id];
                const brgyField = provider?.fields.find(f => f.key === 'barangay');
                if (!district || !brgyField) return;
                this.dd.barangays = await (await fetch(brgyField.endpoint + '?' + brgyField.paramName + '=' + district.id)).json();
                if (preserve && this.addr.barangay) { await this.$nextTick(); await this.syncSelect('barangay'); }
            },

            init() {
                if (this.addr.country_id) { this.onCountry(true); }
            },
        };
    }
</script>
@endpush
</x-admin.page>
