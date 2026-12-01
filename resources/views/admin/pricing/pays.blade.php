{{-- What buyers pay now: each customer group at quantity 1 and at each minimum quantity a
     discount for it names, priced by PriceResolver from the saved specials and discounts. A
     column per Variation a buyer can choose, or one for the product's own price. Drawn inside
     pricing::tab, with its $pricing and $symbol. --}}
@use('App\Support\Pricing\PriceMath')
@php
    $paysHelp = 'The lowest of the regular price, a special that is on now and the group\'s discount for the quantity. Buyers with no group pay as the default group.';
    $money = fn (int $units): string => $symbol.number_format($units / PriceMath::SCALE, 2);
@endphp
<section class="sheet sheet--flush" aria-labelledby="product-pays-title" data-price-summary>
    <div class="sheet__head">
        <h2 class="sheet__title" id="product-pays-title">What buyers pay now</h2>
        <span class="help" tabindex="0" role="img" data-tip="{{ $paysHelp }}" aria-label="About what buyers pay now: {{ $paysHelp }}">?</span>
        <span class="sheet__meta ppays__meta">From the saved specials and discounts</span>
        @if ($hasVariations)
            {{-- Opens the Variations tab of this page; shown by the page script, which switches tabs. --}}
            <div class="sheet__tools">
                <x-ui.button variant="ghost" size="row" data-price-variations hidden>Edit Variations</x-ui.button>
            </div>
        @endif
    </div>
    @if ($pricing['summary']['tooMany'] ?? false)
        {{-- Too much to draw, not nothing: a plain line, not an empty state. --}}
        <p class="note ppays__cap" data-pays-too-many><x-ui.icon name="info" /><span><strong>Too many price tiers to summarize here.</strong> This product has more customer groups, quantities and Variations than one table can show.</span></p>
    @elseif ($pricing['summary']['rows'] === [])
        <x-ui.empty icon="receipt" title="Nothing to show yet" class="empty--flush" line="Save the product to see what each customer group pays." />
    @else
        @php $single = count($pricing['summary']['columns']) === 1; @endphp
        <div class="tscroll tscroll--edge" tabindex="0" role="region" aria-label="What buyers pay now">
            <table @class(['table', 'table--pin-first', 'ppays', 'ppays--single' => $single])>
                <caption class="sr-only">What buyers pay now</caption>
                <thead>
                    <tr>
                        <th scope="col">Customer group</th>
                        @foreach ($pricing['summary']['columns'] as $column)
                            <th scope="col">{{ $column }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($pricing['summary']['rows'] as $line)
                        @php
                            // The rule that set the row's prices: named once under the group when every
                            // cell in the row comes from the same kind of rule, else under each price.
                            $lowered = array_filter($line['cells'], fn (array $cell): bool => $cell['price'] < $cell['regular']);
                            $sources = array_unique(array_map(fn (array $cell): string => $cell['source'] === 'special' ? 'Special' : 'Discount', $lowered));
                            $rowRule = count($lowered) === count($line['cells']) && count($sources) === 1 ? reset($sources) : null;
                        @endphp
                        <tr data-pays="{{ $line['key'] }}" @class(['ppays__regular' => $line['key'] === 'regular'])>
                            <th scope="row">
                                <span class="ppays__who">{{ $line['label'] }}</span>
                                @if (($line['more'] ?? 0) > 0)
                                    <span class="ppays__sub" data-pays-more>and {{ $line['more'] }} more</span>
                                @endif
                                @if ($rowRule !== null)
                                    <span class="ppays__sub"><x-ui.badge state="good">{{ $rowRule }}</x-ui.badge></span>
                                @endif
                            </th>
                            @foreach ($line['cells'] as $cell)
                                <td class="num">
                                    <span class="ppays__paid mono" data-paid>{{ $money($cell['price']) }}</span>
                                    @if ($cell['price'] < $cell['regular'])
                                        <span class="ppays__was">
                                            <s class="mono"><span class="sr-only">Regular price </span>{{ $money($cell['regular']) }}</s>
                                            @if ($rowRule === null)
                                                <x-ui.badge state="good">{{ $cell['source'] === 'special' ? 'Special' : 'Discount' }}</x-ui.badge>
                                            @endif
                                        </span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
