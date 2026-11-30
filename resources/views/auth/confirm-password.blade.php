<x-admin.auth-shell title="Confirm password" subtitle="This is a secure area of the application. Please confirm your password before continuing.">
    <form method="POST" action="{{ route('password.confirm') }}" class="auth__form">
        @csrf

        <x-ui.input name="password" type="password" label="Password" required autofocus autocomplete="current-password" />

        <x-ui.button type="submit" variant="primary" class="auth__submit">Confirm</x-ui.button>
    </form>
</x-admin.auth-shell>
