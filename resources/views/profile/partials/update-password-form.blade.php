{{-- Password: the same change as the account menu's Change password dialog. Its errors ride the
     updatePassword bag, and its ids differ from the dialog's, which sits on every admin page. --}}
@php
    $passwordErrors = $errors->updatePassword;
@endphp
<x-ui.form id="profile-password-form" mode="beside" method="PUT" :action="route('password.update')"
    save-label="Change password" save-variant="secondary" autocomplete="off">
    <x-ui.settings-sheet title="Password" id="password-title" line="Enter your current password, then the new one twice.">
        <x-ui.input name="current_password" id="profile-current-password" type="password" label="Current password" required
            autocomplete="current-password" :error="$passwordErrors->first('current_password') ?: false" />
        <x-ui.input name="password" id="profile-new-password" type="password" label="New password" required
            autocomplete="new-password" :error="$passwordErrors->first('password') ?: false" />
        <x-ui.input name="password_confirmation" id="profile-confirm-password" type="password" label="Confirm password" required
            autocomplete="new-password" :error="$passwordErrors->first('password_confirmation') ?: false" />
    </x-ui.settings-sheet>
</x-ui.form>
