<x-admin.auth-shell title="Forgot password" subtitle="Enter your email address and we'll send you a link to reset your password.">
    <form method="POST" action="{{ route('password.email') }}" class="auth__form">
        @csrf

        <x-ui.input name="email" type="email" label="Email" required autofocus autocomplete="username" />

        <x-ui.button type="submit" variant="primary" class="auth__submit">Email password reset link</x-ui.button>
    </form>

    <p class="auth__links"><a class="link" href="{{ route('login') }}">Back to sign in</a></p>
</x-admin.auth-shell>
