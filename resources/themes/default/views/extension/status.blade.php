{{-- A status badge: $name, $tone (info, success, warning, danger, neutral), optional $large. --}}
@php $vTone = in_array($tone ?? 'neutral', ['info', 'success', 'warning', 'danger', 'neutral'], true) ? $tone : 'neutral'; @endphp
<span class="status status-{{ $vTone }} @if (! empty($large)) status-lg @endif">{{ $name ?? '' }}</span>
