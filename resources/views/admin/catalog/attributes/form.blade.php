{{-- The attribute page, one view for adding an attribute ($attribute null) and for one attribute.
     A record editor: Save in the header and in the save bar, which says Discard on edit and Cancel
     on create. The main column holds Details; the side panel holds where it shows. The group is
     typed by name, with the existing groups offered: a new name starts a group. Delete sits in the
     header's overflow menu, behind the kit's confirm. The two flags are checkboxes that send their
     name only when ticked, as the attribute writer reads them. --}}
@php
    $creating = $attribute === null;
    $formId = 'attribute-form';
    $list = route('admin.attributes.index');
    $title = $creating ? 'New attribute' : $attribute->name;
    $saveLabel = $creating ? 'Create attribute' : 'Save';
    $failed = $errors->any();
    $count = $creating ? 0 : (int) $attribute->values_count;
    $line = $creating ? null : match ($count) { 0 => 'No products', 1 => '1 product', default => number_format($count).' products' }.'.';
    $stamp = $creating ? null : new \Illuminate\Support\HtmlString('<span>ID <span class="mono">'.e((string) $attribute->id).'</span></span>');
    // After a refused save the ticks come back as they were sent; an unticked box sends nothing.
    $filterable = $failed ? (bool) old('is_filterable') : (bool) $attribute?->is_filterable;
    $onCard = $failed ? (bool) old('show_on_card') : (bool) $attribute?->show_on_card;
@endphp
<x-admin.page :title="$title" :line="$line" :stamp="$stamp" :trail="[['Attributes', $list]]" :styles="['resources/css/pages/catalog.css']">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$attribute->name" id="attribute-more">
                <form method="POST" action="{{ route('admin.attributes.destroy', $attribute) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$attribute->name.'?'"
                        data-confirm-text="This removes the attribute and its value from every product. This cannot be undone."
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
          action="{{ $creating ? route('admin.attributes.store') : route('admin.attributes.update', $attribute) }}"
          data-save-mode="page" @if ($failed) data-start-dirty @endif>
        @csrf
        @unless ($creating)
            @method('PUT')
        @endunless

        <div class="pform pform--record">
            <div class="pform__main">
                <section class="sheet" aria-labelledby="attribute-details-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="attribute-details-title">Details</h2></div>
                    <div class="grid grid--2">
                        <div class="span-all">
                            <x-ui.input name="name" label="Name" required maxlength="100" :value="$attribute?->name"
                                :help="$creating ? 'For example Origin, Weight or Lens width.' : 'In filter addresses: '.$attribute->slug" />
                        </div>
                        <x-ui.input name="group" label="Group" required maxlength="100" list="attribute-groups" :value="$attribute?->group?->name"
                            help="The heading it is listed under on the product page. Type a new name to start a group." />
                        <x-ui.input name="sort_order" label="Sort order" type="number" min="0" max="9999" step="1" mono num
                            :value="(string) ($attribute?->sort_order ?? 0)" help="Attributes with a lower number come first." />
                    </div>
                    <datalist id="attribute-groups">
                        @foreach ($groupNames as $groupName)
                            <option value="{{ $groupName }}"></option>
                        @endforeach
                    </datalist>
                </section>
            </div>

            <aside class="pform__side" aria-label="Where it shows">
                <section class="sheet card" aria-labelledby="attribute-use-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="attribute-use-title">Where it shows</h2></div>
                    <div class="stack">
                        <div>
                            <x-ui.checkbox name="is_filterable" label="Filterable" :checked="$filterable" aria-describedby="attribute-filterable-help" />
                            <p class="note note--under" id="attribute-filterable-help">Shoppers can filter category pages by it.</p>
                            @error('is_filterable')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <x-ui.checkbox name="show_on_card" label="Show on card" :checked="$onCard" aria-describedby="attribute-card-help" />
                            <p class="note note--under" id="attribute-card-help">Its value appears on product cards.</p>
                            @error('show_on_card')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                        </div>
                    </div>
                </section>
            </aside>
        </div>
    </form>
</x-admin.page>
