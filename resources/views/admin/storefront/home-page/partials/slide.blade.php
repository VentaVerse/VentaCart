{{-- One slide of a banner slider: its image from the media library, then its words and link.
     $i is the slide's place in the request ("__i__" in the template the page copies for a new
     slide), $slide its values and $url the image's preview address. --}}
@php
    $image = (string) ($slide['image'] ?? '');
    $imageError = $errors->first("slides.$i.image") ?: null;
@endphp
<li class="hslide" data-repeat-item>
    <div class="hslide__image">
        <img class="hslide__thumb" src="{{ $url ?? '' }}" alt="" data-slide-thumb @if (! $url) hidden @endif>
        <span class="hslide__none" data-slide-none @if ($url) hidden @endif><x-ui.icon name="image" />No image</span>
        <input type="hidden" name="slides[{{ $i }}][image]" value="{{ $image }}" data-slide-image>
        <x-ui.button data-slide-pick data-media-pick="field">{{ $image !== '' ? 'Change image' : 'Choose image' }}</x-ui.button>
        @if ($imageError)<p class="field__error"><x-ui.icon name="alert" />{{ $imageError }}</p>@endif
    </div>
    <div class="hslide__fields">
        <x-ui.input name="slides[{{ $i }}][heading]" label="Heading" maxlength="120" :value="$slide['heading'] ?? null" />
        <x-ui.input name="slides[{{ $i }}][text]" label="Short text" maxlength="300" :value="$slide['text'] ?? null" />
        <div class="hslide__pair">
            <x-ui.input name="slides[{{ $i }}][link]" label="Link" maxlength="2048" mono :value="$slide['link'] ?? null" help="A path on this store such as /sale, or a full address starting with https://." />
            <x-ui.input name="slides[{{ $i }}][button]" label="Button label" maxlength="40" :value="$slide['button'] ?? null" help="The words on the slide's button. It shows only when the slide has a link." />
        </div>
    </div>
    <div class="hitem__tools">
        <x-ui.button variant="ghost" size="row" icon="arrow-up" label="Move slide up" data-repeat-up />
        <x-ui.button variant="ghost" size="row" icon="arrow-down" label="Move slide down" data-repeat-down />
        <x-ui.button variant="ghost" size="row" icon="trash" label="Remove slide" data-repeat-remove />
    </div>
</li>
