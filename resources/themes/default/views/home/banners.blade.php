{{-- Banner row: two or three banners side by side, each a photo with its own words and link. --}}
@php
    $vBanners = array_values(array_filter($section['banners'] ?? [], fn ($b) => ! empty($b['image'])));
    $vSize = $section['size'];
    $vId = 'h-sec-' . $section['id'];
@endphp
@if ($vBanners)
    <section class="sec" @if (! empty($section['heading'])) aria-labelledby="{{ $vId }}" @else aria-label="Featured" @endif>
        <div class="wrap">
            @if (! empty($section['heading']))
                <div class="sec-head"><h2 id="{{ $vId }}">{{ $section['heading'] }}</h2></div>
            @endif
            <ul class="banner-row banner-row-{{ count($vBanners) }}" style="--banner-ratio: {{ (int) $vSize['width'] }} / {{ (int) $vSize['height'] }}">
                @foreach ($vBanners as $vBanner)
                    @php $vLink = \App\Support\SafeInput::link((string) ($vBanner['link'] ?? '')); @endphp
                    <li class="banner">
                        @if ($vLink !== '')<a class="banner-link" href="{{ $vLink }}" @if (! empty($vBanner['heading'])) tabindex="-1" aria-hidden="true" @endif>@endif
                            @include('home.partials.banner-picture', [
                                'vItem' => $vBanner, 'vClass' => 'banner',
                                'vSizes' => '(max-width: 767px) 100vw, ' . (count($vBanners) === 3 ? '33vw' : '50vw'),
                                'vAlt' => $vBanner['heading'] ?? ($vBanner['button'] ?? ''), 'vEager' => false,
                            ])
                        @if ($vLink !== '')</a>@endif
                        @if (! empty($vBanner['heading']) || ! empty($vBanner['text']) || $vLink !== '')
                            <div class="banner-copy">
                                @if (! empty($vBanner['heading']))
                                    <h3>@if ($vLink !== '')<a href="{{ $vLink }}">{{ $vBanner['heading'] }}</a>@else{{ $vBanner['heading'] }}@endif</h3>
                                @endif
                                @if (! empty($vBanner['text']))<p>{{ $vBanner['text'] }}</p>@endif
                                @if ($vLink !== '' && ! empty($vBanner['button']))
                                    <a class="more" href="{{ $vLink }}" tabindex="-1">{{ $vBanner['button'] }} <svg class="i" aria-hidden="true"><use href="#i-arrow"/></svg></a>
                                @endif
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
