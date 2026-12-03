{{-- A rating out of five as five stars, the given number filled. Expects $rating. --}}
@php $rating = max(0, min(5, (int) $rating)); @endphp
<span class="mk-stars" role="img" aria-label="{{ $rating }} of 5"><span class="mk-stars__on" aria-hidden="true">{{ str_repeat('★', $rating) }}</span><span aria-hidden="true">{{ str_repeat('★', 5 - $rating) }}</span></span>
