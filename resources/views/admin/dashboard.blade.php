{{-- The admin's home: today's date and one sentence of standing, then the UI kit's dashboard
     pattern. A row of filled figures leads (what came in today, how much, the month so far, the
     work waiting and the stock about to run out), each linking to the screen that resolves it.
     Their color says which measure it is, never how it is doing; the label carries the meaning.

     Under them, two columns. The main one holds the latest orders, sales (a chart for the period
     the picker holds, then this month against the same days a year back), the orders by what
     divides them, and the running accounts of the last 30 days. The side holds what needs doing,
     the inventory, what is outstanding, scheduled task health and the latest customer activity.

     The period picker is a set of real links carrying ?range=, so it works without JavaScript;
     with it, day-sheet-plot.js fetches the period from the sales-series endpoint and redraws
     the chart in place. --}}
@php
    use Illuminate\Support\Str;

    $statusTones = [
        'Pending' => 'warn', 'Unpaid' => 'warn', 'Processing' => 'info',
        'Payment Received' => 'info', 'Shipped' => 'info', 'Order Being Shipped' => 'info',
        'Delivered' => 'good', 'Complete' => 'good',
        'Canceled' => 'bad', 'Failed' => 'bad',
        'Refunded' => 'neutral', 'Expired' => 'neutral',
    ];
    // Each figure's color names its measure (the kit's six figure grounds).
    $figGrounds = ['violet' => 'fig--1', 'cyan' => 'fig--2', 'green' => 'fig--3', 'amber' => 'fig--4', 'indigo' => 'fig--5', 'rose' => 'fig--6'];
    $figIcons = ['banknote' => 'wallet', 'cart' => 'cart', 'trending-up' => 'trend', 'fulfillment' => 'truck', 'products' => 'box'];
    $feedIcons = ['user' => 'users', 'user-plus' => 'users', 'orders' => 'receipt', 'cart' => 'cart', 'reviews' => 'megaphone'];

    $money = fn (float $amount): string => $currency.number_format($amount, 2);

    // The figures lead with the two work counts a merchant acts on first, so the list in the side
    // carries only what they did not.
    $work = $workRemaining ?? [];
    $chart = \App\Support\SalesPlot::chart($plot);
    $nowRead = \App\Support\SalesPlot::payload($plot, $currency)['nowRead'];
