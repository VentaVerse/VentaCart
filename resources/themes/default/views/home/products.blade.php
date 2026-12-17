{{-- Product row: hand picked, best sellers, latest, specials or one category, chosen in core. --}}
@php $vProducts = $section['products'] ?? collect(); $vId = 'h-sec-' . $section['id']; $vCardLines = \App\Support\ProductCardLines::for($vProducts); @endphp
@if ($vProducts->isNotEmpty())
    <section class="sec" @if (! empty($section['heading'])) aria-labelledby="{{ $vId }}" @endif>
        <div class="wrap">
            <div class="sec-head">
                @if (! empty($section['heading']))<h2 id="{{ $vId }}">{{ $section['heading'] }}</h2>@endif
                <div class="sec-tools">
                    @if (! empty($section['more_url']))
                        <a class="more" href="{{ $section['more_url'] }}">View all <svg class="i" aria-hidden="true"><use href="#i-arrow"/></svg></a>
                    @endif
                    @if ($vProducts->count() > 4)
                        <div class="row-arrows">
                            <button class="icon-btn" type="button" data-scroll="-1" aria-label="Previous products"><svg class="i" aria-hidden="true"><use href="#i-left"/></svg></button>
                            <button class="icon-btn" type="button" data-scroll="1" aria-label="Next products"><svg class="i" aria-hidden="true"><use href="#i-right"/></svg></button>
                        </div>
                    @endif
                </div>
            </div>
            <div class="rail" data-rail>
                @foreach ($vProducts as $product)
                    @include('partials.product-card', ['product' => $product])
                @endforeach
            </div>
        </div>
    </section>
@endif
