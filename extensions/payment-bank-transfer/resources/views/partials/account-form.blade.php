{{-- One bank account offered at checkout, for adding one ($bankAccount null) and for one on file.
     A record under a link back to Bank Transfer: the bank, the account's name and number, its
     place in the list, the QR code shown after checkout (with Remove on file), the instructions
     and Active. Save in the header and the save bar, Delete in the overflow menu behind the kit's
     confirm. The fields post as before. --}}
@php
    $creating = $bankAccount === null;
    $formId = 'bank-account-form';
    $back = route('admin.payment-settings.show', 'bank_transfer');
    $title = $creating ? 'New bank account' : $bankAccount->bank_name;
    $saveLabel = $creating ? 'Create account' : 'Save';
    $failed = $errors->any();
@endphp
<x-admin.page :title="$title" :trail="[['Bank Transfer', $back]]" :styles="['resources/css/pages/settings.css']">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$bankAccount->bank_name" id="bank-account-more">
                <form method="POST" action="{{ route('admin.bank-accounts.destroy', $bankAccount) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$bankAccount->bank_name.'?'"
                        :data-confirm-text="$bankAccount->bank_name.' '.$bankAccount->account_number.' stops being offered at checkout and its QR code is deleted. Orders already paid to it keep their record.'"
                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                </form>
            </x-ui.row-menu>
        @endunless
        <x-ui.save-actions :form="$formId" :save-label="$saveLabel" />
    </x-slot:actions>
    <x-slot:savebar>
        <x-ui.savebar :form="$formId" :cancel="$creating ? $back : null" :save-label="$saveLabel" />
    </x-slot:savebar>
    @if ($failed)
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <form id="{{ $formId }}" method="POST" enctype="multipart/form-data" novalidate autocomplete="off" class="pay-page"
          action="{{ $creating ? route('admin.bank-accounts.store') : route('admin.bank-accounts.update', $bankAccount) }}"
          data-save-mode="page" @if ($failed) data-start-dirty @endif>
        @csrf
        @unless ($creating)
            @method('PUT')
        @endunless

        <x-ui.settings-sheet title="Account">
            <x-ui.input name="bank_name" label="Bank name" required :value="$bankAccount?->bank_name" />
            <x-ui.input name="account_name" label="Account name" required :value="$bankAccount?->account_name" />
            <x-ui.input name="account_number" label="Account number" required mono :value="$bankAccount?->account_number" />
            <x-ui.input name="sort_order" type="number" label="Sort order" min="0" mono :value="$bankAccount?->sort_order ?? 0" />
            <x-ui.switch name="is_active" label="Active" :checked="(bool) ($bankAccount?->is_active ?? true)" />
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="At checkout" line="Shown to the customer after the order is placed.">
            <x-ui.field for="f-qr_image" label="QR code image" help="Up to 2 MB." :error="$errors->first('qr_image') ?: null" error-id="f-qr_image-error">
                <input type="file" id="f-qr_image" name="qr_image" accept="image/*" class="input">
            </x-ui.field>
            @if (! $creating && $bankAccount->qr_image)
                <div class="set-sheet__row">
                    <img src="{{ storage_url($bankAccount->qr_image) }}" alt="QR code for {{ $bankAccount->bank_name }}" class="pay-qr pay-qr--lg">
                    <x-ui.checkbox name="remove_qr" value="1" label="Remove QR image" />
                </div>
            @endif
            <div class="set-sheet__pad">
                <x-ui.field for="f-instructions" label="Instructions" :error="$errors->first('instructions') ?: null" error-id="f-instructions-error">
                    <textarea id="f-instructions" name="instructions" rows="3" class="input" data-grow>{{ old('instructions', $bankAccount?->instructions) }}</textarea>
                </x-ui.field>
            </div>
        </x-ui.settings-sheet>
    </form>
</x-admin.page>
