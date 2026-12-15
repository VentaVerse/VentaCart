{{-- The footer: the pages switched on for the store footer, when there are any. --}}
<footer class="site-footer mt-16 pt-12 pb-6">
    <div class="container-store">
        @if ($footerLinks ?? [])
            <ul class="footer-links">
                @foreach ($footerLinks as $vLink)
                    <li><a href="{{ $vLink['url'] }}">{{ $vLink['label'] }}</a></li>
                @endforeach
            </ul>
        @endif
        <div class="text-center text-xs text-[var(--color-text-muted)]">
            &copy; {{ date('Y') }} {{ $siteName }}. All rights reserved.
        </div>
    </div>
</footer>
