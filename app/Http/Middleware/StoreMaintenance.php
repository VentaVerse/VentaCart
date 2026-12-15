<?php

namespace App\Http\Middleware;

use App\Services\ThemeService;
use App\Support\Maintenance;
use Closure;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Closes the storefront to shoppers while Maintenance is on (Settings >
 * Maintenance). Every storefront request is answered with the maintenance
 * page, or a JSON refusal, with status 503: page views, and also adding to
 * the cart or placing an order, so nothing can be bought while it is closed.
 *
 * Never closed: the admin and its sign-in (an admin must always be able to
 * switch it off), a signed-in admin anywhere in the store, routes that take
 * outside callers (webhooks, which skip the CSRF check), the payment return
 * and order confirmation pages (a payment started before the store closed
 * must still land), and the routes config/maintenance.php lists. The API,
 * images and built assets are outside the web group and never reach here.
 *
 * Runs right after the session starts, so the signed-in admin is known, and
 * before route bindings, so a closed store never looks anything up.
 */
class StoreMaintenance
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Maintenance::isOn() || $this->isOpen($request)) {
            return $next($request);
        }

        if (Auth::guard('web')->check()) {
            return $this->remind($next($request));
        }

        return $this->closed($request);
    }

    private function isOpen(Request $request): bool
    {
        $prefix = trim((string) config('admin.prefix', 'admin'), '/');
        if ($prefix !== '' && $request->is($prefix, $prefix . '/*')) {
            return true;
        }

        $route = $request->route();
        if ($route === null) {
            return false;
        }

        // An outside caller posting to the store (a payment or courier
        // webhook) carries no CSRF token, so its route opts out of the check.
        $excluded = $route->excludedMiddleware();
        if (in_array(ValidateCsrfToken::class, $excluded, true) || in_array(VerifyCsrfToken::class, $excluded, true)) {
            return true;
        }

        $name = (string) $route->getName();

        return $name !== '' && \Illuminate\Support\Str::is((array) config('maintenance.open_routes', []), $name);
    }

    private function closed(Request $request): Response
    {
        $headers = [
            'Retry-After' => (string) Maintenance::RETRY_AFTER,
            'X-Robots-Tag' => 'noindex',
            'Cache-Control' => 'no-store',
        ];

        if ($request->expectsJson() || ! $request->isMethodSafe() && ! $this->acceptsHtml($request)) {
            return response()->json([
                'success' => false,
                'message' => Maintenance::message(),
                'data' => null,
            ], 503, $headers);
        }

        $data = ['heading' => Maintenance::heading(), 'message' => Maintenance::message()];

        if ($this->themeDraws()) {
            view()->share('robotsMeta', 'noindex');

            return response()->view('maintenance', $data, 503, $headers);
        }

        return response()->view('storefront.maintenance', $data + [
            'siteName' => \App\Support\StoreIdentity::name(),
        ], 503, $headers);
    }

    private function acceptsHtml(Request $request): bool
    {
        return str_contains((string) $request->header('Accept'), 'text/html');
    }

    /** Whether the live theme has its own maintenance page to draw this with. */
    private function themeDraws(): bool
    {
        try {
            return RegisterThemeViews::register()
                && app(ThemeService::class)->hasActiveTheme()
                && view()->exists('maintenance');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * A signed-in admin sees the open store with a small note saying it is
     * closed to shoppers, whatever theme draws it.
     */
    private function remind(Response $response): Response
    {
        if (! str_contains((string) $response->headers->get('Content-Type'), 'text/html')) {
            return $response;
        }
        $html = $response->getContent();
        if (! is_string($html) || ! preg_match('/<body\b[^>]*>/i', $html, $match, PREG_OFFSET_CAPTURE)) {
            return $response;
        }

        $note = view('storefront.maintenance-note', ['settingsUrl' => route('admin.settings.section', 'maintenance')])->render();
        $at = $match[0][1] + strlen($match[0][0]);
        $html = substr($html, 0, $at) . $note . substr($html, $at);

        $styles = (string) app(\Illuminate\Foundation\Vite::class)('resources/css/storefront/maintenance-note.css');
        $html = preg_replace('/<\/head>/i', $styles . '</head>', $html, 1) ?? $html;

        $response->setContent($html);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
