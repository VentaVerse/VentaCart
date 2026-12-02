{{-- The user groups, in the settings pane: each group with its description under its name, how
     many users are in it (a link to them) and how many permissions it holds, and the row menu.
     The Super Admin group, and a group anyone is still in, cannot be deleted, so their menus
     have no Delete. --}}
@php
    $create = route('admin.user-groups.create');
@endphp
<x-admin.settings-shell title="User groups" active="user-groups">
    @if ($groups->isNotEmpty())
        <x-slot:actions>
            <x-ui.button variant="primary" icon="plus" :href="$create">New user group</x-ui.button>
        </x-slot:actions>
    @endif

    @if ($groups->isEmpty())
        <section class="sheet" aria-label="User groups">
            <x-ui.empty icon="users" title="No user groups yet" line="A user group says what the admin accounts in it may open and change.">
                <x-ui.button variant="primary" icon="plus" :href="$create">New user group</x-ui.button>
            </x-ui.empty>
        </section>
    @else
        <x-ui.table caption="User groups" class="table-user-groups">
            <x-slot:head>
                <tr>
                    <th>Group</th>
                    <th class="num col-count">Users</th>
                    <th class="num col-count hide-phone">Permissions</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($groups as $group)
                @php
                    $id = (int) $group->getKey();
                    $edit = route('admin.user-groups.edit', $group);
                    $full = $group->slug === 'super-admin';
                    $users = (int) $group->users_count;
                @endphp
                <tr data-group="{{ $id }}">
                    <td class="who">
                        <span class="who__line">
                            <a class="rowlink" href="{{ $edit }}">{{ $group->name }}</a>
                            @if ($full)<x-ui.badge state="info" data-full-access>Full access</x-ui.badge>@endif
                        </span>
                        @if (filled($group->description))
                            <span class="who__desc">{{ \Illuminate\Support\Str::limit((string) $group->description, 160) }}</span>
                        @endif
                    </td>
                    <td class="num">
                        @if ($users > 0)
                            <a class="link mono" href="{{ route('admin.users.index', ['group' => $id]) }}"
                                aria-label="Show the {{ $users }} {{ \Illuminate\Support\Str::plural('user', $users) }} in {{ $group->name }}">{{ number_format($users) }}</a>
                        @else
                            <span class="mono ink-3">0</span>
                        @endif
                    </td>
                    <td class="num hide-phone"><span class="mono">{{ number_format((int) $group->permissions_count) }}</span> <span class="mono ink-3">of {{ number_format($permissionTotal) }}</span></td>
                    <td class="col-menu">
                        <x-ui.row-menu :label="'Actions for '.$group->name" :id="'group-menu-'.$id">
                            <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                            <form method="POST" action="{{ route('admin.user-groups.duplicate', $group) }}">
                                @csrf
                                <x-ui.menu-item icon="copy" type="submit">Duplicate</x-ui.menu-item>
                            </form>
                            @if (! $full && $users === 0)
                                <hr class="menu__sep">
                                <form method="POST" action="{{ route('admin.user-groups.destroy', $group) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        :data-confirm="'Delete '.$group->name.'?'"
                                        data-confirm-text="This cannot be undone."
                                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                                </form>
                            @endif
                        </x-ui.row-menu>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
</x-admin.settings-shell>
