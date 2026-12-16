{{-- Reviews: the score, how the stars spread, and the first page of reviews. More load from core on request. --}}
@php
    $vSpread = $reviewCount > 0 ? $approvedReviews->countBy(fn ($r) => (int) $r->rating) : collect();
@endphp
<div class="reviews">
    <div class="rv-sum">
        @if ($reviewCount > 0)
            <p class="rv-score">{{ number_format($averageRating, 1) }}</p>
            <span class="stars" aria-label="Rated {{ number_format($averageRating, 1) }} out of 5">
                @for ($i = 1; $i <= 5; $i++)<svg class="i @if ($i > round($averageRating)) off @endif" aria-hidden="true"><use href="#i-star"/></svg>@endfor
            </span>
            <p>{{ $reviewCount }} {{ Str::plural('review', $reviewCount) }}</p>
            <ul class="rv-bars">
                @for ($vStar = 5; $vStar >= 1; $vStar--)
                    @php $vPct = (int) round(($vSpread[$vStar] ?? 0) / max(1, $reviewCount) * 100); @endphp
                    <li><span>{{ $vStar }}</span><span class="bar"><i data-width="{{ $vPct }}"></i></span><span>{{ $vPct }}%</span></li>
                @endfor
            </ul>
        @else
            <p class="rv-empty">No reviews yet. Customers who buy this product are invited to review it.</p>
        @endif
    </div>
    <div>
        @if ($reviewsFirstPage->isNotEmpty())
            <ul class="rv-list" data-review-list>
                @foreach ($reviewsFirstPage as $vReview)
                    <li>
                        <div class="rv-head">
                            <span class="av" aria-hidden="true">{{ mb_strtoupper(mb_substr((string) $vReview->name, 0, 1)) }}</span>
                            <span>
                                <b>{{ $vReview->name }}</b>
                                <small>{{ $vReview->published_at?->format('j F Y') }}@if ($vReview->is_verified_purchase) &middot; Verified purchase @endif</small>
                            </span>
                            <span class="stars sm" aria-label="{{ (int) $vReview->rating }} out of 5">
                                @for ($i = 1; $i <= 5; $i++)<svg class="i @if ($i > $vReview->rating) off @endif" aria-hidden="true"><use href="#i-star"/></svg>@endfor
                            </span>
                        </div>
                        @if ($vReview->title)<p class="rv-title">{{ $vReview->title }}</p>@endif
                        @if ($vReview->body)<p>{{ $vReview->body }}</p>@endif
                        @if ($vReview->images->isNotEmpty())
                            <div class="rv-photos">
                                @foreach ($vReview->images as $vPhoto)
                                    <a href="{{ storage_url($vPhoto->path) }}" target="_blank" rel="noopener"><img src="{{ \App\Support\Images\ImageCache::url($vPhoto->path, 'product_thumb') }}" alt="Photo from {{ $vReview->name }}" loading="lazy"></a>
                                @endforeach
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($reviewsMoreUrl)
                <button class="btn btn-ghost rv-more" type="button" data-more-reviews="{{ $reviewsMoreUrl }}">More reviews</button>
            @endif
        @endif
    </div>
</div>
