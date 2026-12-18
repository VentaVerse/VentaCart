{{-- The signed-in admin's own profile: Profile (name and email) and Password, each a form that
     saves from its own buttons at its end (Password only for a group that does not set Change own
     password to None), and Delete account, a danger zone whose button asks
     through the kit's confirm before the account goes. Each form keeps its errors in its own bag
     (the default bag, updatePassword and userDeletion), so a failed save shows only under the
     form it came from. --}}
<x-admin.page title="My profile" line="Your name, email and password for signing in to this admin."
    :styles="['resources/css/pages/settings.css', 'resources/css/pages/profile.css']">
    <div class="profile-page">
        @include('profile.partials.update-profile-information-form')
        @if (auth()->user()?->hasPermission('own-password.view'))
            @include('profile.partials.update-password-form')
        @endif
        @include('profile.partials.delete-user-form')
    </div>
</x-admin.page>
