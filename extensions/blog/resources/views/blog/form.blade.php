{{-- The blog post record, one view for adding a post ($post null) and for one post. An editor
     record, the same shape as a store page: Save in the header and in the save bar, which says
     Discard on edit and Cancel on create. The main column holds the title, the body (which the
     rich text editor takes over, resources/js/pages/content-editor.js) and the excerpt. The side
     column holds Status (published, and the publishing date), Address, Organize (category and
     tags), the featured image and SEO, with the SEO extension's suggestions when that extension is
     on. Delete sits in the header's overflow menu, behind the kit's confirm. --}}
@php
    $creating = $post === null;
    $formId = 'post-form';
    $list = route('admin.blog.index');
    $title = $creating ? 'New post' : $post->title;
    $saveLabel = $creating ? 'Create post' : 'Save';
    $failed = $errors->any();
    $address = $creating ? null : route('blog.show', $post->slug);
    $stamp = $creating ? null : new \Illuminate\Support\HtmlString(
        '<span>ID <span class="mono">'.e((string) $post->id).'</span></span>'
        .($post->updated_at ? '<span aria-hidden="true">&middot;</span><span>Updated <span class="mono">'.e($post->updated_at->format('Y-m-d')).'</span></span>' : '')
    );
    $contentError = $errors->first('content') ?: null;
    $excerptError = $errors->first('excerpt') ?: null;
    $metaError = $errors->first('meta_description') ?: null;
    $categoryOptions = $categories->pluck('name', 'id')->all();
@endphp
<x-admin.page :title="$title" :stamp="$stamp" :trail="[['Blog posts', $list]]"
    :styles="['resources/css/pages/content.css', 'resources/css/pages/catalog.css', 'resources/css/pages/settings.css', 'resources/js/pages/content-editor.js']">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$post->title" id="post-more">
                @if ($post->is_published)
                    <x-ui.menu-item icon="eye" :href="$address" target="_blank" rel="noopener">View in store</x-ui.menu-item>
                    <hr class="menu__sep">
                @endif
                <form method="POST" action="{{ route('admin.blog.destroy', $post) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$post->title.'?'"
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
          action="{{ $creating ? route('admin.blog.store') : route('admin.blog.update', $post) }}"
          data-save-mode="page" @if ($failed) data-start-dirty @endif>
        @csrf
        @unless ($creating)
            @method('PUT')
        @endunless

        <div class="pform pform--record pform--main-first">
            <div class="pform__main">
                <section class="sheet" aria-labelledby="post-content-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="post-content-title">Content</h2></div>
                    <div class="stack">
                        <x-ui.input name="title" label="Title" required maxlength="255" :value="$post?->title" />
                        <x-ui.field for="f-content" label="Body" required :error="$contentError" error-id="f-content-error">
                            <textarea class="input textarea textarea--body" id="f-content" name="content" rows="18" data-editor="post"
                                @if ($contentError) aria-invalid="true" aria-describedby="f-content-error" @endif>{{ old('content', $post?->content) }}</textarea>
                        </x-ui.field>
                        <x-ui.field for="f-excerpt" label="Excerpt" help="A short summary of the post, shown where the theme lists posts." :error="$excerptError" error-id="f-excerpt-error">
                            <textarea class="input textarea textarea--short" id="f-excerpt" name="excerpt" rows="3" maxlength="500"
                                @if ($excerptError) aria-invalid="true" aria-describedby="f-excerpt-error" @endif>{{ old('excerpt', $post?->excerpt) }}</textarea>
                        </x-ui.field>
                    </div>
                </section>
            </div>

            <aside class="pform__side" aria-label="Status, address, organization, image and SEO">
                <section class="sheet card" aria-labelledby="post-status-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="post-status-title">Status</h2></div>
                    <div class="stack">
                        <div>
                            <x-ui.switch name="is_published" label="Published" :checked="$post?->is_published ?? false" />
                            <p class="note note--under">A draft is hidden from the store.</p>
                            @error('is_published')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                        </div>
                        <x-ui.input name="published_at" label="Published date" type="datetime-local" mono
                            :value="$post?->published_at?->format('Y-m-d\TH:i')" help="Leave blank to use the moment it is first published." />
                    </div>
                </section>

                <section class="sheet card" aria-labelledby="post-address-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="post-address-title">Address</h2></div>
                    <x-ui.input name="slug" label="Slug" mono maxlength="255" :value="$post?->slug"
                        help="Leave blank to make it from the title. The post's address is /blog/ and then the slug." />
                    @if ($address)
                        <p class="addr"><x-ui.icon name="link" />@if ($post->is_published)<a class="link mono addr__link" href="{{ $address }}" target="_blank" rel="noopener">{{ $address }}</a>@else<span class="mono addr__link">{{ $address }}</span>@endif</p>
                    @endif
                </section>

                <section class="sheet card" aria-labelledby="post-organize-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="post-organize-title">Organize</h2></div>
                    <div class="stack">
                        <x-ui.select name="blog_category_id" label="Category" :options="$categoryOptions" :value="$post?->blog_category_id" placeholder="None" />
                        @if ($tags->isEmpty())
                            <p class="note">No tags yet. Tags are added under Catalog, Tags.</p>
                        @else
                            <x-admin.picklist kit name="tags" label="Tags"
                                :items="$tags->map(fn ($t) => ['id' => $t->id, 'name' => $t->name])->all()"
                                :selected="old('tags', $post?->tags?->pluck('id')->toArray() ?? [])" />
                        @endif
                        @error('tags')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                    </div>
                </section>

                <section class="sheet card" aria-labelledby="post-image-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="post-image-title">Featured image</h2></div>
                    <x-media-picker name="featured_image" :value="old('featured_image', $post?->featured_image)" root="blog" kind="blog" />
                    @error('featured_image')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                </section>

                <section class="sheet card" aria-labelledby="post-seo-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="post-seo-title">SEO</h2></div>
                    <div class="stack">
                        <x-ui.input name="meta_title" label="Meta title" maxlength="255" :value="$post?->meta_title" help="Leave blank to use the title." />
                        <x-ui.field for="f-meta-description" label="Meta description" :error="$metaError" error-id="f-meta-description-error">
                            <textarea class="input textarea textarea--short" id="f-meta-description" name="meta_description" rows="3" maxlength="500"
                                @if ($metaError) aria-invalid="true" aria-describedby="f-meta-description-error" @endif>{{ old('meta_description', $post?->meta_description) }}</textarea>
                        </x-ui.field>
                    </div>
                    @include('admin.partials.seo_optimizer', ['entityType' => 'blog_post', 'entityId' => $post?->id, 'kit' => true])
                </section>
            </aside>
        </div>
    </form>

    @push('scripts')
        <script src="{{ asset('vendor/tinymce/tinymce.min.js') }}"></script>
    @endpush
</x-admin.page>
