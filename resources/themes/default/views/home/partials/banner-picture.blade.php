{{--
    A banner's photo, for a slider's slides and a banner row's banners. A photo big enough for
    the banner fills its area, cropped to fit; a smaller one is never enlarged: it shows at its
    own size on white, and shrinks with a narrower screen. Copies come from the image cache,
    which never makes a picture wider than it is.
    Expects $vItem (image, photo, fills), $vClass, $vSizes, $vAlt and $vEager.
--}}
@php
    $vPhoto = $vItem['photo'] ?? null;
    $vFills = $vItem['fills'] ?? true;
@endphp
<div class="{{ $vClass }}-media @if (! $vFills) is-natural @endif">
    @if ($vFills)
        <img class="{{ $vClass }}-img" src="{{ \App\Support\Images\ImageCache::widthUrl($vItem['image'], 1440) }}"
            srcset="{{ \App\Support\Images\ImageCache::widthSrcset($vItem['image'], $vPhoto['width'] ?? null) }}" sizes="{{ $vSizes }}"
            alt="{{ $vAlt }}" @if ($vEager) fetchpriority="high" @else loading="lazy" @endif>
    @else
        <img class="{{ $vClass }}-img" src="{{ \App\Support\Images\ImageCache::widthUrl($vItem['image'], (int) $vPhoto['width']) }}"
            width="{{ (int) $vPhoto['width'] }}" height="{{ (int) $vPhoto['height'] }}"
            alt="{{ $vAlt }}" @if ($vEager) fetchpriority="high" @else loading="lazy" @endif>
    @endif
</div>
