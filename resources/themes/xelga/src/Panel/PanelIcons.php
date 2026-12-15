<?php

namespace Themes\Xelga\Panel;

use Illuminate\Support\Facades\File;
use Illuminate\Support\HtmlString;

/** The panel's own stroke icons (panel/icons.json), shared with its script. */
final class PanelIcons
{
    private static ?array $paths = null;

    public static function svg(string $name, string $class = ''): HtmlString
    {
        self::$paths ??= (array) json_decode((string) File::get(dirname(__DIR__, 2) . '/panel/icons.json'), true);
        $path = self::$paths[$name] ?? self::$paths['box'] ?? '';

        return new HtmlString('<svg class="icon' . ($class !== '' ? ' ' . e($class) : '') . '" viewBox="0 0 24 24" aria-hidden="true">' . $path . '</svg>');
    }
}
