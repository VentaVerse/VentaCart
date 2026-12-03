{{-- One courier, for adding one ($courier null) and for one on file. A record: Save in the header
     and the save bar (Discard on edit, Cancel on create), Delete in the header's overflow menu
     behind the kit's confirm. The fields post as before. --}}
@php
    $creating = $courier === null;
    $formId = 'courier-form';
    $list = route('admin.shipping-couriers.index');
    $title = $creating ? 'New courier' : $courier->name;
    $saveLabel = $creating ? 'Create courier' : 'Save';
    $failed = $errors->any();
    $stamp = $creating ? null : new \Illuminate\Support\HtmlString('<span>ID <span class="mono">'.e((string) $courier->id).'</span></span>');
@endphp
<x-admin.page :title="$title" :stamp="$stamp" :trail="[['Couriers', $list]]" :styles="['resources/css/pages/orders.css']">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$courier->name" id="courier-more">
                <form method="POST" action="{{ route('admin.shipping-couriers.destroy', $courier) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$courier->name.'?'"
                        data-confirm-text="This cannot be undone. Orders that already carry its tracking links keep them."
                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                </form>
            </x-ui.row-menu>
        @endunless
        <x-ui.save-actions :form="$formId" :save-label="$saveLabel" />
    </x-slot:actions>
    <x-slot:savebar>
        <x-ui.savebar :form="$formId" :cancel="$creating ? $list : null" :save-label="$saveLabel" />
    </x-slot:savebar>
    @if ($failed)
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <form id="{{ $formId }}" method="POST" novalidate autocomplete="off"
          action="{{ $creating ? route('admin.shipping-couriers.store') : route('admin.shipping-couriers.update', $courier) }}"
          data-save-mode="page" @if ($failed) data-start-dirty @endif>
        @csrf
        @unless ($creating)
            @method('PUT')
        @endunless

        <div class="pform pform--record">
            <div class="pform__main">
                <section class="sheet" aria-labelledby="courier-details-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="courier-details-title">Details</h2></div>
                    <div class="stack">
                        <div class="grid grid--2">
                            <x-ui.input name="name" label="Courier" required maxlength="255" :value="$courier?->name" />
                            <x-ui.input name="sort_order" type="number" label="Sort order" min="0" mono :value="$courier?->sort_order ?? 0"
                                help="Lower numbers come first in the order form and the queue." />
                        </div>
                        <x-ui.input name="tracking_url" label="Tracking link" mono maxlength="500" :value="$courier?->tracking_url"
                            placeholder="https://example.com/track/{tracking_number}"
                            help="The courier's tracking page. Put {tracking_number} where the code belongs." />
                        <x-ui.switch name="is_active" label="Active" :checked="(bool) ($courier?->is_active ?? true)" />
                    </div>
                </section>
            </div>
        </div>
    </form>
</x-admin.page>
