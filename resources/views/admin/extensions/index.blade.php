{{-- The extensions list (and its Modules and Order Totals views, narrowed to one category): each
     extension with its description under its name (a link to its own pages while it is on), its
     category, version and status, one main button (Install or Update, Enable, or Disable) and the
     row menu with Configure and Uninstall. Configure shows but is unavailable while an extension
     is off, because its pages only exist while it is on. Uninstall rolls back its migrations, so
     its confirm says the data goes with it. A required extension has no Disable or Uninstall.
     On a phone the category, version and status sit under the name. --}}
@php
    $tones = ['success' => 'good', 'warning' => 'warn', 'danger' => 'bad', 'neutral' => 'neutral'];
    $doors = [
        'install' => 'admin.extensions.install',
        'enable' => 'admin.extensions.enable',
        'disable' => 'admin.extensions.disable',
    ];
    $trail = $heading !== 'Extensions' ? [['Extensions', route('admin.extensions.index')]] : [];
    $mayUpload = auth()->user()?->isSuperAdmin() || auth()->user()?->hasPermission('extensions.upload');
@endphp
<x-admin.page :title="$heading" :line="$standing" :trail="$trail">
    @if ($mayUpload)
        <x-slot:actions>
            <x-ui.button icon="upload" :href="route('admin.extensions.upload')">Upload</x-ui.button>
        </x-slot:actions>
    @endif

    @if ($modules->isEmpty())
        <section class="sheet" aria-label="{{ $heading }}">
            <x-ui.empty icon="plug" title="No extensions" :line="$mayUpload ? 'Upload a package to add one.' : null">
                @if ($mayUpload)
                    <x-ui.button icon="upload" :href="route('admin.extensions.upload')">Upload</x-ui.button>
                @endif
            </x-ui.empty>
        </section>
    @else
        <x-ui.table :caption="$heading" class="ex-list" data-extensions>
            <x-slot:head>
                <tr>
                    <th>Extension</th>
                    @if ($showCategory)<th class="hide-phone ex-col-kind">Category</th>@endif
                    <th class="hide-phone ex-col-ver">Version</th>
                    <th class="hide-phone ex-col-state">Status</th>
                    <th class="ex-col-act"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($modules as $module)
                @php
                    $isExtension = $module['kind'] === 'extension';
                    $acts = $module['actions'] ?? [];
                    $main = collect(['install', 'enable', 'disable'])->first(fn ($a) => in_array($a, $acts, true));
                    $mainLabel = match ($main) {
                        'install' => $module['state'] === 'needs_migration' ? 'Update' : 'Install',
                        'enable' => 'Enable',
                        'disable' => 'Disable',
                        default => null,
                    };
                    $mayUninstall = in_array('uninstall', $acts, true);
                    $hasMenu = $module['configure'] || $module['state'] === 'disabled' || $mayUninstall;
                    $version = filled($module['version'] ?? null) ? 'v'.$module['version'] : null;
                    $badge = $tones[$module['state_tone'] ?? 'neutral'] ?? 'neutral';
                    $stateLabel = $module['state_label'].($module['state'] === 'needs_migration' && filled($module['update_to'] ?? null) ? ': v'.$module['update_to'] : '');
                @endphp
                <tr data-extension="{{ $module['name'] }}" @class(['is-off' => in_array($module['state'], ['disabled', 'not_installed'], true)])>
                    <td class="who ex-who">
                        @if ($module['configure'])
                            <a class="rowlink" href="{{ $module['configure'] }}">{{ $module['title'] }}</a>
                        @else
                            <span class="ex-name">{{ $module['title'] }}</span>
                        @endif
                        @if (filled($module['description'] ?? null))
                            <span class="who__sub ex-desc">{{ $module['description'] }}</span>
                        @endif
                        @if (filled($module['stats'] ?? null) || filled($module['home'] ?? null))
                            <span class="who__sub">
                                @if (filled($module['home'] ?? null))<span data-home>{{ $module['home'] }}</span>@endif
                                @if (filled($module['stats'] ?? null))<span class="mono">{{ $module['stats'] }}</span>@endif
                            </span>
                        @endif
                        <span class="who__sub ex-phone">
                            @if ($showCategory)<span>{{ $module['category'] }}</span>@endif
                            @if ($version)<span class="mono">{{ $version }}</span>@endif
                        </span>
                        @if ($isExtension)
                            <span class="ex-phone ex-phone-badge"><x-ui.badge :state="$badge">{{ $stateLabel }}</x-ui.badge></span>
                        @endif
                    </td>
                    @if ($showCategory)<td class="hide-phone ex-col-kind" data-category>{{ $module['category'] }}</td>@endif
                    <td class="hide-phone ex-col-ver">@if ($version)<span class="mono">{{ $version }}</span>@endif</td>
                    <td class="hide-phone ex-col-state">
                        @if ($isExtension)<x-ui.badge :state="$badge">{{ $stateLabel }}</x-ui.badge>@endif
                    </td>
                    <td class="ex-col-act">
                        @if ($isExtension)
                            <div class="ex-acts">
                                @if ($main !== null)
                                    <form method="POST" action="{{ route($doors[$main], $module['name']) }}">
                                        @csrf
                                        <x-ui.button type="submit" size="row" class="ex-main" :data-ext-main="$main">{{ $mainLabel }}</x-ui.button>
                                    </form>
                                @endif
                                @if ($hasMenu)
                                    <x-ui.row-menu :label="'More for '.$module['title']" :id="'ext-menu-'.$module['name']">
                                        @if ($module['configure'])
                                            <x-ui.menu-item icon="settings" :href="$module['configure']">Configure</x-ui.menu-item>
                                        @elseif ($module['state'] === 'disabled')
                                            <x-ui.menu-item icon="settings" disabled>Configure</x-ui.menu-item>
                                        @endif
                                        @if ($mayUninstall)
                                            @if ($module['configure'] || $module['state'] === 'disabled')<hr class="menu__sep">@endif
                                            <form method="POST" action="{{ route('admin.extensions.uninstall', $module['name']) }}">
                                                @csrf
                                                <x-ui.menu-item icon="trash" type="submit" danger
                                                    :data-confirm="'Uninstall '.$module['title'].'?'"
                                                    data-confirm-text="Uninstalling removes its tables and everything in them. Its files stay, so it can be installed again, but the data does not come back."
                                                    data-confirm-label="Uninstall">Uninstall</x-ui.menu-item>
                                            </form>
                                        @endif
                                    </x-ui.row-menu>
                                @else
                                    <span class="ex-menu-gap" aria-hidden="true"></span>
                                @endif
                            </div>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
</x-admin.page>
