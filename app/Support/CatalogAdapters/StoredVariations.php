<?php

namespace App\Support\CatalogAdapters;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\Catalog\VariationMatch;
use App\Support\Catalog\VariationMatcher;
use Illuminate\Support\Collection;

/**
 * This store's side of VariationMatcher: reads a product's stored Variations in the shape
 * the matcher takes, and names option values the way both sides of a save can agree on.
 *
 * A save rebuilds the product's types and values, so their ids change on every save and
 * cannot identify a combination from one save to the next. An option value is named
 * instead by its type's name and its own text, trimmed and ignoring case.
 */
final class StoredVariations
{
    /**
     * @param  Collection<int, ProductVariant>  $variations  keyed by id
     * @param  list<array{id: int, sku: ?string, values: list<string>}>  $shapes
     */
    private function __construct(
        public readonly Collection $variations,
        private readonly array $shapes,
    ) {}

    /**
     * The product's stored Variations, read under a lock on the product row so two saves of
     * the same product take turns instead of both matching against the same stored rows.
     * Call it inside the save's transaction, before the types and values are rebuilt.
     */
    public static function read(Product $product): self
    {
        Product::withoutGlobalScopes()->whereKey($product->getKey())->lockForUpdate()->value('id');

        $variations = ProductVariant::query()
            ->where('product_id', $product->getKey())
            ->with('values.variantType')
            ->orderBy('id')
            ->get()
            ->keyBy('id');

        $shapes = $variations->map(fn (ProductVariant $variation): array => [
            'id' => (int) $variation->id,
            'sku' => $variation->sku,
            'values' => $variation->values
                ->filter(fn ($value) => $value->variantType !== null)
                ->map(fn ($value): string => self::valueKey($value->variantType->name, $value->value))
                ->values()
                ->all(),
        ])->values()->all();

        return new self($variations, $shapes);
    }

    /**
     * @param  array<int|string, array{id?: mixed, sku?: mixed, values?: list<string>}>  $rows
     */
    public function match(array $rows): VariationMatch
    {
        return VariationMatcher::match($this->shapes, $rows);
    }

    /** The stored Variation a row matched, or a new unsaved one for the product. */
    public function forRow(Product $product, VariationMatch $match, int|string $rowKey): ProductVariant
    {
        $id = $match->idFor($rowKey);

        return $id !== null && $this->variations->has($id)
            ? $this->variations->get($id)
            : new ProductVariant(['product_id' => $product->getKey()]);
    }

    /** One option value, named by its type and its text. */
    public static function valueKey(string $type, string $value): string
    {
        return mb_strtolower(trim($type)) . "\u{1F}" . mb_strtolower(trim($value));
    }
}
