{{-- The store menu on phones and tablets. --}}
@php $vCustomer = auth('customer')->check(); @endphp
<div class="drawer" id="menu" aria-hidden="true" data-drawer>
    <div class="drawer-scrim" data-close-menu></div>
    <aside class="drawer-panel" role="dialog" aria-modal="true" aria-label="Menu">
        <div class="drawer-head">
            @include('partials.logo')
            <button class="icon-btn" type="button" data-close-menu aria-label="Close menu">
                <svg class="i" aria-hidden="true"><use href="#i-x"/></svg>
            </button>
        </div>
        @if (! empty($navTree))
            <ul class="drawer-cats">
                @foreach ($navTree as $vNode)
                    @php
                        $vUrl = \App\Support\SafeInput::link((string) ($vNode['url'] ?? '')) ?: '#';
                        $vColumns = $vNode['dropdown']['columns'] ?? [];
                        $vThumb = ! empty($vNode['image']) ? \App\Support\Images\ImageCache::url($vNode['image'], 'product_thumb') : null;
                    @endphp
                    <li>
                        @if ($vColumns)
                            <details>
                                <summary>
                                    @if ($vThumb)<img src="{{ $vThumb }}" alt="" loading="lazy">@else<span class="ph"></span>@endif
                                    <span>{{ $vNode['label'] }}</span>
                                    <svg class="i" aria-hidden="true"><use href="#i-down"/></svg>
                                </summary>
                                <ul>
                                    <li><a href="{{ $vUrl }}">All {{ $vNode['label'] }}</a></li>
                                    @foreach ($vColumns as $vCol)
                                        <li><a href="{{ $vCol['url'] }}">{{ $vCol['name'] }}</a></li>
                                    @endforeach
                                </ul>
                            </details>
                        @else
                            <a href="{{ $vUrl }}">
                                @if ($vThumb)<img src="{{ $vThumb }}" alt="" loading="lazy">@else<span class="ph"></span>@endif
                                <span>{{ $vNode['label'] }}</span>
                            </a>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
        <ul class="drawer-links">
            <li><a href="{{ $vCustomer ? route('account.dashboard') : route('customer.login') }}"><svg class="i" aria-hidden="true"><use href="#i-user"/></svg> {{ $vCustomer ? 'Your account' : 'Sign in' }}</a></li>
            <li><a href="{{ route('wishlist.index') }}"><svg class="i" aria-hidden="true"><use href="#i-heart"/></svg> Wishlist</a></li>
            @if ($vCustomer)
                <li><a href="{{ route('account.orders') }}"><svg class="i" aria-hidden="true"><use href="#i-package"/></svg> Orders</a></li>
            @endif
            <li><a href="{{ route('contact') }}"><svg class="i" aria-hidden="true"><use href="#i-mail"/></svg> Contact us</a></li>
        </ul>
        @include('partials.currency')
    </aside>
</div>
