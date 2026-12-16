{{-- Banner slider: pictures from the media library, each with an optional heading, text and link. --}}
@php
    $vSlides = array_values(array_filter($section['slides'] ?? [], fn ($s) => ! empty($s['image'])));
    // A slider with a size keeps its shape on every screen; one saved before sliders had a size
    // draws at the height it always had.
    $vSize = $section['size'] ?? null;
@endphp
@if ($vSlides)
    <section class="hero-wrap" @if (! empty($section['heading'])) aria-label="{{ $section['heading'] }}" @else aria-label="Featured" @endif>
        <div class="wrap">
            <div class="hero @if ($vSize) is-sized @endif" data-slider aria-roledescription="carousel" @if ($vSize) style="--banner-ratio: {{ (int) $vSize['width'] }} / {{ (int) $vSize['height'] }}" @endif>
                @foreach ($vSlides as $vI => $vSlide)
                    @php
                        $vLink = \App\Support\SafeInput::link((string) ($vSlide['link'] ?? ''));
                        $vCopy = ! empty($vSlide['heading']) || ! empty($vSlide['text']);
                    @endphp
                    <div class="slide @if ($vI === 0) is-on @endif @if ($vCopy) has-copy @endif" @if ($vI > 0) aria-hidden="true" @endif aria-roledescription="slide" aria-label="{{ $vI + 1 }} of {{ count($vSlides) }}">
                        @include('home.partials.banner-picture', [
                            'vItem' => $vSlide, 'vClass' => 'slide', 'vSizes' => '(max-width: 1360px) 100vw, 1300px',
                            'vAlt' => $vCopy ? '' : ($vSlide['heading'] ?? ''), 'vEager' => $vI === 0,
                        ])
                        @if ($vLink !== '' && ! $vCopy)
                            <a class="slide-hit" href="{{ $vLink }}" @if ($vI > 0) tabindex="-1" @endif><span class="sr">{{ $vSlide['button'] ?? 'Shop now' }}</span></a>
                        @endif
                        @if ($vCopy)
                            <div class="slide-copy">
                                @if (! empty($vSlide['heading']))
                                    <h2 class="slide-h">{{ $vSlide['heading'] }}</h2>
                                @endif
                                @if (! empty($vSlide['text']))<p>{{ $vSlide['text'] }}</p>@endif
                                @if ($vLink !== '')
                                    <a class="btn btn-primary" href="{{ $vLink }}" @if ($vI > 0) tabindex="-1" @endif>{{ $vSlide['button'] ?: 'Shop now' }} <svg class="i" aria-hidden="true"><use href="#i-arrow"/></svg></a>
                                @endif
                            </div>
                        @endif
                    </div>
                @endforeach
                @if (count($vSlides) > 1)
                    <div class="hero-dots" role="tablist" aria-label="Slides">
                        @foreach ($vSlides as $vI => $vSlide)
                            <button type="button" role="tab" aria-selected="{{ $vI === 0 ? 'true' : 'false' }}" aria-label="Slide {{ $vI + 1 }}" data-go="{{ $vI }}"><i></i></button>
                        @endforeach
                    </div>
                    <div class="hero-arrows">
                        <button class="icon-btn" type="button" data-step="-1" aria-label="Previous slide"><svg class="i" aria-hidden="true"><use href="#i-left"/></svg></button>
                        <button class="icon-btn" type="button" data-step="1" aria-label="Next slide"><svg class="i" aria-hidden="true"><use href="#i-right"/></svg></button>
                    </div>
                @endif
            </div>
        </div>
    </section>
@endif
