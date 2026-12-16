<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use App\Models\Concerns\HasRichText;
use App\Support\Costs\Concerns\CostedProduct;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use CostedProduct;
    use HasRichText;

    protected $fillable = [
        'store_id', 'name', 'slug', 'sku', 'brand_id', 'description',
        // The cost inputs. unit_cost is worked out from them on save and is never filled.
        'price', 'cost_amount', 'cost_percentage', 'cost_additional', 'quantity', 'weight', 'weight_unit',
        'length', 'width', 'height',
        'has_variants', 'image', 'is_active', 'date_available', 'sort_order',
        'minimum_quantity', 'track_stock', 'meta_title',
        'meta_description', 'meta_keywords', 'og_title', 'og_description',
        'legacy_oc_id', 'views',
    ];

    protected static function booted(): void
    {
        // Storefront customer-group visibility (admin + CLI bypass it).
        static::addGlobalScope(new \App\Models\Scopes\CustomerGroupVisibilityScope());

        static::creating(function (Product $product) {
            if (is_null($product->date_available)) {
                $product->date_available = now();
            }
        });

        static::created(fn () => \App\Services\BadgeService::clearCache());
        static::updated(fn () => \App\Services\BadgeService::clearCache());
    }

    /**
     * The unit cost also moves when the product gains or loses its Variations: with Variations
     * it holds no cost of its own.
     *
     * @return list<string>
     */
    public function costDependsOn(): array
    {
        return ['price', 'has_variants'];
    }

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'weight' => 'decimal:3',
            'length' => 'decimal:2',
            'width' => 'decimal:2',
            'height' => 'decimal:2',
            'has_variants' => 'boolean',
            'is_active' => 'boolean',
            'track_stock' => 'boolean',
            'date_available' => 'date',
        ];
    }

    /**
     * Fix legacy YouTube iframes missing required attributes for modern browsers.
     */
    protected function description(): Attribute
    {
        return Attribute::make(
            get: function (?string $value) {
                if (!$value || !str_contains($value, 'youtube.com/embed')) {
                    return $value;
                }

                return preg_replace_callback(
                    '/<iframe([^>]*youtube\.com\/embed[^>]*)>/i',
                    function ($match) {
                        $attrs = $match[1];

                        // Remove empty sandbox attribute — it blocks YouTube's JS player entirely
                        $attrs = preg_replace('/\s*sandbox=["\']["\']/', '', $attrs);

                        // Add allow attribute if missing
                        if (!str_contains($attrs, 'allow=')) {
                            $attrs .= ' allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"';
                        }

                        // Add referrerpolicy if missing
                        if (!str_contains($attrs, 'referrerpolicy=')) {
                            $attrs .= ' referrerpolicy="strict-origin-when-cross-origin"';
                        }

                        // Ensure https protocol (replace //www.youtube with https://www.youtube)
                        $attrs = preg_replace('/src=["\']\/\/www\.youtube/', 'src="https://www.youtube', $attrs);

                        return '<iframe' . $attrs . '>';
                    },
                    $value
                );
            },
        );
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'category_product');
    }

    public function customerGroups(): BelongsToMany
    {
        return $this->belongsToMany(CustomerGroup::class, 'customer_group_product');
    }

    /** This product's attribute values (origin, weight ...), one per attribute. */
    public function productAttributes(): HasMany
    {
        return $this->hasMany(ProductAttribute::class);
    }

    /** The values of attributes marked to show on product cards, with their attribute. */
    public function cardAttributes(): HasMany
    {
        return $this->hasMany(ProductAttribute::class)
            ->whereHas('attribute', fn ($q) => $q->where('show_on_card', true))
            ->with('attribute');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function variantTypes(): HasMany
    {
        return $this->hasMany(VariantType::class)->orderBy('sort_order');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    /**
     * A product with variants carries the stock of the ones that are for sale.
     *
     * Owner ruling 2026-10-16: a switched-off variant's units are not stock
     * the shop can sell, so they are left out of the parent's total. The one
     * place that total is computed; the admin save, the ERP and every stock
     * move after an order all come through here.
     */
    public function syncStockFromVariants(): void
    {
        if (! $this->has_variants) {
            return;
        }

        $this->update(['quantity' => (int) $this->variants()->where('is_active', true)->sum('quantity')]);
    }

    public function specials(): HasMany
    {
        return $this->hasMany(ProductSpecial::class)->orderBy('id');
    }

    public function discounts(): HasMany
    {
        return $this->hasMany(ProductDiscount::class)->orderBy('min_quantity')->orderBy('id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'product_tag');
    }

    /** Related products picked by hand, in their order (written by App\Support\RelatedProducts). */
    public function relatedProducts(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'product_related', 'product_id', 'related_id')
            ->withPivot('sort_order')->orderByPivot('sort_order')->orderByPivot('related_id');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(\Extensions\Reviews\Models\Review::class);
    }

    public function seoSuggestions(): HasMany
    {
        return $this->hasMany(\Extensions\Seo\Models\SeoSuggestion::class);
    }

    public function orderProducts(): HasMany
    {
        return $this->hasMany(OrderProduct::class);
    }

    public function approvedReviews(): HasMany
    {
        return $this->hasMany(\Extensions\Reviews\Models\Review::class)->where('status', 'approved')->latest('published_at');
    }

    public function averageRating(): float
    {
        return \App\Support\Reviews::enabled() ? (float) $this->approvedReviews()->avg('rating') : 0.0;
    }

    public function reviewCount(): int
    {
        return \App\Support\Reviews::enabled() ? $this->approvedReviews()->count() : 0;
    }

    /**
     * Products on sale for a customer group: those with a running special,
     * for every group or for this one, that charges less than the regular
     * price for one unit on the product's own row or on a variant that can
     * be bought. A discount alone is a standing group price, not a sale, so
     * it never lists a product here (the card still shows it slashed, see
     * DisplayPrice::isSale()). A null group means no group: only the
     * specials for every group count.
     *
     * The SQL form of the shared resolver's onSale(), written in SQL so a
     * paginated listing can filter by it. A fixed special for every variant
     * keeps each variant's difference from the product's price, so it saves
     * whenever its value is below the product's own price; a variant's own
     * fixed special is compared with that variant's price. A percentage off
     * saves whenever it takes something off a price above zero.
     */
    public function scopeOnSaleFor(Builder $query, ?int $customerGroupId): Builder
    {
        $productPrice = $query->qualifyColumn('price');
        $productId = $query->qualifyColumn('id');

        return $query->whereHas('specials', function (Builder $special) use ($customerGroupId, $productPrice, $productId) {
            $type = $special->qualifyColumn('price_type');
            $value = $special->qualifyColumn('value');
            $variation = $special->qualifyColumn('variation_id');
            $buyable = fn (\Illuminate\Database\Query\Builder $variants) => $variants->selectRaw('1')->from('product_variants as sale_variants')
                ->where('sale_variants.is_active', true);

            $special->runningAt()->forGroup($customerGroupId)->where(fn (Builder $saves) => $saves
                ->where(fn (Builder $every) => $every
                    ->whereNull($variation)
                    ->where(fn (Builder $kind) => $kind
                        ->where(fn (Builder $fixed) => $fixed->where($type, 'fixed')->whereColumn($value, '<', $productPrice))
                        ->orWhere(fn (Builder $percent) => $percent->where($type, 'percent')->where($value, '>', 0)
                            ->where(fn (Builder $priced) => $priced->where($productPrice, '>', 0)
                                ->orWhereExists(fn ($variants) => $buyable($variants)
                                    ->whereColumn('sale_variants.product_id', $productId)
                                    ->where('sale_variants.price', '>', 0))))))
                ->orWhereExists(fn ($variants) => $buyable($variants)
                    ->whereColumn('sale_variants.id', $variation)
                    ->where(fn ($kind) => $kind
                        ->where(fn ($fixed) => $fixed->where($type, 'fixed')->whereColumn($value, '<', 'sale_variants.price'))
                        ->orWhere(fn ($percent) => $percent->where($type, 'percent')->where($value, '>', 0)
                            ->where('sale_variants.price', '>', 0)))));
        });
    }

    /** Fields themes print as HTML (see App\Support\RichText). */
    public function richTextFields(): array
    {
        return ['description'];
    }
}
