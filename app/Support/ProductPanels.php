<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\HtmlString;

/**
 * Fragments extensions add to the product page, in fixed places a theme
 * draws: after the buying controls (a delivery estimate, who sells it) and
 * below the product's details (a size guide, a seller's other products).
 *
 * A fragment is an Htmlable (a rendered view, an HtmlString), printed as
 * given, or a plain string, which is text and is escaped. Markup comes
 * only from an Htmlable, so a name someone typed that ends up in a string
 * can never run as script on the product page. A callable that throws, or
 * a view that fails to draw, is reported and left out; the page still
 * draws.
 */
final class ProductPanels
{
    /** In the buying column, after the add to cart controls. */
    public const BUY_AFTER = 'product.buy.after';

    /** Full width, below the product's details and before related products. */
    public const DETAILS_AFTER = 'product.details.after';

    public const SLOTS = [self::BUY_AFTER, self::DETAILS_AFTER];

    /** @var array<string, list<callable>> */
    private static array $panels = [];

    /**
     * From an extension's service provider.
     *
     * @param  callable(Product): (Htmlable|string|null)  $fn
     */
    public static function add(string $slot, callable $fn): void
    {
        if (! in_array($slot, self::SLOTS, true)) {
            Log::warning('A product panel was refused: unknown slot.', ['slot' => $slot]);

            return;
        }

        self::$panels[$slot][] = $fn;
    }

    public static function has(string $slot): bool
    {
        return (self::$panels[$slot] ?? []) !== [];
    }

    public static function forget(): void
    {
        self::$panels = [];
    }

    /** The fragments of one slot, joined in the order they were added. */
    public static function render(string $slot, Product $product): HtmlString
    {
        $html = '';
        foreach (self::$panels[$slot] ?? [] as $fn) {
            $html .= ExtensionFragment::html(ExtensionFragment::guard(fn () => $fn($product)));
        }

        return new HtmlString($html);
    }
}
