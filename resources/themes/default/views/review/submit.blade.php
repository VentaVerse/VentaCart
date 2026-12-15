<x-store-layout title="Write a review">
    @php
        $vProduct = $review->product;
        $vPath = $vProduct?->image ?: $vProduct?->images->first()?->path;
    @endphp
    <div class="wrap narrow">
        <header class="page-head review-head">
            @if ($vPath)
                <img src="{{ \App\Support\Images\ImageCache::url($vPath, 'product_thumb') }}" alt="">
            @endif
            <div>
                <h1>Write a review</h1>
                <p>{{ $vProduct?->name ?? 'This product is no longer in the store' }}</p>
            </div>
        </header>

        <form class="panel form-grid" method="post" action="{{ route('review.store', $review->token) }}" enctype="multipart/form-data">
            @csrf
            @if ($errors->any())
                <div class="notice notice-error" role="alert">
                    <svg class="i" aria-hidden="true"><use href="#i-alert"/></svg>
                    <ul>@foreach ($errors->all() as $vError)<li>{{ $vError }}</li>@endforeach</ul>
                </div>
            @endif

            <fieldset class="field" x-data="{ rating: {{ (int) old('rating', 0) }}, hover: 0 }">
                <legend class="field-label">Your rating</legend>
                <div class="rate" @mouseleave="hover = 0">
                    @for ($i = 1; $i <= 5; $i++)
                        <label :class="(hover || rating) >= {{ $i }} && 'on'" @mouseenter="hover = {{ $i }}">
                            <input class="sr" type="radio" name="rating" value="{{ $i }}" x-model.number="rating" @checked((int) old('rating') === $i) required>
                            <svg class="i" aria-hidden="true"><use href="#i-star"/></svg>
                            <span class="sr">{{ $i }} {{ Str::plural('star', $i) }}</span>
                        </label>
                    @endfor
                </div>
            </fieldset>
            <label class="field"><span>Title (optional)</span><input class="input" type="text" name="title" value="{{ old('title') }}" maxlength="255" placeholder="Sum it up in a few words"></label>
            <label class="field"><span>Your review (optional)</span><textarea class="textarea" name="body" rows="5" maxlength="5000" placeholder="What did you like, and what could be better?">{{ old('body') }}</textarea></label>
            <label class="field"><span>Photos (up to 2, 2 MB each)</span><input class="file" type="file" name="images[]" multiple accept="image/jpeg,image/png,image/webp"></label>
            <button class="btn btn-primary" type="submit">Send review</button>
        </form>
    </div>
</x-store-layout>
