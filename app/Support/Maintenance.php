<?php

namespace App\Support;

use App\Services\ThemeService;

/**
 * Maintenance: the store closed to shoppers while the admin works on it.
 *
 * A store setting, not Laravel's down mode: an admin switches it in
 * Settings, and it never closes the admin, the admin's sign-in, the API,
 * webhooks or payment callbacks. The words shoppers read come from here, so
 * every theme shows the same heading and message.
 */
final class Maintenance
{
    public const GROUP = 'maintenance';

    public const DEFAULT_HEADING = 'We will be right back';

    public const DEFAULT_MESSAGE = 'The store is closed for a short while for maintenance. Please check back soon.';

    public const HEADING_MAX = 120;

    public const MESSAGE_MAX = 500;

    /** How long a closed store asks browsers and crawlers to wait, in seconds. */
    public const RETRY_AFTER = 3600;

    public static function isOn(): bool
    {
        try {
            return (string) app(ThemeService::class)->get(self::GROUP . '.enabled', '0') === '1';
        } catch (\Throwable) {
            // No settings table yet (a fresh install mid-migration): open.
            return false;
        }
    }

    public static function heading(): string
    {
        $heading = trim((string) app(ThemeService::class)->get(self::GROUP . '.heading', ''));

        return $heading !== '' ? $heading : self::DEFAULT_HEADING;
    }

    public static function message(): string
    {
        $message = trim((string) app(ThemeService::class)->get(self::GROUP . '.message', ''));

        return $message !== '' ? $message : self::DEFAULT_MESSAGE;
    }
}
