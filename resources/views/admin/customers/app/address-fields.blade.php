{{-- The store's address fields on the customer's address page: the name, the country chosen from
     the store's list, then the place. A country with an address provider (the Philippines, say)
     picks Province, City, District and Barangay from its lists, each list loaded from the one
     above; another country picks a State from its zones, or types it, and types the City. The
     telephone shows the country's dialling code and takes digits only. The lists are worked by
     resources/js/admin/customer-address.js (customerAddress).

     Exactly one control posts each of state and city at any time: the others are disabled, from
     the first paint, so the page's unsaved-changes check sees the same fields before and after
     the lists load. --}}
@php
    $countries = \App\Models\Country::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'phone_code']);
    $providers = app(\App\Services\AddressProviderRegistry::class)->toFrontendManifest();
    $countryId = (string) old('country_id', $address?->country_id ?? '');
    $hasProvider = $countryId !== '' && isset($providers[(int) $countryId]);
    $start = [
        'country_id' => $countryId,
        'state' => (string) old('state', $address?->state ?? ''),
        'city' => (string) old('city', $address?->city ?? ''),
        'district' => (string) old('district', $address?->district ?? ''),
        'barangay' => (string) old('barangay', $address?->barangay ?? ''),
        'telephone' => (string) old('telephone', $address?->telephone ?? ''),
    ];
    $setup = [
        'start' => $start,
        'providers' => $providers,
        'phoneCodes' => $countries->pluck('phone_code', 'id')->all(),
        'zonesUrl' => route('admin.address.zones'),
    ];
    $error = fn (string $key): ?string => $errors->first($key) ?: null;
@endphp
<div class="grid grid--2 cform" x-data="customerAddress({{ \Illuminate\Support\Js::from($setup) }})">
    <x-ui.input name="first_name" label="First name" :value="$address?->first_name ?? $customer->first_name" maxlength="255" autocomplete="off" />
    <x-ui.input name="last_name" label="Last name" :value="$address?->last_name ?? $customer->last_name" maxlength="255" autocomplete="off" />

    <x-ui.field for="f-country" label="Country" :error="$error('country_id')" error-id="f-country-error">
        <select class="select" id="f-country" name="country_id" x-model="address.country_id" x-on:change="countryChanged()">
            <option value="">Select country</option>
            @foreach ($countries as $country)
                <option value="{{ $country->id }}" @selected($countryId === (string) $country->id)>{{ $country->name }}</option>
            @endforeach
        </select>
    </x-ui.field>

    {{-- State: the provider's provinces, the country's zones, or typed. --}}
    <x-ui.field for="f-state" label="Province" :error="$error('state')" error-id="f-state-error" x-show="lists.hasProvider">
        <select class="select" id="f-state" name="state" x-model="address.state" x-on:change="provinceChanged()"
            x-bind:disabled="!lists.hasProvider" @disabled(! $hasProvider)>
            <option value="">Select province</option>
            <template x-for="item in lists.provinces" :key="item.id"><option :value="item.name" x-text="item.name"></option></template>
        </select>
    </x-ui.field>
    <x-ui.field for="f-state-zone" label="State or province" :error="$error('state')" error-id="f-state-zone-error"
        x-show="!lists.hasProvider && address.country_id">
        <select class="select" id="f-state-zone" name="state" x-model="address.state" x-show="lists.zones.length > 0"
            x-bind:disabled="lists.hasProvider || lists.zones.length === 0" disabled>
            <option value="">Select state or province</option>
            <template x-for="item in lists.zones" :key="item.id"><option :value="item.name" x-text="item.name"></option></template>
        </select>
        <input class="input" type="text" name="state" maxlength="255" autocomplete="off" x-model="address.state" x-show="lists.zones.length === 0"
            x-bind:disabled="lists.hasProvider || lists.zones.length > 0" @disabled($hasProvider) value="{{ $start['state'] }}">
    </x-ui.field>

    {{-- City: the province's cities, or typed. --}}
    <x-ui.field for="f-city" label="City or municipality" :error="$error('city')" error-id="f-city-error"
        x-show="lists.hasProvider && lists.cities.length > 0">
        <select class="select" id="f-city" name="city" x-model="address.city" x-on:change="cityChanged()"
            x-bind:disabled="!lists.hasProvider" @disabled(! $hasProvider)>
            <option value="">Select city</option>
            <template x-for="item in lists.cities" :key="item.id"><option :value="item.name" x-text="item.name"></option></template>
        </select>
    </x-ui.field>
    <x-ui.field for="f-city-text" label="City" :error="$error('city')" error-id="f-city-text-error"
        x-show="!lists.hasProvider && address.country_id">
        <input class="input" type="text" id="f-city-text" name="city" maxlength="255" autocomplete="off" x-model="address.city"
            x-bind:disabled="lists.hasProvider" @disabled($hasProvider) value="{{ $start['city'] }}">
    </x-ui.field>

    <x-ui.field for="f-district" label="District" :error="$error('district')" error-id="f-district-error"
        x-show="lists.hasProvider && lists.districts.length > 0">
        <select class="select" id="f-district" name="district" x-model="address.district" x-on:change="districtChanged()">
            <option value="">Select district</option>
            <template x-for="item in lists.districts" :key="item.id"><option :value="item.name" x-text="item.name"></option></template>
        </select>
    </x-ui.field>
    <x-ui.field for="f-barangay" label="Barangay" :error="$error('barangay')" error-id="f-barangay-error"
        x-show="lists.hasProvider && lists.barangays.length > 0">
        <select class="select" id="f-barangay" name="barangay" x-model="address.barangay">
            <option value="">Select barangay</option>
            <template x-for="item in lists.barangays" :key="item.id"><option :value="item.name" x-text="item.name"></option></template>
        </select>
    </x-ui.field>

    <div class="span-all">
        <x-ui.input name="address_1" label="Address" :value="$address?->address_1" autocomplete="off" help="House or unit number, street and building." />
    </div>
    <x-ui.input name="postcode" label="Postcode" mono :value="$address?->postcode" maxlength="16" autocomplete="off" />
    <x-ui.field for="f-telephone" label="Telephone" :error="$error('telephone')" error-id="f-telephone-error">
        <div class="affix">
            <span class="affix__part mono" aria-hidden="true" x-text="dialCode()">{{ $countryId !== '' ? '+'.($setup['phoneCodes'][(int) $countryId] ?? '') : '' }}</span>
            <input class="input mono" type="tel" id="f-telephone" name="telephone" maxlength="32" inputmode="numeric" autocomplete="off"
                x-model="address.telephone" x-on:input="digitsOnly($event)" value="{{ $start['telephone'] }}">
        </div>
    </x-ui.field>
</div>
