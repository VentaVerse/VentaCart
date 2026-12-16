{{-- One section of the home page list, for adding ($section not saved yet) and editing. An
     editor record: Save in the header. The main column holds the heading and the fields of the
     section's type (slides or banners, where the products come from, the categories, the brands, or the text); the side
     column holds whether it shows and its schedule. Lists (slides, hand-picked products, picked
     categories) are drawn here in full and grown or reordered by resources/js/pages/home-page.js,
     so the form's loaded state already holds every field. --}}
@php
    $creating = ! $section->exists;
    $type = $section->type;
    $formId = 'home-section-form';
    $list = route('admin.home-page.index');
    $title = $creating ? 'New '.\Illuminate\Support\Str::lower($section->typeLabel()) : ($section->heading ?: $section->typeLabel());
    $failed = $errors->any();
    $stamp = $creating ? null : new \Illuminate\Support\HtmlString(
        '<span>'.e($section->typeLabel()).'</span>'
        .($section->updated_at ? '<span aria-hidden="true">&middot;</span><span>Updated <span class="mono">'.e($section->updated_at->format('Y-m-d')).'</span></span>' : '')
    );
    $styles = ['resources/css/pages/home-page.css', 'resources/js/pages/home-page.js'];
    if ($type === 'text') {
        $styles[] = 'resources/css/pages/content.css';
        $styles[] = 'resources/js/pages/content-editor.js';
    }
    $zone = config('app.timezone');
@endphp
<x-admin.page :title="$title" :stamp="$stamp" :trail="[['Home page', $list]]" :styles="$styles">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$title" id="home-section-more">
                <form method="POST" action="{{ route('admin.home-page.destroy', $section) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$title.'?'"
                        data-confirm-text="The section leaves the home page. This cannot be undone."
                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                </form>
            </x-ui.row-menu>
        @endunless
        <x-ui.save-actions :form="$formId" :save-label="$creating ? 'Add section' : 'Save'" />
    </x-slot:actions>
    @if ($failed)
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <form id="{{ $formId }}" method="POST" novalidate autocomplete="off"
          action="{{ $creating ? route('admin.home-page.store') : route('admin.home-page.update', $section) }}"
          data-save-mode="page" data-home-section="{{ $type }}" @if ($failed) data-start-dirty @endif>
        @csrf
        @if ($creating)
            <input type="hidden" name="type" value="{{ $type }}">
        @else
            @method('PUT')
        @endif

        <div class="pform pform--record pform--main-first">
            <div class="pform__main">
                <section class="sheet" aria-labelledby="home-content-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="home-content-title">{{ $section->typeLabel() }}</h2></div>
                    <div class="stack">
                        <x-ui.input name="heading" label="Heading" maxlength="255" :value="$section->heading"
                            help="Shown above the section. Leave blank for none." />

                        @if ($type === 'slider')
                            @include('admin.storefront.home-page.partials.banner-list', ['list' => 'slides', 'noun' => 'slide', 'min' => 1, 'max' => \App\Models\HomeSection::SLIDES_MAX])
                        @elseif ($type === 'banners')
                            @include('admin.storefront.home-page.partials.banner-list', ['list' => 'banners', 'noun' => 'banner', 'min' => \App\Models\HomeSection::BANNERS_MIN, 'max' => \App\Models\HomeSection::BANNERS_MAX])
                        @elseif ($type === 'products')
                            @include('admin.storefront.home-page.partials.product-fields')
                        @elseif ($type === 'categories')
                            @include('admin.storefront.home-page.partials.category-fields')
                        @elseif ($type === 'brands')
                            @include('admin.storefront.home-page.partials.brand-fields')
                        @elseif ($type === 'text')
                            @php $bodyError = $errors->first('body') ?: null; @endphp
                            <x-ui.field for="f-body" label="Text" required :error="$bodyError" error-id="f-body-error">
                                <textarea class="input textarea textarea--body" id="f-body" name="body" rows="14" data-editor="page"
                                    @if ($bodyError) aria-invalid="true" aria-describedby="f-body-error" @endif>{{ old('body', $section->setting('body')) }}</textarea>
                            </x-ui.field>
                        @endif
                    </div>
                </section>
            </div>

            <aside class="pform__side" aria-label="Status and schedule">
                <section class="sheet card" aria-labelledby="home-status-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="home-status-title">Status</h2></div>
                    <x-ui.switch name="is_enabled" label="Show on the home page" :checked="$section->is_enabled ?? true" />
                    @error('is_enabled')<p class="field__error"><x-ui.icon name="alert" />{{ $message }}</p>@enderror
                </section>

                <section class="sheet card" aria-labelledby="home-schedule-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="home-schedule-title">Schedule</h2></div>
                    <div class="stack">
                        <x-ui.input name="starts_at" label="Show from" type="datetime-local" :value="$section->starts_at?->format('Y-m-d\TH:i')"
                            help="Leave blank to show it now." />
                        <x-ui.input name="ends_at" label="Show until" type="datetime-local" :value="$section->ends_at?->format('Y-m-d\TH:i')"
                            help="Leave blank to keep showing it." />
                        <p class="hnote">Times are the store's time ({{ $zone }}).</p>
                    </div>
                </section>
            </aside>
        </div>
    </form>

    @if ($type === 'text')
        @push('scripts')
            <script src="{{ asset('vendor/tinymce/tinymce.min.js') }}"></script>
        @endpush
    @endif
</x-admin.page>
