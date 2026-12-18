<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Requests\Storefront\ShippingRatesRequest;
use App\Http\Controllers\Controller;
use App\Support\Customers\CustomerWriter;
use App\Models\Country;
use App\Models\CustomerAddress;
use App\Services\CartService;
use App\Services\CheckoutService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

class CheckoutController extends Controller
{
    public function __construct(
        private CartService $cartService,
        private CheckoutService $checkoutService,
    ) {}

    public function index()
    {
        // An extension may draw this page itself (CheckoutPage::use). The
        // route and its middleware are still this one's (the controller's
        // own runs too), and every other checkout step stays below.
        if (($takeover = \App\Support\CheckoutPage::respond(request())) !== null) {
            return $takeover;
        }

        $customer = Auth::guard('customer')->user();
        $allItems = $this->cartService->getItems();

        if ($allItems->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'Your cart is empty.');
        }

        // The page shows the chosen lines only. A ticked line that cannot
        // be bought any more is unticked here, because the shopper is about
        // to see a total without it.
        $items = $this->cartService->settleForCheckout($allItems);

        if ($items->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'Choose the items you want to order.');
        }

        $addresses = $customer->addresses()->latest()->get();
        $defaultAddress = $customer->addresses()->where('is_default', true)->first()
            ?? $addresses->first();
        $countries = Country::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get(['id', 'iso2', 'name', 'phone_code']);

        // getItems() has already priced every line as core does now (an
        // ended special or a changed price is saved on the cart), so the
        // page, its shipping quotes and its coupon all use current prices.
        $subtotal = (float) $items->sum(fn ($item) => $item->price * $item->quantity);

        $shipping = $defaultAddress
            ? $this->checkoutService->shippingOptionsFor($defaultAddress, $items, $subtotal)
            : ['methods' => [], 'message' => null];
        $shippingMethods = $shipping['methods'];
        $shippingMessage = $shipping['message'];

        $addressData = $defaultAddress ? [
            'state' => $defaultAddress->state,
            'city' => $defaultAddress->city,
            'country_id' => $defaultAddress->country_id ?? null,
        ] : null;

        $paymentMethods = $this->checkoutService->getAvailablePaymentMethods($addressData, $subtotal, [
            'customer_group_id' => $customer->customer_group_id,
        ]);

        // Coupon validation
        $couponCode = null;
        $couponDiscount = 0;
        $couponFreeShipping = false;
        $couponError = null;

        // Guarded seam into the coupons extension: the apply route only
        // exists while it is installed and enabled, and a stored code is
        // inert without it.
        $cart = $this->cartService->findCart();
        if ($cart && $cart->coupon_code && Route::has('checkout.coupon.apply')) {
            $cartItems = $items->loadMissing(['product.categories', 'productVariant']);
            $couponResult = app(\Extensions\Coupons\Services\CouponService::class)->validate(
                $cart->coupon_code,
                $customer,
                $cartItems,
                $subtotal
            );

            if ($couponResult->success) {
                $couponCode = $couponResult->coupon->code;
                $couponDiscount = $couponResult->discount;
                $couponFreeShipping = $couponResult->freeShipping;
            } else {
                // Coupon no longer valid: clear it from cart
                $cart->update(['coupon_code' => null]);
                $couponError = $couponResult->message;
            }
        }

        return view('checkout.index', compact(
            'customer', 'items', 'addresses', 'defaultAddress', 'countries',
            'subtotal', 'shippingMethods', 'shippingMessage', 'paymentMethods',
            'couponCode', 'couponDiscount', 'couponFreeShipping', 'couponError'
        ));
    }

    public function saveAddress(Request $request)
    {
        $customer = Auth::guard('customer')->user();

        $validated = $request->validate(\App\Support\AddressRules::address() + [
            'is_default' => ['nullable', 'boolean'],
        ]);

        // The writer checks the levels the country requires, and makes a first address the default.
        $validated['is_default'] = $request->boolean('is_default');
        $address = app(CustomerWriter::class)->saveAddress($customer, null, $validated);

        return response()->json([
            'success' => true,
            'address' => $address,
            'addresses' => $customer->addresses()->latest()->get(),
        ]);
    }

    public function placeOrder(Request $request)
    {
        $customer = Auth::guard('customer')->user();
        $cart = $this->cartService->findCart();
        $ticked = $cart ? $cart->items()->where('is_selected', true)->exists() : false;

        if (!$ticked) {
            // A second Place order arriving after the first took its lines
            // out of the cart is a repeat of that order: show it, not an
            // empty cart.
            $placed = $cart ? $this->checkoutService->recentlyPlacedOrder($cart) : null;
            if ($placed) {
                return redirect()->route('checkout.confirmation', $placed);
            }

            return $cart && $cart->items()->exists()
                ? redirect()->route('cart.index')->with('error', 'Choose the items you want to order.')
                : redirect()->route('cart.index')->with('error', 'Your cart is empty.');
        }

        $validated = $request->validate([
            'shipping_address_id' => ['required', 'exists:customer_addresses,id'],
            'payment_method' => ['required', 'string'],
            // Only the key: the method's name and cost are looked up on the
            // server from a live quote, never read from the form.
            'shipping_method' => ['required', 'string', 'max:255'],
            'different_billing' => ['nullable'],
            'billing_first_name' => ['required_if:different_billing,1', 'nullable', 'string', 'max:255'],
            'billing_last_name' => ['required_if:different_billing,1', 'nullable', 'string', 'max:255'],
            'billing_address_1' => ['required_if:different_billing,1', 'nullable', 'string', 'max:1000'],
            'billing_city' => ['required_if:different_billing,1', 'nullable', 'string', 'max:255'],
            'billing_district' => ['nullable', 'string', 'max:255'],
            'billing_barangay' => ['nullable', 'string', 'max:255'],
            'billing_state' => ['nullable', 'string', 'max:255'],
            'billing_postcode' => ['nullable', 'string', 'max:20'],
            'billing_country_id' => ['required_if:different_billing,1', 'nullable', 'integer', 'exists:countries,id'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'courier_comment' => ['nullable', 'string', 'max:2000'],
        ]);

        $shippingAddress = CustomerAddress::where('id', $validated['shipping_address_id'])
            ->where('customer_id', $customer->id)
            ->firstOrFail();

        $billingAddress = null;
        if ($request->input('different_billing') == '1') {
            $billingAddress = [
                'first_name' => $validated['billing_first_name'],
                'last_name' => $validated['billing_last_name'],
                'address_1' => $validated['billing_address_1'],
                'city' => $validated['billing_city'],
                'district' => $validated['billing_district'] ?? null,
                'barangay' => $validated['billing_barangay'] ?? null,
                'state' => $validated['billing_state'] ?? null,
                'postcode' => $validated['billing_postcode'] ?? null,
                'country_id' => $validated['billing_country_id'],
            ];
        }

        try {
            $result = $this->checkoutService->placeOrder(
                customer: $customer,
                shippingAddress: $shippingAddress,
                billingAddress: $billingAddress,
                paymentMethodKey: $validated['payment_method'],
                shippingMethodKey: $validated['shipping_method'],
                cart: $cart,
                comment: $validated['comment'] ?? null,
                courierComment: $validated['courier_comment'] ?? null,
            );

            $order = $result['order'];
            $payment = $result['payment'];

            if (!$payment->success) {
                return back()->withErrors(['checkout' => $payment->message ?? 'Payment processing failed.']);
            }

            if ($payment->redirectUrl) {
                return redirect()->away($payment->redirectUrl);
            }

            return redirect()->route('checkout.confirmation', $order);

        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['checkout' => $e->getMessage()]);
        }
    }

    /** Rate limited (shipping-quotes), like the cart's estimate. The address must be the customer's own. */
    public function getShippingRates(ShippingRatesRequest $request)
    {

        $customer = Auth::guard('customer')->user();
        $address = $customer->addresses()->findOrFail($request->input('address_id'));
        $items = $this->cartService->checkoutItems();
        $subtotal = (float) $items->sum(fn ($item) => $item->price * $item->quantity);

        // methods is empty when nothing can deliver to this address; message then says
        // why, so the page can stop the shopper before payment.
        return response()->json($this->checkoutService->shippingOptionsFor($address, $items, $subtotal));
    }

    public function hitpayReturn(Request $request)
    {
        $customer = Auth::guard('customer')->user();
        $paymentRequestId = $request->query('reference');
        $status = $request->query('status');

        if (!$paymentRequestId) {
            return redirect()->route('account.orders');
        }

        // HitPay sends payment_request_id as 'reference', not our order ID
        $order = $customer->orders()
            ->where('payment_reference', $paymentRequestId)
            ->first();

        if (!$order) {
            return redirect()->route('account.orders');
        }

        // Customer didn't complete payment: send back to checkout. The cart
        // lets go of the unpaid order, so placing again makes a new order and
        // a new payment. The status in this address is typed by anyone, so
        // it decides nothing about money: the order's store credit goes back
        // only once its payment method has closed the payment with the
        // gateway itself. A paid order is left alone.
        if ($status !== 'completed') {
            \App\Services\UnpaidOrderAbandonment::abandon($order);

            return redirect()->route('checkout.index')
                ->with('error', 'Payment was not completed. Your cart has been preserved, please try again.');
        }

        // ?status=completed is only what the address says, and anyone can
        // type it. HitPay's own API decides. A payment it has not confirmed
        // yet (still settling, or HitPay unreachable) changes nothing here:
        // the signed webhook confirms the order when the money lands, and
        // it clears the cart and sends the emails itself.
        if (! (new \Extensions\PaymentHitpay\HitPayPayment())->confirmsPayment($order)) {
            // Not account.orders.show: that page aborts 404 on an order
            // carrying no status, which is what a gateway order is until its
            // payment confirms, so a customer who had just paid would see
            // Not Found. The confirmation page shows the order either way and
            // already reads a missing status as Pending.
            return redirect()->route('checkout.confirmation', $order)
                ->with('success', 'Thank you. We are confirming your payment with HitPay, and this order updates as soon as it is confirmed.');
        }

        // Payment confirmed by HitPay: the lines it bought leave the cart
        // (the webhook may not have fired yet). Lines left unticked stay.
        $this->checkoutService->clearPlacedLines($order);

        // If webhook hasn't processed yet, update status and send emails now.
        // This path and the webhook can both land here for the same order at
        // nearly the same instant, each having read $order before either
        // wrote. claimStatus() re-checks under a row lock rather than
        // against $order's own (possibly stale) order_status_id, which is
        // what stops both requests from passing the idempotency check
        // together: the loser sees the winner's already-applied status and
        // does nothing.
        $successStatusId = \App\Models\Setting::where('group', 'payment')
            ->where('key', 'hitpay_success_status_id')->value('value');

        $applied = false;

        if ($successStatusId) {
            $applied = \App\Services\OrderStatusChanger::claimStatus(
                $order,
                (int) $successStatusId,
                'Payment confirmed via HitPay (return URL).',
                // The confirmation email below is this path's own; channels
                // still follow the store's ticks.
                \App\Support\NotifyChoice::emailHandledElsewhere(),
            );
        }

        // Only the winner of the race emails; the loser applied nothing.
        if ($applied) {
            $order->refresh()->load('products', 'status');
            \App\Services\CheckoutService::sendOrderConfirmationEmail($order);
            \App\Services\CheckoutService::sendAdminOrderNotification($order);
        }

        return redirect()->route('checkout.confirmation', $order);
    }

    public function confirmation(int $orderId)
    {
        $customer = Auth::guard('customer')->user();
        $order = $customer->orders()
            ->with(['products', 'status'])
            ->where('id', $orderId)
            ->firstOrFail();

        $bankInstructions = null;
        if (str_starts_with($order->payment_method, 'bank_transfer')) {
            $bankInstructions = class_exists(\Extensions\PaymentBankTransfer\BankTransferPayment::class) ? \Extensions\PaymentBankTransfer\BankTransferPayment::getInstructionsForOrder($order) : null;
        }

        return view('checkout.confirmation', compact('order', 'bankInstructions'));
    }
}
