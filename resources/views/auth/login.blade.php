<x-admin.auth-shell title="Sign in">
    <form method="POST" action="{{ route('login') }}" class="auth__form">
        @csrf

        <x-ui.input name="username" label="Username" required autofocus autocomplete="username" />

        <x-ui.input name="password" type="password" label="Password" required autocomplete="current-password" />

        <x-ui.checkbox name="remember" label="Remember me" />

        <x-ui.button type="submit" variant="primary" class="auth__submit">Sign in</x-ui.button>
    </form>

    @if (Route::has('password.request'))
        <p class="auth__links"><a class="link" href="{{ route('password.request') }}">Forgot password?</a></p>
    @endif
</x-admin.auth-shell>
