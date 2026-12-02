{{-- An admin user's page, for adding a user ($user null) or for one user, in the settings pane.
     One page form; Save sits in the header and in the save bar, and Delete in the header's
     overflow menu behind the kit's confirm (never on your own page). A saved user's page has no
     password field until Change password is pressed, so a browser finds no sign-in form to fill
     with the admin's own saved details. --}}
@php
    $creating = $user === null;
    $formId = 'user-form';
    $list = route('admin.users.index');
    $title = $creating ? 'New user' : $user->name;
    $saveLabel = $creating ? 'Create user' : 'Save';
    $mayDelete = ! $creating && (int) $user->getKey() !== (int) auth()->id();
    $roleOptions = $roles->pluck('name', 'id')->all();
@endphp
<x-admin.settings-shell :title="$title" active="users" :heading="$title" line="" :back="['Users', $list]">
    <x-slot:actions>
        @if ($mayDelete)
            <x-ui.row-menu :label="'More actions for '.$user->name" id="user-more">
                <form method="POST" action="{{ route('admin.users.destroy', $user) }}">
                    @csrf
                    @method('DELETE')
                    <x-ui.menu-item icon="trash" type="submit" danger
                        :data-confirm="'Delete '.$user->name.'?'"
                        data-confirm-text="This cannot be undone. Their sessions end and their sign-in stops working immediately."
                        data-confirm-label="Delete">Delete</x-ui.menu-item>
                </form>
            </x-ui.row-menu>
        @endif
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
        :action="$creating ? route('admin.users.store') : route('admin.users.update', $user)">
        <x-ui.settings-sheet title="Account" id="user-account-title">
            <x-ui.input name="name" label="Name" :value="$user?->name" maxlength="255" autocomplete="off" required />
            <x-ui.input name="username" label="Username" :value="$user?->username" maxlength="255" autocomplete="off" mono required
                help="What they type to sign in. Letters, numbers, dashes and underscores." />
            <x-ui.input name="email" type="email" label="Email" :value="$user?->email" maxlength="255" autocomplete="off" required />
            @if ($creating)
                <x-ui.input name="password" id="user-password" type="password" label="Password" autocomplete="new-password" minlength="8" required help="At least 8 characters." />
            @else
                @php $passwordError = $errors->first('password') ?: null; @endphp
                <div class="field" x-data="{ changing: {{ $passwordError ? 'true' : 'false' }} }">
                    <span class="label"><label for="user-password">Password</label></span>
                    <div x-show="!changing">
                        <x-ui.button size="row" x-on:click="changing = true">Change password</x-ui.button>
                    </div>
                    <template x-if="changing">
                        <input class="input" type="password" id="user-password" name="password" autocomplete="new-password" minlength="8"
                            placeholder="At least 8 characters" x-init="$nextTick(() => $el.focus())"
                            @if ($passwordError) aria-invalid="true" aria-describedby="user-password-error" @endif>
                    </template>
                    @if ($passwordError)
                        <p class="field__error" id="user-password-error"><x-ui.icon name="alert" />{{ $passwordError }}</p>
                    @endif
                </div>
            @endif
        </x-ui.settings-sheet>

        <x-ui.settings-sheet title="Access" id="user-access-title">
            <x-ui.select name="role_id" label="User group" :options="$roleOptions" :value="$user?->role_id" placeholder="Choose a group" required />
            <x-ui.switch name="is_active" label="Active" :checked="$user?->is_active ?? true" />
        </x-ui.settings-sheet>
    </x-ui.form>
</x-admin.settings-shell>
