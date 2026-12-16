{{-- A banner slider's slides or a banner row's banners, in order, with the size they are drawn
     at. A new list starts with its first empty items; one left wholly blank is not saved. Each
     image comes from the media library through the one bare picker below, aimed at the item
     whose button opened it. Expects $list ("slides" or "banners"), $noun ("slide" or "banner"),
     $min and $max. --}}
@php
    $items = old($list, $section->setting($list, []));
    $items = is_array($items) ? array_values(array_filter($items, 'is_array')) : [];
    while (count($items) < $min) {
        $items[] = [];
    }
    $listError = $errors->first($list) ?: null;
    $defaults = \App\Support\Images\BannerSize::defaults($section->type);
    $width = (int) old('width', $section->setting('width', $defaults['width']));
    $height = (int) old('height', $section->setting('height', $defaults['height']));
@endphp
<div class="hsize" data-banner-size>
    <x-ui.input name="width" label="Width" type="number" mono num required suffix="px" step="1"
        min="{{ \App\Support\Images\BannerSize::WIDTH_MIN }}" max="{{ \App\Support\Images\BannerSize::WIDTH_MAX }}"
        :value="(string) $width" data-banner-width />
    <x-ui.input name="height" label="Height" type="number" mono num required suffix="px" step="1"
        min="{{ \App\Support\Images\BannerSize::HEIGHT_MIN }}" max="{{ \App\Support\Images\BannerSize::HEIGHT_MAX }}"
        :value="(string) $height" data-banner-height />
</div>
<div class="field">
    <span class="label">{{ ucfirst($noun) }}s</span>
    <ol class="hslides" data-repeat="{{ $list }}" data-repeat-max="{{ $max }}" data-repeat-next="{{ count($items) }}">
        @foreach ($items as $i => $item)
            @php $image = is_string($item['image'] ?? null) ? $item['image'] : ''; @endphp
            @include('admin.storefront.home-page.partials.banner', [
                'i' => $i,
                'item' => $item,
                'url' => $image !== '' ? ($slideUrls[$image] ?? \App\Support\Media\MediaUrl::for($image)) : null,
                'photo' => $image !== '' ? ($photoSizes[$image] ?? null) : null,
            ])
        @endforeach
    </ol>
    @if ($listError)<p class="field__error"><x-ui.icon name="alert" />{{ $listError }}</p>@endif
    <template data-repeat-template="{{ $list }}">
        @include('admin.storefront.home-page.partials.banner', ['i' => '__i__', 'item' => [], 'url' => null, 'photo' => null])
    </template>
    <div class="hadd">
        <x-ui.button icon="plus" data-repeat-add="{{ $list }}">Add {{ $noun }}</x-ui.button>
        <span class="hnote">{{ $min > 1 ? $min.' or '.$max.' '.$noun.'s.' : 'Up to '.$max.' '.$noun.'s.' }}</span>
    </div>
    <x-media-picker name="__banner_image" root="banners" kind="banners" bare />
</div>
