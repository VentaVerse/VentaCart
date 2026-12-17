<?php

namespace Tests\Feature\Storefront;

use App\Models\Cart;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Store;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A guest's cart lasts beyond their session: a long-lived cookie finds it
 * again when they come back. Signing in moves it into their account and
 * drops the cookie, and a signed-out browser never shows a customer's cart.
 */
class GuestCartCookieTest extends TestCase
{
    use RefreshDatabase;

    private Product $cable;

    protected function setUp(): void
    {
        parent::setUp();
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);

        $this->cable = Product::create([
            'store_id' => 1, 'name' => 'Demo Cable', 'slug' => 'demo-cable', 'sku' => 'DEMO-001',
            'price' => 500, 'quantity' => 20, 'is_active' => true,
        ]);
    }

    private function cookieName(): string
    {
        return CartService::guestCookieName();
    }

    /** A guest cart made in a session that has since ended. */
    private function earlierGuestCart(string $token = 'earlier-session-0000000000000000000000000'): Cart
    {
        $cart = Cart::create(['store_id' => 1, 'session_id' => $token]);
        $cart->items()->create(['product_id' => $this->cable->id, 'name' => 'Demo Cable', 'price' => 500, 'quantity' => 2]);

        return $cart;
    }

    private function miniCount($response): int
    {
        return (int) $response->assertOk()->json('count');
    }

    public function test_adding_to_cart_sets_a_long_lived_cookie_naming_the_cart(): void
    {
        $response = $this->postJson(route('cart.add'), ['product_id' => $this->cable->id, 'quantity' => 1])->assertOk();

        $cart = Cart::sole();
        $response->assertCookie($this->cookieName(), $cart->session_id);

        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === $this->cookieName());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertGreaterThan(now()->addDays(29)->getTimestamp(), $cookie->getExpiresTime());
    }

    public function test_a_visitor_without_a_cart_gets_no_cookie(): void
    {
        $this->get(route('cart.mini'))->assertOk()->assertCookieMissing($this->cookieName());
    }

    public function test_the_cookie_finds_the_cart_in_a_new_session_and_is_renewed(): void
    {
        $cart = $this->earlierGuestCart();

        $this->assertSame(0, $this->miniCount($this->get(route('cart.mini'))), 'Without the cookie the old session cart is not found.');

        $response = $this->withCookie($this->cookieName(), $cart->session_id)->get(route('cart.mini'));
        $this->assertSame(2, $this->miniCount($response));
        $response->assertCookie($this->cookieName(), $cart->session_id);
    }

    public function test_adding_in_a_new_session_adds_to_the_cart_the_cookie_names(): void
    {
        $cart = $this->earlierGuestCart();

        $this->withCredentials()
            ->withCookie($this->cookieName(), $cart->session_id)
            ->postJson(route('cart.add'), ['product_id' => $this->cable->id, 'quantity' => 1])
            ->assertOk()
            ->assertJson(['count' => 3]);

        $this->assertSame(1, Cart::count(), 'No second cart is made.');
    }

    public function test_a_tampered_or_foreign_cookie_finds_no_cart(): void
    {
        $this->earlierGuestCart();
        $customer = Customer::create([
            'store_id' => 1, 'first_name' => 'Maria', 'last_name' => 'Santos',
            'email' => 'maria@example.test', 'password' => bcrypt('secret'),
        ]);
        $customerCart = Cart::create(['store_id' => 1, 'customer_id' => $customer->id, 'session_id' => 'customer-session-000000000000000000000000']);
        $customerCart->items()->create(['product_id' => $this->cable->id, 'name' => 'Demo Cable', 'price' => 500, 'quantity' => 5]);

        $this->withUnencryptedCookie($this->cookieName(), 'earlier-session-0000000000000000000000000')
            ->get(route('cart.mini'))->assertOk()->assertJson(['count' => 0]);

        $this->withCookie($this->cookieName(), $customerCart->session_id)
            ->get(route('cart.mini'))->assertOk()->assertJson(['count' => 0]);

        $this->withCookie($this->cookieName(), str_repeat('x', 300))
            ->get(route('cart.mini'))->assertOk()->assertJson(['count' => 0]);
    }

    public function test_signing_in_moves_the_cookie_cart_into_the_account_and_drops_the_cookie(): void
    {
        $cart = $this->earlierGuestCart();
        $customer = Customer::create([
            'store_id' => 1, 'first_name' => 'Juan', 'last_name' => 'Dela Cruz',
            'email' => 'juan@example.com', 'password' => 'secret-password-1', 'enabled' => true,
        ]);

        $response = $this->withCookie($this->cookieName(), $cart->session_id)
            ->post(route('customer.login.submit'), ['email' => 'juan@example.com', 'password' => 'secret-password-1'])
            ->assertRedirect();

        $forgotten = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === $this->cookieName());
        $this->assertNotNull($forgotten);
        $this->assertTrue($forgotten->isCleared());

        $this->assertNull(Cart::find($cart->id));
        $this->assertSame(2, (int) Cart::where('customer_id', $customer->id)->sole()->items()->sum('quantity'));

        // Signed out, the browser shows no cart, the customer's included.
        $logout = $this->actingAs($customer, 'customer')->post(route('customer.logout'));
        auth('customer')->logout();
        $this->assertTrue(collect($logout->headers->getCookies())->first(fn ($c) => $c->getName() === $this->cookieName())->isCleared());
        $this->assertSame(0, $this->miniCount($this->get(route('cart.mini'))));
    }

    public function test_registering_moves_the_cookie_cart_into_the_new_account(): void
    {
        $cart = $this->earlierGuestCart();

        $this->withCookie($this->cookieName(), $cart->session_id)
            ->post(route('customer.register.submit'), [
                'first_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'maria@example.com',
                'password' => 'secret-password-1', 'password_confirmation' => 'secret-password-1',
            ])->assertRedirect();

        $customer = Customer::where('email', 'maria@example.com')->sole();
        $this->assertSame(2, (int) Cart::where('customer_id', $customer->id)->sole()->items()->sum('quantity'));
        $this->assertNull(Cart::find($cart->id));
    }

    public function test_the_cookie_name_follows_the_session_cookie(): void
    {
        config(['session.cookie' => 'demo_store_session']);

        $this->assertSame('demo_store_session_cart', CartService::guestCookieName());
    }
}
