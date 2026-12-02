{{-- The admin users, in the settings pane: each user with their username under their name, their
     email, group, status and the date they were added, and the row menu. A link from a user group
     narrows the list to that group (?group=), said in the line under the title with a way back to
     everyone. A user cannot delete themselves, so their own row has no Delete. --}}
@php
    $list = route('admin.users.index');
    $self = (int) auth()->id();
    $line = isset($groupFilter) && $groupFilter ? 'In the '.$groupFilter->name.' group.' : null;
@endphp
<x-admin.settings-shell title="Users" active="users" :line="$line">
    <x-slot:actions>
        <x-ui.button variant="primary" icon="plus" :href="route('admin.users.create')">New user</x-ui.button>
    </x-slot:actions>

    @if (isset($groupFilter) && $groupFilter)
        <div class="ltools">
            <x-ui.button variant="ghost" class="ltools__clear" :href="$list">Show everyone</x-ui.button>
        </div>
    @endif

    @if ($users->isEmpty())
        <section class="sheet" aria-label="Users">
            <x-ui.empty icon="users" title="No users in this group" line="Move a user into it from their own page.">
                <x-ui.button :href="$list">Show everyone</x-ui.button>
            </x-ui.empty>
        </section>
    @else
        <x-ui.table caption="Users" class="table-users">
            <x-slot:head>
                <tr>
                    <th>Name</th>
                    <th class="hide-phone">Email</th>
                    <th class="hide-phone">Group</th>
                    <th class="col-status">Status</th>
                    <th class="hide-phone col-added">Added</th>
                    <th class="col-menu"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>
            @foreach ($users as $user)
                @php
                    $id = (int) $user->getKey();
                    $edit = route('admin.users.edit', $user);
                @endphp
                <tr data-user="{{ $id }}">
                    <td class="who">
                        <a class="rowlink" href="{{ $edit }}">{{ $user->name }}</a>
                        <span class="who__sub">
                            <span class="mono">{{ $user->username }}</span>
                            @if ($id === $self)<span class="rowsub">You</span>@endif
                        </span>
                    </td>
                    <td class="hide-phone">{{ $user->email }}</td>
                    <td class="hide-phone">
                        @if ($user->role)
                            <span>{{ $user->role->name }}</span>
                        @else
                            <span class="ink-3">No group</span>
                        @endif
                    </td>
                    <td class="col-status"><x-ui.badge :state="$user->is_active ? 'good' : 'neutral'">{{ $user->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                    <td class="hide-phone col-added"><span class="mono">{{ $user->created_at?->format('Y-m-d') }}</span></td>
                    <td class="col-menu">
                        <x-ui.row-menu :label="'Actions for '.$user->name" :id="'user-menu-'.$id">
                            <x-ui.menu-item icon="pencil" :href="$edit">Edit</x-ui.menu-item>
                            @if ($id !== $self)
                                <hr class="menu__sep">
                                <form method="POST" action="{{ route('admin.users.destroy', $user) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-ui.menu-item icon="trash" type="submit" danger
                                        :data-confirm="'Delete '.$user->name.'?'"
                                        data-confirm-text="This cannot be undone. Their sessions end and their sign-in stops working immediately."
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
