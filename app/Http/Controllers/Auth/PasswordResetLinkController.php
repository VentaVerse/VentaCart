<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    /** Requests one caller's address may make in PER_IP_SECONDS, whatever addresses they type. */
    private const PER_IP = 10;

    private const PER_IP_SECONDS = 900;

    /** One link per typed address per caller in this many seconds, as the broker's own throttle. */
    private const PER_PAIR_SECONDS = 60;

    /**
     * Display the password reset link request view.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        // Every address gets the same answer, so it tells nobody which accounts exist or which
        // are held back. The visible throttle depends on the caller alone (their address), so it
        // too is the same for every address typed. Repeats of one address from one caller inside
        // a minute send nothing more but answer the same; nobody else can use up an address's
        // links, so its owner can always ask for one from their own connection.
        $callerKey = 'admin-reset-link:ip:' . $request->ip();
        if (RateLimiter::tooManyAttempts($callerKey, self::PER_IP)) {
            return back()->withInput($request->only('email'))->withErrors(['email' => __(Password::RESET_THROTTLED)]);
        }
        RateLimiter::hit($callerKey, self::PER_IP_SECONDS);

        $email = Str::lower(trim((string) $request->input('email')));
        $pairKey = 'admin-reset-link:pair:' . sha1($request->ip() . '|' . $email);
        if (! RateLimiter::tooManyAttempts($pairKey, 1)) {
            RateLimiter::hit($pairKey, self::PER_PAIR_SECONDS);

            // An admin whose group may not change their own password gets no link. The broker's
            // own answer (sent, unknown, its own throttle) is never shown.
            $user = User::where('email', $email)->first();
            if ($user !== null && $user->mayChangeOwnPassword()) {
                Password::sendResetLink(['email' => $user->email]);
            }
        }

        return back()->with('status', __(Password::RESET_LINK_SENT));
    }
}
