{{-- The category page, one view for adding a category ($category null) and for one category. A
     record editor: Save in the header and in the save bar, which says Discard on edit and Cancel
     on create. The main column holds Details (with the parent, picked by its full path) and SEO;
     the side panel holds Status and the image, picked from the media library. Delete sits in the
     header's overflow menu, behind the kit's confirm. --}}
@php
    $creating = $category === null;
    $formId = 'category-form';
    $list = route('admin.categories.index');
    $title = $creating ? 'New category' : $category->name;
    $saveLabel = $creating ? 'Create category' : 'Save';
    $failed = $errors->any();
    $stamp = $creating ? null : new \Illuminate\Support\HtmlString('<span>ID <span class="mono">'.e((string) $category->id).'</span></span>');
    $descError = $errors->first('description') ?: null;
    $metaError = $errors->first('meta_description') ?: null;
    // Every category it may sit under, by its full path ("Guitars > Electric Guitars").
    $parents = [];
    foreach ($parentOptions as $option) {
        $parents[$option['id']] = $option['name'];
    }
    $inMenu = $creating ? false : \App\Support\MainMenu::holds($category);
@endphp
<x-admin.page :title="$title" :stamp="$stamp" :trail="[['Categories', $list]]" :styles="['resources/css/pages/catalog.css']">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$category->name" id="category-more">
                <form method="POST" action="{{ route('admin.categories.destroy', $category) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$category->name.'?'"
                        data-confirm-text="This cannot be undone. Its subcategories move up a level."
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
          action="{{ $creating ? route('admin.categories.store') : route('admin.categories.update', $category) }}"
          data-save-mode="page" @if ($failed) data-start-dirty @endif>
        @csrf
        @unless ($creating)
            @method('PUT')
        @endunless
        <input type="hidden" name="store_id" value="1">

        <div class="pform pform--record">
            <div class="pform__main">
                <section class="sheet" aria-labelledby="category-details-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="category-details-title">Details</h2></div>
                    <div class="grid grid--2">
                        <div class="span-all">
                            <x-ui.input name="name" label="Name" required maxlength="255" :value="$category?->name" />
                        </div>
                        <x-ui.select name="parent_id" label="Parent" :options="$parents" :value="$category?->parent_id"
                            placeholder="None (top level)" />
                        <x-ui.input name="slug" label="Slug" mono maxlength="255" :value="$category?->slug"
                            help="Leave blank to make it from the name. The category's address is /category/ and then the slug." />
                        <x-ui.field class="span-all" for="f-description" label="Description" :error="$descError" error-id="f-description-error">
                            <textarea class="input textarea textarea--short" id="f-description" name="description" rows="4"
                                @if ($descError) aria-invalid="true" aria-describedby="f-description-error" @endif>{{ old('description', $category?->description) }}</textarea>
                        </x-ui.field>
                        <x-ui.input name="sort_order" label="Sort order" type="number" min="0" step="1" mono num
                            :value="(string) ($category?->sort_order ?? 0)" help="Categories with a lower number come first among their siblings." />
                        <div class="span-all">
                            {{-- Its subcategories come with it: a category in the menu opens onto its children. --}}
                            <x-ui.switch name="in_menu" label="Show in the store menu" :checked="$inMenu" />
                            @error('in_menu')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                        </div>
                    </div>
                </section>

                <section class="sheet" aria-labelledby="category-seo-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="category-seo-title">SEO</h2></div>
                    <div class="grid grid--2">
                        <x-ui.input name="meta_title" label="Meta title" maxlength="255" :value="$category?->meta_title" />
                        <x-ui.input name="meta_keywords" label="Meta keywords" maxlength="255" :value="$category?->meta_keywords" />
                        <x-ui.field class="span-all" for="f-meta-description" label="Meta description" :error="$metaError" error-id="f-meta-description-error">
                            <textarea class="input textarea textarea--short" id="f-meta-description" name="meta_description" rows="3" maxlength="500"
                                @if ($metaError) aria-invalid="true" aria-describedby="f-meta-description-error" @endif>{{ old('meta_description', $category?->meta_description) }}</textarea>
                        </x-ui.field>
                    </div>
                    @include('admin.partials.seo_optimizer', ['entityType' => 'category', 'entityId' => $category?->id, 'kit' => true])
                </section>
            </div>

            <aside class="pform__side" aria-label="Status and image">
                <section class="sheet card" aria-labelledby="category-status-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="category-status-title">Status</h2></div>
                    <x-ui.switch name="is_active" label="Enabled" :checked="$category?->is_active ?? true" />
                    <p class="note note--after">A disabled category is hidden from the store.</p>
                    @error('is_active')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                </section>
                <section class="sheet card" aria-labelledby="category-image-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="category-image-title">Image</h2></div>
                    <x-media-picker name="image" :value="old('image', $category?->image)" root="categories" kind="categories" />
                    @error('image')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                </section>
            </aside>
        </div>
    </form>
</x-admin.page>
