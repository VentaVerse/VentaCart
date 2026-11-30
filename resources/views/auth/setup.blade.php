<x-admin.auth-shell title="Create your admin account">
    <form method="POST" action="{{ route('setup.store') }}" class="auth__form">
        @csrf

        <x-ui.input name="email" type="email" label="Email" help="Where password reset links are sent." required autofocus autocomplete="email" />

        <x-ui.input name="username" label="Username" help="You sign in with this. Letters, numbers, dashes and underscores." required autocomplete="username" />

        <x-ui.input name="password" type="password" label="Password" help="At least 8 characters." required autocomplete="new-password" />

        <x-ui.input name="password_confirmation" type="password" label="Confirm password" required autocomplete="new-password" />

        <x-ui.button type="submit" variant="primary" class="auth__submit">Create account and sign in</x-ui.button>
    </form>
</x-admin.auth-shell>
