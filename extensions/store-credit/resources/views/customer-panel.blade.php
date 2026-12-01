{{-- The customer's store credit on the customer page, while this extension is on: the balance, a
     form to grant or take credit (for an admin who may change customers), and the latest entries
     with a link to the full ledger. Its own form, beside the page's, so applying credit never
     saves or discards the customer's details. --}}
@php
    $creditBalance = \Extensions\StoreCredit\CreditService::balance($customer->id);
    $creditHistory = \Extensions\StoreCredit\Models\CustomerTransaction::with('creator')
        ->where('customer_id', $customer->id)
        ->latest('created_at')->latest('id')
        ->limit(10)
        ->get();
    $mayAdjust = ($mayEdit ?? false) && Route::has('admin.store-credit.adjust');
@endphp
<section class="sheet" aria-labelledby="customer-credit-title" data-store-credit>
    <div class="sheet__head">
        <h2 class="sheet__title" id="customer-credit-title">Store credit</h2>
        <span class="sheet__meta sheet__tools">Balance <span class="mono">{{ number_format($creditBalance, 2) }}</span></span>
    </div>
    <p class="note">Credit applies itself at checkout until the balance runs out.</p>

    @if ($mayAdjust)
        <x-ui.form id="store-credit-form" mode="beside" save-label="Apply" save-variant="secondary" :action="route('admin.store-credit.adjust')" class="kvs--after">
            <input type="hidden" name="customer_id" value="{{ $customer->id }}">
            <div class="grid grid--2">
                <x-ui.input name="description" label="Description" maxlength="255" required />
                <x-ui.input name="amount" label="Amount" type="number" step="0.01" mono num required
                    help="Signed: a positive amount grants credit, a negative one takes it away." />
            </div>
        </x-ui.form>
    @endif

    @if ($creditHistory->isNotEmpty())
        <ol class="hist kvs--after" aria-label="Store credit entries">
            @foreach ($creditHistory as $tx)
                <li class="hist__item">
                    <div class="hist__head">
                        <span>{{ $tx->description }}</span>
                        @if ($tx->order_id && Route::has('admin.orders.show'))
                            <a class="link" href="{{ route('admin.orders.show', $tx->order_id) }}">Order #{{ $tx->order_id }}</a>
                        @endif
                        <span class="mono">{{ $tx->amount < 0 ? '' : '+' }}{{ number_format($tx->amount, 2) }}</span>
                        <span class="mono hist__date">{{ $tx->created_at?->format('Y-m-d H:i') }}</span>
                    </div>
                    <p class="hist__note ink-3">{{ $tx->creator?->name ?? ($tx->order_id ? 'Checkout' : 'System') }}</p>
                </li>
            @endforeach
        </ol>
        @if (Route::has('admin.store-credit.ledger'))
            <p class="kvs--after"><a class="link" href="{{ route('admin.store-credit.ledger', ['search' => $customer->email]) }}">Full ledger</a></p>
        @endif
    @endif
</section>
