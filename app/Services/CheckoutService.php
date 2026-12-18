<?php

namespace App\Services;

use App\Exceptions\CartLinkTakenException;
use App\Exceptions\CartPricesChangedException;
use App\Exceptions\OrderAlreadyBeingPlacedException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\OrderStatus;
use App\Services\PaymentMethods\PaymentMethodInterface;
use App\Services\PaymentMethods\PaymentResult;
use App\Services\ActivityLogger;
use App\Services\PaymentRestrictionService;
use App\Support\CartLineState;
use App\Mail\OrderConfirmationMail;
use App\Support\NotifyChoice;
use App\Support\OrderEmail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    /** No shipping method the store offers covers the address and cart. */
    public const NO_DELIVERY_OPTION = 'No delivery option is available for this address. Check the address, or contact the store for help.';

    /** A rate provider failed, so there may be options once it answers again. */
    public const DELIVERY_UNREACHABLE = 'We could not get delivery options for this address right now. Please try again in a few minutes.';

    private int $storeId;

    public function __construct()
    {
        $this->storeId = (int) config('app.store_id', 1);
    }

    /**
     * Get available payment methods, optionally filtered by restrictions.
     *
     * @param array|null $address          Shipping address ['state'=>..., 'city'=>..., 'country_id'=>...]
     * @param float|null $subtotal         Order subtotal
     * @param array      $restrictionContext  Extra context: weight, quantity, customer_group_id, category_ids, brand_ids, shipping_method_key
     */
    public function getAvailablePaymentMethods(?array $address = null, ?float $subtotal = null, array $restrictionContext = []): array
    {
        $methods = \App\Services\PaymentManager::enabledMethods();

        // Apply payment restrictions whenever we know the cart subtotal. The
        // address may be null (customer hasn't picked or saved one yet), that
        // is fine: only the geo-zone check needs an address, and isAllowed skips
        // it when absent. Every other dimension (customer group, total, quantity,
        // weight, currency) MUST still apply here, or group-restricted methods
        // (e.g. reseller-only bank transfer) leak to the wrong customers.
        if ($subtotal !== null) {
            $currencyCode = app(\App\Services\ThemeService::class)->getActiveCurrency()?->code;
            $methods = array_values(array_filter($methods, function (PaymentMethodInterface $method) use ($address, $subtotal, $restrictionContext, $currencyCode) {
                return PaymentRestrictionService::isAllowed(
                    $method->getKey(),
                    $address ?? [],
                    $subtotal,
                    $restrictionContext['weight'] ?? null,
                    $restrictionContext['quantity'] ?? null,
                    $restrictionContext['customer_group_id'] ?? null,
                    $restrictionContext['category_ids'] ?? [],
                    $restrictionContext['brand_ids'] ?? [],
                    $restrictionContext['shipping_method_key'] ?? null,
                    $currencyCode
                );
            }));
        }

        return $methods;
    }

    /**
     * The shipping quotes for a saved address and the cart's items. The
     * checkout page, its rates refresh and order placement all ask here, so
     * the quote a customer picks is computed from the same input as the
     * quote the order is charged.
     */
    public function shippingQuotesFor(CustomerAddress $address, Collection $items, float $subtotal): array
    {
        return $this->quoteShipping($address, $items, $subtotal)[0];
    }

    /**
     * The delivery options for an address, and what to tell the shopper when there are
     * none: an outage asks them to try again, otherwise no method the store offers
     * covers this address and cart. The message is null while there are options.
     *
     * @return array{methods: array, message: ?string}
     */
    public function shippingOptionsFor(CustomerAddress $address, Collection $items, float $subtotal): array
    {
        [$quotes, $failed] = $this->quoteShipping($address, $items, $subtotal);

        return ['methods' => $quotes, 'message' => $quotes === [] ? self::noDeliveryText($failed) : null];
    }

    private static function noDeliveryText(bool $providerFailed): string
    {
        return $providerFailed ? self::DELIVERY_UNREACHABLE : self::NO_DELIVERY_OPTION;
    }

    /** @return array{0: array, 1: bool} the quotes, and whether a rate provider failed */
    private function quoteShipping(CustomerAddress $address, Collection $items, float $subtotal): array
    {
        $service = app(\App\Services\Shipping\ShippingQuoteService::class);
        $quotes = $service->getQuotes([
            'province' => $address->state,
            'city' => $address->city,
            'barangay' => $address->barangay,
            'country_id' => $address->country_id ?? null,
            'postcode' => $address->postcode ?? '',
        ], $items, $subtotal);

        return [$quotes, $service->providerFailed()];
    }

    /**
     * The live quote the customer's chosen key names, or a validation
     * error. There is no fallback to a cost or name sent by the browser:
     * anything the form carries can be edited, so a method that cannot be
     * quoted now (rates changed, the address no longer qualifies, or a rate
     * provider is unreachable) is refused and the customer chooses again.
     *
     * @return array{key: string, name: string, cost: float|int}
     */
    private function resolveShippingQuote(CustomerAddress $address, Collection $items, float $subtotal, string $key): array
    {
        [$quotes, $failed] = $this->quoteShipping($address, $items, $subtotal);

        if ($quotes === []) {
            throw ValidationException::withMessages([
                'shipping_method' => self::noDeliveryText($failed),
            ]);
        }

        $matched = collect($quotes)->first(
            fn ($quote) => isset($quote['key'], $quote['name'], $quote['cost'])
                && (string) $quote['key'] === $key
                && is_numeric($quote['cost'])
                && (float) $quote['cost'] >= 0
        );

        if ($matched === null) {
            throw ValidationException::withMessages([
                'shipping_method' => 'That delivery option is no longer available. Choose one again.',
            ]);
        }

        return $matched;
    }

    public function getPaymentMethod(string $key): ?PaymentMethodInterface
    {
        $method = \App\Services\PaymentManager::get($key);
        return ($method && $method->isEnabled()) ? $method : null;
    }

    /**
     * Turn the cart into an order, once.
     *
     * Place order can arrive twice for the same cart (a double click, two
     * tabs, a browser retrying on a slow network). Two guards keep that to
     * one order. A per-cart cache lock makes the second request wait for
     * the first to finish, so it can be answered with the first's outcome.
     * The real guarantee is in the database: the order and the cart's link
     * to it (carts.placed_order_id) are written in one transaction under the
     * cart's row lock, and a request that finds the cart already linked to
     * an order it is a repeat of is sent to that order instead of placing
     * another.
     *
     * The result carries 'duplicate' => true when the order is that earlier
     * one: its payment result then points at the order's payment page while
     * it is unpaid, or at nothing (its confirmation) once it is placed.
     *
     * @return array{order: Order, payment: PaymentResult, duplicate: bool}
     */
    public function placeOrder(
        Customer $customer,
        CustomerAddress $shippingAddress,
        ?array $billingAddress,
        string $paymentMethodKey,
        string $shippingMethodKey,
        Cart $cart,
        ?string $comment = null,
        ?string $courierComment = null
    ): array {
        return $this->holdingCart($cart, fn () => $this->placeOrderFromCart(
            $customer, $shippingAddress, $billingAddress, $paymentMethodKey,
            $shippingMethodKey, $cart, $comment, $courierComment
        ));
    }

    /**
     * The order a submit for a cart with nothing ticked repeats: one the
     * cart became moments ago and that is placed. The lines an order bought
     * leave the cart once it is placed (the unticked ones stay), so a second
     * Place order that arrives afterwards finds nothing to order and is sent
     * to the order it already made.
     */
    public function recentlyPlacedOrder(Cart $cart): ?Order
    {
        $cart = Cart::find($cart->id);
        if (! $cart || ! $cart->placed_order_id) {
            return null;
        }

        $order = $this->linkedOrder($cart);

        return $order && $order->order_status_id !== null && $this->withinRepeatWindow($order)
            ? $order
            : null;
    }

    /**
     * Unlink the cart from an order that will not be paid this way (the
     * payment gateway refused it, or the shopper came back from a payment
     * that failed or was cancelled), so the next Place order makes a new
     * order, exactly as it did before carts were linked to their orders.
     */
    public function releaseCart(Order $order): void
    {
        Cart::where('placed_order_id', $order->id)->update([
            'placed_order_id' => null,
            'placed_lines_key' => null,
            'placed_request_key' => null,
        ]);

        CartItem::where('placed_order_id', $order->id)->update(['placed_order_id' => null]);
    }

    /**
     * Take the lines an order bought out of the cart, once the order is
     * paid or placed. Only those lines go: a line the shopper left
     * unticked, or added while paying, stays. Every way an order is
     * confirmed (an immediate method, a payment page's return, its webhook)
     * calls this, in any order and as often as it likes.
     */
    public function clearPlacedLines(Order $order): void
    {
        CartItem::where('placed_order_id', $order->id)->delete();
    }

    /**
     * Untick lines that cannot be ordered as they are, so the next look at
     * the checkout page shows the total without them.
     *
     * @param  Collection<int, CartItem>  $lines
     */
    private function untick(Cart $cart, Collection $lines): void
    {
        CartItem::where('cart_id', $cart->id)
            ->whereIn('id', $lines->pluck('id')->all())
            ->update(['is_selected' => false]);
    }

    /** A line's name as a refusal names it. */
    private static function label(CartItem $item): string
    {
        return $item->name . ($item->variant_label ? ' (' . $item->variant_label . ')' : '');
    }

    /**
     * Give up on an order whose payment could not even start. A failure
     * here must not hide the gateway's own answer, so it is reported and
     * the cart is still let go of.
     */
    private function abandonUnpaid(Order $order): void
    {
        try {
            UnpaidOrderAbandonment::abandon($order);
        } catch (\Throwable $e) {
            report($e);
            $this->releaseCart($order);
        }
    }

    /**
     * Run $place while holding this cart's placement lock, when the cache
     * store can lock. A request that cannot get the lock in time goes on
     * without it: the database check inside the order transaction still
     * decides, and answers that the order is being placed.
     */
    private function holdingCart(Cart $cart, \Closure $place): array
    {
        $store = \Illuminate\Support\Facades\Cache::store();
        if (! $store->getStore() instanceof \Illuminate\Contracts\Cache\LockProvider) {
            return $place();
        }

        $lock = $store->lock('checkout-placement:' . $cart->id, (int) config('checkout.placement.lock_seconds', 90));

        try {
            $lock->block((int) config('checkout.placement.wait_seconds', 40));
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            return $place();
        }

        try {
            return $place();
        } finally {
            $lock->release();
        }
    }

    private function placeOrderFromCart(
        Customer $customer,
        CustomerAddress $shippingAddress,
        ?array $billingAddress,
        string $paymentMethodKey,
        string $shippingMethodKey,
        Cart $cart,
        ?string $comment,
        ?string $courierComment
    ): array {
        // A repeat of a submit that already made an order is answered with
        // that order before anything else is checked: the first request may
        // have taken its lines out of the cart, and "choose the items you
        // want to order" would tell the shopper nothing about the order they
        // just placed. Only the ticked lines are ordered, so only they are
        // compared.
        $current = Cart::find($cart->id) ?? $cart;
        $lines = $current->items()->where('is_selected', true)->get();
        $linesKey = $this->linesKey($lines);
        $requestKey = $this->requestKey(
            $linesKey, $current, $paymentMethodKey, $shippingMethodKey, $shippingAddress,
            $billingAddress, $comment, $courierComment
        );

        $previous = $this->repeatedPlacement($current, $linesKey, $requestKey, $lines->isEmpty());
        if ($previous !== null) {
            return $previous;
        }

        // A ticked line switched off since the checkout page was drawn (its
        // product or its variant) is not for sale, whatever stock it shows.
        // Asked first: it is about the cart, whichever way the shopper pays.
        // The order is refused by name rather than placed without the line,
        // and the line is unticked so the page shows the new total.
        $unavailable = $cart->items()->where('is_selected', true)->with(['product', 'productVariant'])->get()
            ->filter(fn ($item) => $item->isUnavailable());

        if ($unavailable->isNotEmpty()) {
            $this->untick($cart, $unavailable);

            throw new \InvalidArgumentException(
                'These items are no longer available: ' . $unavailable->map(fn ($item) => self::label($item))->implode(', ') . '. They are still in your cart, unticked. Please check your order again.'
            );
        }

        // A saved address from before district and barangay were required
        // (a Manila address that skipped its district, say) cannot ship.
        // Refused out loud, so the customer edits it instead of a parcel
        // leaving without a barangay.
        $rules = app(\App\Services\Address\DeepAddressRules::class);
        $addressProblem = $rules->checkoutMessage($shippingAddress->country_id, $shippingAddress->only(['state', 'city', 'district', 'barangay']))
            ?? ($billingAddress ? $rules->checkoutMessage($billingAddress['country_id'] ?? null, $billingAddress, 'billing') : null);

        if ($addressProblem) {
            throw new \InvalidArgumentException($addressProblem);
        }

        $paymentMethod = $this->getPaymentMethod($paymentMethodKey);
        if (!$paymentMethod) {
            throw new \InvalidArgumentException('Invalid payment method.');
        }

        $items = $cart->items()->where('is_selected', true)
            ->with(['product.specials', 'product.discounts', 'productVariant'])
            ->orderBy('id')
            ->get();
        if ($items->isEmpty()) {
            throw new \InvalidArgumentException('Choose the items you want to order.');
        }

        // A line is charged what core prices it at now, never what it cost
        // when it was added: a special may have ended, or the merchant may
        // have changed a price. Any difference, up or down, stops the order
        // so the shopper sees the new total before paying it. Asked before
        // the subtotal, so shipping, payment rules and coupons below are
        // all worked out on prices that are current.
        $customerGroupId = $customer->customer_group_id;
        $changes = $this->linePriceChanges($items, $customerGroupId);
        if ($changes !== []) {
            $this->refuseForPriceChanges($changes);
        }

        // A ticked line that ran out or short since the page was drawn
        // refuses the order by name, and is unticked, never ordered short.
        $blocks = CartLineState::blocksOutOfStock();
        $outOfStock = $items->filter(fn ($item) => CartLineState::of($item, $blocks) !== CartLineState::OK);

        if ($outOfStock->isNotEmpty()) {
            $this->untick($cart, $outOfStock);

            throw new \InvalidArgumentException(
                'The following items are out of stock or have insufficient quantity: ' . $outOfStock->map(fn ($item) => self::label($item))->implode(', ') . '. They are still in your cart, unticked. Please check your order again.'
            );
        }

        $subtotal = $items->sum(function ($item) {
            return $item->price * $item->quantity;
        });

        // The server alone decides shipping: the method, its name and its
        // cost come from a quote computed here for this cart and address,
        // never from the form. Resolved before the payment check so that
        // payment rules keyed on the shipping method see a real method.
        $shippingMethod = $this->resolveShippingQuote($shippingAddress, $items, (float) $subtotal, $shippingMethodKey);
        $shippingMethodKey = (string) $shippingMethod['key'];
        $shippingCost = (float) $shippingMethod['cost'];

        // Verify payment restrictions
        $addressData = [
            'state' => $shippingAddress->state,
            'city' => $shippingAddress->city,
            'country_id' => $shippingAddress->country_id ?? null,
        ];
        $totalWeight = $items->sum(function ($item) {
            return ($item->product?->weight ?? 0) * $item->quantity;
        });
        $totalQuantity = $items->sum('quantity');
        $cartCategoryIds = $items->pluck('product.category_id')->filter()->unique()->values()->all();
        $cartBrandIds = $items->pluck('product.brand_id')->filter()->unique()->values()->all();

        if (!PaymentRestrictionService::isAllowed(
            $paymentMethodKey, $addressData, $subtotal,
            $totalWeight, $totalQuantity, $customerGroupId,
            $cartCategoryIds, $cartBrandIds, $shippingMethodKey,
            app(\App\Services\ThemeService::class)->getActiveCurrency()?->code
        )) {
            throw new \InvalidArgumentException('Selected payment method is not available for this order.');
        }

        // Order totals pipeline: every registered total extension
        // (coupon, store credit, ...) contributes its lines against this
        // context; a provider may also adjust the shipping cost (a
        // free-shipping coupon zeroes it). The mandatory arithmetic,
        // subtotal + shipping + lines, floored at zero, is
        // TotalsContext::total(), core and not disableable.
        $totalsCtx = \App\Services\OrderTotals\OrderTotals::collect(new \App\Services\OrderTotals\TotalsContext(
            $customer,
            $items,
            $subtotal,
            $shippingCost,
            ['cart' => $cart],
        ));
        $shippingCost = $totalsCtx->shippingCost;
        $total = $totalsCtx->total();
        $couponLine = $totalsCtx->line('coupon');

        // Build shipping meta from the matched provider
        $shippingMeta = null;
        foreach (app(\App\Services\Shipping\ShippingQuoteService::class)->getProviders() as $provider) {
            if (str_starts_with($shippingMethodKey, $provider->getKey() . '_') || $shippingMethodKey === $provider->getKey()) {
                $shippingMeta = $provider->buildShippingMeta($shippingMethodKey, $shippingMethod);
                break;
            }
        }

        // The method's own "Order status on checkout" (every method page
        // lists the statuses and nothing else; the merchant picks one and
        // saves). A page never saved falls back to the store's Default
        // status, the one the merchant marked with the radio on Order
        // Status and cannot delete: not a name, not a guess.
        $defaultStatus = \App\Services\PaymentManager::checkoutStatus($paymentMethod)
            ?? OrderStatus::where('store_id', $this->storeId)->where('is_default', true)->first();

        $lateChanges = [];
        $repeat = null;
        try {
            $order = DB::transaction(function () use (
                $customer, $shippingAddress, $billingAddress, $paymentMethodKey, $paymentMethod,
                $shippingMethod, $shippingMethodKey, $shippingMeta, $items, $subtotal, $shippingCost, $total,
                $comment, $cart, $totalsCtx, $couponLine, $courierComment, $customerGroupId, $linesKey, $requestKey,
                &$lateChanges, &$repeat
            ) {
                // The cart row is locked for the rest of the transaction, so
                // a second request for this cart waits here until this one
                // commits, and then reads the link written below.
                $locked = Cart::whereKey($cart->id)->lockForUpdate()->first();
                if (! $locked) {
                    throw new \InvalidArgumentException('Cart is empty.');
                }

                // Shipping quotes and coupons take time, and another request
                // for this cart may have placed its order meanwhile.
                $repeat = $this->repeatedPlacement($locked, $linesKey, $requestKey, false);
                if ($repeat !== null) {
                    return null;
                }

                // A special can end or a price can change meanwhile too. The
                // lines are priced once more; on any difference nothing is
                // written and the order is refused below.
                $lateChanges = $this->lateCartChanges($cart, $items, $customerGroupId);
                if ($lateChanges !== []) {
                    return null;
                }

                $order = $this->writeOrder(
                    $customer, $shippingAddress, $billingAddress, $paymentMethodKey, $paymentMethod,
                    $shippingMethod, $shippingMeta, $items, $subtotal, $shippingCost, $total,
                    $comment, $totalsCtx, $couponLine, $courierComment
                );

                // The lines this order bought, and only those, leave the
                // cart when it is paid.
                CartItem::where('cart_id', $cart->id)
                    ->whereIn('id', $items->pluck('id')->all())
                    ->update(['placed_order_id' => $order->id]);

                // Link the cart to its order, only if the link is still the
                // one read under the lock. Zero rows means another request
                // linked it first: everything above is rolled back.
                $linked = Cart::whereKey($cart->id)
                    ->when(
                        $locked->placed_order_id === null,
                        fn ($query) => $query->whereNull('placed_order_id'),
                        fn ($query) => $query->where('placed_order_id', $locked->placed_order_id),
                    )
                    ->update([
                        'placed_order_id' => $order->id,
                        'placed_lines_key' => $linesKey,
                        'placed_request_key' => $requestKey,
                    ]);

                if ($linked !== 1) {
                    throw new CartLinkTakenException();
                }

                return $order;
            });
        } catch (CartLinkTakenException) {
            $order = null;
            $repeat = $this->repeatedPlacement(Cart::find($cart->id) ?? $cart, $linesKey, $requestKey, false)
                ?? throw new OrderAlreadyBeingPlacedException();
        }

        if ($repeat !== null) {
            return $repeat;
        }

        if ($order === null) {
            $this->refuseForPriceChanges($lateChanges);
        }

        try {
            $paymentResult = $paymentMethod->processPayment($order);
        } catch (\Throwable $e) {
            $this->abandonUnpaid($order);
            throw $e;
        }

        // Failed API call (e.g. HitPay rejected): return with the lines still
        // in the cart, unlinked from it, so placing again makes a new order.
        // The order is never paid, so its store credit goes back.
        if (!$paymentResult->success) {
            $this->abandonUnpaid($order);
            return ['order' => $order, 'payment' => $paymentResult, 'duplicate' => false];
        }

        // Redirect-based payments (e.g. HitPay): webhook confirms and sets
        // status. The payment page is kept, so a repeated submit is sent
        // back to it rather than opening a second payment.
        if ($paymentResult->redirectUrl) {
            $order->forceFill(['payment_url' => $paymentResult->redirectUrl])->save();
            return ['order' => $order, 'payment' => $paymentResult, 'duplicate' => false];
        }

        // Immediate payments (e.g. bank transfer, COD): confirm order now.
        // The lines it bought leave the cart; the unticked ones stay.
        $this->confirmOrder($order, $defaultStatus);
        $this->clearPlacedLines($order);

        return ['order' => $order, 'payment' => $paymentResult, 'duplicate' => false];
    }

    /**
     * Write the order and its lines, and run each total line's side effects
     * (burn the coupon use, deduct the credit). Called inside the order
     * transaction.
     */
    private function writeOrder(
        Customer $customer,
        CustomerAddress $shippingAddress,
        ?array $billingAddress,
        string $paymentMethodKey,
        PaymentMethodInterface $paymentMethod,
        array $shippingMethod,
        mixed $shippingMeta,
        Collection $items,
        float|int $subtotal,
        float|int $shippingCost,
        float|int $total,
        ?string $comment,
        \App\Services\OrderTotals\TotalsContext $totalsCtx,
        ?array $couponLine,
        ?string $courierComment
    ): Order {
        $orderData = [
            'store_id' => $this->storeId,
            'customer_id' => $customer->id,
            'order_status_id' => null,
            'first_name' => $customer->first_name,
            'last_name' => $customer->last_name,
            'email' => $customer->email,
            'phone' => $customer->telephone,
            'shipping_first_name' => $shippingAddress->first_name,
            'shipping_last_name' => $shippingAddress->last_name,
            'shipping_address_1' => $shippingAddress->address_1,
            'shipping_city' => $shippingAddress->city,
            'shipping_district' => $shippingAddress->district,
            'shipping_barangay' => $shippingAddress->barangay,
            'shipping_state' => $shippingAddress->state,
            'shipping_postcode' => $shippingAddress->postcode,
            'shipping_country_id' => $shippingAddress->country_id,
            'shipping_phone' => $shippingAddress->telephone,
            'payment_method' => $paymentMethodKey,
            'payment_method_title' => $paymentMethod?->getName(),
            'shipping_method' => $shippingMethod['name'],
            'shipping_meta' => $shippingMeta,
            'shipping_country_name' => \App\Models\Country::find($shippingAddress->country_id ?? null)?->name,
            'subtotal' => $subtotal,
            'shipping_cost' => $shippingCost,
            'total' => $total,
            'total_lines' => $totalsCtx->lines,
            'coupon_code' => $couponLine['extras']['code'] ?? null,
            'coupon_discount' => $couponLine ? -$couponLine['amount'] : 0,
            'comment' => $comment,
            'courier_comment' => $courierComment,
        ];

        if ($billingAddress) {
            $orderData = array_merge($orderData, [
                'billing_first_name' => $billingAddress['first_name'],
                'billing_last_name' => $billingAddress['last_name'],
                'billing_address_1' => $billingAddress['address_1'],
                'billing_city' => $billingAddress['city'],
                'billing_district' => $billingAddress['district'] ?? null,
                'billing_barangay' => $billingAddress['barangay'] ?? null,
                'billing_state' => $billingAddress['state'] ?? null,
                'billing_postcode' => $billingAddress['postcode'] ?? null,
                'billing_country_id' => $billingAddress['country_id'],
                'billing_country_name' => \App\Models\Country::find($billingAddress['country_id'] ?? null)?->name,
            ]);
        }

        $order = Order::create($orderData);

        foreach ($items as $item) {
            OrderProduct::create(self::priceSource($item, $customer->customer_group_id) + [
                'order_id' => $order->id,
                'product_id' => $item->product_id,
                'product_variant_id' => $item->product_variant_id,
                'name' => $item->name,
                'sku' => $item->sku,
                // The variant's OWN photo when it has one. A colourway is
                // what the buyer chose and what the packer pulls off the
                // shelf, so the line has to carry that picture and not the
                // parent's. Falls back to the product for a variant with no
                // photo of its own, and for a product with no variants.
                'image' => $item->productVariant?->image ?: $item->product?->image,
                'variant_label' => $item->variant_label,
                'price' => $item->price,
                'quantity' => $item->quantity,
                'total' => $item->price * $item->quantity,
                'is_custom' => false,
                // What one unit cost the store now; a later cost change never moves it.
                'unit_cost' => \App\Support\Costs\OrderLineCost::of($item->product, $item->productVariant),
            ]);
        }

        // Each contributed line's side effects (burn the coupon use,
        // deduct the credit) run here, inside the transaction.
        \App\Services\OrderTotals\OrderTotals::confirm($order, $totalsCtx->lines);

        return $order;
    }

    /**
     * The rule a line was priced by, for the order line. The line's price
     * was checked against the resolver just before, so the two agree; a line
     * that does not (a price changed in between) records nothing rather than
     * a rule it was not charged by.
     *
     * @return array{regular_price?: string, price_source?: ?string, price_rule_id?: ?int}
     */
    private static function priceSource(\App\Models\CartItem $item, ?int $customerGroupId): array
    {
        $resolved = CartService::currentLineResolution($item, $customerGroupId);
        if ($resolved === null || ! CartService::samePrice((float) $item->price, (float) $resolved->price)) {
            return [];
        }

        return [
            'regular_price' => $resolved->regularPrice,
            'price_source' => $resolved->source,
            'price_rule_id' => $resolved->ruleId(),
        ];
    }

    /**
     * The lines whose stored price is not what core prices them at now.
     *
     * @return array<int, array{item_id: int, label: string, was: float, now: float}>
     */
    private function linePriceChanges(Collection $items, ?int $customerGroupId): array
    {
        $changes = [];

        foreach ($items as $item) {
            $now = CartService::currentLinePrice($item, $customerGroupId);
            if ($now === null || CartService::samePrice((float) $item->price, $now)) {
                continue;
            }

            $changes[] = [
                'item_id' => (int) $item->id,
                'label' => $item->name . ($item->variant_label ? ' (' . $item->variant_label . ')' : ''),
                'was' => (float) $item->price,
                'now' => $now,
            ];
        }

        return $changes;
    }

    /**
     * Save the current prices on the cart lines, then refuse the order.
     * The cart and checkout pages read the saved prices, so the shopper's
     * next look shows the new total.
     *
     * @param  array<int, array{item_id: int, label: string, was: float, now: float}>  $changes
     */
    private function refuseForPriceChanges(array $changes): never
    {
        foreach ($changes as $change) {
            CartItem::whereKey($change['item_id'])->update(['price' => $change['now']]);
        }

        throw new CartPricesChangedException($changes);
    }

    /**
     * Run inside the order transaction, with the cart locked: read its
     * ticked lines again and price them again. Returns the price changes
     * found, empty when the order may be written. A cart whose ticked lines
     * or quantities moved since this request read them is refused outright,
     * because the order copies the lines it read.
     *
     * @return array<int, array{item_id: int, label: string, was: float, now: float}>
     */
    private function lateCartChanges(Cart $cart, Collection $items, ?int $customerGroupId): array
    {
        $fresh = $cart->items()->where('is_selected', true)
            ->with(['product.specials', 'product.discounts', 'productVariant'])->get()->keyBy('id');

        $sameLines = $fresh->count() === $items->count()
            && $items->every(fn ($item) => $fresh->has($item->id)
                && (int) $fresh[$item->id]->quantity === (int) $item->quantity);

        if (! $sameLines) {
            throw new \InvalidArgumentException('Your cart changed while the order was being placed. Please review it and try again.');
        }

        // Each freshly read line, carrying the price the subtotal above
        // was built from, against what core prices it at now.
        $lines = $items->map(function ($item) use ($fresh) {
            $line = $fresh[$item->id];
            $line->price = $item->price;

            return $line;
        });

        return $this->linePriceChanges($lines, $customerGroupId);
    }

    /**
     * The earlier placement this request repeats, answered with that
     * order, or null when this request should place one.
     *
     * - An order that is placed (it has a status) is repeated by any submit
     *   while the cart's ticked lines are still the ones it was made from,
     *   or none are ticked because placing it took them out of the cart.
     *   One cart's lines become one order.
     * - An unpaid order waiting on its payment page is repeated only by the
     *   same submit (same lines, same choices): the shopper is sent back to
     *   that page. A shopper who went back and changed the address or the
     *   payment method is placing a new order, as before.
     * - An unpaid order with no payment page yet is still being placed by
     *   another request, and this one is refused until that one finishes.
     *
     * Each answer holds only for a short while after the order was made,
     * so an order left behind (a placement that died, a payment abandoned
     * long ago) never keeps the cart from placing again.
     *
     * @return array{order: Order, payment: PaymentResult, duplicate: bool}|null
     */
    private function repeatedPlacement(Cart $cart, string $linesKey, string $requestKey, bool $nothingTicked): ?array
    {
        if (! $cart->placed_order_id) {
            return null;
        }

        $order = $this->linkedOrder($cart);
        if (! $order) {
            return null;
        }

        if ($order->order_status_id !== null) {
            $repeats = $this->withinRepeatWindow($order)
                && ($nothingTicked || hash_equals((string) $cart->placed_lines_key, $linesKey));

            return $repeats
                ? ['order' => $order, 'payment' => new PaymentResult(success: true), 'duplicate' => true]
                : null;
        }

        if ($order->payment_url === null) {
            $stillPlacing = $order->created_at
                && $order->created_at->gt(now()->subSeconds((int) config('checkout.placement.lock_seconds', 90)));

            if ($stillPlacing) {
                throw new OrderAlreadyBeingPlacedException();
            }

            return null;
        }

        $repeats = ! $nothingTicked
            && $this->withinRepeatWindow($order)
            && hash_equals((string) $cart->placed_request_key, $requestKey);

        return $repeats
            ? ['order' => $order, 'payment' => new PaymentResult(success: true, redirectUrl: $order->payment_url), 'duplicate' => true]
            : null;
    }

    /** The order the cart is linked to, when it is this cart's customer's own. */
    private function linkedOrder(Cart $cart): ?Order
    {
        return Order::whereKey($cart->placed_order_id)
            ->where('store_id', $cart->store_id)
            ->where('customer_id', $cart->customer_id)
            ->first();
    }

    private function withinRepeatWindow(Order $order): bool
    {
        return $order->created_at !== null
            && $order->created_at->gt(now()->subSeconds((int) config('checkout.placement.repeat_window_seconds', 600)));
    }

    /**
     * A fingerprint of the cart's ticked lines: which lines, how many of
     * each and at what price. A line added, removed, changed or re-added afterwards
     * gives a different fingerprint.
     */
    private function linesKey(Collection $lines): string
    {
        $parts = $lines
            ->sortBy('id')
            ->map(fn (CartItem $line) => [
                (int) $line->id,
                (int) $line->product_id,
                $line->product_variant_id === null ? null : (int) $line->product_variant_id,
                (int) $line->quantity,
                number_format((float) $line->price, 2, '.', ''),
                $line->created_at?->getTimestamp(),
            ])
            ->values()
            ->all();

        return hash('sha256', json_encode($parts));
    }

    /**
     * A fingerprint of one Place order submit: the cart's lines and every
     * choice the shopper made on the checkout page.
     */
    private function requestKey(
        string $linesKey,
        Cart $cart,
        string $paymentMethodKey,
        string $shippingMethodKey,
        CustomerAddress $shippingAddress,
        ?array $billingAddress,
        ?string $comment,
        ?string $courierComment
    ): string {
        if ($billingAddress !== null) {
            ksort($billingAddress);
        }

        return hash('sha256', json_encode([
            $linesKey,
            $paymentMethodKey,
            $shippingMethodKey,
            (int) $shippingAddress->id,
            $billingAddress,
            (string) $comment,
            (string) $courierComment,
            (string) $cart->coupon_code,
        ]));
    }

    /**
     * Confirm an order: sets status, creates history, adjusts stock, sends emails.
     * Called when payment is confirmed (immediately for Bank/COD, via webhook for HitPay).
     */
    public function confirmOrder(Order $order, ?OrderStatus $status = null): void
    {
        $status = $status ?? OrderStatus::where('store_id', $order->store_id)
            ->where('is_default', true)
            ->first();

        if ($status) {
            OrderStatusChanger::apply(
                $order,
                $status->id,
                'Order confirmed.',
                // The confirmation email below is this method's own; a
                // status email would say the same thing twice in the same
                // second. Channels still follow the store's ticks, so a
                // store that texts on its first status does. apply() stamps
                // notify_customer true regardless, because this email IS
                // how the customer was told.
                NotifyChoice::emailHandledElsewhere(),
            );
        }

        $order->load('products', 'status');

        ActivityLogger::log(
            $order->customer_id,
            'order_placed',
            "Placed order #{$order->id} for " . number_format($order->total, 2),
            $order,
            ['total' => $order->total]
        );

        // A mail failure must never abort a confirmed order
        try {
            self::sendOrderConfirmationEmail($order);
        } catch (\Throwable $e) {
            Log::error("Order #{$order->id}: confirmation email failed", ['error' => $e->getMessage()]);
        }

        try {
            self::sendAdminOrderNotification($order);
        } catch (\Throwable $e) {
            Log::error("Order #{$order->id}: admin notification failed", ['error' => $e->getMessage()]);
        }
    }

    public static function sendOrderConfirmationEmail(Order $order): void
    {
        $sent = TemplateMailService::send('order_confirmation', $order->email, OrderEmail::forCustomer($order));

        // Fallback to Blade mailable if template is disabled or missing
        if (!$sent) {
            try {
                Mail::to($order->email)->send(new \App\Mail\OrderConfirmationMail($order));
            } catch (\Throwable $e) {
                Log::warning('Order confirmation email failed: ' . $e->getMessage());
            }
        }
    }

    public static function sendAdminOrderNotification(Order $order): void
    {
        // New-order alerts go to the store's own email (Settings > General).
        $adminEmail = \App\Support\StoreIdentity::email();
        if (!$adminEmail) return;

        TemplateMailService::send('new_order_admin', $adminEmail, OrderEmail::forStore($order));
    }
}
