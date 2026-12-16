{{-- One slide of a banner slider or one banner of a banner row: its image from the media library
     with the size it is drawn at and, for a smaller photo, the photo's own size marked too small;
     then its words and link. $i is its place in the request ("__i__" in the template the page
     copies for a new one), $item its values, $url the image's preview address and $photo the
     photo's own size. Expects $list, $noun, $width and $height from the list. --}}
@php
    $image = (string) ($item['image'] ?? '');
    $imageError = $errors->first("$list.$i.image") ?: null;
    $small = $photo !== null && ($photo['width'] < $width || $photo['height'] < $height);
@endphp
<li class="hslide" data-repeat-item>
    <div class="hslide__image">
        <img class="hslide__thumb" src="{{ $url ?? '' }}" alt="" data-banner-thumb @if (! $url) hidden @endif>
        <span class="hslide__none" data-banner-none @if ($url) hidden @endif><x-ui.icon name="image" />No image</span>
        <input type="hidden" name="{{ $list }}[{{ $i }}][image]" value="{{ $image }}" data-banner-image
            data-photo-width="{{ $photo['width'] ?? '' }}" data-photo-height="{{ $photo['height'] ?? '' }}">
        <span class="hslide__pick">
            <x-ui.button data-banner-pick data-media-pick="field">{{ $image !== '' ? 'Change image' : 'Choose image' }}</x-ui.button>
            <span class="hnote mono" data-banner-target>{{ \App\Support\Images\BannerSize::label($width, $height) }}</span>
        </span>
        <span class="hslide__small" data-banner-small @if (! $small) hidden @endif>{{ $small ? \App\Support\Images\BannerSize::label($photo['width'], $photo['height']).', too small' : '' }}</span>
        @if ($imageError)<p class="field__error"><x-ui.icon name="alert" />{{ $imageError }}</p>@endif
    </div>
    <div class="hslide__fields">
        <x-ui.input name="{{ $list }}[{{ $i }}][heading]" label="Heading" maxlength="120" :value="$item['heading'] ?? null" />
        <x-ui.input name="{{ $list }}[{{ $i }}][text]" label="Short text" maxlength="300" :value="$item['text'] ?? null" />
        <div class="hslide__pair">
            <x-ui.input name="{{ $list }}[{{ $i }}][link]" label="Link" maxlength="2048" mono :value="$item['link'] ?? null" help="A path on this store such as /sale, or a full address starting with https://." />
            <x-ui.input name="{{ $list }}[{{ $i }}][button]" label="Button label" maxlength="40" :value="$item['button'] ?? null" help="The words on the {{ $noun }}'s button. It shows only when the {{ $noun }} has a link." />
        </div>
    </div>
    <div class="hitem__tools">
        <x-ui.button variant="ghost" size="row" icon="arrow-up" label="Move {{ $noun }} up" data-repeat-up />
        <x-ui.button variant="ghost" size="row" icon="arrow-down" label="Move {{ $noun }} down" data-repeat-down />
        <x-ui.button variant="ghost" size="row" icon="trash" label="Remove {{ $noun }}" data-repeat-remove />
    </div>
</li>
