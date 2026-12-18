<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * How the admin answers a request the user's group does not allow. Every refusal in the admin,
 * from the route middleware or a check deeper down, answers the same way with the same words:
 *
 *   - a fetch or JSON request: 403 with error "permission_denied" (the UI kit shows the message
 *     as a toast, so a page script only has to stop);
 *   - a form write (POST, PUT, PATCH, DELETE): back to the page the form was on, with what was
 *     typed (never a password) and the message as the page's error;
 *   - opening a page (GET, HEAD): 403.
 */
class PermissionRefusal
{
    public const MESSAGE = "You don't have permission to change this.";

    public const ERROR = 'permission_denied';

    /** Fields never put back into a form after a refusal. */
    public const NEVER_FLASHED = ['password', 'password_confirmation', 'current_password'];

    /**
     * The answer to a refused request. A page (GET or HEAD) is refused by throwing, as any 403.
     *
     * @throws AccessDeniedHttpException
     */
    public static function respond(Request $request): JsonResponse|RedirectResponse
    {
        if (static::wantsJson($request)) {
            return response()->json([
                'success' => false,
                'error' => self::ERROR,
                'message' => self::MESSAGE,
                'data' => null,
            ], 403);
        }

        if ($request->isMethodSafe()) {
            throw new AccessDeniedHttpException(self::MESSAGE);
        }

        return redirect()->to(static::backUrl($request))
            ->withInput($request->except(self::NEVER_FLASHED))
            ->with('error', self::MESSAGE);
    }

    /** Whether the caller is a script that reads the answer rather than a browser following it. */
    public static function wantsJson(Request $request): bool
    {
        return $request->expectsJson() || $request->ajax() || $request->isJson();
    }

    /**
     * The page to go back to: the Referer when it is on this site, else the first admin page the
     * user may open, else the dashboard (which answers 403 itself when it is not theirs).
     */
    public static function backUrl(Request $request): string
    {
        $referer = (string) $request->headers->get('referer', '');

        if ($referer !== '' && static::sameOrigin($referer, $request)) {
            return $referer;
        }

        $user = $request->user();
        if ($user instanceof User) {
            foreach (AdminNav::groups($user) as $group) {
                foreach ($group['items'] as $item) {
                    if (Route::has($item['route'])) {
                        return route($item['route']);
                    }
                }
            }
        }

        return route('admin.dashboard');
    }

    private static function sameOrigin(string $url, Request $request): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return false;
        }

        $port = $parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80);

        return strtolower($parts['scheme']) === strtolower($request->getScheme())
            && strtolower($parts['host']) === strtolower($request->getHost())
            && (int) $port === (int) $request->getPort();
    }
}
