{{-- The Shipping and Billing cards of the order form's side: the shipping address with the
     shipping method, then the billing address. The shipping address is the one every order needs: shipping methods are quoted for
     it and couriers deliver to it, so the billing address follows it and is the same unless the
     order bills elsewhere.

     A country with an address provider picks its province, city, district and barangay from
     lists; any other country takes a state (from the country's zones when it has them) and a
     city as text. Both sets are always on the page and the hidden set still posts, so each name
     keeps its place: the provider's field first, the plain one after it. --}}
@foreach (['shipping', 'billing'] as $kind)
    @php
        $m = $kind;
        $d = $kind.'Dropdowns';
        $p = $kind.'_';
        $isBilling = $kind === 'billing';
        // A billing field is only checked by the browser while the order bills elsewhere.
        $when = $isBilling ? 'differentBilling && ' : '';
        $on = $isBilling ? 'onBilling' : 'onShipping';
    @endphp
    <section class="sheet card" aria-labelledby="order-form-{{ $kind }}-title" data-panel="{{ $kind }}">
        <div class="sheet__head"><h2 class="sheet__title" id="order-form-{{ $kind }}-title">{{ $isBilling ? 'Billing' : 'Shipping' }}</h2></div>
        @if ($isBilling)
            <label class="checkline">
                <input class="check" type="checkbox" :checked="!differentBilling" @change="differentBilling = !$event.target.checked">
                <span>Same as shipping</span>
            </label>
        @else
            <div class="field oaddr__pick" x-show="customerAddresses.length > 0">
                <span class="label"><label for="f-customer-address">Fill from the customer's addresses</label></span>
                <select class="select" id="f-customer-address" @change="loadCustomerAddress($event.target.value)">
                    <option value="">Choose an address</option>
                    <template x-for="a in customerAddresses" :key="a.id">
                        <option :value="a.id" x-text="a.label"></option>
                    </template>
                </select>
            </div>
        @endif
        <div class="oaddr" @if ($isBilling) x-show="differentBilling" @endif>
            <x-ui.field :for="'f-'.$p.'first-name'" label="First name" :error="$errors->first($p.'first_name') ?: null" :error-id="'f-'.$p.'first-name-error'">
                <input class="input" type="text" id="f-{{ $p }}first-name" name="{{ $p }}first_name" x-model="{{ $m }}.first_name" autocomplete="off">
            </x-ui.field>
            <x-ui.field :for="'f-'.$p.'last-name'" label="Last name" :error="$errors->first($p.'last_name') ?: null" :error-id="'f-'.$p.'last-name-error'">
                <input class="input" type="text" id="f-{{ $p }}last-name" name="{{ $p }}last_name" x-model="{{ $m }}.last_name" autocomplete="off">
            </x-ui.field>
            <x-ui.field :for="'f-'.$p.'country'" label="Country" :error="$errors->first($p.'country_id') ?: null" :error-id="'f-'.$p.'country-error'">
                <select class="select" id="f-{{ $p }}country" name="{{ $p }}country_id" x-model="{{ $m }}.country_id" @change="{{ $on }}CountryChange()">
                    <option value="">Choose a country</option>
                    @foreach ($countries as $country)
                        <option value="{{ $country->id }}">{{ $country->name }}</option>
                    @endforeach
                </select>
            </x-ui.field>
            {{-- The provider's lists. --}}
            <div x-show="{{ $d }}.hasProvider">
                <x-ui.field :for="'f-'.$p.'province'" label="Province" :error="$errors->first($p.'state') ?: null" :error-id="'f-'.$p.'province-error'">
                    <select class="select" id="f-{{ $p }}province" name="{{ $p }}state" x-model="{{ $m }}.state" @change="{{ $on }}ProvinceChange()">
                        <option value="">Choose a province</option>
                        <template x-for="o in ({{ $d }}.provinces || [])" :key="o.id">
                            <option :value="o.name" x-text="o.name"></option>
                        </template>
                    </select>
                </x-ui.field>
            </div>
            <div x-show="{{ $d }}.hasProvider && ({{ $d }}.cities || []).length > 0">
                <x-ui.field :for="'f-'.$p.'city-pick'" label="City or municipality" :error="$errors->first($p.'city') ?: null" :error-id="'f-'.$p.'city-pick-error'">
                    <select class="select" id="f-{{ $p }}city-pick" name="{{ $p }}city" x-model="{{ $m }}.city" @change="{{ $on }}CityChange()">
                        <option value="">Choose a city</option>
                        <template x-for="o in ({{ $d }}.cities || [])" :key="o.id">
                            <option :value="o.name" x-text="o.name"></option>
                        </template>
                    </select>
                </x-ui.field>
            </div>
            <div x-show="{{ $d }}.hasProvider && ({{ $d }}.districts || []).length > 0">
                <x-ui.field :for="'f-'.$p.'district'" label="District" required :error="$errors->first($p.'district') ?: null" :error-id="'f-'.$p.'district-error'">
                    <select class="select" id="f-{{ $p }}district" name="{{ $p }}district" x-model="{{ $m }}.district"
                        :required="{{ $when }}{{ $d }}.hasProvider && ({{ $d }}.districts || []).length > 0" @change="{{ $on }}DistrictChange()">
                        <option value="">Choose a district</option>
                        <template x-for="o in ({{ $d }}.districts || [])" :key="o.id">
                            <option :value="o.name" x-text="o.name"></option>
                        </template>
                    </select>
                </x-ui.field>
            </div>
            <div x-show="{{ $d }}.hasProvider && ({{ $d }}.barangays || []).length > 0">
                <x-ui.field :for="'f-'.$p.'barangay'" label="Barangay" required :error="$errors->first($p.'barangay') ?: null" :error-id="'f-'.$p.'barangay-error'">
                    <select class="select" id="f-{{ $p }}barangay" name="{{ $p }}barangay" x-model="{{ $m }}.barangay"
                        :required="{{ $when }}{{ $d }}.hasProvider && ({{ $d }}.barangays || []).length > 0">
                        <option value="">Choose a barangay</option>
                        <template x-for="o in ({{ $d }}.barangays || [])" :key="o.id">
                            <option :value="o.name" x-text="o.name"></option>
                        </template>
                    </select>
                </x-ui.field>
            </div>
            {{-- Any other country: the state, from the country's zones when it has them, and the city as text. --}}
            <div x-show="!{{ $d }}.hasProvider && {{ $m }}.country_id">
                <x-ui.field :for="'f-'.$p.'state'" label="State or province" :error="$errors->first($p.'state') ?: null" :error-id="'f-'.$p.'state-error'">
                    <template x-if="({{ $d }}.zones || []).length > 0">
                        <select class="select" id="f-{{ $p }}state" name="{{ $p }}state" x-model="{{ $m }}.state" @if (! $isBilling) @change="$nextTick(() => refreshMethods())" @endif>
                            <option value="">Choose a state or province</option>
                            <template x-for="z in ({{ $d }}.zones || [])" :key="z.id">
                                <option :value="z.name" x-text="z.name"></option>
                            </template>
                        </select>
                    </template>
                    <template x-if="({{ $d }}.zones || []).length === 0">
                        <input class="input" type="text" id="f-{{ $p }}state" name="{{ $p }}state" x-model="{{ $m }}.state" autocomplete="off" @if (! $isBilling) @change="$nextTick(() => refreshMethods())" @endif>
                    </template>
                </x-ui.field>
            </div>
            <div x-show="!{{ $d }}.hasProvider && {{ $m }}.country_id">
                <x-ui.field :for="'f-'.$p.'city'" label="City" :error="$errors->first($p.'city') ?: null" :error-id="'f-'.$p.'city-error'">
                    <input class="input" type="text" id="f-{{ $p }}city" name="{{ $p }}city" x-model="{{ $m }}.city" autocomplete="off">
                </x-ui.field>
            </div>
            <div class="span-all">
                <x-ui.field :for="'f-'.$p.'address-1'" label="Address" :error="$errors->first($p.'address_1') ?: null" :error-id="'f-'.$p.'address-1-error'">
                    <input class="input" type="text" id="f-{{ $p }}address-1" name="{{ $p }}address_1" x-model="{{ $m }}.address_1" autocomplete="off">
                </x-ui.field>
            </div>
            <x-ui.field :for="'f-'.$p.'postcode'" label="Postcode" :error="$errors->first($p.'postcode') ?: null" :error-id="'f-'.$p.'postcode-error'">
                <input class="input mono" type="text" id="f-{{ $p }}postcode" name="{{ $p }}postcode" x-model="{{ $m }}.postcode" autocomplete="off">
            </x-ui.field>
            <x-ui.field :for="'f-'.$p.'phone'" label="Phone" :error="$errors->first($p.'phone') ?: null" :error-id="'f-'.$p.'phone-error'">
                <div class="affix">
                    @if ($isBilling)
                        <span class="affix__part" aria-hidden="true" x-text="countriesPhoneCodes[billing.country_id] ? '+' + countriesPhoneCodes[billing.country_id] : '-'"></span>
                        <input class="input mono" type="tel" id="f-{{ $p }}phone" name="{{ $p }}phone" x-model="{{ $m }}.phone" inputmode="numeric" pattern="[0-9]*"
                            autocomplete="off" @input="billing.phone = $event.target.value.replace(/[^0-9]/g, '')">
                    @else
                        <span class="affix__part" aria-hidden="true" x-text="'+' + (phoneCode || '63')"></span>
                        <input class="input mono" type="text" id="f-{{ $p }}phone" name="{{ $p }}phone" x-model="{{ $m }}.phone" autocomplete="off">
                    @endif
                </div>
            </x-ui.field>
        </div>
        @unless ($isBilling)
            {{-- The store's own part of the order form: the shipping methods that reach this
                 address and allow these products and this customer's group, quoted from the
                 lines. Picking one fills the shipping charge under Totals. --}}
            <input type="hidden" name="shipping_method" :value="shippingMethod === 'custom' ? shippingMethodCustom : shippingMethod">
            <div class="stack omethod">
                <x-ui.field for="f-shipping-method" label="Shipping method" :error="$errors->first('shipping_method') ?: null" error-id="f-shipping-method-error">
                    <p class="note oload" x-show="loadingShipping"><x-ui.icon name="loader" class="icon oload__spin" />Loading</p>
                    <select class="select" id="f-shipping-method" x-show="!loadingShipping" x-model="shippingMethod" @change="onShippingMethodChange()">
                        <option value="">Choose a method</option>
                        <template x-for="sm in availableShippingMethods" :key="sm.key">
                            <option :value="sm.name" x-text="sm.name + ': ' + money(sm.cost)"></option>
                        </template>
                        <option value="custom">Other (type it below)</option>
                    </select>
                </x-ui.field>
                <input class="input" type="text" x-show="shippingMethod === 'custom'" x-model="shippingMethodCustom" placeholder="Shipping method" aria-label="Other shipping method" autocomplete="off">
                {{-- The rate is quoted from the lines, so with none there is no answer to give yet. --}}
                <p class="note note--under" x-show="!loadingShipping && items.length === 0">Quoted once the order has products.</p>
                <p class="note note--under" x-show="!loadingShipping && availableShippingMethods.length === 0 && items.length > 0 && shipping.country_id">
                    No shipping method reaches this address. Choose Other to type one.
                </p>
            </div>
        @endunless
    </section>
@endforeach
