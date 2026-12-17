<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\CustomerLoginRequest;
use App\Http\Requests\Storefront\CustomerRegisterRequest;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Services\CartService;
use App\Services\TurnstileService;
use App\Support\Customers\CustomerWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class CustomerAuthController extends Controller
{
    public function showLogin(Request $request)
    {
        if (Auth::guard('customer')->check()) {
            return redirect()->route('account.dashboard');
        }

        $redirect = $request->query('redirect');

        return view('account.login', compact('redirect'));
    }

    public function login(CustomerLoginRequest $request, TurnstileService $turnstile)
    {
        if (!$turnstile->verify($request->input('cf-turnstile-response'), $request->ip())) {
            throw ValidationException::withMessages([
                'cf-turnstile-response' => 'Captcha verification failed. Please try again.',
            ]);
        }

        $oldSessionId = session()->getId();
        $storeId = (int) config('app.store_id');

        $credentials = [
            'email' => $request->email,
            'password' => $request->password,
            'store_id' => $storeId,
            'enabled' => true,
        ];

        // Customer "remember me" gets a longer, sliding window (default 5 days) —
        // multi-device convenience, no single-session or absolute cap.
        Auth::guard('customer')->setRememberDuration(
            (int) config('auth.session_policy.customer.remember_minutes', 7200)
        );

        if (!Auth::guard('customer')->attempt($credentials, $request->boolean('remember'))) {
            // One answer for an unknown email, a wrong password and an account
            // brought over without a password, so the form never tells anyone
            // which emails have accounts. The offer to email a set-a-password
            // link rides on every failure while the store still has such
            // accounts; whether it is sent is decided by that request.
            $errors = ['email' => __('These credentials do not match our records.')];
            if (Customer::where('store_id', $storeId)->whereNull('password')->exists()) {
                $errors['needs_reset'] = '1';
            }

            throw ValidationException::withMessages($errors);
        }

        $request->session()->regenerate();

        $customer = Auth::guard('customer')->user();
        app(CartService::class)->migrateGuestCart($oldSessionId, $customer);
        app(\App\Services\WishlistService::class)->mergeInto($customer);

        \App\Services\ActivityLogger::log($customer->id, 'login', 'Logged in');

        if ($request->input('redirect') === 'checkout') {
            return redirect()->route('checkout.index');
        }

        return redirect()->intended(route('account.dashboard'));
    }

    public function showRegister(Request $request)
    {
        if (Auth::guard('customer')->check()) {
            return redirect()->route('account.dashboard');
        }

        $redirect = $request->query('redirect');

        return view('account.register', compact('redirect'));
    }

    public function register(CustomerRegisterRequest $request, TurnstileService $turnstile)
    {
        if (!$turnstile->verify($request->input('cf-turnstile-response'), $request->ip())) {
            throw ValidationException::withMessages([
                'cf-turnstile-response' => 'Captcha verification failed. Please try again.',
            ]);
        }

        $oldSessionId = session()->getId();

        $storeId = (int) config('app.store_id');

        $defaultGroup = CustomerGroup::where('store_id', $storeId)
            ->where('is_default', true)
            ->first();

        // The store is the one this install serves (the model fills it).
        $customer = app(CustomerWriter::class)->create([
            'customer_group_id' => $defaultGroup?->id,
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'email' => $request->email,
            'password' => $request->password,
            'newsletter' => $request->boolean('newsletter'),
        ]);

        Auth::guard('customer')->login($customer);
        $request->session()->regenerate();

        app(CartService::class)->migrateGuestCart($oldSessionId, $customer);
        app(\App\Services\WishlistService::class)->mergeInto($customer);
        \App\Services\ActivityLogger::log($customer->id, 'registered', 'Account created');

        \App\Services\TemplateMailService::send('welcome', $customer->email, [
            'customer_name' => $customer->first_name . ' ' . $customer->last_name,
            'store_name' => config('app.name'),
            'store_url' => config('app.url'),
        ]);

        if ($request->input('redirect') === 'checkout') {
            return redirect()->route('checkout.index');
        }

        return redirect()->route('account.dashboard');
    }

    public function logout(Request $request)
    {
        Auth::guard('customer')->logout();
        $request->session()->regenerateToken();

        // A signed-out browser shows no cart: the customer's stays in their
        // account, and no guest cart is carried over.
        CartService::forgetGuestCookie();

        return redirect()->route('home');
    }
}
