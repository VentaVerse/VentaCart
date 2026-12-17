<x-store-layout :title="$product->meta_title ?: $product->name" :meta-description="$product->meta_description">
    @php
        // The gallery: the product's main picture first, then the rest in order.
        $vImages = $product->images->sortBy('sort_order')->pluck('path')->filter()->values();
        if ($product->image) {
            $vImages = $vImages->reject(fn ($p) => $p === $product->image)->prepend($product->image)->values();
        }
        $vCustomer = auth('customer')->user();
        $vShowStock = ($settings['show_stock'] ?? '1') !== '0';
        $vShowBrand = ($settings['show_brand'] ?? '1') !== '0' && $product->brand;
        $vReviews = \App\Support\Reviews::enabled();
        $vNotify = \Illuminate\Support\Facades\Route::has('notify-stock.store');
        $vThumb = \App\Support\Images\ImageCache::url($vImages->first(), 'product_thumb');
        $vTiers = collect($priceTiers ?? [])->where('qty', '>', 1)->values();
        $vIntro = trim(strip_tags((string) $product->description)) !== '';
        $badgeService = app(\App\Services\BadgeService::class);
        $vCrumbs = collect($breadcrumbs)->map(fn ($c) => [$c->name, route('category.show', $c->slug)])->push([$product->name, null])->all();
    @endphp

    @section('og_title', $product->meta_title ?: $product->name)
    @section('og_description', $product->meta_description ?: Str::limit(strip_tags($product->description), 200))
    @if ($vImages->first())
        @section('og_image', \App\Support\Images\ImageCache::url($vImages->first(), 'product_main'))
    @endif

    @push('head')
        <meta name="product-id" content="{{ $product->id }}">
        @php
            // Built as data and encoded, so a quote or a backslash in a name
            // cannot break the JSON. SKU is internal and is not published.
            $vLd = [
                '@context' => 'https://schema.org',
                '@type' => 'Product',
                'name' => (string) $product->name,
                'description' => Str::limit(html_entity_decode(strip_tags((string) $product->description), ENT_QUOTES | ENT_HTML5), 200),
                'brand' => ['@type' => 'Brand', 'name' => (string) ($product->brand?->name ?? '')],
                'offers' => [
                    '@type' => 'Offer',
                    'price' => (string) $effectivePrice,
                    'priceCurrency' => (string) $defaultCurrency?->code,
                    'availability' => $product->quantity > 0 || ! $product->track_stock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                ],
            ];
            if ($vImages->first()) {
                $vLd['image'] = \App\Support\Images\ImageCache::url($vImages->first(), 'product_main');
            }
            if ($reviewCount > 0) {
                $vLd['aggregateRating'] = ['@type' => 'AggregateRating', 'ratingValue' => number_format($averageRating, 1), 'reviewCount' => (string) $reviewCount];
            }
        @endphp
        <script type="application/ld+json">{!! json_encode($vLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    @endpush

    @include('partials.crumbs', ['vCrumbs' => $vCrumbs])

    <section class="wrap pdp"
        x-data="addToCart({
            productId: {{ $product->id }},
            hasVariants: {{ $product->has_variants ? 'true' : 'false' }},
            variantMatrix: {{ Js::from((object) $variantMatrix) }},
            variantTypes: {{ Js::from($variantTypes) }},
            basePrice: {{ (float) $effectivePrice }},
            priceTiers: {{ Js::from($priceTiers) }},
            productPrice: {{ (float) $product->price }},
            trackStock: {{ $product->track_stock ? 'true' : 'false' }},
            productQuantity: {{ (int) $product->quantity }},
            name: {{ Js::from($product->name) }},
            image: {{ Js::from((string) $vThumb) }},
            customerName: {{ Js::from((string) ($vCustomer?->first_name ?? '')) }},
            customerEmail: {{ Js::from((string) ($vCustomer?->email ?? '')) }}
        })">

        <div class="gallery @if ($vImages->count() < 2) single @endif" data-gallery>
            <div class="g-main">
                @if ($vImages->isNotEmpty())
                    <div class="g-track" data-track>
                        @foreach ($vImages as $vI => $vPath)
                            <img src="{{ \App\Support\Images\ImageCache::url($vPath, 'product_main') }}" srcset="{{ \App\Support\Images\ImageCache::srcset($vPath, 'product_main') }}" sizes="(max-width: 767px) 100vw, (max-width: 1180px) 50vw, 640px" alt="{{ $vI === 0 ? $product->name : '' }}" data-path="{{ $vPath }}" @if ($vI === 0) fetchpriority="high" @else loading="lazy" @endif>
                        @endforeach
                    </div>
                @else
                    <div class="g-ph"><svg class="i" aria-hidden="true"><use href="#i-image"/></svg></div>
                @endif
                @if ($displayPrice->isSpecial())
                    <div class="badges"><span class="badge badge-sale">&minus;{{ $displayPrice->savingPercent() }}%</span></div>
                @endif
                @if ($vImages->count() > 1)
                    <div class="g-dots" aria-hidden="true">
                        @foreach ($vImages as $vI => $vPath)<i class="{{ $vI === 0 ? 'on' : '' }}"></i>@endforeach
                    </div>
                @endif
            </div>
            @if ($vImages->count() > 1)
                <ul class="g-thumbs">
                    @foreach ($vImages as $vI => $vPath)
                        <li>
                            <button type="button" data-thumb="{{ $vI }}" aria-label="Picture {{ $vI + 1 }}" @if ($vI === 0) aria-current="true" @endif>
                                <img src="{{ \App\Support\Images\ImageCache::url($vPath, 'product_thumb') }}" alt="" loading="lazy">
                            </button>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div class="buy">
            @if ($vShowBrand)
                <p class="pdp-brand"><a href="{{ route('brand.show', $product->brand) }}">{{ $product->brand->name }}</a></p>
            @endif
            <h1 class="pdp-title">{{ $product->name }}</h1>

            @if ($vReviews && $reviewCount > 0)
                <a class="pdp-rating" href="#reviews">
                    <span class="stars" aria-hidden="true">
                        @for ($i = 1; $i <= 5; $i++)<svg class="i @if ($i > round($averageRating)) off @endif"><use href="#i-star"/></svg>@endfor
                    </span>
                    <b>{{ number_format($averageRating, 1) }}</b>
                    <span>{{ $reviewCount }} {{ Str::plural('review', $reviewCount) }}</span>
                </a>
            @endif

            <div class="pdp-price">
                <span class="now @if ($displayPrice->isSale()) is-sale @endif"
                      :class="(hasVariants && activeVariant ? activeVariant.regular_price > activeVariant.price : {{ $displayPrice->isSale() ? 'true' : 'false' }}) && 'is-sale'"
                      x-text="money(displayPrice)">{{ money($displayPrice->price) }}</span>
                @if ($displayPrice->isSale())
                    <s x-show="!(hasVariants && activeVariant)">{{ money($displayPrice->regularPrice) }}</s>
                    <span class="save" x-show="!(hasVariants && activeVariant)">Save {{ money($displayPrice->regularPrice - $displayPrice->price) }}</span>
                @endif
                <s x-cloak x-show="hasVariants && activeVariant && activeVariant.regular_price > activeVariant.price" x-text="activeVariant ? money(activeVariant.regular_price) : ''"></s>
            </div>
            <p class="pdp-each" x-cloak x-show="quantity > 1"><span x-text="quantity"></span> &times; <span x-text="money(displayPrice)"></span> = <b x-text="money(totalPrice)"></b></p>
            @if ($displayPrice->isSale() && $displayPrice->endsAt && $displayPrice->endsAt->lt(now()->addMonth()))
                <p class="sale-ends" x-data="countdown({ endDate: {{ Js::from($displayPrice->endsAt->toISOString()) }} })" x-show="!expired">
                    <svg class="i" aria-hidden="true"><use href="#i-clock"/></svg>
                    Sale ends in <span x-text="(days !== '00' ? days + 'd ' : '') + hours + ':' + minutes + ':' + seconds"></span>
                </p>
            @endif

            @if ($vTiers->isNotEmpty())
                <div class="tiers">
                    <p>Buy more, pay less</p>
                    <ul>
                        @foreach ($vTiers as $vI => $vTier)
                            @php $vNext = $vTiers[$vI + 1] ?? null; @endphp
                            <li :class="activeTier && activeTier.qty === {{ (int) $vTier['qty'] }} && 'is-on'">
                                <span>{{ $vTier['qty'] }}{{ $vNext ? '–' . ($vNext['qty'] - 1) : '+' }} pieces</span>
                                <span>{{ money($vTier['price']) }} each</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if ($product->has_variants)
                @foreach ($variantTypes as $vType)
                    <fieldset class="opt" x-data="{ optNames: {{ Js::from((object) collect($vType['values'])->pluck('name', 'id')->all()) }} }">
                        <legend>{{ $vType['name'] }} <span x-text="optNames[selectedValues[{{ $vType['id'] }}]] || ''"></span></legend>
                        <div class="pills">
                            @foreach ($vType['values'] as $vValue)
                                @php $vLeft = $valueStockMap[$vValue['id']] ?? null; $vOut = $product->track_stock && $vLeft !== null && $vLeft <= 0; @endphp
                                <label class="pill @if ($vOut) is-out @endif">
                                    <input type="radio" name="opt-{{ $vType['id'] }}" value="{{ $vValue['id'] }}" @change="selectValue({{ $vType['id'] }}, '{{ $vValue['id'] }}')" @disabled($vOut)>
                                    <span>{{ $vValue['name'] }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
            @endif

            @if ($vShowStock)
                <p class="stock" :class="isOutOfStock && 'is-out'">
                    <span class="stock-dot"></span>
                    <b x-text="isOutOfStock ? 'Sold out' : 'In stock'">{{ ! $product->track_stock || $product->quantity > 0 || $product->has_variants ? 'In stock' : 'Sold out' }}</b>
                    @if ($product->track_stock)
                        <span x-cloak x-show="!isOutOfStock && (hasVariants ? activeVariant : true) && (hasVariants ? activeVariant?.quantity : {{ (int) $product->quantity }}) <= 5"
                              x-text="'Only ' + (hasVariants ? activeVariant?.quantity : {{ (int) $product->quantity }}) + ' left'"></span>
                    @endif
                </p>
            @endif

            <div class="buy-row" id="buy" @if ($vNotify) x-show="!isOutOfStock" @endif>
                <div class="qty">
                    <button type="button" @click="if (quantity > 1) quantity--" :disabled="quantity <= 1 || isOutOfStock" aria-label="Decrease quantity"><svg class="i" aria-hidden="true"><use href="#i-minus"/></svg></button>
                    <input type="number" min="1" max="999" inputmode="numeric" x-model.number="quantity" @change="quantity = Math.max(1, Math.min(999, parseInt(quantity) || 1))" :disabled="isOutOfStock" aria-label="Quantity">
                    <button type="button" @click="if (quantity < 999) quantity++" :disabled="isOutOfStock" aria-label="Increase quantity"><svg class="i" aria-hidden="true"><use href="#i-plus"/></svg></button>
                </div>
                <button class="btn btn-primary btn-buy" type="button" @click="submit()" :disabled="loading || isOutOfStock">
                    <svg class="i" aria-hidden="true"><use href="#i-bag"/></svg>
                    <span x-text="isOutOfStock ? 'Sold out' : (loading ? 'Adding…' : 'Add to cart')">Add to cart</span>
                </button>
                <button class="icon-btn wish-lg" type="button" data-wish="{{ $product->id }}" aria-pressed="{{ in_array($product->id, $wishlistIds ?? [], true) ? 'true' : 'false' }}" aria-label="Save to wishlist">
                    <svg class="i" aria-hidden="true"><use href="#i-heart"/></svg>
                </button>
            </div>

            @if ($vNotify)
                <div class="buy-row" x-cloak x-show="isOutOfStock">
                    <button class="btn btn-dark btn-buy" type="button" @click="notifyModal = true">
                        <svg class="i" aria-hidden="true"><use href="#i-mail"/></svg> Tell me when it is back
                    </button>
                </div>
                <div x-show="notifyModal" x-cloak class="checkout-modal-overlay" @click.self="notifyModal = false" @keydown.escape.window="notifyModal = false">
                    <div class="checkout-modal" role="dialog" aria-modal="true" aria-labelledby="notify-title">
                        <h2 class="checkout-modal-title" id="notify-title">Tell me when it is back</h2>
                        <p class="text-sm text-[var(--color-text-muted)] mb-4">We will email you once <strong x-text="(hasVariants && activeVariant) ? activeVariant.label : {{ Js::from($product->name) }}"></strong> is back in stock.</p>
                        <div class="space-y-4">
                            <label class="field"><span>Name</span><input class="input" type="text" x-model="notifyName" autocomplete="name" maxlength="100"></label>
                            <label class="field"><span>Email</span><input class="input" type="email" x-model="notifyEmail" autocomplete="email" maxlength="190"></label>
                        </div>
                        <x-turnstile id="turnstile-notify" />
                        <p x-show="notifyMessage" class="mt-3 text-sm" :class="notifySuccess ? 'text-[var(--color-success-text)]' : 'text-[var(--color-danger-text)]'" x-text="notifyMessage"></p>
                        <div class="checkout-modal-actions mt-6">
                            <button type="button" @click="notifyModal = false" class="checkout-modal-btn-back">Cancel</button>
                            <button type="button" @click="submitNotify()" class="checkout-modal-btn-confirm" :disabled="notifyLoading || !notifyName || !notifyEmail">
                                <span x-text="notifyLoading ? 'Sending…' : 'Notify me'">Notify me</span>
                            </button>
                        </div>
                    </div>
                </div>
            @endif

            <p class="buy-msg notice notice-error" role="alert" x-cloak x-show="message && messageType === 'error'" x-text="message"></p>

            @php $vPanel = \App\Support\ProductPanels::render('product.buy.after', $product); @endphp
            @if ($vPanel->isNotEmpty())
                <div class="product__ext product__ext--buy">{{ $vPanel }}</div>
            @endif

            @if ($product->tags->isNotEmpty())
                <div class="pdp-tags">
                    @foreach ($product->tags as $vTag)<span>{{ $vTag->name }}</span>@endforeach
                </div>
            @endif
        </div>

        <div class="sticky-buy" data-sticky-buy aria-hidden="true">
            <div>
                <b>{{ $product->name }}</b>
                <span class="@if ($displayPrice->isSale()) now is-sale @endif" x-text="money(displayPrice)">{{ money($displayPrice->price) }}</span>
            </div>
            <button class="btn btn-primary" type="button" tabindex="-1" :disabled="isOutOfStock">Buy now</button>
        </div>
    </section>

    @if ($vIntro || ! empty($attributeGroups) || $vReviews)
        <section class="wrap tabs-sec">
            <div class="tabs" role="tablist" aria-label="Product details">
                @if ($vIntro || ! empty($attributeGroups))
                    <button role="tab" id="t-desc" aria-selected="true" aria-controls="p-desc" type="button">Description</button>
                @endif
                @if ($vReviews)
                    <button role="tab" id="t-reviews" aria-selected="{{ $vIntro || ! empty($attributeGroups) ? 'false' : 'true' }}" aria-controls="reviews" type="button" @if ($vIntro || ! empty($attributeGroups)) tabindex="-1" @endif>Reviews <span>{{ $reviewCount }}</span></button>
                @endif
            </div>

            @if ($vIntro || ! empty($attributeGroups))
                <div class="tab-panel" id="p-desc" role="tabpanel" aria-labelledby="t-desc">
                    <div class="desc @if (! $vIntro || empty($attributeGroups)) single @endif">
                        @if ($vIntro)
                            <div class="prose">{!! $product->description !!}</div>
                        @endif
                        @if (! empty($attributeGroups))
                            <dl class="specs">
                                @foreach ($attributeGroups as $vGroup)
                                    @if (count($attributeGroups) > 1)<h3>{{ $vGroup['name'] }}</h3>@endif
                                    @foreach ($vGroup['attributes'] as $vRow)
                                        <div><dt>{{ $vRow['name'] }}</dt><dd>{{ $vRow['value'] }}</dd></div>
                                    @endforeach
                                @endforeach
                            </dl>
                        @endif
                    </div>
                </div>
            @endif

            @if ($vReviews)
                <div class="tab-panel" id="reviews" role="tabpanel" aria-labelledby="t-reviews" @if ($vIntro || ! empty($attributeGroups)) hidden @endif>
                    @include('product.partials.reviews')
                </div>
            @endif
        </section>
    @endif

    @php $vPanel = \App\Support\ProductPanels::render('product.details.after', $product); @endphp
    @if ($vPanel->isNotEmpty())
        <div class="wrap product__ext product__ext--details">{{ $vPanel }}</div>
    @endif

    @if (in_array('related', $belowModules ?? []) && $relatedProducts->isNotEmpty())
        @include('product.partials.row', ['vTitle' => 'You may also like', 'vProducts' => $relatedProducts->take(8), 'vId' => 'related'])
    @endif
    @if (in_array('same_brand', $belowModules ?? []) && $sameBrandProducts->isNotEmpty() && $product->brand)
        @include('product.partials.row', ['vTitle' => 'More from ' . $product->brand->name, 'vProducts' => $sameBrandProducts->take(8), 'vId' => 'same-brand'])
    @endif
</x-store-layout>
