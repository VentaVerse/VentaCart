<?php

namespace App\Support;

use App\Services\ExtensionManager;
use App\Services\ThemeService;

/**
 * The "Show in menu" switch behind an optional admin menu entry.
 *
 * An extension or theme may mark an `admin_nav` entry `"optional": true`.
 * Such an entry is a second way into a page the admin already reaches
 * elsewhere (a theme's editor, reached from Themes), which the menu
 * otherwise avoids, so it stays out of the sidebar until the store owner
 * switches it on. The package draws the switch on its own settings page and
 * calls this class; core stores the answer, because core owns the menu.
 *
 * Stored in core's settings, group `admin_menu`, one row per entry key:
 * `'1'` shown, anything else (or no row) hidden.
 */
final class AdminMenuSwitch
{
    public const GROUP = 'admin_menu';

    /** Whether the optional entry with this key is switched on. */
    public static function shown(string $key): bool
    {
        return (string) app(ThemeService::class)->get(self::GROUP.'.'.$key, '0') === '1';
    }

    /**
     * Switch an optional entry on or off.
     *
     * @throws \InvalidArgumentException when no installed package declares an optional entry with this key
     */
    public static function set(string $key, bool $shown): void
    {
        if (! in_array($key, self::optionalKeys(), true)) {
            throw new \InvalidArgumentException("No installed package declares an optional menu entry [{$key}].");
        }

        $settings = app(ThemeService::class);
        $settings->set(self::GROUP, $key, $shown ? '1' : '0');
        $settings->clearCache();
    }

    /**
     * Keys of the optional entries installed packages declare.
     *
     * @return list<string>
     */
    public static function optionalKeys(): array
    {
        return collect(app(ExtensionManager::class)->navContributions())
            ->filter(fn (array $entry) => ($entry['optional'] ?? false) === true && is_string($entry['key'] ?? null))
            ->pluck('key')
            ->unique()
            ->values()
            ->all();
    }
}
