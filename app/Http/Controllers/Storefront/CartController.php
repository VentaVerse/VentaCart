<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\CartSelectionRequest;
use App\Http\Requests\Storefront\CartVariationRequest;
use App\Http\Requests\Storefront\ShippingEstimateRequest;
use App\Models\CartItem;
use App\Services\CartService;
use App\Support\CartGroups;
use App\Support\CartLineState;
use App\Support\CartLineVariations;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class CartController extends Controller
{
    public function __construct(
        private CartService $cartService
    ) {}

    /**
     * The cart page. A theme that predates ticking still gets what it
     * always did (items, subtotal, the out-of-stock and unavailable ids,
     * the groups); cartLines carries each line's state and whether it is
     * ticked, and subtotal is the chosen lines' subtotal.
     */
    public function index()
    {
        $items = $this->cartService->getItems();
        $cartLines = CartService::presentLines($items);
        $lineStates = array_column($cartLines, 'state', 'id');

        $subtotal = (float) collect($cartLines)->where('selected', true)->sum('line_total');

        $outOfStockIds = array_keys(array_filter($lineStates, fn ($state) => in_array($state, [CartLineState::SHORT, CartLineState::OUT], true)));
        $unavailableIds = array_keys(array_filter($lineStates, fn ($state) => in_array($state, [CartLineState::VARIATION, CartLineState::GONE], true)));

        $hasOutOfStock = !empty($outOfStockIds);
        $hasUnavailable = !empty($unavailableIds);

        // Lines grouped by an extension (one group per seller, say), or
        // null for the plain list. Core checked the groups already.
        $cartGroups = CartGroups::for($items);

        return view('cart.index', compact('items', 'subtotal', 'hasOutOfStock', 'outOfStockIds', 'hasUnavailable', 'unavailableIds', 'cartGroups', 'cartLines', 'lineStates'));
    }

    public function add(Request $request): JsonResponse
    {
        $request->validate([
            'product_id' => 'required|integer|exists:products,id',
            'quantity' => 'integer|min:1',
            'variant_id' => 'nullable|integer|exists:product_variants,id',
        ]);

        $line = $this->cartService->add(
            $request->integer('product_id'),
            $request->integer('quantity', 1),
            $request->integer('variant_id') ?: null,
        );

        // The line that took the product, so a page can show it first.
        return $this->answer(['message' => 'Added to cart', 'line_id' => (int) $line->id]);
    }

    public function update(Request $request, CartItem $cartItem): JsonResponse
    {
        $request->validate([
            'quantity' => 'required|integer|min:0|max:100000',
        ]);

        $this->authorizeLine($cartItem);

        $newQty = $request->integer('quantity');

        // Raising a quantity stops at what is left when the store blocks
        // orders beyond stock; a line already over it can only come down.
        $stockWarning = null;
        $availableStock = null;
        if ($newQty > 0) {
            $cartItem->loadMissing(['product', 'productVariant']);
            $availableStock = CartLineState::stockFor($cartItem);

            if ($availableStock !== null && $newQty > $availableStock && $newQty > (int) $cartItem->quantity) {
                $stockWarning = "Only {$availableStock} available in stock.";
                $newQty = max((int) $cartItem->quantity, $availableStock);
            }
        }

        $updated = $this->cartService->update($cartItem->id, $newQty);

        $extra = [
            'quantity' => $newQty,
            // Recomputed per-unit price (tier may have changed) so the line refreshes.
            'price' => $updated ? (float) $updated->price : null,
        ];

        if ($stockWarning) {
            $extra['stock_warning'] = $stockWarning;
            $extra['available_stock'] = $availableStock;
        }

        return $this->answer($extra);
    }

    public function remove(CartItem $cartItem): JsonResponse
    {
        $this->authorizeLine($cartItem);

        $this->cartService->remove($cartItem->id);

        return $this->answer();
    }

    /** Tick or untick lines of the visitor's cart. Only a line that can be bought is ticked. */
    public function select(CartSelectionRequest $request): JsonResponse
    {
        $cart = $this->cartService->findCart();
        $ids = $request->lineIds();

        if (! $cart || CartItem::where('cart_id', $cart->id)->whereIn('id', $ids)->count() !== count($ids)) {
            abort(403);
        }

        $this->cartService->select($ids, $request->boolean('selected'));

        return $this->answer();
    }

    /** What the variation window needs for one line. */
    public function variations(CartItem $cartItem): JsonResponse
    {
        $this->authorizeLine($cartItem);

        $cartItem->loadMissing(['product.variants', 'productVariant']);
        $state = CartLineState::of($cartItem);

        if (! CartLineState::canChangeVariation($cartItem, $state)) {
            return response()->json([
                'success' => false,
                'message' => 'This product has no other variations to choose from.',
                'data' => null,
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => '',
            'data' => CartLineVariations::for($cartItem),
        ]);
    }

    /** Give a line another variation of its product, merging it into a line that already has it. */
    public function changeVariation(CartVariationRequest $request, CartItem $cartItem): JsonResponse
    {
        $this->authorizeLine($cartItem);

        $line = $this->cartService->changeVariant($cartItem->id, (int) $request->validated('variant_id'));

        return $this->answer([
            'line_id' => (int) $line->id,
            'merged' => (int) $line->id !== (int) $cartItem->id,
        ]);
    }

    public function mini(): JsonResponse
    {
        $items = $this->cartService->getItems();
        $lines = CartService::presentLines($items);

        return response()->json([
            'items' => $lines,
            'subtotal' => $this->chosenSubtotal($lines),
            'count' => (int) $items->sum('quantity'),
            'groups' => CartGroups::for($items),
        ]);
    }

    /** Rate limited (shipping-quotes): every estimate asks each shipping provider, some of them a courier's API. */
    public function estimateShipping(ShippingEstimateRequest $request)
    {
        // Quoted for the chosen lines: what the order would ship.
        $items = $this->cartService->checkoutItems();
        $subtotal = (float) $items->sum(fn ($item) => $item->price * $item->quantity);

        $quoteService = app(\App\Services\Shipping\ShippingQuoteService::class);
        $quotes = $quoteService->getQuotes([
            'country_id' => $request->input('country_id'),
            'province' => $request->input('state', ''),
            'city' => $request->input('city'),
            'barangay' => $request->input('barangay', ''),
        ], $items, $subtotal);

        return response()->json(['methods' => $quotes]);
    }

    public function clear()
    {
        $this->cartService->clear();

        return redirect()->route('cart.index');
    }

    /** The line must be in the visitor's own cart. */
    private function authorizeLine(CartItem $cartItem): void
    {
        $cart = $this->cartService->findCart();
        if (! $cart || (int) $cartItem->cart_id !== (int) $cart->id) {
            abort(403);
        }
    }

    /**
     * Every cart write answers the same way, so a page follows the server:
     * the item count (every line), the chosen lines' subtotal, each line as
     * the cart page draws it, and the groups.
     *
     * @param  array<string, mixed>  $extra
     */
    private function answer(array $extra = []): JsonResponse
    {
        $items = $this->cartService->getItems();
        $lines = CartService::presentLines($items);

        return response()->json(array_merge([
            'success' => true,
            'count' => (int) $items->sum('quantity'),
            'subtotal' => $this->chosenSubtotal($lines),
            'lines' => $lines,
            'groups' => CartGroups::for($items),
        ], $extra));
    }

    /** @param  list<array<string, mixed>>  $lines */
    private function chosenSubtotal(array $lines): float
    {
        return round((float) collect($lines)->where('selected', true)->sum('line_total'), 2);
    }
}
