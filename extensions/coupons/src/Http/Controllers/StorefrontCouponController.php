<?php

namespace Extensions\Coupons\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\CartService;
use Extensions\Coupons\Services\CouponService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class StorefrontCouponController extends Controller
{
    public function __construct(
        private CartService $cartService,
        private CouponService $couponService,
    ) {}

    public function apply(Request $request): JsonResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'max:50'],
        ]);

        $customer = Auth::guard('customer')->user();
        $cart = $this->cartService->findCart();
        // The chosen lines at today's prices (an ended special or a changed
        // price is saved on the cart first), so a minimum spend or a
        // percentage is judged on the subtotal the order will be charged.
        $items = $cart ? $this->cartService->checkoutItems() : collect();

        if (!$cart || $items->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => $cart && $cart->items()->exists() ? 'Choose the items you want to order.' : 'Your cart is empty.',
            ], 422);
        }

        $items->load('product.categories');

        $subtotal = $items->sum(fn($item) => $item->price * $item->quantity);

        $result = $this->couponService->apply(
            $request->input('code'),
            $cart,
            $customer,
            $items,
            $subtotal
        );

        if (!$result->success) {
            return response()->json([
                'success' => false,
                'message' => $result->message,
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => $result->message,
            'discount' => $result->discount,
            'free_shipping' => $result->freeShipping,
            'coupon_code' => $result->coupon->code,
        ]);
    }

    public function remove(Request $request): JsonResponse
    {
        $cart = $this->cartService->findCart();
        if ($cart) {
            $this->couponService->remove($cart);
        }

        return response()->json([
            'success' => true,
            'message' => 'Coupon removed.',
        ]);
    }
}
