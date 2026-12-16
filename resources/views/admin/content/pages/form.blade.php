{{-- The store page record, one view for adding a page ($page null) and for one page. An editor
     record: Save in the header. The main column holds the title and the body, which the rich text
     editor takes over
     (resources/js/pages/content-editor.js). The side column holds Status (shown in the store, listed in the
     store footer, and its place among the pages), Address (the slug and the link it makes) and SEO. View in store and
     Delete sit in the header's overflow menu, Delete behind the kit's confirm. --}}
@php
    $creating = $page === null;
    $formId = 'page-form';
    $list = route('admin.pages.index');
    $title = $creating ? 'New page' : $page->title;
    $saveLabel = $creating ? 'Create page' : 'Save';
    $failed = $errors->any();
    $address = $creating ? null : url('/'.$page->slug);
    $stamp = $creating ? null : new \Illuminate\Support\HtmlString(
        '<span>ID <span class="mono">'.e((string) $page->id).'</span></span>'
        .($page->updated_at ? '<span aria-hidden="true">&middot;</span><span>Updated <span class="mono">'.e($page->updated_at->format('Y-m-d')).'</span></span>' : '')
    );
    $bodyError = $errors->first('body') ?: null;
    $metaError = $errors->first('meta_description') ?: null;
@endphp
<x-admin.page :title="$title" :stamp="$stamp" :trail="[['Pages', $list]]"
    :styles="['resources/css/pages/content.css', 'resources/css/pages/catalog.css', 'resources/js/pages/content-editor.js']">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$page->title" id="page-more">
                <x-ui.menu-item icon="eye" :href="$address" target="_blank" rel="noopener">View in store</x-ui.menu-item>
                <hr class="menu__sep">
                <form method="POST" action="{{ route('admin.pages.destroy', $page) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$page->title.'?'"
                        data-confirm-text="This cannot be undone."
                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                </form>
            </x-ui.row-menu>
        @endunless
        <x-ui.save-actions :form="$formId" :save-label="$saveLabel" />
    </x-slot:actions>
    @if ($failed)
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <form id="{{ $formId }}" method="POST" novalidate autocomplete="off"
          action="{{ $creating ? route('admin.pages.store') : route('admin.pages.update', $page) }}"
          data-save-mode="page" @if ($failed) data-start-dirty @endif>
        @csrf
        @unless ($creating)
            @method('PUT')
        @endunless

        <div class="pform pform--record pform--main-first">
            <div class="pform__main">
                <section class="sheet" aria-labelledby="page-content-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="page-content-title">Content</h2></div>
                    <div class="stack">
                        <x-ui.input name="title" label="Title" required maxlength="255" :value="$page?->title" />
                        <x-ui.field for="f-body" label="Body" :error="$bodyError" error-id="f-body-error">
                            <textarea class="input textarea textarea--body" id="f-body" name="body" rows="18" data-editor="page"
                                @if ($bodyError) aria-invalid="true" aria-describedby="f-body-error" @endif>{{ old('body', $page?->body) }}</textarea>
                        </x-ui.field>
                    </div>
                </section>
            </div>

            <aside class="pform__side" aria-label="Status, address and SEO">
                <section class="sheet card" aria-labelledby="page-status-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="page-status-title">Status</h2></div>
                    <div class="stack">
                        <div>
                            <x-ui.switch name="is_active" label="Active" :checked="$page?->is_active ?? true" />
                            @error('is_active')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <x-ui.switch name="show_in_footer" label="Show in the store footer" :checked="(bool) ($page?->show_in_footer ?? false)" />
                            @error('show_in_footer')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                        </div>
                        <x-ui.input name="sort_order" label="Sort order" type="number" min="0" step="1" mono num
                            :value="(string) ($page?->sort_order ?? 0)" help="Pages with a lower number come first." />
                    </div>
                </section>

                <section class="sheet card" aria-labelledby="page-address-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="page-address-title">Address</h2></div>
                    <x-ui.input name="slug" label="Slug" mono maxlength="255" :value="$page?->slug"
                        help="Leave blank to make it from the title. The page's address is / and then the slug." />
                    @if ($address)
                        <p class="addr"><x-ui.icon name="link" /><a class="link mono addr__link" href="{{ $address }}" target="_blank" rel="noopener">{{ $address }}</a></p>
                    @endif
                </section>

                <section class="sheet card" aria-labelledby="page-seo-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="page-seo-title">SEO</h2></div>
                    <div class="stack">
                        <x-ui.input name="meta_title" label="Meta title" maxlength="255" :value="$page?->meta_title" help="Leave blank to use the title." />
                        <x-ui.field for="f-meta-description" label="Meta description" :error="$metaError" error-id="f-meta-description-error">
                            <textarea class="input textarea textarea--short" id="f-meta-description" name="meta_description" rows="3" maxlength="500"
                                @if ($metaError) aria-invalid="true" aria-describedby="f-meta-description-error" @endif>{{ old('meta_description', $page?->meta_description) }}</textarea>
                        </x-ui.field>
                    </div>
                </section>
            </aside>
        </div>
    </form>

    @push('scripts')
        <script src="{{ asset('vendor/tinymce/tinymce.min.js') }}"></script>
    @endpush
</x-admin.page>
