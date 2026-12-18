<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            \Illuminate\Support\Facades\Route::group([], __DIR__.'/../routes/images.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Forwarded headers (client address, https, host) are believed only
        // from the proxies TRUSTED_PROXIES names (config/trustedproxy.php),
        // none by default. Trusting every caller would let anyone claim any
        // address and step around the rate limits keyed on it.

        // The storefront currency selector sets a plain (JS) `currency` cookie, so
        // it must be exempt from Laravel's cookie encryption or it can't be read.
        $middleware->encryptCookies(except: [\App\Services\ThemeService::CURRENCY_COOKIE]);

        $middleware->alias([
            'customer.auth' => \App\Http\Middleware\CustomerAuthenticated::class,
            'erp.auth' => \App\Http\Middleware\ErpApiAuth::class,
            'noindex' => \App\Http\Middleware\NoIndexResponse::class,
            'admin.session.cap' => \App\Http\Middleware\EnforceAdminSessionCap::class,
        ]);

        // Extension kernel boots first, and must be truly global (not just
        // prepended to the 'web' group): group middleware only runs *after*
        // a route has already matched, which is too late — an unbooted
        // extension's routes wouldn't exist yet for the router to match
        // against. See BootExtensions for the full rationale.
        $middleware->prepend(\App\Http\Middleware\BootExtensions::class);

        // Web requests then go through the redirect lookup first (early exit
        // on 301/410) and then through the 404 logger (records misses for
        // the admin's not-found monitor).
        $middleware->web(prepend: [
            \App\Http\Middleware\HandleRedirects::class,
        ]);
        $middleware->web(append: [
            \App\Http\Middleware\LogNotFound::class,
            // The admin is frameable by itself (the layout editor's panel)
            // and by nobody else, and a framed page stays framed across its
            // own redirects. Storefront responses are left alone.
            \App\Http\Middleware\AdminFraming::class,
            // Every admin route, core or extension, needs the permission its
            // name maps to (config/admin-permissions.php).
            \App\Http\Middleware\EnforceAdminPermission::class,
        ]);
        // After sign-in, so the user is known; before route model binding,
        // so a refused request never loads what it named.
        $middleware->appendToPriorityList(
            \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            \App\Http\Middleware\EnforceAdminPermission::class,
        );

        // The active theme's view folder, re-checked per request. The provider
        // already prepends it at boot; this only catches the case where that
        // boot ran before the database was readable (tests, or a restart
        // during a database blip), where it would otherwise stay unregistered
        // for the life of the process. Idempotent and cheap. See the
        // middleware's docblock, and BootExtensions for the same hazard.
        $middleware->web(prepend: [
            \App\Http\Middleware\RegisterThemeViews::class,
        ]);

        // Settings > Maintenance: storefront requests from shoppers get the
        // maintenance page. Right after the session starts, so a signed-in
        // admin is known and passes; before route bindings, so a closed
        // store looks nothing up.
        $middleware->web(append: [
            \App\Http\Middleware\StoreMaintenance::class,
        ]);
        $middleware->appendToPriorityList(
            \Illuminate\Session\Middleware\StartSession::class,
            \App\Http\Middleware\StoreMaintenance::class,
        );

        $middleware->redirectGuestsTo(fn () => route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A check inside the admin that refuses (a policy, a Form Request's authorize(), a
        // Gate::authorize()) answers as the route check does: JSON for a script, back to the
        // form for a form write. Opening a page keeps the plain 403. The framework has turned
        // the authorization error into a 403 by the time this runs; the original rides along.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e, \Illuminate\Http\Request $request) {
            $prefix = trim((string) config('admin.prefix', 'admin'), '/');
            if (! $e->getPrevious() instanceof \Illuminate\Auth\Access\AuthorizationException
                || ! $request->is($prefix, $prefix . '/*')
                || ($request->isMethodSafe() && ! \App\Support\PermissionRefusal::wantsJson($request))) {
                return null;
            }

            return \App\Support\PermissionRefusal::respond($request);
        });


        // A storefront page that is not there is drawn by the live theme,
        // inside the store's header and footer, when the theme has a
        // not-found view. The admin, JSON callers and a store without a
        // theme keep the plain error page.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, \Illuminate\Http\Request $request) {
            $prefix = trim((string) config('admin.prefix', 'admin'), '/');
            if (! $request->isMethodSafe() || $request->expectsJson() || $request->is($prefix, $prefix . '/*')) {
                return null;
            }
            try {
                if (! \App\Http\Middleware\RegisterThemeViews::register()
                    || ! app(\App\Services\ThemeService::class)->hasActiveTheme()
                    || ! view()->exists('not-found')) {
                    return null;
                }

                return response()->view('not-found', [], 404);
            } catch (\Throwable) {
                return null;
            }
        });
    })->create();
