# Specials and quantity discounts

The pricing module (`App\Support\Pricing`) keeps a product's specials and quantity discounts, decides what a buyer pays, and draws the product page's Specials & Discounts tab. Its files are shared between apps byte for byte; each app plugs in its own catalog and models through the seams below. This page describes the shared part. An app documents its own adapters beside its code.

## Tables

Every column below is shared. An app may add columns of its own; the shared code never reads or writes them.

### product_specials

| Column | Type | Notes |
|---|---|---|
| id | bigint, primary key | |
| product_id | bigint, foreign key, cascade | |
| variation_id | bigint, nullable, foreign key, cascade | NULL is every Variation. |
| customer_group_id | bigint, nullable, foreign key, restrict | NULL is every group. A group a row names cannot be deleted. |
| price_type | string(10) | `fixed` or `percent`. |
| value | decimal(15,4) | |
| starts_at, ends_at | datetime, nullable | Wall-clock time in the store's zone. An empty start is open; an empty end never ends. |
| created_by | bigint, nullable, foreign key to users, null on delete | |
| created_by_name | string, nullable | Kept when the user is removed. |
| created_at, updated_at | timestamps | |

### product_discounts

As specials, with `min_quantity` (unsigned int, default 1) in place of the dates. There is no unique index, because NULLs never collide in one; the writer refuses two rows with the same Variation, group and minimum quantity.

### Order lines

An app's order lines carry `regular_price` (decimal 12,2), `price_source` (`special`, `discount`, or empty for the regular price) and `price_rule_id` (no foreign key, since rule rows are replaced as lists), all nullable. Older lines stay empty.

## Configuration: config/pricing.php

| Key | Meaning |
|---|---|
| `models.*` | The class for each kind: `product`, `variation`, `customer_group`, `product_special`, `product_discount`, `user`. The two rule models extend the bases in `App\Support\Pricing\Models`. |
| `guard` | The guard the signed-in admin is read from when the writer is not handed its user; null is the default guard. |
| `special_end_required` | Whether a special must have an end date (`PRICING_SPECIAL_END_REQUIRED`). |
| `allow_zero_price` | Whether a regular price of 0 is a real price. When it is not, a row priced 0 reads as unpriced and a fixed rule value of 0 is refused. |
| `max_rules_per_list` | The most rows one list holds for one Variation (or for all of them). |
| `summary.tiers`, `summary.cells` | The most quantities the "What buyers pay now" table shows per group, and the most prices it draws. |

A subclass of the rule models that overrides `casts()` merges `parent::casts()` and keeps `value` at `decimal:4`. With 2 places, PHP would price a value such as 12.3456 from 12.35, and the writer would never see an unchanged list.

## The catalog: PricedCatalog

The app binds `App\Support\Pricing\Contracts\PricedCatalog`:

- `regularPrice($product, $variation)`: the Variation's price, else the product's, as a decimal string with 4 places.
- `productPrice($product)`: the product's own price, which an all-Variations fixed rule is written against.
- `variations($product)`: the Variations a buyer can choose, in display order.
- `variationLabel($variation)`: the name a merchant knows it by.

## The rule

`PriceResolver::resolve($product, $variation, $groupId, $quantity, $at)` prices one row for one buyer and returns a `ResolvedPrice` (string prices at 2 places, the `source`, the winning row and every row looked at):

- The price is the lowest of the regular price, every running special for the buyer's group and every discount whose group and minimum quantity the buyer reaches. A rule not below the regular price is ignored. A special wins a tie with a discount.
- A NULL group on a row is every group. A buyer with no group gets the every-group rows only, so callers pass the default group for a guest.
- A Variation's own discount replaces its all-Variations twin (same group and minimum quantity), even where it is dearer. A Variation's own running special replaces only the all-Variations specials of its own group key, so a group's own Variation special never takes the every-group sale away from that group.
- A fixed all-Variations value keeps each Variation's difference from the product's price: `value + (V - P)`. A Variation's own fixed value is its price as is. A percent comes off the row's own regular price.
- Money is exact integer math (`PriceMath`), rounded once to centavos, half away from zero. No float is accepted anywhere in the path.

`fromPrice()` gives the lowest buyable Variation at quantity 1, `tiers()` the quantity steps that lower a row's price, `tierQuantities()` every minimum quantity a group's discounts name, and `onSale()` whether any row has a running special below its regular price. An app's SQL on-sale filter mirrors `onSale()`, and a change to the rule is made in both.

