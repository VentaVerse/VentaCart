{{-- The theme panel's frame inside the admin: the theme menu (an accordion in the order each
     part is built from the ones above it), the bar with the page's trail and View store, and the
     page. The admin sidebar folds to icons here; the theme menu can fold too, and below 1180px
     it is a drawer. --}}
@php
    use Themes\Xelga\Panel\PanelIcons;
    $title = $section['label'] . (count(\Themes\Xelga\Panel\PanelMenu::pagesOf($section)) > 1 ? ': ' . $current['label'] : '') . ' - Xelga';
@endphp
<x-admin.page :title="$title" :header="false" :styles="['resources/themes/xelga/panel/css/panel.css', 'resources/themes/xelga/panel/js/panel.js']">
    <div class="xp" data-panel>
        <aside class="xp-side" id="xp-side" aria-label="Theme menu">
            <div class="xp-side__head">
                <div class="xp-brand"><span class="xp-brand__mark" aria-hidden="true">X</span><span class="xp-brand__name">Xelga</span></div>
                <button type="button" class="btn btn--ghost btn--row btn--icon xp-side__fold" data-icons aria-label="Fold theme menu to icons">{{ PanelIcons::svg('collapse') }}</button>
                <button type="button" class="btn btn--ghost btn--icon xp-side__close" data-closemenu aria-label="Close theme menu">{{ PanelIcons::svg('x') }}</button>
            </div>
            <nav class="xp-tree" aria-label="Theme panel">
                <ul class="xp-tree__list">
                    @foreach ($menu as $sec)
                        @php
                            $pages = \Themes\Xelga\Panel\PanelMenu::pagesOf($sec);
                            $kids = count($pages) > 1;
                            $isCurrent = $sec['key'] === $section['key'];
                            $href = route('admin.xelga.panel.show', $kids ? ['section' => $sec['key'], 'page' => $pages[0]['slug']] : ['section' => $sec['key']]);
                        @endphp
                        <li @class(['xp-tree__sec', 'is-current' => $isCurrent, 'is-open' => $kids && $isCurrent]) data-sec="{{ $sec['key'] }}">
                            <a class="xp-menu__item" href="{{ $href }}" data-label="{{ $sec['label'] }}"
                                @if ($kids) data-kids aria-expanded="{{ $isCurrent ? 'true' : 'false' }}" aria-controls="xp-kids-{{ $sec['key'] }}" @elseif ($isCurrent) aria-current="page" @endif>
                                {{ PanelIcons::svg($sec['icon']) }}<span class="xp-menu__label">{{ $sec['label'] }}</span>@if ($kids){{ PanelIcons::svg('right', 'xp-menu__chev') }}@endif
                            </a>
                            @if ($kids)
                                <ul class="xp-tree__kids" id="xp-kids-{{ $sec['key'] }}" @if (! $isCurrent) hidden @endif>
                                    @foreach ($sec['pages'] as $p)
                                        @if (! empty($p['heading']))
                                            <li class="xp-tree__h">{{ $p['label'] }}</li>
                                        @else
                                            <li><a class="xp-sub__item" href="{{ route('admin.xelga.panel.show', ['section' => $sec['key'], 'page' => $p['slug']]) }}" @if ($isCurrent && $p['slug'] === $current['slug']) aria-current="page" @endif><span class="xp-sub__label">{{ $p['label'] }}</span></a></li>
                                        @endif
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </nav>
        </aside>
        <div class="xp-scrim" data-closemenu></div>
        <div class="xp-main">
            <div class="xp-bar">
                <button type="button" class="btn btn--secondary xp-bar__menu" data-openmenu aria-controls="xp-side">{{ PanelIcons::svg('list') }}<span>Theme menu</span></button>
                <h1 class="xp-trail">
                    @if (count(\Themes\Xelga\Panel\PanelMenu::pagesOf($section)) > 1)
                        <span>{{ $section['label'] }}</span>{{ PanelIcons::svg('right', 'xp-trail__sep') }}<b>{{ $current['label'] }}</b>
                    @else
                        <b>{{ $section['label'] }}</b>
                    @endif
                </h1>
                <a class="btn btn--secondary btn--row xp-viewstore" href="{{ route('home') }}" target="_blank" rel="noopener">{{ PanelIcons::svg('external') }}<span>View store</span></a>
            </div>
            <div class="xp-page" id="xp-page">
                @yield('page')
            </div>
        </div>
    </div>
</x-admin.page>
