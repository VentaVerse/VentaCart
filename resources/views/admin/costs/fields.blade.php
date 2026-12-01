{{-- The cost fields of a product, drawn inside the Price sheet's price grid after the price:
     Cost, Cost % and Additional cost, with the figures under them (unit cost, profit, margin and
     markup). The figures come from the saved values, or from the posted ones when the form came
     back with errors, and are left out when a posted value is not a plain number. A blank box and
     a 0 both mean no cost.

     The including page passes product (or null), symbol (the currency symbol, or ''),
     hasVariations, editable and cameBack. While the product has Variations the boxes are hidden
     and disabled, so they are never posted, and the note shows instead; the page script swaps the
     two as rows come and go (cost-fields.js). Without editable the boxes are read only. --}}
@php
    $figures = \App\Support\Costs\CostFigures::shown($product, $cameBack ? (array) old() : null, (string) $symbol);
@endphp
<div data-own-cost @if ($hasVariations) hidden @endif>
    @foreach (\App\Support\Costs\CostFields::FIELDS as $field => $meta)
        <x-ui.input :name="$field" :label="$meta['label']" :help="$meta['help']" type="text" inputmode="decimal" mono num
            placeholder="no cost" :value="\App\Support\Costs\CostFields::decimal($product?->getAttribute($field))"
            :prefix="$meta['kind'] === 'money' && $symbol !== '' ? $symbol : null" :suffix="$meta['kind'] === 'percent' ? '%' : null"
            :disabled="$hasVariations" :readonly="! $editable" data-own-cost-input />
    @endforeach
    @if ($figures !== null)
        <dl class="figs" data-cost-figures>
            <div><dt>Unit cost</dt><dd class="mono">{{ $figures['unit'] }}</dd></div>
            <div><dt>Profit</dt><dd class="mono">{{ $figures['profit'] }}</dd></div>
            <div><dt>Margin</dt><dd class="mono">{{ $figures['margin'] }}</dd></div>
            <div><dt>Markup</dt><dd class="mono">{{ $figures['markup'] }}</dd></div>
        </dl>
    @endif
</div>
<p class="note span-all" data-variation-cost-note @unless ($hasVariations) hidden @endunless>Each Variation has its own cost, on the Variations tab.</p>
