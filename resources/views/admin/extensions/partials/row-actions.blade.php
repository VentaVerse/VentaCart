{{-- One extension's actions, the same wherever an extension is listed (Extensions, Payments,
     Shipping): one main button (Install or Update, Enable, or Disable) and the row menu with
     Configure and Uninstall behind the kit's confirm. Configure shows but is unavailable while an
     extension is off, because its pages only exist while it is on. A required extension has no
     Disable or Uninstall. Expects $module, an extension card row. --}}
@php
    $doors = [
        'install' => 'admin.extensions.install',
        'enable' => 'admin.extensions.enable',
        'disable' => 'admin.extensions.disable',
    ];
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
@endphp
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
