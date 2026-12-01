# Product and Variation costs

The costs module (`App\Support\Costs`) keeps what one unit of a product or Variation costs the store, works out the unit cost from its parts, draws the cost fields on the product page, and gives each new order line its unit cost. It builds on the pricing module (`App\Support\Pricing`): prices come from `PricedCatalog` and models from `PriceModels`. Its files are shared between apps byte for byte; each app plugs in its own catalog through the seam below. This page describes the shared part.

## Columns

A product and a Variation each carry four nullable columns. Empty means no cost, which is different from a cost of 0: a 0 is never stored, because a store that never entered a cost must not report every sale as pure profit.

| Column | Type | Notes |
|---|---|---|
| cost_amount | decimal(15,4), nullable | A fixed amount per unit. |
| cost_percentage | decimal(5,2), nullable | A share of the regular price, 0 to 100. |
| cost_additional | decimal(15,4), nullable | Shipping from the supplier and the like, per unit. |
| unit_cost | decimal(15,4), nullable | Worked out from the other three; never written by hand. |

An app's order lines carry `unit_cost` (decimal 15,4, nullable). It is set when a line is written and never moved by a later cost change. Lines written before the column existed, and custom lines, stay empty.

## The formula

```
unit_cost = cost_amount + cost_percentage / 100 x regular price + cost_additional
```

A missing input counts as 0, and all three missing is no cost. The regular price is `PricedCatalog::regularPrice()`, never a special or discount. The sum is worked on integers and rounded once to 4 places, half away from zero (`CostFormula::unitCost()`, on `PriceMath::plusPercentOf()`). Example: price 1200, Cost 600, Cost % 5, Additional cost 20 gives 680.0000.

## Variations

A product with Variations holds no cost of its own: all four of its columns are empty. Each Variation has a unit cost from its own inputs and its own regular price, never the product's cost. The product page shows a Variation's Cost and Additional cost; `cost_percentage` exists on Variations for a shared shape.

`ProductCost::settle($data, $hadVariations, $willHaveVariations)` settles a save's product cost inputs. Without Variations the data passes as it came. With Variations the inputs are set to no cost; a real cost sent for a product that already had Variations is refused on its field ("This product has Variations; set the cost on each Variation."), and on the save that adds the first Variation it is dropped. A blank or 0 input passes quietly.

## Keeping the unit cost current

The models use `Concerns\CostedProduct` and `Concerns\CostedVariation`. They cast the four columns (4 places, the percent 2) and work the unit cost out in a `saving` hook, on create and whenever an input or a column in `costDependsOn()` changes (the price, by default; a product model adds whatever marks it as having Variations). The hook also turns a 0 input into no cost.

Code that writes around the models (the query builder, a bulk import, a seeder run with model events off) calls `ProductCost::refresh($product)`, which works out the product and every Variation again and writes only rows that differ, without events or timestamps. `php artisan costs:check` lists every row whose stored unit cost does not match, and every product with Variations that still holds a cost; `--fix` refreshes them.

## The catalog: CostedCatalog

The app binds `App\Support\Costs\Contracts\CostedCatalog`:

- `hasVariations($product)`: whether the product has Variations.
- `everyVariation($product)`: every Variation, switched on or not, in a stable order.
- `productOf($variation)`: the Variation's product, from a loaded relation where there is one.

## The product page

`costs::fields` draws, inside the Price sheet's `grid grid--4 price-grid` after the price box, the boxes Cost, Cost % and Additional cost (`x-ui.input`, plain decimals, placeholder "no cost") and under them the figures Unit cost, Profit, Margin and Markup in the kit's `.figs` list. The including page passes `product` (or null), `symbol`, `hasVariations`, `editable` and `cameBack`. The figures are drawn by the server from saved values (`CostFigures::shown()`), or from the posted values after a refused save, and left out when a posted value is not a plain number. No cost reads "no cost"; a price of 0 makes profit, margin and markup a dash.

While the product has Variations the boxes are hidden and disabled, so they are never posted, and a note points to the Variations tab. `resources/js/admin/cost-fields.js` is an ES module: `showOwnCost(root, varied)` swaps the two as rows come and go, and `ownCost(root, field)` reads the product's boxes so a row made when the first Variations are added starts from the product's cost.

Validation: `CostFields::rules()` for the product, `CostFields::rules('variants.*.')` for Variation rows (Cost and Additional cost only), with `CostFields::messages()` for the same prefixes. Amounts take at most 4 places, the percent at most 2 and at most 100, and only plain numbers are accepted.

## Order lines

`OrderLineCost::of($product, $variation)` gives the unit cost a new line records: the Variation's, or for a product without Variations the product's. A product with Variations gives nothing to a line that names no Variation. An app's order editor keeps the cost each stored line recorded, so editing an order never moves the cost of what was sold.

## VentaCart's ERP API, version 1

The `cost` field the ERP writes and reads is the unit cost (`extensions/erp-sync/src/Http/CostField.php`). Sending `cost` sets Cost to it and clears Cost % and Additional cost, so the unit cost is exactly what the ERP sent, and any breakdown entered in the admin is replaced. A `cost` of 0 or null is no cost. Reading `cost` gives the unit cost at 2 places, `"0.00"` when there is none. A product-level `cost` sent for a product with Variations is dropped and logged, never refused, so the rest of the push still lands. A Variation pushed without a `cost` keeps the cost it has.