@endphp
<x-admin.page :title="$sheetDate->format('l, j F Y')" :line="$standing ?: null" :styles="['resources/css/pages/dashboard.css']">
    <x-slot:actions>
        <x-ui.button variant="primary" icon="plus" :href="route('admin.orders.create')">New order</x-ui.button>
    </x-slot:actions>

    <section class="figs-row" aria-label="Today">
        @foreach ($stats as $stat)
            <a class="fig {{ $figGrounds[$stat['accent']] ?? 'fig--5' }}" href="{{ $stat['url'] }}" data-stat="{{ $stat['key'] }}">
                <span class="fig__top">
                    <span class="fig__label">{{ $stat['label'] }}</span>
                    <span class="fig__icon"><x-ui.icon :name="$figIcons[$stat['icon']] ?? 'chart'" /></span>
                </span>
                <span class="fig__value mono">{{ $stat['money'] ? $money((float) $stat['value']) : number_format((int) $stat['value']) }}</span>
                @if ($stat['note'])<span class="fig__line">{{ $stat['note'] }}</span>@endif
            </a>
        @endforeach
    </section>

    <div class="dgrid">
        <div class="dgrid__main">
            {{-- Latest orders. Today's first, newest at the top; when today runs short, the most
                 recent earlier orders fill the list to seven, so a quiet morning still shows a
                 shop with trade in its book. Today's rows print a time and earlier rows their
                 date, which keeps the list honest about what it holds. --}}
            <section class="sheet sheet--flush" aria-labelledby="dash-entries-title">
                <div class="sheet__head">
                    <h2 class="sheet__title" id="dash-entries-title">Latest orders</h2>
                    <div class="sheet__tools">
                        @if ($entriesTodayCount > 0)<span class="sheet__meta">{{ $entriesTodayCount }} today</span>@endif
                        <a class="link" href="{{ route('admin.orders.index') }}">All orders</a>
                    </div>
                </div>
                @if ($entries->isEmpty())
                    <p class="dnote">Nothing on the books yet.</p>
                @else
                    <div class="tscroll">
                        <table class="table table--dash table--phone-columns">
                            <caption class="sr-only">Latest orders</caption>
                            <thead>
                                <tr>
                                    <th class="col-placed">Placed</th>
                                    <th>Customer</th>
                                    <th class="hide-phone">Bought</th>
                                    <th class="num">Amount</th>
                                    <th class="col-status hide-phone">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($entries as $entry)
                                    @php
                                        $items = $entry->products;
                                        $lead = $items->first();
                                        $extra = max($items->count() - 1, 0);
                                        $entryToday = $entry->created_at->gte($sheetDate);
                                        $when = $entryToday
                                            ? $entry->created_at->format('g:i a')
                                            : $entry->created_at->format($entry->created_at->year === $sheetDate->year ? 'j M' : 'j M Y');
                                    @endphp
                                    <tr>
                                        <td class="col-placed"><span @class(['mono', 'ink-3' => ! $entryToday])>{{ $when }}</span></td>
                                        <td>
                                            {{-- The whole row opens the order; this is the named link a
                                                 keyboard and a screen reader reach it by. --}}
                                            <a class="olink" href="{{ route('admin.orders.show', $entry) }}">{{ $entry->full_name }}</a>
                                        </td>
                                        <td class="hide-phone dbought">
                                            @if ($lead)
                                                <span class="dbought__item">{{ $lead->name }}@if ($lead->variant_label), {{ $lead->variant_label }}@endif</span>
                                                @if ($extra > 0)<span class="dbought__more">and {{ $extra }} more</span>@endif
                                            @else
                                                <span class="dbought__more">No line items</span>
                                            @endif
                                        </td>
                                        <td class="num"><span @class(['mono', 'ink-3' => (float) $entry->total == 0.0])>{{ $money((float) $entry->total) }}</span></td>
                                        <td class="col-status hide-phone"><x-ui.badge :state="$statusTones[$entry->order_status_name] ?? 'neutral'">{{ $entry->order_status_name }}</x-ui.badge></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($entriesTruncated)
                        <p class="dnote">The rest of today is on the orders screen.</p>
                    @endif
                @endif
            </section>

            {{-- Sales. The chart answers for whichever period the picker holds; the comparison
                 under it is the month's own and does not follow the picker. --}}
            <section class="sheet" aria-labelledby="dash-sales-title">
                <div class="sheet__head">
                    <h2 class="sheet__title" id="dash-sales-title">Sales</h2>
                    <div class="sheet__tools"><span class="sheet__meta" data-sales-period>{{ $plot['title'] }}</span></div>
                </div>
                <nav class="seg dseg" aria-label="Sales period" data-range-picker data-range-endpoint="{{ route('admin.dashboard.sales-series') }}">
                    @foreach ($salesRanges as $rangeKey => $rangeLabel)
                        <a class="seg__opt" href="{{ route('admin.dashboard', ['range' => $rangeKey]) }}" data-range="{{ $rangeKey }}"
                            @if ($salesRange === $rangeKey) aria-current="page" @endif>{{ $rangeLabel }}</a>
                    @endforeach
                </nav>
                <div data-sales-chart>
                    <x-ui.chart type="bar" :caption="'Revenue, '.$plot['title']" :labels="$chart['labels']" :series="$chart['series']" :prefix="$currency" :decimals="2" :height="200" />
                </div>
                <p class="dnow"><span data-sales-now-label>{{ $nowRead['label'] }}</span> <span class="mono" data-sales-now-value>{{ $nowRead['value'] }}</span></p>

                @foreach ($bands as $band)
                    <div class="dband">
                        <h3 class="dband__title">
                            {{ $band['title'] }}
                            @if ($band['hint'])<button type="button" class="help" data-tip="{{ $band['hint'] }}" aria-label="About {{ $band['title'] }}: {{ $band['hint'] }}">?</button>@endif
                        </h3>
                        <div class="tscroll">
                            <table class="table table--cmp dband__table">
                                <caption class="sr-only">{{ $band['title'] }}</caption>
                                <thead>
                                    <tr>
                                        <th><span class="sr-only">Measure</span></th>
                                        @foreach ($band['columns'] as $column)
                                            <th class="num">{{ $column['label'] }}</th>
                                        @endforeach
                                        <th class="num">Change</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($band['rows'] as $row)
                                        <tr>
                                            <th scope="row" class="dband__name">
                                                {{ $row['label'] }}
                                                @if ($row['hint'])<button type="button" class="help" data-tip="{{ $row['hint'] }}" aria-label="About {{ $row['label'] }}: {{ $row['hint'] }}">?</button>@endif
                                            </th>
                                            @foreach ($band['columns'] as $column)
                                                @php
                                                    $blank = $column['key'] === 'ref' && $band['referenceMissing'];
                                                    $raw = $row['values'][$column['key']] ?? 0;
                                                    $isZero = $row['money'] ? (float) $raw == 0.0 : (int) $raw === 0;
                                                @endphp
                                                <td class="num">
                                                    @if ($blank)
                                                        <span class="ink-3">No record</span>
                                                    @else
                                                        <span @class(['mono', 'dband__lead' => $column['lead'], 'ink-3' => $isZero])>{{ $row['money'] ? $money((float) $raw) : number_format((int) $raw) }}</span>
                                                    @endif
                                                </td>
                                            @endforeach
                                            <td class="num">
                                                @if ($band['referenceMissing'])
                                                    <span class="chg chg--level">Nothing to compare</span>
                                                @else
                                                    <span class="chg chg--{{ $row['change']['direction'] }}">
                                                        @if ($row['change']['direction'] !== 'level')
                                                            <x-ui.icon :name="$row['change']['direction'] === 'ahead' ? 'arrow-up' : 'arrow-down'" />
                                                        @endif
                                                        {{ $row['change']['words'] }}
                                                    </span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach

                {{-- Today against a usual weekday, as one line: the average order is the figure
                     only it carries. --}}
                <p class="dnote dnote--usual">
                    {{ $usualLine }}
                    <button type="button" class="help" data-tip="{{ 'The middle figure of the last '.$pulse['usual']['samples'].' '.$pulse['usual']['weekday'].'s.' }}"
                        aria-label="{{ 'About a usual '.$pulse['usual']['weekday'].': the middle figure of the last '.$pulse['usual']['samples'].' '.$pulse['usual']['weekday'].'s.' }}">?</button>
                </p>
            </section>

            {{-- Orders by what divides them (payment method, customer group). Orders, not
                 revenue: one large order can hold a small share of the orders and the largest
                 revenue in the table beside it. --}}
            @if ($ring)
                <section class="sheet" aria-labelledby="dash-ring-title">
                    <div class="sheet__head">
                        <h2 class="sheet__title" id="dash-ring-title">{{ 'Orders by '.$ring['by'] }}</h2>
                        <div class="sheet__tools"><span class="sheet__meta">{{ $accountsLabel.($ring['scope'] ? ' · '.$ring['scope'] : '') }}</span></div>
                    </div>
                    <x-ui.chart type="bar" :caption="'Orders by '.$ring['by'].', '.Str::lower($accountsLabel)"
                        :labels="collect($ring['segments'])->pluck('label')->all()"
                        :series="[['label' => 'Orders', 'values' => collect($ring['segments'])->pluck('orders')->all()]]" :height="160" />
                    <div class="tscroll">
                        <table class="table table--cmp">
                            <caption class="sr-only">{{ 'Orders by '.$ring['by'] }}</caption>
                            <thead>
                                <tr>
                                    <th>{{ Str::ucfirst($ring['by']) }}</th>
                                    <th class="num">Orders</th>
                                    <th class="num">Revenue</th>
                                    <th class="num">Share</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($ring['segments'] as $seg)
                                    <tr>
                                        <td>{{ $seg['label'] }}</td>
                                        <td class="num"><span class="mono">{{ number_format($seg['orders']) }}</span></td>
                                        <td class="num"><span class="mono">{{ $money((float) $seg['revenue']) }}</span></td>
                                        <td class="num"><span class="mono">{{ number_format($seg['share'] * 100, 1) }}%</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            {{-- The running accounts: what carried the money, what moved off the shelf, and new
                 against returning buyers. The bars draw each row against the list's own leader,
                 so a list of one prints its figure alone. --}}
            <section class="sheet" aria-labelledby="dash-accounts-title">
                <div class="sheet__head">
                    <h2 class="sheet__title" id="dash-accounts-title">Running accounts</h2>
                    <div class="sheet__tools"><span class="sheet__meta">{{ $accountsLabel }}</span></div>
                </div>
                @if ($accounts['orders'] === 0)
                    <p class="dnote dnote--bare">Nothing sold in the {{ lcfirst($accountsLabel) }}.</p>
                @else
                    <div class="dacc">
                        <div class="dacc__col">
                            <h3 class="dacc__title">Carrying the money</h3>
                            @php $revenueBars = count($accounts['byRevenue']) > 1; @endphp
                            <ul class="drank">
                                @foreach ($accounts['byRevenue'] as $item)
                                    <li class="drank__row">
                                        <span class="drank__name">{{ $item['name'] }}</span>
                                        <span class="mono">{{ $money((float) $item['revenue']) }}</span>
                                        @if ($revenueBars)
                                            <svg class="drank__bar" viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                                                <rect class="drank__track" x="0" y="0" width="100" height="4"></rect>
                                                <rect class="drank__fill" x="0" y="0" height="4" width="{{ round($item['weight'] * 100, 2) }}"></rect>
                                            </svg>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                        <div class="dacc__col">
                            <h3 class="dacc__title">Moving off the shelf</h3>
                            @php $unitBars = count($accounts['byUnits']) > 1; @endphp
                            <ul class="drank">
                                @foreach ($accounts['byUnits'] as $item)
                                    <li class="drank__row">
                                        <span class="drank__name">{{ $item['name'] }}</span>
                                        <span class="mono">{{ number_format($item['units']) }}</span>
                                        @if ($unitBars)
                                            <svg class="drank__bar" viewBox="0 0 100 4" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                                                <rect class="drank__track" x="0" y="0" width="100" height="4"></rect>
                                                <rect class="drank__fill drank__fill--units" x="0" y="0" height="4" width="{{ round($item['weight'] * 100, 2) }}"></rect>
                                            </svg>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                        <div class="dacc__col">
                            <h3 class="dacc__title">
                                Buyers
                                <button type="button" class="help" data-tip="A buyer is one email address. Returning means that address had ordered before this period."
                                    aria-label="About Buyers: a buyer is one email address. Returning means that address had ordered before this period.">?</button>
                            </h3>
                            @php $buyers = $accounts['buyers']; @endphp
                            <div class="kvs">
                                @foreach (['New' => $buyers['new'], 'Returning' => $buyers['returning']] as $kind => $count)
                                    <div class="kv">
                                        <span>{{ $kind }}</span>
                                        <span class="dmix">
                                            <span class="mono ink-3">{{ $buyers['total'] > 0 ? number_format($count / $buyers['total'] * 100, 1).'%' : '' }}</span>
                                            <span class="mono">{{ number_format($count) }}</span>
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endif
            </section>
        </div>

        {{-- The side: the counts that are true today but are not about today. --}}
        <div class="dgrid__side">
            @if ($work !== [])
                <section class="sheet card" aria-labelledby="dash-work-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="dash-work-title">Needs doing</h2></div>
                    <div class="kvs kvs--links">
                        @foreach ($work as $line)
                            <a class="kv" href="{{ $line['url'] }}">
                                <span>{{ $line['label'] }}</span>
                                <span @class(['mono', 'ink-3' => (int) $line['count'] === 0])>{{ number_format((int) $line['count']) }}</span>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif

            <section class="sheet card" aria-labelledby="dash-stock-title">
                <div class="sheet__head">
                    <h2 class="sheet__title" id="dash-stock-title">Inventory</h2>
                    <div class="sheet__tools"><span class="sheet__meta">{{ number_format($inventory['products']) }} {{ Str::plural('product', $inventory['products']) }}</span></div>
                </div>
                <div class="kvs">
                    <div class="kv"><span>On the shelf, at sale price</span><span class="mono">{{ $money((float) $inventory['atSale']) }}</span></div>
                    <div class="kv"><span>Out of stock</span><span @class(['mono', 'ink-3' => $inventory['outOfStock'] === 0])>{{ number_format($inventory['outOfStock']) }}</span></div>
                </div>
            </section>

            @include('admin.partials.day-sheet-outstanding')

            @include('admin.partials.day-sheet-scheduled-tasks')

            @include('admin.partials.day-sheet-activity', ['feedIcons' => $feedIcons])
        </div>
    </div>
</x-admin.page>
