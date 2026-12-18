{{-- A user group's page, for adding a group ($group null) or for one group, in the settings pane.
     One page form: the name and description, then each area of the admin at None, Read or
     Read/Write, by the admin's sections (the kit's permission matrix, with a set-all for every
     section and for the whole grid). Save sits in the header; Duplicate and Delete sit in the
     header's overflow menu (Delete only for a group no one is in, and never for the
     Administrator). The Administrator has every permission, so it shows no rows.

     Saving less access for the group you are in yourself asks first, since you may lose this
     page (resources/js/admin/user-group.js). --}}
@php
    $creating = $group === null;
    $formId = 'group-form';
    $list = route('admin.user-groups.index');
    $title = $creating ? 'New user group' : $group->name;
    $saveLabel = $creating ? 'Create user group' : 'Save';
    $locked = ($group?->slug ?? null) === \App\Models\Role::SUPER_ADMIN;
    $users = $creating ? 0 : (int) $group->users_count;
    $line = $creating ? '' : ($locked ? 'Full access. ' : '').match ($users) {
        0 => 'No users hold this access yet.',
        1 => '1 user holds this access.',
        default => number_format($users).' users hold this access.',
    };
    // After a refused or failed save the levels come back as they were posted.
    $posted = session()->hasOldInput('perm') ? (array) old('perm', []) : [];
    $held = [];
    foreach ($sections as $i => $section) {
        foreach ($section['rows'] as $j => $row) {
            $held[$row['key']] = $row['level'];
            if (isset($posted[$row['key']]) && in_array($posted[$row['key']], ['none', 'read', 'rw'], true)) {
                $sections[$i]['rows'][$j]['level'] = $posted[$row['key']];
            }
        }
    }
    $ownGroup = ! $creating && (int) auth()->user()->role_id === (int) $group->getKey() && ! $locked;
@endphp
<x-admin.settings-shell :title="$title" active="user-groups" :heading="$title" :line="$line" :back="['User groups', $list]">
    <x-slot:actions>
        @unless ($creating)
            <x-ui.row-menu :label="'More actions for '.$group->name" id="group-more">
                <form method="POST" action="{{ route('admin.user-groups.duplicate', $group) }}">
                    @csrf
                    <x-ui.menu-item icon="copy" type="submit">Duplicate</x-ui.menu-item>
                </form>
                @if (! $locked && $users === 0)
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
        @endunless
        <x-ui.save-actions :form="$formId" :save-label="$saveLabel" />
    </x-slot:actions>
    @if ($errors->any())
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <x-ui.form :id="$formId" mode="page" autocomplete="off" :method="$creating ? 'POST' : 'PUT'"
        :action="$creating ? route('admin.user-groups.store') : route('admin.user-groups.update', $group)"
        class="ug-form" data-group-guard :data-own-group="$ownGroup ? 'true' : null" :data-held="json_encode($held)">
        <x-ui.settings-sheet title="Group" id="group-details-title">
            <x-ui.input name="name" label="Name" :value="$group?->name" maxlength="255" autocomplete="off" required />
            <x-ui.input name="description" label="Description" :value="$group?->description" maxlength="1000" autocomplete="off" />
            @if ($users > 0)
                <div class="set-sheet__row">
                    <span>Users</span>
                    <a class="link" href="{{ route('admin.users.index', ['group' => $group->getKey()]) }}">{{ number_format($users) }} {{ \Illuminate\Support\Str::plural('user', $users) }}</a>
                </div>
            @endif
        </x-ui.settings-sheet>

        @if ($locked)
            <x-ui.settings-sheet title="Permissions" id="group-permissions-title" line="Administrator has every permission, including ones added later." />
        @else
            <x-ui.permission-matrix :sections="$sections" title="Permissions" />
        @endif
    </x-ui.form>

    @if ($ownGroup)
        {{-- Opened through the kit's confirm by user-group.js, with the number filled in. --}}
        <button type="button" hidden data-group-guard-ask form="{{ $formId }}"
            data-confirm="Reduce your own access?"
            data-confirm-text="You are in this group. Saving lowers access to areas, and you may not be able to return to this page."
            data-confirm-label="Save anyway"></button>
    @endif
</x-admin.settings-shell>
