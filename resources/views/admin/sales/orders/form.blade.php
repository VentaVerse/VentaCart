{{-- The one order form, for a new order ($order null) and for an edit. A record editor: Save in
     the header.

     Main: Products (the product lookup and custom lines, each priced from the customer's group) and
     Totals (shipping and the coupon). Side: Customer, Shipping (the address and the shipping
     method), Billing, Payment method and Status with the customer's note. The shipping methods
     offered are those that reach the address and allow these products and this customer's
     group; the payment methods offered are those the chosen shipping method allows.

     The fields are worked by resources/js/pages/order-form.js, which reads the page's starting
     values from the order-form-data block. Fields keep the names the order routes read; a
     hidden or folded field still posts, as it always has. --}}
@php
    $creating = $order === null;
    $formId = 'order-form';
    $list = route('admin.orders.index');
    $title = $creating ? 'New order' : 'Edit order #'.$order->id;
    $trail = $creating ? [['Orders', $list]] : [['Orders', $list], ['Order #'.$order->id, route('admin.orders.show', $order)]];
    $saveLabel = $creating ? 'Create order' : 'Save';
    $failed = $errors->any();
    // A refused field drawn on the page says so under itself; the banner lists the rest (the
    // lines, the coupon, the shipping charge).
    $drawn = ['first_name', 'last_name', 'email', 'phone', 'order_status_id', 'payment_method', 'shipping_method', 'comment'];
    $loose = [];
    foreach ($errors->messages() as $key => $messages) {
        if (! in_array($key, $drawn, true) && ! str_starts_with((string) $key, 'shipping_') && ! str_starts_with((string) $key, 'billing_')) {
            array_push($loose, ...$messages);
        }
    }
    if (isset($errors) && $errors->has('shipping_cost')) {
        array_push($loose, ...$errors->get('shipping_cost'));
    }
    // An order already placed keeps the currency it was charged in; a new one is charged in the
    // store's default.
    $storeSymbol = $creating ? (string) app(\App\Services\ThemeService::class)->getDefaultCurrency()?->symbol : $order->currencySymbol();
    $hasCoupons = \Illuminate\Support\Facades\Route::has('admin.orders.validate-coupon');

    // The lines as last submitted when the save was refused, else the order's own. One lookup per
    // table for the whole basket, never a find per row. The variant's own photo wins: a refused
    // save must come back showing the colorway the merchant actually picked.
    $formItems = $existingItems ?? [];
    if (old('items')) {
        $oldRows = collect(old('items'));
        $productPhotos = \App\Models\Product::whereIn('id', $oldRows->pluck('product_id')->filter()->unique())->pluck('image', 'id');
        $variantPhotos = \App\Models\ProductVariant::whereIn('id', $oldRows->pluck('product_variant_id')->filter()->unique())->pluck('image', 'id');
        $media = app(\App\Support\Media\MediaCache::class);

        $formItems = $oldRows->map(function ($i) use ($productPhotos, $variantPhotos, $media) {
            $photo = ($variantPhotos[$i['product_variant_id'] ?? null] ?? null) ?: ($productPhotos[$i['product_id'] ?? null] ?? null);

            return [
                'product_id' => $i['product_id'] ?? '',
                'product_variant_id' => $i['product_variant_id'] ?? '',
                'name' => $i['name'] ?? '',
                'sku' => $i['sku'] ?? '',
                'variant_label' => $i['variant_label'] ?? '',
                'price' => $i['price'] ?? 0,
                'quantity' => $i['quantity'] ?? 1,
                'is_custom' => ! empty($i['is_custom']),
                'image' => $photo ? $media->url($photo, 'thumb', true) : null,
                'group_price' => null,
            ];
        })->values()->toArray();
    }

    // The totals the order already carries besides the coupon (store credit, and any total an
    // extension adds). The form does not change them, and the saved total includes them.
    $keptLines = $creating ? [] : array_values(array_filter($order->adjustmentLines(), fn ($line) => $line['code'] !== 'coupon'));

    $value = fn (string $field, $default = '') => old($field, $order?->{$field} ?? $default);

    $pageData = [
        'orderId' => $order?->id,
        'noCustomer' => $order !== null && $order->customer_id === null,
        'storeSymbol' => $storeSymbol,
        'items' => $formItems,
        'shippingCost' => (float) old('shipping_cost', $order?->shipping_cost ?? 0),
        'customer' => [
            'id' => (string) old('customer_id', $order?->customer_id ?? ''),
            'firstName' => (string) $value('first_name'),
            'lastName' => (string) $value('last_name'),
            'email' => (string) $value('email'),
            'phone' => (string) $value('phone'),
            'isNew' => (bool) old('is_new_customer'),
            'groupId' => $customerGroupId ?? null,
            'groupName' => $customerGroupName ?? null,
        ],
        'shipping' => collect(['first_name', 'last_name', 'country_id', 'state', 'city', 'district', 'barangay', 'address_1', 'postcode', 'phone'])
            ->mapWithKeys(fn ($f) => [$f => (string) $value('shipping_'.$f)])->all(),
        'billing' => collect(['first_name', 'last_name', 'address_1', 'city', 'district', 'barangay', 'state', 'postcode', 'country_id', 'phone'])
            ->mapWithKeys(fn ($f) => [$f => (string) $value('billing_'.$f)])->all(),
        'differentBilling' => (bool) $order?->billing_first_name,
        'phoneCode' => (string) ($countries->find(old('shipping_country_id', $order?->shipping_country_id))?->phone_code ?? '63'),
        'countriesPhoneCodes' => $countries->pluck('phone_code', 'id'),
        'initialShippingMethod' => (string) old('shipping_method', $order?->shipping_method ?? ''),
        'initialPaymentMethod' => (string) old('payment_method', $order?->payment_method ?? ''),
        // The name the order keeps for its own payment method, which may no longer be offered.
        'paymentTitle' => $order !== null && old('payment_method', $order->payment_method) === $order->payment_method ? (string) $order->payment_method_title : '',
        'providers' => app(\App\Services\AddressProviderRegistry::class)->toFrontendManifest(),
        'coupon' => [
            'code' => (string) old('coupon_code', $order?->coupon_code ?? ''),
            'discount' => (float) old('coupon_discount', $order?->coupon_discount ?? 0),
        ],
        'kept' => array_sum(array_column($keptLines, 'amount')),
        'urls' => [
            'customers' => route('admin.orders.search-customers'),
            'products' => route('admin.orders.search-products'),
            'prices' => route('admin.orders.line-prices'),
            'shipping' => route('admin.orders.available-shipping'),
            'payments' => route('admin.orders.available-payments'),
            'zones' => route('admin.address.zones'),
            'coupon' => $hasCoupons ? route('admin.orders.validate-coupon') : null,
        ],
    ];
@endphp
<x-admin.page :title="$title" :trail="$trail" :styles="['resources/css/pages/orders.css', 'resources/js/pages/order-form.js']">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.button icon="eye" :href="route('admin.orders.show', $order)">View order</x-ui.button>
            <x-ui.row-menu :label="'More actions for order #'.$order->id" id="order-more">
                <form method="POST" action="{{ route('admin.orders.destroy', $order) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete order #'.$order->id.'?'"
                        data-confirm-text="Its history goes with it. This cannot be undone."
                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                </form>
            </x-ui.row-menu>
        @endunless
        <x-ui.save-actions :form="$formId" :save-label="$saveLabel" />
    </x-slot:actions>
    @if ($failed)
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed>
                <strong>Nothing was saved. Check the fields marked below.</strong>
                @if ($loose !== [])
                    <ul class="obanner__list">
                        @foreach (array_unique($loose) as $message)
                            <li data-loose-error>{{ $message }}</li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.banner>
        </x-slot:banners>
    @endif

    <script type="application/json" id="order-form-data">{!! json_encode($pageData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!}</script>

    <form id="{{ $formId }}" method="POST" autocomplete="off" data-save-mode="page" data-order-form
          action="{{ $creating ? route('admin.orders.store') : route('admin.orders.update', $order) }}" @if ($failed) data-start-dirty @endif>
        @csrf
        @unless ($creating)
            @method('PUT')
        @endunless
        <input type="hidden" name="store_id" value="1">

        <div x-data="orderForm()" @submit.window.capture="holdSave($event)">
            @include('admin.sales.orders.form.customer')
            @include('admin.sales.orders.form.addresses')
            @include('admin.sales.orders.form.lines')
            @include('admin.sales.orders.form.totals')
            @include('admin.sales.orders.form.payment')
        </div>
    </form>
</x-admin.page>
