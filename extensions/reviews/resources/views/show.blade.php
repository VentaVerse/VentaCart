{{-- One review: the product as the title, the reviewer under it. Approve (the page's primary,
     while the review is not approved) and Reject (while it is not rejected) sit in the header,
     Delete in the overflow menu behind the kit's confirm. The main column holds the review itself:
     its title, rating, text and photos. The side column holds its status and dates, the order it
     came from, and the coupon sent for it when one was. --}}
@php
    $product = $review->product->name ?? 'Deleted product';
    $by = 'By '.$review->name.($review->email ? ' ('.$review->email.')' : '').'.';
    $list = route('admin.reviews.index', ['tab' => $review->status]);
    $state = ['approved' => 'good', 'rejected' => 'bad'][$review->status] ?? 'warn';
    $stamp = new \Illuminate\Support\HtmlString('<span>Review <span class="mono">'.e((string) $review->id).'</span></span>');
@endphp
<x-admin.page :title="$product" :line="$by" :stamp="$stamp" :trail="[['Reviews', $list]]" :styles="['resources/css/pages/marketing.css']">
    <x-slot:actions>
        <x-ui.row-menu label="More actions for this review" id="review-more">
            <form method="POST" action="{{ route('admin.reviews.destroy', $review) }}">
                @csrf
                @method('DELETE')
                <x-ui.menu-item icon="trash" type="submit" danger
                    data-confirm="Delete this review?"
                    data-confirm-text="This cannot be undone."
                    data-confirm-label="Delete">Delete</x-ui.menu-item>
            </form>
        </x-ui.row-menu>
        @if ($review->status !== 'rejected')
            <form method="POST" action="{{ route('admin.reviews.reject', $review) }}">
                @csrf
                <x-ui.button type="submit" data-reject>Reject</x-ui.button>
            </form>
        @endif
        @if ($review->status !== 'approved')
            <form method="POST" action="{{ route('admin.reviews.approve', $review) }}">
                @csrf
                <x-ui.button type="submit" variant="primary" data-approve>Approve</x-ui.button>
            </form>
        @endif
    </x-slot:actions>

    <div class="pform pform--record pform--main-first">
        <div class="pform__main">
            <section class="sheet" aria-labelledby="review-title">
                <div class="sheet__head">
                    <h2 class="sheet__title" id="review-title">{{ filled($review->title) ? $review->title : 'Review' }}</h2>
                </div>
                <p class="mk-rating">
                    @include('reviews::partials.stars', ['rating' => (int) $review->rating])
                    <span class="mono">{{ (int) $review->rating }}/5</span>
                    @if ($review->is_verified_purchase)<x-ui.badge state="good">Verified purchase</x-ui.badge>@endif
                </p>
                @if (filled($review->body))
                    <p class="mk-body">{{ $review->body }}</p>
                @else
                    <p class="note">No text.</p>
                @endif
                @if ($review->images->isNotEmpty())
                    <ul class="mk-photos" aria-label="Photos">
                        @foreach ($review->images as $img)
                            <li>
                                <a href="{{ storage_url($img->path) }}" target="_blank" rel="noopener">
                                    <img src="{{ storage_url($img->path) }}" alt="Photo {{ $loop->iteration }} with the review" loading="lazy">
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>

        <aside class="pform__side" aria-label="Status and details">
            <section class="sheet card" aria-labelledby="review-status-title">
                <div class="sheet__head"><h2 class="sheet__title" id="review-status-title">Status</h2></div>
                <div class="kvs">
                    <div class="kv"><span>Status</span><span><x-ui.badge :state="$state">{{ ucfirst($review->status) }}</x-ui.badge></span></div>
                    <div class="kv"><span>Submitted</span><span class="mono">{{ $review->created_at->format('Y-m-d H:i') }}</span></div>
                    @if ($review->published_at)
                        <div class="kv"><span>Published</span><span class="mono">{{ $review->published_at->format('Y-m-d H:i') }}</span></div>
                    @endif
                    @if ($review->order_id)
                        <div class="kv"><span>Order</span><span><a class="link mono" href="{{ route('admin.orders.show', $review->order_id) }}">#{{ $review->order_id }}</a></span></div>
                    @endif
                </div>
            </section>

            @if ($review->coupon)
                <section class="sheet card" aria-labelledby="review-coupon-title">
                    <div class="sheet__head"><h2 class="sheet__title" id="review-coupon-title">Coupon sent</h2></div>
                    <div class="kvs">
                        <div class="kv"><span>Code</span><span class="mono">{{ $review->coupon->coupon_code }}</span></div>
                        <div class="kv"><span>Discount</span><span class="mono">{{ $review->coupon->discount_type === 'percent' ? $review->coupon->discount_value.'%' : '₱'.number_format((float) $review->coupon->discount_value, 2) }}</span></div>
                        <div class="kv"><span>Expires</span><span class="mono">{{ $review->coupon->expires_at?->format('Y-m-d') ?? 'Never' }}</span></div>
                        <div class="kv"><span>Used</span><span>{{ $review->coupon->used ? 'Yes' : 'No' }}</span></div>
                    </div>
                </section>
            @endif
        </aside>
    </div>
</x-admin.page>
