<?php

namespace Themes\Xelga\Panel;

use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;

/**
 * The icons a merchant can pick for a part of the store (a button's icon,
 * later menus, info blocks...): a chosen set of Lucide icons (ISC license,
 * assets/icons/LICENSE-lucide.txt), kept as their inner SVG markup in
 * assets/icons/store-icons.json. A setting stores the icon's name; the store
 * draws it as inline SVG in the current text color.
 */
final class StoreIcons
{
    private static ?array $icons = null;

    private static array $sets = [];

    /** @return array<string, string> name => inner SVG markup */
    public static function all(): array
    {
        return self::$icons ??= (array) json_decode((string) File::get(dirname(__DIR__, 2) . '/assets/icons/store-icons.json'), true);
    }

    public static function has(string $name): bool
    {
        return $name !== '' && isset(self::all()[$name]);
    }

    /** The icon as inline SVG, size in px; nothing for an empty or unknown name. */
    public static function svg(?string $name, int $size = 16, string $class = 'store-icon'): HtmlString
    {
        if ($name === null || ! self::has($name)) {
            return new HtmlString('');
        }
        $size = max(8, min(96, $size));

        return new HtmlString('<svg class="' . e($class) . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . self::all()[$name] . '</svg>');
    }

    /**
     * A social network's logo (Simple Icons, CC0, assets/icons/LICENSE-simple-icons.md) as inline
     * SVG in the current color. A network with no free logo gets a round mark with its initials.
     */
    public static function social(string $network, int $size = 24, string $class = 'store-social'): HtmlString
    {
        $size = max(10, min(96, $size));
        $paths = self::set('social-icons');
        if (isset($paths[$network])) {
            return new HtmlString('<svg class="' . e($class) . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="' . e($paths[$network]) . '"/></svg>');
        }
        $initials = self::set('social-initials')[$network] ?? null;
        if ($initials === null) {
            return new HtmlString('');
        }

        return new HtmlString('<svg class="' . e($class) . '" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="11" fill="currentColor"/><text x="12" y="16" text-anchor="middle" font-family="system-ui, sans-serif" font-size="10" font-weight="700" fill="#fff">' . e($initials) . '</text></svg>');
    }

    /** A payment method's neutral mark (drawn for the theme, no brand artwork), height in px. */
    public static function payment(string $method, int $height = 24, string $class = 'store-payment'): HtmlString
    {
        $marks = self::set('payment-marks');
        if (! isset($marks[$method])) {
            return new HtmlString('');
        }
        $height = max(12, min(80, $height));

        return new HtmlString('<svg class="' . e($class) . '" width="' . (int) round($height * 1.5) . '" height="' . $height . '" viewBox="0 0 48 32" aria-hidden="true" focusable="false">' . $marks[$method] . '</svg>');
    }

    private static function set(string $name): array
    {
        return self::$sets[$name] ??= (array) json_decode((string) File::get(dirname(__DIR__, 2) . '/assets/icons/' . $name . '.json'), true);
    }
}
