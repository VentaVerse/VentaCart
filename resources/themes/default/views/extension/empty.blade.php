{{-- An empty state: $title, optional $text and $link ({label, url}). --}}
@php $vUrl = isset($link['url']) ? \App\Support\SafeInput::link((string) $link['url']) : ''; @endphp
<div class="empty">
    <span class="empty-ic"><svg class="i" aria-hidden="true"><use href="#i-package"/></svg></span>
    <h2>{{ $title ?? '' }}</h2>
    @if (! empty($text))<p>{{ $text }}</p>@endif
    @if ($vUrl !== '')<a class="btn btn-primary" href="{{ $vUrl }}">{{ $link['label'] ?? 'Continue' }}</a>@endif
</div>
