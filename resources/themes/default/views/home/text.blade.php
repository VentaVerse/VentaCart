{{-- Text block: a heading and the store's own words, sanitized by core when saved. --}}
@php $vId = 'h-sec-' . $section['id']; @endphp
@if (! empty($section['heading']) || ! empty($section['body']))
    <section class="sec about" @if (! empty($section['heading'])) aria-labelledby="{{ $vId }}" @endif>
        <div class="wrap">
            <div class="about-in @if (empty($section['heading'])) no-heading @endif">
                @if (! empty($section['heading']))<h2 id="{{ $vId }}">{{ $section['heading'] }}</h2>@endif
                @if (! empty($section['body']))
                    <div class="prose">{!! $section['body'] !!}</div>
                @endif
            </div>
        </div>
    </section>
@endif
