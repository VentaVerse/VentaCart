{{-- A user group's page, for adding a group ($group null) or for one group, in the settings pane.
     One page form: the name and description, then the permissions, by the admin's sections and,
     inside each, by what they gate. Save sits in the header and in the save bar; Duplicate and
     Delete sit in the header's overflow menu (Delete only for a group no one is in, and never for
     Super Admin). Super Admin always holds every permission, so its boxes are read only.

     Saving fewer permissions for the group you are in yourself asks first, since you may lose
     this page (resources/js/admin/user-group.js). --}}
@php
    $creating = $group === null;
    $formId = 'group-form';
    $list = route('admin.user-groups.index');
    $title = $creating ? 'New user group' : $group->name;
    $saveLabel = $creating ? 'Create user group' : 'Save';
    $locked = ($group?->slug ?? null) === 'super-admin';
    $users = $creating ? 0 : (int) $group->users_count;
    $line = $creating ? '' : ($locked ? 'Full access. ' : '').match ($users) {
        0 => 'No users hold this access yet.',
        1 => '1 user holds this access.',
        default => number_format($users).' users hold this access.',
    };
    $savedIds = $group?->permissions?->pluck('id')->all() ?? [];
    // old() may only speak when a validation round-trip actually happened; otherwise it would
    // put the stored ticks back over an edit that cleared every box (no permissions[] posted).
    $checked = $errors->any() ? array_map('intval', (array) old('permissions', [])) : $savedIds;
    $ownGroup = ! $creating && (int) auth()->user()->role_id === (int) $group->getKey() && ! $locked;
    $permissionError = $errors->first('permissions') ?: ($errors->first('permissions.*') ?: null);
    $total = 0;
    $on = 0;
    $sectionCounts = [];
    foreach ($permissionSections as $section => $groupsOfSection) {
        $all = $groupsOfSection->flatten(1);
        $held = $locked ? $all->count() : $all->filter(fn ($p) => in_array($p->id, $checked))->count();
        $sectionCounts[$section] = [$held, $all->count()];
        $total += $all->count();
        $on += $held;
    }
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
    <x-slot:savebar>
        <x-ui.savebar :form="$formId" :cancel="$creating ? $list : null" :save-label="$saveLabel" />
    </x-slot:savebar>
    @if ($errors->any())
        <x-slot:banners>
            <x-ui.banner state="bad" data-save-failed><strong>Nothing was saved. Check the fields marked below.</strong></x-ui.banner>
        </x-slot:banners>
    @endif

    <x-ui.form :id="$formId" mode="page" autocomplete="off" :method="$creating ? 'POST' : 'PUT'"
        :action="$creating ? route('admin.user-groups.store') : route('admin.user-groups.update', $group)"
        data-group-guard :data-own-group="$ownGroup ? 'true' : null" :data-held="json_encode(array_values($savedIds))">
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

        <x-ui.settings-sheet title="Permissions" id="group-permissions-title"
            :line="$locked ? 'Super Admin always holds every permission, including ones added later.' : 'What the admin accounts in this group may open and change.'">
            @unless ($locked)
                <x-slot:tools>
                    <x-ui.button size="row" variant="ghost" data-mark="on" aria-label="Grant every permission">Grant all</x-ui.button>
                    <x-ui.button size="row" variant="ghost" data-mark="off" aria-label="Clear every permission">Clear all</x-ui.button>
                </x-slot:tools>
            @endunless
            <div class="set-sheet__pad" data-mark-scope>
                <p class="matrix__lead"><span class="mono" data-matrix-count>{{ $on }} of {{ $total }}</span> granted</p>
                @if ($permissionError)
                    <p class="field__error" id="group-permissions-error"><x-ui.icon name="alert" />{{ $permissionError }}</p>
                @endif
                <div class="matrix" data-matrix>
                    @foreach ($permissionSections as $section => $groupsOfSection)
                        <fieldset class="matrix__section">
                            <legend class="sheet__title">{{ $section }}</legend>
                            <span class="matrix__count mono" data-section-count aria-hidden="true">{{ $sectionCounts[$section][0] }} of {{ $sectionCounts[$section][1] }}</span>
                            <ul class="matrix__list">
                                @foreach ($groupsOfSection as $groupKey => $perms)
                                    @php $groupLabel = \Illuminate\Support\Str::headline($groupKey); @endphp
                                    <li class="matrix__area" data-mark-scope>
                                        <span class="matrix__group">{{ $groupLabel }}</span>
                                        @unless ($locked)
                                            <span class="matrix__marks">
                                                <button type="button" class="link" data-mark="on" aria-label="All {{ $groupLabel }} permissions">All</button>
                                                <button type="button" class="link" data-mark="off" aria-label="No {{ $groupLabel }} permissions">None</button>
                                            </span>
                                        @endunless
                                        <ul class="matrix__list matrix__list--inline">
                                            @foreach ($perms as $permission)
                                                <li class="matrix__item">
                                                    <div class="matrix__row">
                                                        <x-ui.checkbox name="permissions[]" :value="$permission->id"
                                                            :label="ucfirst(\Illuminate\Support\Str::afterLast($permission->slug, '.'))"
                                                            :checked="$locked || in_array($permission->id, $checked)" :disabled="$locked"
                                                            :aria-label="$groupLabel.': '.ucfirst(\Illuminate\Support\Str::afterLast($permission->slug, '.'))" />
                                                        @if ($permission->slug === 'extensions.upload')
                                                            <x-ui.badge state="warn">Sensitive</x-ui.badge>
                                                        @endif
                                                    </div>
                                                    @if ($permission->slug === 'extensions.upload')
                                                        <p class="note matrix__note">Installs a package's PHP code on the server; grant it only to people you would trust with the server itself.</p>
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    </li>
                                @endforeach
                            </ul>
                        </fieldset>
                    @endforeach
                </div>
            </div>
        </x-ui.settings-sheet>
    </x-ui.form>

    @if ($ownGroup)
        {{-- Opened through the kit's confirm by user-group.js, with the number filled in. --}}
        <button type="button" hidden data-group-guard-ask form="{{ $formId }}"
            data-confirm="Reduce your own access?"
            data-confirm-text="You are in this group. Saving removes permissions from your own account, and you may not be able to return to this page."
            data-confirm-label="Save anyway"></button>
    @endif
</x-admin.settings-shell>
