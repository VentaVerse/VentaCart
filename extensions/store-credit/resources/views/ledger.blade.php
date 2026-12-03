{{-- The store credit ledger: every credit granted and spent, store-wide, newest first, with a
     search by customer name or email and the pager. Each entry with its date, customer, what it
     was for (and its order), the amount and who made it. On a phone each entry is a card. --}}
@php
    $list = route('admin.store-credit.ledger');
    $search = $search ?? '';
    $total = $transactions->total();
@endphp
<x-admin.page title="Store credit ledger" line="Every credit granted and spent, store-wide."
    :trail="[['Store credit', route('admin.store-credit.index')]]" :styles="['resources/css/pages/marketing.css']">
    @if ($total > 0 || $search !== '')
        <div class="ltools">
            <form class="ltools__search ltools__search--wide" method="GET" action="{{ $list }}" role="search" aria-label="Ledger">
                <x-ui.page-size-kept :default="30" param="per" />
                <label class="lsearch">
                    <span class="sr-only">Search customers</span>
                    <x-ui.icon name="search" />
                    <input class="input" type="search" name="search" value="{{ $search }}" placeholder="Customer name or email" maxlength="200">
                </label>
            </form>
            @if ($search !== '')
                <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Clear search</x-ui.button>
            @endif
        </div>
    @endif

    @if ($total === 0)
        <section class="sheet" aria-label="Ledger">
            @if ($search !== '')
                <x-ui.empty icon="search" title="No entries match" line="Try another name or email.">
                    <x-ui.button :href="$list">Clear search</x-ui.button>
                </x-ui.empty>
            @else
                <x-ui.empty icon="wallet" title="No entries yet" line="Grant credit from a customer's page and it shows up here." />
            @endif
        </section>
    @else
        <x-ui.table caption="Store credit ledger" phone="cards" class="table-marketing table-ledger">
            <x-slot:head>
                <tr>
                    <th class="col-date">Date</th>
                    <th>Customer</th>
                    <th>For</th>
                    <th class="num">Amount</th>
                    <th>By</th>
                </tr>
            </x-slot:head>
            @foreach ($transactions as $tx)
                <tr data-transaction="{{ $tx->id }}">
                    <td class="col-date" data-label="Date"><span class="mono">{{ $tx->created_at?->format('Y-m-d H:i') }}</span></td>
                    <td class="is-wide" data-label="Customer">
                        @if ($tx->customer)
                            <a class="link" href="{{ route('admin.customers.edit', $tx->customer) }}">{{ $tx->customer->first_name }} {{ $tx->customer->last_name }}</a>
                            <span class="rowsub mk-wrap">{{ $tx->customer->email }}</span>
                        @else
                            <span class="mk-quiet">Deleted customer</span>
                        @endif
                    </td>
                    <td class="is-wide" data-label="For">
                        {{ $tx->description }}
                        @if ($tx->order_id)
                            <span class="rowsub"><a class="link" href="{{ route('admin.orders.show', $tx->order_id) }}">Order <span class="mono">#{{ $tx->order_id }}</span></a></span>
                        @endif
                    </td>
                    <td class="num" data-label="Amount"><span @class(['mono', 'mk-tone--bad' => $tx->amount < 0, 'mk-tone--good' => $tx->amount >= 0])>{{ $tx->amount < 0 ? '' : '+' }}{{ number_format((float) $tx->amount, 2) }}</span></td>
                    <td data-label="By">{{ $tx->creator?->name ?? ($tx->order_id ? 'Checkout' : 'System') }}</td>
                </tr>
            @endforeach
        </x-ui.table>
        <x-ui.pager :paginator="$transactions" :default="30" param="per" :choices="[50, 100]" />
    @endif
</x-admin.page>