Special dates are stored as `Y-m-d H:i:s` in the store's zone and read through `DateWindow` (`config('app.timezone')` at call time). A plain date covers the whole day: a start at 00:00:00, an end at 23:59:59. Both ends are inclusive to the second. Use `isRunningAt()` or the `runningAt()` and `forGroup()` scopes rather than comparing dates by hand.

## Writing

Rule rows are written only through `PricingWriter`, one transaction per call, by replacing a whole list:

- `replaceSpecials($product, $rows, $scope, $by)` and `replaceDiscounts(...)`.
- `PriceListScope::product()` replaces every row of the product, `allVariations()` the rows with no Variation, `variation($id)` one Variation's rows. Rows outside the scope are never touched, so an API that knows only all-Variations rows uses `allVariations()`.
- The rows are checked by `PricingRules` (plain values of at most 11 digits and 4 places, a percent above 0 and below 100, the end on or after the start, the end when required), then against the database: each group exists (read under a shared lock), each Variation is the product's, no repeated discount key, no specials for one Variation and group in overlapping windows, at most `max_rules_per_list` rows per Variation.
- An unchanged list writes nothing. A changed one touches the product and fires `PriceRulesChanged` after commit. A row not below its regular price is saved with a warning.
- `$by` must hold `products.edit`, or `products.create` for a product made in the same save. Without a user, a write marked `asSystem()` passes, as does code outside an HTTP request; inside a request the signed-in admin is checked, and with none the write is refused.
- `allowingOverlaps()` stores overlapping specials instead of refusing them, for an API whose published contract accepted them. The lowest price still wins.

## The Specials & Discounts tab

`PricingForm` reshapes the tab's post into writer rows and builds what the views draw:

- `build($product, $old)`: the rows (stored, or as posted when the form came back), the groups, the Variations, the status of each special, the summary and the stored rows' digest (`_pricing_was`).
- `changedLists($request, $productId)`: the lists a save replaces, leaving out a list posted back exactly as drawn, so a save that never touched the tab writes no rules.
- `check($lists, $variationCount)`: the row errors a page shows beside the product's own, keyed by each row's posted key.
- `stillCurrent($request, $productId, $lists)`: false when the stored rows changed since the page was drawn; the app refuses the save with `PricingForm::STALE`.
- `save($product, $lists, $by)`: replaces both lists with `PriceListScope::product()` and returns the writer's warnings by stored row id, for the app to flash as `pricing_warnings`.

The app saves the tab in the same transaction as the product, after its Variations, so a row naming a Variation removed in that save is refused on its row. A post carrying the tab from an admin who may not write the product is refused whole.

The views are `pricing::tab` (which includes `pricing::special-row`, `pricing::discount-row` and `pricing::pays`) and use the admin UI kit's parts only. The including page passes `$pricing`, `$editable`, `$cameBack` and `$symbol` (the currency symbol). Without the right to write, the rows sit in a disabled fieldset under a "Read only" banner. A row naming a deleted group or Variation keeps a hidden box and a "(deleted group #N)" label, so it is refused again rather than widened. `resources/js/admin/price-rows.js` (`initPriceRows(root, { onVariations })`) adds and removes rows; without it each list shows one spare row to fill in.

## Health check

```
php artisan pricing:check
```

Reads the pricing tables for states the writers never produce, changes nothing, and exits non-zero on a problem: no default group or more than one, repeated discount keys, specials for one Variation and group in overlapping windows, rules naming another product's Variation or a missing group, specials with no end while one is required, and zero prices while they are not allowed.

## Converging an app's own tables

An app that had pricing tables of its own moves them in a migration of its own. It checks everything that could refuse the move before the first schema change, makes each step re-runnable, and proves the numbers with `PriceMatrix`: `capture($before, $groupIds, $quantities)` prices every product row and buyable Variation for each group and none, at quantity 1 and each tier, by a frozen private copy of the app's old rule; `compare($captured, $at)` prices the same cells with the resolver after the move. A price that falls throws `PriceMatrixLowered`; one that rises comes back in `higher`. A move that must leave every price exactly as it was treats both as a refusal. An old rule that rounded floats can land a percent one centavo away from the exact price, so a careful move compares the old rule with the exact one before it changes the schema. The rule both apps follow: a price that lands on exactly half a centavo rounds half up, so where the old float rounding took it down, it may rise by that one centavo, and the move lists each such price in its report. Any other difference, including any price that would fall, stops the move.
