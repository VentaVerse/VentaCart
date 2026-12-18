{{-- The Themes list: every theme package on disk, the live one marked. Each with its name, its
     state (Live, Installed, Not installed, Update available, with what an update means), its
     version, one main action (Update, Install, Edit for the live theme, or Use this theme, with
     Edit beside it for an installed theme that has an editor, so a theme can be edited before
     it goes live) and its row menu (the theme's further pages, and Uninstall behind the kit's
     confirm). Upload a theme sits in the
     header for a super admin. On a phone each theme is a card. --}}
@php
    $mayUpload = auth()->user()?->isSuperAdmin() && \Illuminate\Support\Facades\Route::has('admin.extensions.upload');
    $total = count($themes);
@endphp
<x-admin.page title="Themes" :line="$live ? null : 'No theme is live, so the storefront shows a plain page.'"
    :styles="['extensions/theme/resources/css/theme-directory.css']">
    @if ($mayUpload)
        <x-slot:actions>
            <x-ui.button icon="upload" :href="route('admin.extensions.upload')">Upload a theme</x-ui.button>
        </x-slot:actions>
    @endif

    @if ($total === 0)
        <section class="sheet" aria-label="Themes">
            <x-ui.empty icon="layers" title="No themes on disk" />
        </section>
    @else
        <x-ui.table caption="Themes" phone="cards" class="table-themes">
            <x-slot:head>
                <tr>
                    <th>Theme</th>
                    <th class="col-status">Status</th>
                    <th>Version</th>
                    <th class="col-acts"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($themes as $slug => $meta)
                @php
                    $installed = (bool) $meta['installed'];
                    $isLive = $slug === $active && $installed;
                    $update = ! empty($meta['update_available']);
                    $editor = ! empty($meta['editor']) && \Illuminate\Support\Facades\Route::has($meta['editor']) ? route($meta['editor']) : null;
                    // Further admin pages a theme brings ("links" in theme.json: label and route).
                    $links = collect((array) ($meta['links'] ?? []))
                        ->filter(fn ($l) => is_array($l) && is_string($l['label'] ?? null) && is_string($l['route'] ?? null) && \Illuminate\Support\Facades\Route::has($l['route']))
                        ->map(fn ($l) => [mb_substr($l['label'], 0, 40), route($l['route'])])
                        ->values();
                    [$state, $word] = match (true) {
                        $isLive => ['good', 'Live'],
                        $installed => ['neutral', 'Installed'],
                        default => ['neutral', 'Not installed'],
                    };
                    $version = $update ? $meta['installed_version'] : ($meta['version'] ?? '1.0.0');
                @endphp
                <tr data-theme="{{ $slug }}" @class(['is-live' => $isLive, 'is-off' => ! $installed])>
                    <td class="is-wide" data-label="Theme">
                        <span class="theme-name">{{ $meta['name'] }}</span>
                        @if ($update)
                            <span class="rowsub theme-note">
                                Version {{ $meta['version'] ?? '' }} is on disk; version {{ $meta['installed_version'] }} is installed.
                                @if ($installed)
                                    The storefront keeps running the installed theme until you update.
                                @else
                                    The new files do not keep the theme contract, so the storefront shows a plain page. Update to see what is missing.
                                @endif
                            </span>
                        @endif
                    </td>
                    <td class="col-status" data-label="Status">
                        <span class="theme-states">
                            <x-ui.badge :state="$state">{{ $word }}</x-ui.badge>
                            @if ($update)<x-ui.badge state="warn">Update available</x-ui.badge>@endif
                        </span>
                    </td>
                    <td data-label="Version"><span class="mono">{{ $version }}</span></td>
                    <td class="col-acts" data-label="">
                        <div class="ex-acts">
                            @if ($editor && $installed && ! $isLive)
                                <x-ui.button variant="ghost" size="row" icon="pencil" :href="$editor" data-theme-edit>Edit</x-ui.button>
                            @endif
                            @if ($update)
                                <form method="POST" action="{{ route('admin.theme.package.install') }}">
                                    @csrf
                                    <input type="hidden" name="theme" value="{{ $slug }}">
                                    <x-ui.button type="submit" size="row" data-theme-main="update">Update</x-ui.button>
                                </form>
                            @elseif (! $installed)
                                <form method="POST" action="{{ route('admin.theme.package.install') }}">
                                    @csrf
                                    <input type="hidden" name="theme" value="{{ $slug }}">
                                    <x-ui.button type="submit" size="row" data-theme-main="install">Install</x-ui.button>
                                </form>
                            @elseif ($isLive)
                                @if ($editor)
                                    <x-ui.button size="row" icon="pencil" :href="$editor" data-theme-main="edit">Edit</x-ui.button>
                                @endif
                            @else
                                <form method="POST" action="{{ route('admin.theme.activate') }}">
                                    @csrf
                                    <input type="hidden" name="theme" value="{{ $slug }}">
                                    <x-ui.button type="submit" size="row" data-theme-main="activate">Use this theme</x-ui.button>
                                </form>
                            @endif

                            @if ($installed)
                                <x-ui.row-menu :label="'More for '.$meta['name']" :id="'theme-menu-'.$slug">
                                    @foreach ($links as [$linkLabel, $linkUrl])
                                        <x-ui.menu-item icon="layers" :href="$linkUrl">{{ $linkLabel }}</x-ui.menu-item>
                                    @endforeach
                                    @if ($links->isNotEmpty())
                                        <hr class="menu__sep">
                                    @endif
                                    <form method="POST" action="{{ route('admin.theme.package.uninstall') }}">
                                        @csrf
                                        <input type="hidden" name="theme" value="{{ $slug }}">
                                        <x-ui.menu-item icon="trash" type="submit" danger
                                            :data-confirm="'Uninstall '.$meta['name'].'?'"
                                            :data-confirm-text="$isLive ? 'This is the live theme. The storefront shows a plain page until another theme is made live. The theme\'s own settings are removed with it.' : 'The theme\'s own settings are removed with it. Its files stay, so it can be installed again.'"
                                            data-confirm-label="Uninstall">Uninstall</x-ui.menu-item>
                                    </form>
                                </x-ui.row-menu>
                            @else
                                <span class="ex-menu-gap" aria-hidden="true"></span>
                            @endif
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
</x-admin.page>
