{{-- A banner slider's slides, in the order they play. A new slider starts with one empty slide;
     a slide left wholly blank is not saved. Each slide's image comes from the media library
     through the one bare picker below, aimed at the slide whose button opened it. --}}
@php
    $slides = old('slides', $section->setting('slides', []));
    $slides = is_array($slides) ? array_values(array_filter($slides, 'is_array')) : [];
    if ($slides === []) {
        $slides = [[]];
    }
    $slidesError = $errors->first('slides') ?: null;
@endphp
<div class="field">
    <span class="label">Slides</span>
    <ol class="hslides" data-repeat="slides" data-repeat-max="{{ \App\Models\HomeSection::SLIDES_MAX }}" data-repeat-next="{{ count($slides) }}">
        @foreach ($slides as $i => $slide)
            @php $image = is_string($slide['image'] ?? null) ? $slide['image'] : ''; @endphp
            @include('admin.storefront.home-page.partials.slide', [
                'i' => $i,
                'slide' => $slide,
                'url' => $image !== '' ? ($slideUrls[$image] ?? \App\Support\Media\MediaUrl::for($image)) : null,
            ])
        @endforeach
    </ol>
    @if ($slidesError)<p class="field__error"><x-ui.icon name="alert" />{{ $slidesError }}</p>@endif
    <template data-repeat-template="slides">
        @include('admin.storefront.home-page.partials.slide', ['i' => '__i__', 'slide' => [], 'url' => null])
    </template>
    <div class="hadd">
        <x-ui.button icon="plus" data-repeat-add="slides">Add slide</x-ui.button>
        <span class="hnote">Up to {{ \App\Models\HomeSection::SLIDES_MAX }} slides.</span>
    </div>
    <x-media-picker name="__slide_image" root="banners" kind="banners" bare />
</div>
