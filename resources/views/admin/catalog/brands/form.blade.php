{{-- The brand page, one view for adding a brand ($brand null) and for one brand. A record editor:
     Save in the header and in the save bar, which says Discard on edit and Cancel on create. The
     main column holds Details and SEO; the side panel holds Status and the image, picked from the
     media library. Delete sits in the header's overflow menu, behind the kit's confirm. --}}
@php
    $creating = $brand === null;
    $formId = 'brand-form';
    $list = route('admin.brands.index');
    $title = $creating ? 'New brand' : $brand->name;
    $saveLabel = $creating ? 'Create brand' : 'Save';
    $failed = $errors->any();
    $stamp = $creating ? null : new \Illuminate\Support\HtmlString('<span>ID <span class="mono">'.e((string) $brand->id).'</span></span>');
    $descError = $errors->first('description') ?: null;
    $metaError = $errors->first('meta_description') ?: null;
@endphp
<x-admin.page :title="$title" :stamp="$stamp" :trail="[['Brands', $list]]" :styles="['resources/css/pages/catalog.css']">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$brand->name" id="brand-more">
                <form method="POST" action="{{ route('admin.brands.destroy', $brand) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$brand->name.'?'"
                        data-confirm-text="This cannot be undone. Its products stay and lose the brand link."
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
          action="{{ $creating ? route('admin.brands.store') : route('admin.brands.update', $brand) }}"
          data-save-mode="page" @if ($failed) data-start-dirty @endif>
        @csrf
        @unless ($creating)
            @method('PUT')
        @endunless
        <input type="hidden" name="store_id" value="1">

        <div class="pform pform--record">
            <div class="pform__main">
                <section class="sheet" aria-labelledby="brand-details-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="brand-details-title">Details</h2></div>
                    <div class="grid grid--2">
                        <div class="span-all">
                            <x-ui.input name="name" label="Name" required maxlength="255" :value="$brand?->name" />
                        </div>
                        <x-ui.input name="slug" label="Slug" mono maxlength="255" :value="$brand?->slug"
                            help="Leave blank to make it from the name. The brand's address is /brand/ and then the slug." />
                        <x-ui.input name="sort_order" label="Sort order" type="number" min="0" step="1" mono num
                            :value="(string) ($brand?->sort_order ?? 0)" help="Brands with a lower number come first." />
                        <x-ui.field class="span-all" for="f-description" label="Description" :error="$descError" error-id="f-description-error"
                            help="Shown on the brand's page in the store.">
                            <textarea class="input textarea textarea--short" id="f-description" name="description" rows="4" maxlength="5000"
                                @if ($descError) aria-invalid="true" aria-describedby="f-description-error" @endif>{{ old('description', $brand?->description) }}</textarea>
                        </x-ui.field>
                    </div>
                </section>

                <section class="sheet" aria-labelledby="brand-seo-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="brand-seo-title">SEO</h2></div>
                    <div class="grid grid--2">
                        <x-ui.input name="meta_title" label="Meta title" maxlength="255" :value="$brand?->meta_title"
                            help="50 to 60 characters reads best in search results." />
                        <x-ui.input name="meta_keywords" label="Meta keywords" maxlength="500" :value="$brand?->meta_keywords" />
                        <x-ui.field class="span-all" for="f-meta-description" label="Meta description" :error="$metaError" error-id="f-meta-description-error"
                            help="120 to 160 characters reads best in search results.">
                            <textarea class="input textarea textarea--short" id="f-meta-description" name="meta_description" rows="3" maxlength="1000"
                                @if ($metaError) aria-invalid="true" aria-describedby="f-meta-description-error" @endif>{{ old('meta_description', $brand?->meta_description) }}</textarea>
                        </x-ui.field>
                    </div>
                    @include('admin.partials.seo_optimizer', ['entityType' => 'brand', 'entityId' => $brand?->id, 'kit' => true])
                </section>
            </div>

            <aside class="pform__side" aria-label="Status and image">
                <section class="sheet card" aria-labelledby="brand-status-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="brand-status-title">Status</h2></div>
                    <x-ui.switch name="is_active" label="Enabled" :checked="$brand?->is_active ?? true" />
                    <p class="note note--after">A disabled brand is hidden from the store.</p>
                    @error('is_active')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                </section>
                <section class="sheet card" aria-labelledby="brand-image-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="brand-image-title">Image</h2></div>
                    <x-media-picker name="image" :value="old('image', $brand?->image)" root="brands" kind="brands" />
                    <p class="note note--after">A transparent PNG, square or wide, reads best.</p>
                    @error('image')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                </section>
            </aside>
        </div>
    </form>
</x-admin.page>
