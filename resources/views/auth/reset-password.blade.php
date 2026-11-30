<x-admin.auth-shell title="Reset password" subtitle="Choose a new password for your account.">
    <form method="POST" action="{{ route('password.store') }}" class="auth__form">
        @csrf

        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <x-ui.input name="email" type="email" label="Email" :value="$request->email" required autofocus autocomplete="username" />

        <x-ui.input name="password" type="password" label="New password" required autocomplete="new-password" />

        <x-ui.input name="password_confirmation" type="password" label="Confirm new password" required autocomplete="new-password" />

        <x-ui.button type="submit" variant="primary" class="auth__submit">Reset password</x-ui.button>
    </form>
</x-admin.auth-shell>
