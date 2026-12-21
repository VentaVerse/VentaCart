<?php

namespace Extensions\ErpSync\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use Extensions\ErpSync\Http\PriceRows;
use Extensions\ErpSync\Http\Requests\PutDiscountsRequest;
use Extensions\ErpSync\Http\Requests\PutSpecialsRequest;
use Illuminate\Http\JsonResponse;
use App\Support\Pricing\PriceListScope;
use App\Support\Pricing\PricingWriter;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A product's special prices and discounts, read and replaced by the ERP.
 *
 * Version 1 of this API knows specials for every customer group and every
 * Variation, and discounts for every Variation. A PUT replaces exactly those
 * rows through the shared pricing writer, in one transaction: a special the
 * admin set for one customer group, and any row for one Variation, are kept
 * as they are, because the ERP never read them. Values are taken at 2 decimal
 * places, rounded half up, as the old columns stored them. Prices belong to
 * the product, never to one variant: a variant SKU is answered with the
 * product SKU to send instead.
 */
class ErpPricingController extends Controller
{
    use \App\Http\Controllers\Api\LogsApiCalls;

    public function specials(Request $request, string $sku): JsonResponse
    {
        $product = Product::where('sku', $sku)->first();
        if (! $product) {
            return $this->notFound($request, $sku);
        }

        return $this->logAndRespond($request, ['specials' => PriceRows::specials($product)], 200, $sku);
    }

    public function replaceSpecials(PutSpecialsRequest $request, string $sku): JsonResponse
    {
        $product = Product::where('sku', $sku)->first();
        if (! $product) {
            return $this->notFound($request, $sku);
        }

        // The writer reads each offset and stores the moment on the store's clock.
        $rows = array_map(fn (array $row): array => [
            'variation_id' => null,
            'customer_group_id' => null,
            'price_type' => $row['type'],
            'value' => self::twoPlaces($row['value']),
            'starts_at' => $row['starts_at'] ?? null,
            'ends_at' => $row['ends_at'],
        ], $request->validated('specials'));

        try {
            DB::transaction(function () use ($product, $rows) {
                Product::withoutGlobalScopes()->whereKey($product->id)->lockForUpdate()->first();

                // The specials for one customer group go back in as they are.
                $kept = $product->specials()->whereNull('variation_id')->whereNotNull('customer_group_id')->orderBy('id')->get()
                    ->map(fn ($special): array => [
                        'variation_id' => null,
                        'customer_group_id' => (int) $special->customer_group_id,
                        'price_type' => (string) $special->price_type,
                        'value' => (string) $special->value,
                        'starts_at' => $special->getRawOriginal('starts_at'),
                        'ends_at' => $special->getRawOriginal('ends_at'),
                    ])->all();

                // Version 1 always accepted overlapping specials; the lowest price wins.
                app(PricingWriter::class)->asSystem()->allowingOverlaps()
                    ->replaceSpecials($product, [...$rows, ...$kept], PriceListScope::allVariations());
            });
        } catch (ValidationException $e) {
            return $this->refused($request, $e, $sku);
        }

        $product->unsetRelation('specials');

        return $this->logAndRespond($request, ['specials' => PriceRows::specials($product)], 200, $sku);
    }

    public function discounts(Request $request, string $sku): JsonResponse
    {
        $product = Product::where('sku', $sku)->first();
        if (! $product) {
            return $this->notFound($request, $sku);
        }

        return $this->logAndRespond($request, ['discounts' => PriceRows::discounts($product)], 200, $sku);
    }

    public function replaceDiscounts(PutDiscountsRequest $request, string $sku): JsonResponse
    {
        $product = Product::where('sku', $sku)->first();
        if (! $product) {
            return $this->notFound($request, $sku);
        }

        $rows = array_map(fn (array $row): array => [
            'variation_id' => null,
            'customer_group_id' => $row['customer_group_id'],
            'min_quantity' => (int) $row['min_quantity'],
            'price_type' => $row['type'],
            'value' => self::twoPlaces($row['value']),
        ], $request->validated('discounts'));

        try {
            app(PricingWriter::class)->asSystem()
                ->replaceDiscounts($product, $rows, PriceListScope::allVariations());
        } catch (ValidationException $e) {
            return $this->refused($request, $e, $sku);
        }

        $product->unsetRelation('discounts');

        return $this->logAndRespond($request, ['discounts' => PriceRows::discounts($product)], 200, $sku);
    }

    /**
     * A value as the old 2-place column stored it: rounded half up, as a
     * decimal string. A JSON number arrives as a float, and its shortest
     * written form (99.995) is the value meant.
     */
    private static function twoPlaces(mixed $value): string
    {
        $written = is_float($value) ? (string) $value : trim((string) $value);

        return (string) BigDecimal::of($written)->toScale(2, RoundingMode::HALF_UP);
    }

    /** A list the pricing rules refuse, answered and logged like a refused request. */
    private function refused(Request $request, ValidationException $e, string $sku): JsonResponse
    {
        return $this->logAndRespond($request, [
            'message' => collect($e->errors())->flatten()->first(),
            'errors' => $e->errors(),
        ], 422, $sku);
    }

    /**
     * The 404 for a SKU that is not a product's. A variant's SKU is answered
     * with its product's SKU, since that is the one to send.
     */
    private function notFound(Request $request, string $sku): JsonResponse
    {
        $parentSku = ProductVariant::where('sku', $sku)->first()?->product?->sku;

        $error = $parentSku !== null
            ? "{$sku} is a variant; prices belong to product {$parentSku}"
            : 'Product not found';

        return $this->logAndRespond($request, ['error' => $error], 404, $sku);
    }
}
