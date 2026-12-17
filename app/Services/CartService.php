<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\ActivityLogger;
use App\Support\CartLineState;
use App\Support\Pricing\PriceResolver;
use App\Support\Pricing\ResolvedPrice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CartService
{
    private ?Cart $cart = null;
    private int $storeId;

    public function __construct()
    {
        $this->storeId = (int) config('app.store_id', 1);
    }

    /**
     * Read-only lookup. Returns null if the visitor has no cart yet.
     * Use this on read paths (cart page, mini cart, checkout, coupon view) so
     * crawlers and curl-style requests don't manufacture empty cart rows.
     */
    public function findCart(): ?Cart
    {
        if ($this->cart) {
            return $this->cart;
        }

        $customer = Auth::guard('customer')->user();

        if ($customer) {
            $this->cart = Cart::where('customer_id', $customer->id)
                ->where('store_id', $this->storeId)
                ->first();
        } else {
            $this->cart = $this->guestCart();
            if ($this->cart) {
                $this->rememberGuestCart($this->cart);
            }
        }

        return $this->cart;
    }

    /**
     * Get-or-create. Use only on write paths (add to cart, apply coupon
     * to an existing cart, migrate guest cart on login).
     */
    public function getCart(): Cart
    {
        if ($this->findCart()) {
            return $this->cart;
        }

        $customer = Auth::guard('customer')->user();

        if ($customer) {
            $this->cart = Cart::firstOrCreate(
                ['customer_id' => $customer->id, 'store_id' => $this->storeId],
                ['session_id' => session()->getId()]
            );
        } else {
            $sessionId = session()->getId();
            $this->cart = Cart::firstOrCreate(
                ['session_id' => $sessionId, 'store_id' => $this->storeId, 'customer_id' => null],
            );
            $this->rememberGuestCart($this->cart);
        }

        return $this->cart;
    }

    /**
     * The name of the cookie that keeps a guest's cart for longer than a
     * session lasts. Derived from the session cookie's name, so two stores
     * on one host keep their carts apart.
     */
    public static function guestCookieName(): string
    {
        return config('session.cookie') . '_cart';
    }

    /**
     * A guest's cart: the one the long-lived cookie names, else the one
     * made in this session (carts from before the cookie existed). A cookie
     * that names no guest cart of this store finds nothing; a customer's
     * cart is never found this way.
     */
    private function guestCart(): ?Cart
    {
        $token = request()->cookie(self::guestCookieName());

        if (is_string($token) && $token !== '' && strlen($token) <= 255) {
            $cart = Cart::where('session_id', $token)
                ->where('store_id', $this->storeId)
                ->whereNull('customer_id')
                ->first();

            if ($cart) {
                return $cart;
            }
        }

        return Cart::where('session_id', session()->getId())
            ->where('store_id', $this->storeId)
            ->whereNull('customer_id')
            ->first();
    }

    /**
     * Set or renew the guest cart cookie: encrypted (as every cookie is),
     * readable by the server only, and sent the way the session cookie is.
     */
    private function rememberGuestCart(Cart $cart): void
    {
        if (! $cart->session_id || $cart->customer_id !== null) {
            return;
        }

        Cookie::queue(Cookie::make(
            self::guestCookieName(),
            $cart->session_id,
            max(1, (int) config('cart.guest_days', 30)) * 24 * 60,
            config('session.path', '/'),
            config('session.domain'),
            config('session.secure'),
            true,
            false,
            config('session.same_site', 'lax'),
        ));
    }

    /** Drop the guest cart cookie (on signing in or out). */
    public static function forgetGuestCookie(): void
    {
        Cookie::queue(Cookie::forget(self::guestCookieName(), config('session.path', '/'), config('session.domain')));
    }

    public function add(int $productId, int $quantity = 1, ?int $variantId = null): CartItem
    {
        $product = Product::where('id', $productId)
            ->where('is_active', true)
            ->firstOrFail();

        if ($product->has_variants && !$variantId) {
            throw ValidationException::withMessages([
                'variant_id' => 'Please select a variant.',
            ]);
        }

        $variant = null;
        $price = $product->price;
        $sku = $product->sku;
        $name = $product->name;
        $variantLabel = null;

        if ($variantId) {
            $variant = ProductVariant::where('id', $variantId)
                ->where('product_id', $productId)
                ->first();

            // Switched off since the page was opened: say so, rather than
            // the bare "not found" a shopper cannot act on.
            if (! $variant || ! $variant->is_active) {
                throw ValidationException::withMessages([
                    'variant_id' => 'That option is no longer available.',
                ]);
            }

            $variant->load('values');
            $price = $variant->price;
            $sku = $variant->sku ?: $product->sku;
            $variantLabel = $variant->name;
        }

        // Check stock availability
        $stockQty = $variant ? $variant->quantity : $product->quantity;
        if ($stockQty <= 0) {
            throw ValidationException::withMessages([
                'quantity' => 'This product is currently out of stock.',
            ]);
        }

        $cart = $this->getCart();
        $existingQtyQuery = $cart->items()->where('product_id', $productId);
        if ($variantId) {
            $existingQtyQuery->where('product_variant_id', $variantId);
        } else {
            $existingQtyQuery->whereNull('product_variant_id');
        }
        $existingQty = $existingQtyQuery->value('quantity') ?? 0;

        if (($existingQty + $quantity) > $stockQty) {
            throw ValidationException::withMessages([
                'quantity' => "Only {$stockQty} available" . ($existingQty > 0 ? " (you already have {$existingQty} in your cart)" : '') . '.',
            ]);
        }

        // Find existing item (handle NULL variant_id explicitly)
        $existingQuery = $cart->items()
            ->where('product_id', $productId);

        if ($variantId) {
            $existingQuery->where('product_variant_id', $variantId);
        } else {
            $existingQuery->whereNull('product_variant_id');
        }

        $existing = $existingQuery->first();

        $totalQty = ($existing ? $existing->quantity : 0) + $quantity;

        // Resolve best price considering customer group and quantity
        $price = self::resolvePrice($product, $variant, $totalQty);

        // Adding again means the shopper wants it: the line is ticked.
        if ($existing) {
            $existing->update([
                'quantity' => $totalQty,
                'price' => $price,
                'name' => $name,
                'variant_label' => $variantLabel,
                'sku' => $sku,
                'image' => self::pictureOf($product, $variant),
                'is_selected' => true,
            ]);

            ActivityLogger::log($cart->customer_id, 'cart_add', "Added {$name} to cart", $product, ['quantity' => $quantity, 'variant' => $variantLabel]);

            return $existing->fresh();
        }

        $item = $cart->items()->create([
            'product_id' => $productId,
            'product_variant_id' => $variantId,
            'quantity' => $quantity,
            'name' => $name,
            'variant_label' => $variantLabel,
            'price' => $price,
            'sku' => $sku,
            'image' => self::pictureOf($product, $variant),
            'is_selected' => true,
        ]);

        ActivityLogger::log($cart->customer_id, 'cart_add', "Added {$name} to cart", $product, ['quantity' => $quantity, 'variant' => $variantLabel]);

        return $item;
    }

    /**
     * Set a line's quantity; zero or less removes it. A line that was
     * short of stock and now fits is ticked again: lowering the quantity is
     * how the shopper says they still want it. A line whose product is gone
     * keeps its price.
     */
    public function update(int $cartItemId, int $quantity): ?CartItem
    {
        $cart = $this->findCart();
        if (!$cart) {
            return null;
        }

        $item = $cart->items()->with(['product.specials', 'product.discounts', 'productVariant'])->findOrFail($cartItemId);

        if ($quantity <= 0) {
            $this->remove($cartItemId);
            return null;
        }

        $blocks = CartLineState::blocksOutOfStock();
        $wasShort = CartLineState::of($item, $blocks) === CartLineState::SHORT;

        $changes = ['quantity' => $quantity];
        if ($item->product) {
            $changes['price'] = self::resolvePrice($item->product, self::lineVariant($item), $quantity);
        }

        $item->fill($changes);
        if ($wasShort && CartLineState::of($item, $blocks) === CartLineState::OK) {
            $item->is_selected = true;
        }
        $item->save();

        return $item->fresh();
    }

    public function remove(int $cartItemId): void
    {
        $cart = $this->findCart();
        if (!$cart) {
            return;
        }
        $cart->items()->where('id', $cartItemId)->delete();
    }

    public function clear(): void
    {
        $cart = $this->findCart();
        if (!$cart) {
            return;
        }
        $cart->items()->delete();
    }

    /** Every line of the cart, whatever its state: what a cart page draws. */
    public function getItems(): Collection
    {
        $cart = $this->findCart();
        if (!$cart) {
            return new \Illuminate\Database\Eloquent\Collection();
        }

        $items = $cart->items()
            ->with(['product.images', 'product.specials', 'product.discounts', 'product.variants', 'productVariant'])
            ->orderBy('id')
            ->get();

        $this->refreshPrices($items);

        return $items;
    }

    /**
     * The chosen lines: ticked by the shopper and buyable now, priced as
     * getItems() prices them. Everything about money (subtotal, shipping,
     * coupons, payment rules, the order itself) is worked out on these.
     */
    public function checkoutItems(?Collection $items = null): Collection
    {
        $items ??= $this->getItems();
        $states = self::lineStates($items);

        return $items->filter(fn (CartItem $item) => $item->is_selected && $states[$item->id] === CartLineState::OK)->values();
    }

    /**
     * The chosen lines for the checkout page. A ticked line that cannot be
     * bought now is unticked in the database first, because the shopper is
     * about to see a page (and a total) without it.
     */
    public function settleForCheckout(?Collection $items = null): Collection
    {
        $items ??= $this->getItems();
        $states = self::lineStates($items);

        $stale = $items->filter(fn (CartItem $item) => $item->is_selected && $states[$item->id] !== CartLineState::OK);
        if ($stale->isNotEmpty()) {
            CartItem::whereIn('id', $stale->pluck('id')->all())
                ->where('cart_id', $stale->first()->cart_id)
                ->update(['is_selected' => false]);
            $stale->each(fn (CartItem $item) => $item->is_selected = false);
        }

        return $this->checkoutItems($items);
    }

    /**
     * Each line's state, by line id.
     *
     * @return array<int, string>
     */
    public static function lineStates(Collection $items): array
    {
        $blocks = CartLineState::blocksOutOfStock();
        $states = [];
        foreach ($items as $item) {
            $states[$item->id] = CartLineState::of($item, $blocks);
        }

        return $states;
    }

    /**
     * What a theme needs to draw one line, the same shape on the cart
     * page, in the mini cart and in every cart write's answer. Stock is
     * only given where the storefront would show it anyway: for a line that
     * is short, or when few are left.
     *
     * @return array<string, mixed>
     */
    public static function presentLine(CartItem $item, string $state, ?bool $blocksOutOfStock = null): array
    {
        $left = in_array($state, [CartLineState::OK, CartLineState::SHORT], true)
            ? CartLineState::stockFor($item, $blocksOutOfStock)
            : null;
        $showLeft = $left !== null && ($state === CartLineState::SHORT || $left <= CartLineState::LOW_STOCK);
        $image = $item->image;

        return [
            'id' => (int) $item->id,
            'name' => (string) $item->name,
            'variant_label' => $item->variant_label,
            'quantity' => (int) $item->quantity,
            'price' => (float) $item->price,
            'line_total' => round((float) $item->price * (int) $item->quantity, 2),
            'image' => $image,
            'image_url' => $image ? \App\Support\Images\ImageCache::url($image, 'cart') : null,
            'url' => CartLineState::hasPage($state) && $item->product ? route('product.show', $item->product->slug) : null,
            'state' => $state,
            'note' => CartLineState::note($state, $left),
            'selected' => (bool) $item->is_selected && $state === CartLineState::OK,
            'selectable' => CartLineState::selectable($state),
            'can_change_variation' => CartLineState::canChangeVariation($item, $state),
            'max' => $showLeft ? max(0, $left) : null,
        ];
    }

    /**
     * Every line presented, in cart order.
     *
     * @return list<array<string, mixed>>
     */
    public static function presentLines(Collection $items): array
    {
        $blocks = CartLineState::blocksOutOfStock();

        return $items->map(fn (CartItem $item) => self::presentLine($item, CartLineState::of($item, $blocks), $blocks))->values()->all();
    }

    /**
     * Tick or untick lines of this cart. Only a line that can be bought now
     * is ticked; any line can be unticked. Ids of other carts' lines are
     * ignored.
     *
     * @param  list<int>  $lineIds
     */
    public function select(array $lineIds, bool $selected): void
    {
        $cart = $this->findCart();
        if (! $cart || $lineIds === []) {
            return;
        }

        $lines = $this->getItems()->whereIn('id', array_map('intval', $lineIds));
        if ($selected) {
            $states = self::lineStates($lines);
            $lines = $lines->filter(fn (CartItem $item) => $states[$item->id] === CartLineState::OK);
        }

        $ids = $lines->pluck('id')->all();
        if ($ids !== []) {
            CartItem::where('cart_id', $cart->id)->whereIn('id', $ids)->update(['is_selected' => $selected]);
        }
    }

    /**
     * Give a line another variation of its product. The variation must be
     * the product's, switched on, and in stock under the same rule as a
     * line's state. When the cart already holds that variation the two
     * lines become one: the quantities are added (capped at the stock when
     * the store blocks orders beyond it) and the other line is removed.
     * Without a merge the quantity stays as it was, so a line asking for
     * more than is left shows as short rather than shrinking unseen.
     * Either way the line is ticked and no longer belongs to an order
     * waiting for payment.
     *
     * @return CartItem the line that now holds the variation
     */
    public function changeVariant(int $lineId, int $variantId): CartItem
    {
        $cart = $this->findCart();
        if (! $cart) {
            throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel(CartItem::class, [$lineId]);
        }

        return DB::transaction(function () use ($cart, $lineId, $variantId) {
            $line = CartItem::where('cart_id', $cart->id)->whereKey($lineId)->lockForUpdate()->firstOrFail();
            $product = $line->product_id ? Product::whereKey($line->product_id)->where('is_active', true)->first() : null;

            if (! $product) {
                throw ValidationException::withMessages(['variant_id' => 'This product is no longer available.']);
            }

            $variant = ProductVariant::whereKey($variantId)
                ->where('product_id', $product->id)
                ->where('is_active', true)
                ->with('values')
                ->first();

            if (! $variant) {
                throw ValidationException::withMessages(['variant_id' => 'That option is no longer available.']);
            }

            $blocks = CartLineState::blocksOutOfStock();
            if ($product->track_stock && $blocks && (int) $variant->quantity <= 0) {
                throw ValidationException::withMessages(['variant_id' => 'That option is out of stock.']);
            }

            $twin = CartItem::where('cart_id', $cart->id)
                ->where('product_id', $product->id)
                ->where('product_variant_id', $variant->id)
                ->whereKeyNot($line->id)
                ->lockForUpdate()
                ->first();

            $target = $twin ?? $line;
            $quantity = $twin ? (int) $twin->quantity + (int) $line->quantity : (int) $line->quantity;
            if ($twin && $product->track_stock && $blocks) {
                $quantity = min($quantity, (int) $variant->quantity);
            }

            if ($twin) {
                $line->delete();
            }

            $product->loadMissing(['specials', 'discounts']);
            $target->forceFill([
                'product_variant_id' => $variant->id,
                'quantity' => $quantity,
                'name' => $product->name,
                'variant_label' => $variant->name,
                'sku' => $variant->sku ?: $product->sku,
                'image' => self::pictureOf($product, $variant),
                'price' => self::resolvePrice($product, $variant, $quantity),
                'is_selected' => true,
                'placed_order_id' => null,
            ])->save();

            return $target->fresh();
        });
    }

    /**
     * Recalculate prices for all cart items based on current pricing rules.
     * Catches: guest→login group pricing, expired/new specials, admin price changes, group changes.
     */
    protected function refreshPrices(Collection $items): void
    {
        $customerGroupId = Auth::guard('customer')->user()?->customer_group_id;

        foreach ($items as $item) {
            // A line whose variation is gone would otherwise be priced as
            // the bare product; it keeps the price it was added at.
            if (in_array(CartLineState::of($item, false), [CartLineState::GONE, CartLineState::VARIATION], true)) {
                continue;
            }

            $correctPrice = self::currentLinePrice($item, $customerGroupId);
            if ($correctPrice === null) {
                continue;
            }

            if (! self::samePrice((float) $item->price, $correctPrice)) {
                $item->update(['price' => $correctPrice]);
                $item->price = $correctPrice;
            }
        }
    }

    /**
     * What a cart line costs right now: the variant's price (which carries
     * its modifier) or the product's, run through the specials and
     * discounts for the customer group, the variant and the line's quantity.
     * Rounded to the cents a price column stores. Null when the product is
     * gone.
     *
     * The cart page, the checkout page and order placement all price a
     * line here, so the figure a shopper is shown is the figure charged.
     */
    public static function currentLinePrice(CartItem $item, ?int $customerGroupId = null): ?float
    {
        $resolved = self::currentLineResolution($item, $customerGroupId);

        return $resolved === null ? null : round((float) $resolved->price, 2);
    }

    /**
     * The whole pricing of a cart line right now: the price, the regular
     * price and the rule behind it. Null when the product is gone.
     */
    public static function currentLineResolution(CartItem $item, ?int $customerGroupId = null): ?ResolvedPrice
    {
        $product = $item->product;
        if (! $product) {
            return null;
        }

        return self::resolution($product, self::lineVariant($item), (int) $item->quantity, $customerGroupId);
    }

    /** The line's variant, when it still exists and still belongs to the line's product. */
    private static function lineVariant(CartItem $item): ?ProductVariant
    {
        $variant = $item->productVariant;

        return $variant !== null && (int) $variant->product_id === (int) $item->product_id ? $variant : null;
    }

    /** Two prices are the same when they agree to the cent. */
    public static function samePrice(float $a, float $b): bool
    {
        return abs(round($a, 2) - round($b, 2)) < 0.005;
    }

    /** How many items the cart holds, every line counted: the badge. */
    public function getCount(): int
    {
        $cart = $this->findCart();

        return $cart ? (int) $cart->items()->sum('quantity') : 0;
    }

    /**
     * The cart's item count (every line) and the subtotal of its chosen
     * lines, from one read of its lines, for a page frame that shows both.
     *
     * @return array{count: int, subtotal: float}
     */
    public function summary(): array
    {
        $items = $this->getItems();

        return [
            'count' => (int) $items->sum('quantity'),
            'subtotal' => (float) $this->checkoutItems($items)->sum(fn ($item) => $item->price * $item->quantity),
        ];
    }

    /** The subtotal of the chosen lines. */
    public function getSubtotal(): float
    {
        return (float) $this->checkoutItems()->sum(fn ($item) => $item->price * $item->quantity);
    }

    /**
     * The picture a line shows: the variation's own, then the product's
     * primary image, then its first gallery image.
     */
    public static function pictureOf(Product $product, ?ProductVariant $variant): ?string
    {
        return $variant?->image
            ?: $product->image
            ?: ($product->relationLoaded('images') ? $product->images->first()?->path : $product->images()->value('path'));
    }

    /**
     * Move a guest's cart into the customer's, on signing in or
     * registering. The guest cart is the one the guest cookie names, else
     * the one of the session that signed in. Lines of the same product and
     * variation are added together; any other line is copied as it is, a
     * line whose product is gone included. Nothing is capped here: a line
     * that now asks for more than is left shows as short. The guest cookie
     * is dropped.
     */
    public function migrateGuestCart(string $guestSessionId, Customer $customer): void
    {
        $token = request()->cookie(self::guestCookieName());
        $guestCart = null;
        if (is_string($token) && $token !== '' && strlen($token) <= 255) {
            $guestCart = Cart::where('session_id', $token)
                ->where('store_id', $this->storeId)
                ->whereNull('customer_id')
                ->first();
        }
        $guestCart ??= Cart::where('session_id', $guestSessionId)
            ->where('store_id', $this->storeId)
            ->whereNull('customer_id')
            ->first();

        self::forgetGuestCookie();
        $this->cart = null;

        if (!$guestCart) {
            return;
        }

        if ($guestCart->items()->count() === 0) {
            $guestCart->delete();

            return;
        }

        DB::transaction(function () use ($guestCart, $customer) {
            $customerCart = Cart::firstOrCreate(
                ['customer_id' => $customer->id, 'store_id' => $this->storeId],
                ['session_id' => session()->getId()]
            );

            foreach ($guestCart->items()->orderBy('id')->get() as $guestItem) {
                $existing = null;
                if ($guestItem->product_id !== null) {
                    $existingQuery = $customerCart->items()
                        ->where('product_id', $guestItem->product_id);

                    if ($guestItem->product_variant_id) {
                        $existingQuery->where('product_variant_id', $guestItem->product_variant_id);
                    } else {
                        $existingQuery->whereNull('product_variant_id');
                        $existingQuery->where('variant_label', $guestItem->variant_label);
                    }

                    $existing = $existingQuery->first();
                }

                if ($existing) {
                    $existing->update([
                        'quantity' => $existing->quantity + $guestItem->quantity,
                        'is_selected' => $existing->is_selected || $guestItem->is_selected,
                    ]);
                } else {
                    $customerCart->items()->create($guestItem->only([
                        'product_id', 'product_variant_id', 'quantity',
                        'name', 'variant_label', 'price', 'sku', 'image', 'is_selected',
                    ]));
                }
            }

            $guestCart->items()->delete();
            $guestCart->delete();
        });
    }

    /**
     * What one unit costs on a line of $qty for the customer group, from
     * the shared PriceResolver: the lowest of the regular price, every
     * running special and the group's qualifying discounts, the variant's
     * own rules replacing the rules for every variant they override. A
     * fixed rule for every variant keeps the variant's difference from the
     * product price on top. A null group means the shopper's own group (see
     * customerGroupId()).
     */
    public static function resolvePrice(Product $product, ?ProductVariant $variant, int $qty = 1, ?int $customerGroupId = null): float
    {
        return (float) self::resolution($product, $variant, $qty, $customerGroupId)->price;
    }

    /** resolvePrice() with the rule behind the price. */
    public static function resolution(Product $product, ?ProductVariant $variant, int $qty = 1, ?int $customerGroupId = null): ResolvedPrice
    {
        $customerGroupId ??= self::customerGroupId();

        return app(PriceResolver::class)->resolve($product, $variant, $customerGroupId, max(1, $qty));
    }

    /**
     * The customer group prices are worked out for: the signed-in
     * customer's, else the store's default group, so guests get the
     * default group's discounts just as the cart charges them.
     */
    public static function customerGroupId(): ?int
    {
        return Auth::guard('customer')->user()?->customer_group_id
            ?? once(fn () => \App\Models\CustomerGroup::defaultId());
    }
}
