<?php

namespace Extensions\ErpSync\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\VariantType;
use App\Support\CatalogAdapters\StoredVariations;
use App\Support\Costs\ProductCost;
use Extensions\ErpSync\Http\CostField;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ErpVariantController extends Controller
{
    use \App\Http\Controllers\Api\LogsApiCalls;

    /**
     * GET /api/v1/products/{sku}/variants
     * List all variants for a product.
     */
    public function index(Request $request, string $sku): JsonResponse
    {
        $product = Product::where('sku', $sku)
            ->with(['variantTypes.values', 'variants.values'])
            ->first();

        if (!$product) {
            return $this->logAndRespond($request, ['error' => 'Product not found'], 404, $sku);
        }

        $data = [
            'product_id' => $product->id,
            'product_sku' => $product->sku,
            'variant_types' => $product->variantTypes->map(function ($type) {
                return [
                    'id' => $type->id,
                    'name' => $type->name,
                    'values' => $type->values->map(function ($val) {
                        return ['id' => $val->id, 'value' => $val->value];
                    }),
                ];
            }),
            'variants' => $product->variants->map(function ($variant) {
                return $this->formatVariant($variant);
            }),
        ];

        return $this->logAndRespond($request, $data, 200, $sku);
    }

    /**
     * GET /api/v1/variants/{sku}
     * Show a single variant by its SKU.
     */
    public function show(Request $request, string $sku): JsonResponse
    {
        $variant = ProductVariant::where('sku', $sku)
            ->with(['product:id,name,sku,slug', 'values'])
            ->first();

        if (!$variant) {
            return $this->logAndRespond($request, ['error' => 'Variant not found'], 404, $sku);
        }

        $data = $this->formatVariant($variant);
        $data['product'] = [
            'id' => $variant->product->id,
            'name' => $variant->product->name,
            'sku' => $variant->product->sku,
            'slug' => $variant->product->slug,
        ];

        return $this->logAndRespond($request, $data, 200, $sku);
    }

    /**
     * PUT /api/v1/variants/{sku}
     * Update a variant's price, quantity, cost, status.
     */
    public function update(Request $request, string $sku): JsonResponse
    {
        $variant = ProductVariant::where('sku', $sku)->first();

        if (!$variant) {
            return $this->logAndRespond($request, ['error' => 'Variant not found'], 404, $sku);
        }

        $validated = $request->validate([
            'quantity' => 'sometimes|integer|min:0',
            'price' => 'sometimes|numeric|min:0',
            'cost' => 'nullable|numeric|min:0',
            'weight' => 'nullable|numeric|min:0',
            'status' => 'sometimes|boolean',
        ]);

        $fillable = [];
        if ($request->has('quantity')) $fillable['quantity'] = $validated['quantity'];
        if ($request->has('price')) $fillable['price'] = $validated['price'];
        if ($request->has('cost')) $fillable += CostField::columns($validated['cost'] ?? null);
        if ($request->has('weight')) $fillable['weight'] = $validated['weight'] ?? null;
        if ($request->has('status')) $fillable['is_active'] = $validated['status'];

        $variant->update($fillable);

        // Sync parent product quantity (switched-on variants only)
        $product = $variant->product;
        $product->syncStockFromVariants();

        $variant->load(['product:id,name,sku', 'values']);

        $data = $this->formatVariant($variant);
        $data['product_sku'] = $variant->product->sku;

        return $this->logAndRespond($request, $data, 200, $sku);
    }

    /**
     * POST /api/v1/products/{sku}/variants
     * Set the Variations of an existing product: each row updates the stored Variation it
     * matches (by SKU, then option values), the rest are created, and stored ones no row
     * matches are removed. Expects variant_types + variants arrays.
     */
    public function store(Request $request, string $sku): JsonResponse
    {
        $product = Product::where('sku', $sku)->first();

        if (!$product) {
            return $this->logAndRespond($request, ['error' => 'Product not found'], 404, $sku);
        }

        $validated = $request->validate([
            'variant_types' => 'required|array|min:1|max:2',
            'variant_types.*.name' => 'required|string|max:100',
            'variant_types.*.values' => 'required|array|min:1',
            'variant_types.*.values.*' => 'required|string|max:100',
            'variants' => 'required|array|min:1',
            'variants.*.sku' => 'required|string|max:100',
            'variants.*.price' => 'required|numeric|min:0',
            'variants.*.quantity' => 'nullable|integer|min:0',
            'variants.*.cost' => 'nullable|numeric|min:0',
            'variants.*.weight' => 'nullable|numeric|min:0',
            'variants.*.status' => 'nullable|boolean',
            'variants.*.value_keys' => 'required|array',
            'variants.*.value_keys.*' => 'required|string',
        ]);

        $created = DB::transaction(function () use ($product, $validated) {
            // Read before the types are rebuilt: a stored Variation's option values are named
            // through its types, which the next line deletes.
            $stored = StoredVariations::read($product);

            // The types and their values are rebuilt; the Variations are matched (by SKU, then
            // by option values, see VariationMatcher) so each keeps its id, and with it its
            // specials, discounts, costs, photo, cart lines and order lines.
            $product->variantTypes()->delete();

            // Create variant types
            $typeValueMap = [];
            $valueNames = [];
            foreach ($validated['variant_types'] as $typeIndex => $typeData) {
                $variantType = $product->variantTypes()->create([
                    'name' => $typeData['name'],
                    'sort_order' => $typeIndex,
                ]);

                foreach ($typeData['values'] as $valueIndex => $valueText) {
                    $typeValue = $variantType->values()->create([
                        'value' => $valueText,
                        'sort_order' => $valueIndex,
                    ]);
                    $typeValueMap["{$typeIndex}_{$valueIndex}"] = $typeValue->id;
                    $valueNames["{$typeIndex}_{$valueIndex}"] = StoredVariations::valueKey($typeData['name'], $valueText);
                }
            }

            $rows = [];
            foreach ($validated['variants'] as $index => $variantData) {
                $rows[$index] = [
                    'sku' => $variantData['sku'],
                    'values' => array_values(array_intersect_key($valueNames, array_flip($variantData['value_keys']))),
                ];
            }
            $match = $stored->match($rows);

            // Update each matched Variation, create the rest
            $created = [];
            foreach ($validated['variants'] as $index => $variantData) {
                $variant = $stored->forRow($product, $match, $index);
                $variant->sku = $variantData['sku'];
                $variant->fill([
                    'price' => $variantData['price'],
                    'quantity' => $variantData['quantity'] ?? 0,
                    ...CostField::columns($variantData['cost'] ?? null),
                    'weight' => $variantData['weight'] ?? null,
                    'is_active' => $variantData['status'] ?? true,
                ]);
                $variant->save();

                // Attach variant type values
                $valueIds = [];
                foreach ($variantData['value_keys'] as $key) {
                    if (isset($typeValueMap[$key])) {
                        $valueIds[] = $typeValueMap[$key];
                    }
                }
                // sync, not attach: a matched Variation may still hold links.
                $variant->values()->sync($valueIds);

                $created[] = [
                    'id' => $variant->id,
                    'sku' => $variant->sku,
                    'price' => $variant->price,
                    'quantity' => $variant->quantity,
                ];
            }

            // The stored Variations no row is.
            if ($match->unmatched !== []) {
                $product->variants()->whereKey($match->unmatched)->delete();
            }

            $product->update(['has_variants' => true]);
            $product->syncStockFromVariants();
            // A product with Variations holds no cost of its own; each Variation carries its own.
            app(ProductCost::class)->refresh($product);

            return $created;
        });

        $data = [
            'product_id' => $product->id,
            'product_sku' => $product->sku,
            'variants_created' => count($created),
            'variants' => $created,
        ];

        return $this->logAndRespond($request, $data, 201, $sku);
    }

    private function formatVariant(ProductVariant $variant): array
    {
        return [
            'id' => $variant->id,
            'sku' => $variant->sku,
            'price' => $variant->price,
            'cost' => CostField::read($variant),
            'quantity' => $variant->quantity,
            'weight' => $variant->weight,
            'is_active' => $variant->is_active,
            'option_values' => $variant->values->map(function ($val) {
                return ['id' => $val->id, 'value' => $val->value];
            }),
            'updated_at' => $variant->updated_at?->toIso8601String(),
        ];
    }
}
