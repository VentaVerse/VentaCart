{{-- The order form's Customer card.

     The customer is picked from the store's customers or started as a new one, whose account is
     created on save. The customer's group prices the lines and decides which shipping and
     payment methods apply; it comes with the customer and is shown, not chosen. A saved order
     linked to no customer shows the name and email it has, and can still be linked to one. --}}
<section class="sheet" aria-labelledby="order-form-customer-title" data-panel="customer">
    <div class="sheet__head"><h2 class="sheet__title" id="order-form-customer-title">Customer</h2></div>
    <div class="stack">
        <input type="hidden" name="customer_id" :value="customerId">
        <input type="hidden" name="is_new_customer" :value="isNewCustomer && !customerId ? '1' : '0'">

        <p class="opick" x-show="customerId" x-cloak>
            <x-ui.icon name="link" />
            <span class="opick__name">
                <span x-text="(customerFirstName + ' ' + customerLastName).trim()"></span>
                <span class="orow__sub" x-text="customerEmail"></span>
            </span>
            <x-ui.button variant="ghost" size="row" x-on:click="clearCustomer()">Change</x-ui.button>
        </p>
        <p class="opick" x-show="isNewCustomer && !customerId" x-cloak>
            <x-ui.icon name="plus" />
            <span class="opick__name">New customer<span class="orow__sub">The account is created on save.</span></span>
            <x-ui.button variant="ghost" size="row" x-on:click="isNewCustomer = false">Pick one</x-ui.button>
        </p>

        <div x-show="!customerId && !isNewCustomer">
            <div class="lookup ocustomer" @click.outside="customerDropdownOpen = false">
                <label class="label" for="order-customer-search">Pick a customer</label>
                <input class="input" type="search" id="order-customer-search" autocomplete="off" placeholder="Name or email" aria-controls="order-customer-results"
                    x-model="customerSearch" @input.debounce.300ms="searchCustomers()" @focus="customerDropdownOpen = true"
                    @keydown.enter.prevent @keydown.escape="customerDropdownOpen = false">
                <ul class="lookup__results" id="order-customer-results" role="listbox" aria-label="Customers" x-show="customerDropdownOpen && customerResults.length > 0" x-cloak>
                    <template x-for="c in customerResults" :key="c.id">
                        <li role="option">
                            <button type="button" class="lookup__item" @click="selectCustomer(c)">
                                <span class="oname" x-text="c.name"></span>
                                <span class="osub">
                                    <span class="note" x-text="c.email"></span>
                                    <template x-if="c.customer_group_name"><span class="badge badge--neutral" x-text="c.customer_group_name"></span></template>
                                </span>
                            </button>
                        </li>
                    </template>
                </ul>
            </div>
            <x-ui.button variant="ghost" size="row" icon="plus" class="ocustomer__new" x-on:click="startNewCustomer()">New customer</x-ui.button>
        </div>

        <div class="grid grid--2" x-show="hasBuyer">
            <x-ui.field for="f-first-name" label="First name" required :error="$errors->first('first_name') ?: null" error-id="f-first-name-error">
                <input class="input" type="text" id="f-first-name" name="first_name" required maxlength="255" x-model="customerFirstName" autocomplete="off">
            </x-ui.field>
            <x-ui.field for="f-last-name" label="Last name" required :error="$errors->first('last_name') ?: null" error-id="f-last-name-error">
                <input class="input" type="text" id="f-last-name" name="last_name" required maxlength="255" x-model="customerLastName" autocomplete="off">
            </x-ui.field>
            <x-ui.field for="f-email" label="Email" required :error="$errors->first('email') ?: null" error-id="f-email-error">
                <input class="input" type="email" id="f-email" name="email" required maxlength="255" x-model="customerEmail" autocomplete="off">
            </x-ui.field>
            <x-ui.field for="f-phone" label="Telephone" :error="$errors->first('phone') ?: null" error-id="f-phone-error">
                <input class="input mono" type="text" id="f-phone" name="phone" maxlength="50" x-model="customerPhone" autocomplete="off">
            </x-ui.field>
            <div class="field" x-show="customerGroupName">
                <span class="label">Group</span>
                <p class="note" x-text="customerGroupName"></p>
            </div>
        </div>
    </div>
</section>
