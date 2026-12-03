{{-- The blog category record, one view for adding a category ($category null) and for one
     category. A record editor: Save in the header and in the save bar, which says Discard on edit
     and Cancel on create. Details holds the name, the slug and its place in the order. Delete sits
     in the header's overflow menu, behind the kit's confirm. --}}
@php
    $creating = $category === null;
    $formId = 'blog-category-form';
    $list = route('admin.blog-categories.index');
    $title = $creating ? 'New category' : $category->name;
    $saveLabel = $creating ? 'Create category' : 'Save';
    $failed = $errors->any();
    $stamp = $creating ? null : new \Illuminate\Support\HtmlString('<span>ID <span class="mono">'.e((string) $category->id).'</span></span>');
@endphp
<x-admin.page :title="$title" :stamp="$stamp" :trail="[['Blog categories', $list]]" :styles="['resources/css/pages/content.css']">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$category->name" id="blog-category-more">
                <form method="POST" action="{{ route('admin.blog-categories.destroy', $category) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$category->name.'?'"
                        data-confirm-text="This cannot be undone."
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
          action="{{ $creating ? route('admin.blog-categories.store') : route('admin.blog-categories.update', $category) }}"
          data-save-mode="page" @if ($failed) data-start-dirty @endif>
        @csrf
        @unless ($creating)
            @method('PUT')
        @endunless

        <div class="pform pform--record">
            <div class="pform__main">
                <section class="sheet" aria-labelledby="blog-category-details-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="blog-category-details-title">Details</h2></div>
                    <div class="grid grid--2">
                        <div class="span-all">
                            <x-ui.input name="name" label="Name" required maxlength="255" :value="$category?->name" />
                        </div>
                        <x-ui.input name="slug" label="Slug" mono maxlength="255" :value="$category?->slug"
                            help="Leave blank to make it from the name." />
                        <x-ui.input name="sort_order" label="Sort order" type="number" min="0" step="1" mono num
                            :value="(string) ($category?->sort_order ?? 0)" help="Categories with a lower number come first." />
                    </div>
                </section>
            </div>
        </div>
    </form>
</x-admin.page>
