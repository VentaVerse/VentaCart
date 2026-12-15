{{-- Brand logos: a row of square tiles, each logo whole on white and linking to its brand. The row
     moves on by itself one tile at a time while there are more logos than fit. --}}
@php $vBrands = $section['brands'] ?? collect(); $vId = 'h-sec-' . $section['id']; @endphp
@if ($vBrands->isNotEmpty())
    <section class="sec logos" @if (! empty($section['heading'])) aria-labelledby="{{ $vId }}" @else aria-label="Brands" @endif>
        <div class="wrap">
            <div class="sec-head">
                @if (! empty($section['heading']))<h2 id="{{ $vId }}">{{ $section['heading'] }}</h2>@endif
                <div class="sec-tools">
                    <div class="row-arrows" data-logo-arrows hidden>
                        <button class="icon-btn" type="button" data-logo-step="-1" aria-label="Previous brands"><svg class="i" aria-hidden="true"><use href="#i-left"/></svg></button>
                        <button class="icon-btn" type="button" data-logo-step="1" aria-label="Next brands"><svg class="i" aria-hidden="true"><use href="#i-right"/></svg></button>
                    </div>
                </div>
            </div>
            <ul class="logo-row" data-logo-row>
                @foreach ($vBrands as $vBrand)
                    <li>
                        <a class="logo-tile" href="{{ route('brand.show', $vBrand->slug) }}">
                            <img src="{{ \App\Support\Images\ImageCache::url($vBrand->image, 'brand_logo') }}" srcset="{{ \App\Support\Images\ImageCache::srcset($vBrand->image, 'brand_logo') }}" sizes="(max-width: 767px) 30vw, (max-width: 1180px) 18vw, 160px" alt="{{ $vBrand->name }}" loading="lazy">
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
