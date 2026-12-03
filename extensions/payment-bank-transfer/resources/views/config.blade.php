{{-- Bank Transfer's configuration: the checkout label and the order status a transfer checkout
     takes, saved from the page's save bar; then the bank accounts offered at checkout, each with
     its QR code, a row menu with Edit and Delete behind the kit's confirm, and Add account. --}}
<form id="pay-config-form" method="POST" action="{{ route('admin.settings.update') }}" autocomplete="off" data-save-mode="page">
    @csrf
    <input type="hidden" name="group" value="payment">
    <input type="hidden" name="_redirect" value="{{ route('admin.payment-settings.show', 'bank_transfer') }}">

    <x-ui.settings-sheet title="Bank Transfer" line="The buyer pays into one of the accounts below.">
        <x-ui.input name="settings[bank_transfer_display_name]" label="Checkout label" :placeholder="$defaultName"
            :value="$settings['payment']['bank_transfer_display_name'] ?? ''"
            help="Each account's bank name is added to it at checkout. Blank uses the default." />
        <x-ui.select name="settings[bank_transfer_success_status_id]" label="Order status on checkout"
            :options="$orderStatuses->pluck('name', 'id')->all()" :value="$settings['payment']['bank_transfer_success_status_id'] ?? ''" />
    </x-ui.settings-sheet>
</form>

<x-ui.settings-sheet title="Bank accounts" line="Offered at checkout while active.">
    <x-slot:tools>
        <x-ui.button size="row" icon="plus" :href="route('admin.bank-accounts.create')">Add account</x-ui.button>
    </x-slot:tools>
    @if ($bankAccounts->isEmpty())
        <div class="set-sheet__pad"><p class="note">No bank accounts yet.</p></div>
    @else
        <div class="tscroll">
            <table class="table table--rows">
                <caption class="sr-only">Bank accounts</caption>
                <thead>
                    <tr>
                        <th>Bank</th>
                        <th class="hide-phone">Number</th>
                        <th class="col-status">Status</th>
                        <th class="col-menu"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($bankAccounts as $acct)
                        @php $edit = route('admin.bank-accounts.edit', $acct); @endphp
                        <tr data-bank-account="{{ $acct->id }}" @class(['is-off' => ! $acct->is_active])>
                            <td>
                                <span class="opick">
                                    @if ($acct->qr_image)
                                        <img src="{{ storage_url($acct->qr_image) }}" alt="QR code for {{ $acct->bank_name }}" class="pay-qr">
                                    @endif
                                    <span>
                                        <a class="rowlink" href="{{ $edit }}">{{ $acct->bank_name }}</a>
                                        <span class="rowsub">{{ $acct->account_name }}</span>
                                        <span class="rowsub mono phone-only">{{ $acct->account_number }}</span>
                                    </span>
                                </span>
                            </td>
                            <td class="hide-phone"><span class="mono">{{ $acct->account_number }}</span></td>
                            <td class="col-status"><x-ui.badge :state="$acct->is_active ? 'good' : 'neutral'">{{ $acct->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                            <td class="col-menu">
                                <x-ui.row-menu :label="'Actions for '.$acct->bank_name" :id="'bank-menu-'.$acct->id">
                                    <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                                    <hr class="menu__sep">
                                    <form method="POST" action="{{ route('admin.bank-accounts.destroy', $acct) }}">
                                        @csrf
                                        @method('DELETE')
                                        <x-ui.menu-item icon="trash" type="submit" danger
                                            :data-confirm="'Delete '.$acct->bank_name.'?'"
                                            :data-confirm-text="$acct->bank_name.' '.$acct->account_number.' stops being offered at checkout and its QR code is deleted. Orders already paid to it keep their record.'"
                                            data-confirm-label="Delete">Delete</x-ui.menu-item>
                                    </form>
                                </x-ui.row-menu>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-ui.settings-sheet>
