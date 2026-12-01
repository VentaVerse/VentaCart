{{-- The order form's side: Customer, Payment method, Status and the customer's message.

     The customer is picked from the store's customers or started as a new one, whose account is
     created on save. The customer's group prices the lines and decides which shipping and
     payment methods apply; it comes with the customer and is shown, not chosen. The payment
     methods offered are those the shipping method allows.

     The two notification ticks act only when an order is created, so an edit does not show them. --}}
@php
    $statusValue = (string) old('order_status_id', $order?->order_status_id);
@endphp
<section class="sheet card" aria-labelledby="order-form-customer-title" data-panel="customer">
    <div class="sheet__head"><h2 class="sheet__title" id="order-form-customer-title">Customer</h2></div>
    <div class="stack">
        <input type="hidden" name="customer_id" :value="customerId">
        <input type="hidden" name="is_new_customer" :value="isNewCustomer && !customerId ? '1' : '0'">

        <p class="opick" x-show="customerId" x-cloak>
            <x-ui.icon name="link" />
            <span class="opick__name">
                <span x-text="(customerFirstName + ' ' + customerLastName).trim()"></span>
                <span class="osource" x-text="customerEmail"></span>
            </span>
            <x-ui.button variant="ghost" size="row" x-on:click="clearCustomer()">Change</x-ui.button>
        </p>
        <p class="opick" x-show="isNewCustomer && !customerId" x-cloak>
            <x-ui.icon name="plus" />
            <span class="opick__name">New customer<span class="osource">The account is created on save.</span></span>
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
            <x-ui.button variant="ghost" size="row" icon="plus" class="ocustomer__new" x-on:click="isNewCustomer = true">New customer</x-ui.button>
        </div>

        <div class="stack" x-show="customerId || isNewCustomer">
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

<section class="sheet card" aria-labelledby="order-form-payment-title" data-panel="payment">
    <div class="sheet__head"><h2 class="sheet__title" id="order-form-payment-title">Payment method</h2></div>
    <input type="hidden" name="payment_method" :value="paymentMethod === 'custom' ? paymentMethodCustom : paymentMethod">
    <div class="stack">
        <x-ui.field for="f-payment-method" label="Payment method" :error="$errors->first('payment_method') ?: null" error-id="f-payment-method-error">
            <p class="note oload" x-show="loadingPayments"><x-ui.icon name="loader" class="icon oload__spin" />Loading</p>
            <select class="select" id="f-payment-method" x-show="!loadingPayments" x-model="paymentMethod">
                <option value="">Choose a method</option>
                <template x-for="pm in availablePaymentMethods" :key="pm.key">
                    <option :value="pm.key" x-text="pm.name"></option>
                </template>
                <option value="custom">Other (type it below)</option>
            </select>
        </x-ui.field>
        <input class="input" type="text" x-show="paymentMethod === 'custom'" x-model="paymentMethodCustom" placeholder="Payment method" aria-label="Other payment method" autocomplete="off">
    </div>
</section>

<section class="sheet card" aria-labelledby="order-form-status-title" data-panel="status">
    <div class="sheet__head"><h2 class="sheet__title" id="order-form-status-title">Status</h2></div>
    <div class="stack">
        <x-ui.field for="f-order-status" label="Status" required :error="$errors->first('order_status_id') ?: null" error-id="f-order-status-error">
            <select class="select" id="f-order-status" name="order_status_id" required>
                @foreach ($statuses as $status)
                    <option value="{{ $status->id }}" @selected($statusValue === (string) $status->id)>{{ $status->name }}</option>
                @endforeach
            </select>
        </x-ui.field>
        @if ($creating)
            <div class="checks">
                <label class="checkline">
                    <input class="check" type="checkbox" name="notify_customer" value="1">
                    <span>Email the customer the order confirmation</span>
                </label>
                <label class="checkline">
                    <input class="check" type="checkbox" name="notify_admin" value="1">
                    <span>Email the store the new order notice</span>
                </label>
            </div>
        @endif
    </div>
</section>

<section class="sheet card" aria-labelledby="order-form-message-title" data-panel="messages">
    <div class="sheet__head"><h2 class="sheet__title" id="order-form-message-title">Message</h2></div>
    <x-ui.field for="f-comment" label="To the store" :error="$errors->first('comment') ?: null" error-id="f-comment-error">
        <textarea class="input textarea textarea--short" id="f-comment" name="comment" rows="3">{{ old('comment', $order?->comment) }}</textarea>
    </x-ui.field>
</section>
