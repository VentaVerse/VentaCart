{{-- The tag page, one view for adding a tag ($tag null) and for one tag. A record editor: Save in
     the header and in the save bar, which says Discard on edit and Cancel on create. The line under
     the title says where the tag is used. Details holds the name; the slug is made from it on
     every save. Delete sits in the header's overflow menu, behind the kit's confirm. --}}
@php
    $creating = $tag === null;
    $formId = 'tag-form';
    $list = route('admin.tags.index');
    $title = $creating ? 'New tag' : $tag->name;
    $saveLabel = $creating ? 'Create tag' : 'Save';
    $failed = $errors->any();
    $hasBlog = ! $creating && $tag->isRelation('blogPosts');
    $line = null;
    if (! $creating) {
        $products = (int) $tag->products_count;
        $line = match ($products) { 0 => 'No products', 1 => '1 product', default => number_format($products).' products' };
        if ($hasBlog) {
            $posts = (int) $tag->blog_posts_count;
            $line .= ', '.match ($posts) { 0 => 'no blog posts', 1 => '1 blog post', default => number_format($posts).' blog posts' };
        }
        $line .= '.';
    }
    $stamp = $creating ? null : new \Illuminate\Support\HtmlString('<span>ID <span class="mono">'.e((string) $tag->id).'</span></span>');
    $deleteText = $hasBlog
        ? 'This removes the tag from every product and blog post. This cannot be undone.'
        : 'This removes the tag from every product. This cannot be undone.';
@endphp
<x-admin.page :title="$title" :line="$line" :stamp="$stamp" :trail="[['Tags', $list]]" :styles="['resources/css/pages/catalog.css']">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$tag->name" id="tag-more">
                <form method="POST" action="{{ route('admin.tags.destroy', $tag) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$tag->name.'?'"
                        :data-confirm-text="$deleteText"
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
          action="{{ $creating ? route('admin.tags.store') : route('admin.tags.update', $tag) }}"
          data-save-mode="page" @if ($failed) data-start-dirty @endif>
        @csrf
        @unless ($creating)
            @method('PUT')
        @endunless

        <div class="pform pform--record">
            <div class="pform__main">
                <section class="sheet" aria-labelledby="tag-details-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="tag-details-title">Details</h2></div>
                    <x-ui.input name="name" label="Name" required maxlength="255" :value="$tag?->name"
                        :help="$creating ? 'For example New arrival, Gift idea or Bestseller.' : 'Slug: '.$tag->slug.'. It is made from the name on every save.'" />
                </section>
            </div>
        </div>
    </form>
</x-admin.page>
