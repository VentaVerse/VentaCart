<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\ActivityLogger;
use App\Support\Pricing\PriceResolver;
use App\Support\Pricing\ResolvedPrice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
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
            $this->cart = Cart::where('session_id', session()->getId())
                ->where('store_id', $this->storeId)
                ->whereNull('customer_id')
                ->first();
        }

        return $this->cart;
    }

    /**
     * Get-or-create. Use only on write paths (add to cart, apply coupon
     * to an existing cart, migrate guest cart on login).
     */
    public function getCart(): Cart
    {
        if ($this->cart) {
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
        }

        return $this->cart;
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

        if ($existing) {
            $existing->update([
                'quantity' => $totalQty,
                'price' => $price,
                'name' => $name,
                'variant_label' => $variantLabel,
                'sku' => $sku,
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
        ]);

        ActivityLogger::log($cart->customer_id, 'cart_add', "Added {$name} to cart", $product, ['quantity' => $quantity, 'variant' => $variantLabel]);

        return $item;
    }

    public function update(int $cartItemId, int $quantity): ?CartItem
    {
        $cart = $this->findCart();
        if (!$cart) {
            return null;
        }

        $item = $cart->items()->with(['product.specials', 'product.discounts'])->findOrFail($cartItemId);

        if ($quantity <= 0) {
            $this->remove($cartItemId);
            return null;
        }

        $price = self::resolvePrice($item->product, self::lineVariant($item), $quantity);

        $item->update(['quantity' => $quantity, 'price' => $price]);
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

    public function getItems(): Collection
    {
        $cart = $this->findCart();
        if (!$cart) {
            return new Collection();
        }

        $items = $cart->items()
            ->with(['product.images', 'product.specials', 'product.discounts', 'productVariant'])
            ->get();

        $this->refreshPrices($items);

        return $items;
    }

    /**
     * Recalculate prices for all cart items based on current pricing rules.
     * Catches: guest→login group pricing, expired/new specials, admin price changes, group changes.
     */
    protected function refreshPrices(Collection $items): void
    {
        $customerGroupId = Auth::guard('customer')->user()?->customer_group_id;

        foreach ($items as $item) {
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

    public function getCount(): int
    {
        $customer = Auth::guard('customer')->user();

        if ($customer) {
            $cart = Cart::where('customer_id', $customer->id)
                ->where('store_id', $this->storeId)
                ->first();
        } else {
            $sessionId = session()->getId();
            $cart = Cart::where('session_id', $sessionId)
                ->where('store_id', $this->storeId)
                ->whereNull('customer_id')
                ->first();
        }

        if (!$cart) {
            return 0;
        }

        return (int) $cart->items()->sum('quantity');
    }

    /**
     * The cart's item count and subtotal from one read of its lines, for a
     * page frame that shows both (getCount() and getSubtotal() would each
     * look the cart up again).
     *
     * @return array{count: int, subtotal: float}
     */
    public function summary(): array
    {
        $items = $this->getItems();

        return [
            'count' => (int) $items->sum('quantity'),
            'subtotal' => (float) $items->sum(fn ($item) => $item->price * $item->quantity),
        ];
    }

    public function getSubtotal(): float
    {
        $items = $this->getItems();
        return $items->sum(fn($item) => $item->price * $item->quantity);
    }

    public function migrateGuestCart(string $guestSessionId, Customer $customer): void
    {
        $guestCart = Cart::where('session_id', $guestSessionId)
            ->where('store_id', $this->storeId)
            ->whereNull('customer_id')
            ->first();

        if (!$guestCart || $guestCart->items()->count() === 0) {
            return;
        }

        $customerCart = Cart::firstOrCreate(
            ['customer_id' => $customer->id, 'store_id' => $this->storeId],
            ['session_id' => session()->getId()]
        );

        foreach ($guestCart->items as $guestItem) {
            $existingQuery = $customerCart->items()
                ->where('product_id', $guestItem->product_id);

            if ($guestItem->product_variant_id) {
                $existingQuery->where('product_variant_id', $guestItem->product_variant_id);
            } else {
                $existingQuery->whereNull('product_variant_id');
            }

            $existing = $existingQuery->first();

            if ($existing) {
                $existing->update([
                    'quantity' => $existing->quantity + $guestItem->quantity,
                ]);
            } else {
                $customerCart->items()->create($guestItem->only([
                    'product_id', 'product_variant_id', 'quantity',
                    'name', 'variant_label', 'price', 'sku',
                ]));
            }
        }

        $guestCart->items()->delete();
        $guestCart->delete();

        $this->cart = null;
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
