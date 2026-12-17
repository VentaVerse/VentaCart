{{-- A row of products under the product page. --}}
@php $vCardLines = \App\Support\ProductCardLines::for($vProducts); @endphp
<section class="sec" aria-labelledby="h-{{ $vId }}">
    <div class="wrap">
        <div class="sec-head">
            <h2 id="h-{{ $vId }}">{{ $vTitle }}</h2>
            @if ($vProducts->count() > 4)
                <div class="sec-tools">
                    <div class="row-arrows">
                        <button class="icon-btn" type="button" data-scroll="-1" aria-label="Previous products"><svg class="i" aria-hidden="true"><use href="#i-left"/></svg></button>
                        <button class="icon-btn" type="button" data-scroll="1" aria-label="Next products"><svg class="i" aria-hidden="true"><use href="#i-right"/></svg></button>
                    </div>
                </div>
            @endif
        </div>
        <div class="rail" data-rail>
            @foreach ($vProducts as $product)
                @include('partials.product-card', ['product' => $product])
            @endforeach
        </div>
    </div>
</section>
