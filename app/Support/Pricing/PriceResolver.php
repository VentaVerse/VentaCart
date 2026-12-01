<?php

namespace App\Support\Pricing;

use App\Support\Pricing\Contracts\PricedCatalog;
use App\Support\Pricing\Models\ProductDiscount;
use App\Support\Pricing\Models\ProductSpecial;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * The one place that decides what a buyer pays for one row: the lowest of the regular price,
 * every running special for the buyer's group and every qualifying discount, after a
 * Variation's own rows have replaced the all-Variations rows they override. A row with no
 * group is for every group, and a special wins a tie with a discount. An app's SQL filters
 * (an on-sale list, say) mirror this rule, so a change here must be made there too.
 *
 * It holds no state, so one instance can price any number of rows in a request. The catalog's
 * prices and Variations are read through the app's PricedCatalog.
 */
class PriceResolver
{
    public function __construct(protected PricedCatalog $catalog) {}

    /** The one catalog price read: the Variation's price, else the product's, at 4 places. */
    public function regularPrice(Model $product, ?Model $variation = null): string
    {
        return $this->catalog->regularPrice($product, $variation);
    }

    /**
     * What one buyer pays for one row. A null Variation prices the product's own row, with the
     * all-Variations rows only. A null group means no group: only the all-groups specials and
     * discounts qualify (callers pass the buyer's group, or the default group for a guest). A
     * group id that names no row matches no group's row, so it prices as null.
     *
     * Reads the loaded specials and discounts, and loads whichever is missing.
     *
     * @throws InvalidArgumentException on a quantity below 1 or a Variation of another product
     */
    public function resolve(Model $product, ?Model $variation, ?int $customerGroupId,
        int $quantity = 1, ?CarbonInterface $at = null): ResolvedPrice
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException('The quantity must be at least 1.');
        }

        if ($variation !== null && (int) $variation->product_id !== (int) $product->getKey()) {
            throw new InvalidArgumentException('That Variation belongs to another product.');
        }

        $at = DateWindow::moment($at);
        $this->loadRules($product);

        $regular = $this->regularPrice($product, $variation);
        $productPrice = $this->catalog->productPrice($product);
        $regularCents = PriceMath::cents(PriceMath::units($regular));
        $context = [$regular, $productPrice, $regularCents];

        $specials = $this->rowsFor($product->specials, $variation);
        $discounts = $this->rowsFor($product->discounts, $variation);

        $candidates = [];
        $bestSpecial = null;
        $bestDiscount = null;

        $ownSpecialKeys = $this->ownSpecialKeys($specials, $variation, $customerGroupId, $at);

        foreach ($specials as $row) {
            $reason = $this->specialReason($row, $customerGroupId, $ownSpecialKeys, $at);

            $candidates[] = $candidate = $this->candidate(ResolvedPrice::SPECIAL, $row, $reason, $context);
            $bestSpecial = $this->better($candidate, $bestSpecial);
        }

        // The replacement key counts every own row, whatever its group or minimum, so an
        // own row replaces its all-Variations twin even for a buyer it does not apply to.
        $ownKeys = $discounts
            ->filter(fn (ProductDiscount $row) => $row->variation_id !== null)
            ->map(fn (ProductDiscount $row) => $this->discountKey($row))
            ->flip();

        foreach ($discounts as $row) {
            $reason = match (true) {
                ! $this->forGroup($row, $customerGroupId) => PriceCandidate::OTHER_GROUP,
                (int) $row->min_quantity > $quantity => PriceCandidate::QUANTITY_NOT_REACHED,
                $row->variation_id === null && $ownKeys->has($this->discountKey($row)) => PriceCandidate::REPLACED,
                default => null,
            };

            $candidates[] = $candidate = $this->candidate(ResolvedPrice::DISCOUNT, $row, $reason, $context);
            $bestDiscount = $this->better($candidate, $bestDiscount);
        }

        // A special wins a tie with a discount.
        $winner = $bestSpecial !== null && ($bestDiscount === null || $bestSpecial[0] <= $bestDiscount[0])
            ? $bestSpecial
            : $bestDiscount;
        $won = $winner[1] ?? null;

        return new ResolvedPrice(
            price: PriceMath::format($winner[0] ?? $regularCents),
            regularPrice: PriceMath::format($regularCents),
            source: $won?->kind,
            special: $won?->kind === ResolvedPrice::SPECIAL ? $won->row : null,
            discount: $won?->kind === ResolvedPrice::DISCOUNT ? $won->row : null,
            allVariationsRule: $won !== null && $won->row->variation_id === null,
            unpriced: $regularCents === 0 && ! PriceModels::allowZeroPrice(),
            candidates: $candidates,
        );
    }

    /**
     * The lowest price over the buyable Variations at quantity 1, which a list shows as
     * "from". A tie goes to the first in display order. A product with no buyable Variation
     * prices as its own row. Unpriced Variations are skipped unless all are. Pass products
     * with their specials and discounts loaded when pricing a list; anything missing is loaded
     * one query each.
     */
    public function fromPrice(Model $product, ?int $customerGroupId, ?CarbonInterface $at = null): ResolvedPrice
    {
        $best = null;
        $bestCents = null;

        foreach ($this->catalog->variations($product) as $variation) {
            $resolved = $this->resolve($product, $variation, $customerGroupId, 1, $at);
            $cents = PriceMath::cents(PriceMath::units($resolved->price));

            // An unpriced Variation must not show as "from 0.00" beside priced ones, so it
            // only stands in while every Variation is unpriced.
            $better = match (true) {
                $best === null => true,
                $best->unpriced !== $resolved->unpriced => $best->unpriced,
                default => $cents < $bestCents,
            };

            if ($better) {
                $best = $resolved;
                $bestCents = $cents;
            }
        }

        return $best ?? $this->resolve($product, null, $customerGroupId, 1, $at);
    }

    /**
     * Every minimum quantity above 1 that a discount for this group names, ascending, whether
     * or not it lowers the price: on one Variation, its own rows and the all-Variations rows; with
     * no Variation, every row of the product. A page that shows several Variations prices each at
     * these quantities: a quantity that is no step for one price can be a step for another.
     *
     * @return list<int>
     */
    public function tierQuantities(Model $product, ?Model $variation, ?int $customerGroupId): array
    {
        $this->loadRules($product);

        $rows = $variation === null
            ? collect($product->discounts)
            : $this->rowsFor($product->discounts, $variation);

        return $rows
            ->filter(fn (ProductDiscount $row) => $this->forGroup($row, $customerGroupId))
            ->map(fn (ProductDiscount $row) => (int) $row->min_quantity)
            ->filter(fn (int $quantity) => $quantity > 1)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * The quantity steps worth showing: each minimum quantity above 1 that a discount for
     * this group names, kept only when it prices below the quantity-1 price and below the
     * step before it.
     *
     * @return list<array{quantity: int, price: string}>
     */
    public function tiers(Model $product, ?Model $variation, ?int $customerGroupId, ?CarbonInterface $at = null): array
    {
        $this->loadRules($product);

        $quantities = $this->rowsFor($product->discounts, $variation)
            ->filter(fn (ProductDiscount $row) => $this->forGroup($row, $customerGroupId))
            ->map(fn (ProductDiscount $row) => (int) $row->min_quantity)
            ->filter(fn (int $quantity) => $quantity > 1)
            ->unique()
            ->sort()
            ->values();

        $previous = PriceMath::cents(PriceMath::units(
            $this->resolve($product, $variation, $customerGroupId, 1, $at)->price
        ));
        $steps = [];

        foreach ($quantities as $quantity) {
            $price = $this->resolve($product, $variation, $customerGroupId, $quantity, $at)->price;
            $cents = PriceMath::cents(PriceMath::units($price));

            if ($cents < $previous) {
                $steps[] = ['quantity' => $quantity, 'price' => $price];
                $previous = $cents;
            }
        }

        return $steps;
    }

    /**
     * Whether the product's own row, or any buyable Variation, has a running special for the
     * group below its regular price. A discount alone is never a sale, so discounts are not
     * read. A null group means no group: only the all-groups specials count.
     */
    public function onSale(Model $product, ?int $customerGroupId = null, ?CarbonInterface $at = null): bool
    {
        $at = DateWindow::moment($at);
        $this->loadRelation($product, 'specials');
        $productPrice = $this->catalog->productPrice($product);

        foreach ([null, ...$this->catalog->variations($product)] as $variation) {
            $regular = $this->regularPrice($product, $variation);
            $context = [$regular, $productPrice, PriceMath::cents(PriceMath::units($regular))];
            $specials = $this->rowsFor($product->specials, $variation);

            $ownKeys = $this->ownSpecialKeys($specials, $variation, $customerGroupId, $at);

            foreach ($specials as $row) {
                $reason = $this->specialReason($row, $customerGroupId, $ownKeys, $at);

                if ($this->candidate(ResolvedPrice::SPECIAL, $row, $reason, $context)->reason === null) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The group keys of the Variation's own specials running for the buyer: 'all' for an
     * own row with no group, else its group id. Each key switches off the all-Variations
     * specials of the same key only, as a discount's own row replaces only its twin, so a
     * group's own special never takes the every-group sale away from that group and the
     * lowest price still wins. One that has ended, not started, or is for another group
     * does nothing for this buyer.
     *
     * @param  Collection<int, ProductSpecial>  $specials  the rows rowsFor() chose
     * @return Collection<string, int>
     */
    protected function ownSpecialKeys(Collection $specials, ?Model $variation, ?int $customerGroupId, CarbonInterface $at): Collection
    {
        if ($variation === null) {
            return collect();
        }

        return $specials
            ->filter(fn (ProductSpecial $row) => $row->variation_id !== null
                && $this->forGroup($row, $customerGroupId)
                && $row->isRunningAt($at))
            ->map(fn (ProductSpecial $row) => $this->specialKey($row))
            ->flip();
    }

    /**
     * Why a special does not compete, or null when it does.
     *
     * @param  Collection<string, int>  $ownKeys  from ownSpecialKeys()
     */
    protected function specialReason(ProductSpecial $row, ?int $customerGroupId, Collection $ownKeys, CarbonInterface $at): ?string
    {
        return match (true) {
            ! $this->forGroup($row, $customerGroupId) => PriceCandidate::OTHER_GROUP,
            ! $row->isRunningAt($at) => PriceCandidate::NOT_RUNNING,
            $row->variation_id === null && $ownKeys->has($this->specialKey($row)) => PriceCandidate::REPLACED,
            default => null,
        };
    }

    /** A special's group as a replacement key; NULL counts as its own group. */
    protected function specialKey(ProductSpecial $row): string
    {
        return $row->customer_group_id === null ? 'all' : (string) (int) $row->customer_group_id;
    }

    /** Loads the rule rows the caller did not, past any global scope an app adds. */
    protected function loadRules(Model $product): void
    {
        $this->loadRelation($product, 'specials');
        $this->loadRelation($product, 'discounts');
    }

    protected function loadRelation(Model $product, string $relation): void
    {
        if (! $product->relationLoaded($relation)) {
            $product->setRelation($relation, $product->{$relation}()->withoutGlobalScopes()->get());
        }
    }

    /**
     * The all-Variations rows, plus this Variation's own. Another Variation's rows
     * are not looked at.
     *
     * @param  iterable<ProductSpecial|ProductDiscount>  $rows
     */
    protected function rowsFor(iterable $rows, ?Model $variation): Collection
    {
        $variationId = $variation === null ? null : (int) $variation->getKey();

        return collect($rows)
            ->filter(fn (Model $row) => $row->variation_id === null || (int) $row->variation_id === $variationId)
            ->values();
    }

    /**
     * Whether a special or discount applies to the group: an all-groups row always does. Ids
     * compare as integers, so an app subclass whose casts read them back as strings still matches.
     */
    protected function forGroup(ProductSpecial|ProductDiscount $row, ?int $customerGroupId): bool
    {
        return $row->customer_group_id === null
            || ($customerGroupId !== null && (int) $row->customer_group_id === $customerGroupId);
    }

    /** NULL counts as its own group in the key. */
    protected function discountKey(ProductDiscount $row): string
    {
        $group = $row->customer_group_id === null ? 'all' : (int) $row->customer_group_id;

        return $group.':'.(int) $row->min_quantity;
    }

    /**
     * Prices a row that took part, and marks one whose price is not below the regular
     * price; that row is still recorded with its price.
     *
     * @param  array{0: string, 1: string, 2: int}  $context  regular price, product price, regular cents
     */
    protected function candidate(string $kind, ProductSpecial|ProductDiscount $row, ?string $reason, array $context): PriceCandidate
    {
        if ($reason !== null) {
            return new PriceCandidate($kind, $row, null, $reason);
        }

        [$regular, $productPrice, $regularCents] = $context;
        $cents = PriceMath::rulePrice((string) $row->price_type, (string) $row->value, $regular, $productPrice, $row->variation_id === null);

        return new PriceCandidate(
            $kind,
            $row,
            PriceMath::format($cents),
            $cents >= $regularCents ? PriceCandidate::NOT_BELOW_REGULAR : null,
        );
    }

    /**
     * The lower of a candidate and the best so far, as [cents, candidate]; the lower id
     * wins a tie. A candidate with a reason never competes.
     *
     * @param  ?array{0: int, 1: PriceCandidate}  $best
     * @return ?array{0: int, 1: PriceCandidate}
     */
    protected function better(PriceCandidate $candidate, ?array $best): ?array
    {
        if ($candidate->reason !== null) {
            return $best;
        }

        $cents = PriceMath::cents(PriceMath::units($candidate->price));

        if ($best === null || $cents < $best[0] || ($cents === $best[0] && $candidate->row->getKey() < $best[1]->row->getKey())) {
            return [$cents, $candidate];
        }

        return $best;
    }
}
