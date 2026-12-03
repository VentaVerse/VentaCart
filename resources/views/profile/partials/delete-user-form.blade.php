{{-- Delete account, the danger zone: the admin's password, then Delete account, which asks
     through the kit's confirm before it posts. Its errors ride the userDeletion bag. --}}
<form method="POST" action="{{ route('admin.profile.destroy') }}" class="profile-danger" novalidate>
    @csrf
    @method('DELETE')
    <x-ui.settings-sheet title="Delete account" id="delete-account-title"
        line="Deleting the account permanently removes it and everything it owns. Download anything worth keeping first.">
        <x-ui.input name="password" id="delete-account-password" type="password" label="Password" required
            autocomplete="current-password" :error="$errors->userDeletion->first('password') ?: false" />
        <div class="set-sheet__row">
            <p class="profile-danger__line">You are signed out, and the account cannot be restored.</p>
            <x-ui.button type="submit" variant="danger" icon="trash"
                data-confirm="Delete your account?"
                data-confirm-text="The account and everything it owns are removed for good, and you are signed out."
                data-confirm-label="Delete account">Delete account</x-ui.button>
        </div>
    </x-ui.settings-sheet>
</form>
