{{-- The order form's last card: the payment method, the status and the customer's note. The
     payment methods offered are those the shipping method allows.

     The two notification ticks act only when an order is created, so an edit does not show them. --}}
@php
    $statusValue = (string) old('order_status_id', $order?->order_status_id);
@endphp
<section class="sheet" aria-labelledby="order-form-payment-title" data-panel="payment">
    <div class="sheet__head"><h2 class="sheet__title" id="order-form-payment-title">Payment and status</h2></div>
    <input type="hidden" name="payment_method" :value="paymentMethod === 'custom' ? paymentMethodCustom : paymentMethod">
    <div class="grid grid--2">
        <div class="stack">
            <x-ui.field for="f-payment-method" label="Payment method" :error="$errors->first('payment_method') ?: null" error-id="f-payment-method-error">
                <p class="note oload" x-show="loadingPayments"><x-ui.icon name="loader" class="icon oload__spin" />Loading</p>
                <select class="select" id="f-payment-method" x-show="!loadingPayments" x-model="paymentMethod">
                    <option value="">Choose a method</option>
                    <template x-for="pm in availablePaymentMethods" :key="pm.key">
                        <option :value="pm.key" x-text="pm.name"></option>
                    </template>
                    <template x-if="keptPayment"><option :value="keptPayment.key" x-text="keptPayment.name"></option></template>
                    <option value="custom">Other (type it below)</option>
                </select>
            </x-ui.field>
            <input class="input" type="text" x-show="paymentMethod === 'custom'" x-model="paymentMethodCustom" placeholder="Payment method" aria-label="Other payment method" autocomplete="off">
        </div>
        <x-ui.field for="f-order-status" label="Status" required :error="$errors->first('order_status_id') ?: null" error-id="f-order-status-error">
            <select class="select" id="f-order-status" name="order_status_id" required>
                @foreach ($statuses as $status)
                    <option value="{{ $status->id }}" @selected($statusValue === (string) $status->id)>{{ $status->name }}</option>
                @endforeach
            </select>
        </x-ui.field>
        <div class="span-all">
            <x-ui.field for="f-comment" label="Customer note" :error="$errors->first('comment') ?: null" error-id="f-comment-error">
                <textarea class="input textarea" id="f-comment" name="comment" rows="3">{{ old('comment', $order?->comment) }}</textarea>
            </x-ui.field>
        </div>
        @if ($creating)
            <div class="checks span-all">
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
