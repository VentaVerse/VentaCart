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
}
