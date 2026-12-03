{{-- Profile: the admin's name and the email the store writes to them at. --}}
<x-ui.form id="profile-form" mode="beside" method="PATCH" :action="route('admin.profile.update')" autocomplete="off">
    <x-ui.settings-sheet title="Profile" id="profile-title">
        <x-ui.input name="name" id="profile-name" label="Name" required maxlength="255" autocomplete="name" :value="$user->name" />
        <x-ui.input name="email" id="profile-email" type="email" label="Email" required maxlength="255" autocomplete="email" :value="$user->email" />
    </x-ui.settings-sheet>
</x-ui.form>
