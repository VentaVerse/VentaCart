<?php

namespace App\Support\Images;

/**
 * The sizes pages show pictures at: named boxes and a set of widths, from config/images.php,
 * which the active theme may override with its own settings. Only these sizes, and each
 * box at twice its size, are ever made, so a request for any other size cannot fill the disk.
 */
final class ImageSizes
{
    /** The container key a theme binds its sizes reader to. */
    public const THEME = 'images.theme_sizes';

    /** Where the sizes read for this application instance are kept. */
    private const MEMO = 'images.sizes';

    /**
     * Lets the active theme supply its own sizes: a callable returning boxes and widths,
     * read when first needed in each request.
     */
    public static function useTheme(callable $sizes): void
    {
        app()->instance(self::THEME, $sizes);
        self::flush();
    }

    /** @return array{width: int, height: int, crop: bool} */
    public static function box(string $name): array
    {
        return self::all()['boxes'][$name] ?? self::all()['boxes']['product_card'];
    }

    /** @return array<string, array{width: int, height: int, crop: bool}> */
    public static function boxes(): array
    {
        return self::all()['boxes'];
    }

    /** @return list<int> */
    public static function widths(): array
    {
        return self::all()['widths'];
    }

    /** Whether a copy of this size is one the store makes. */
    public static function allows(int $width, int $height, bool $crop): bool
    {
        if ($height === 0) {
            return in_array($width, self::widths(), true);
        }
        foreach (self::all()['boxes'] as $box) {
            foreach ([1, 2] as $times) {
                if ($box['width'] * $times === $width && $box['height'] * $times === $height && $box['crop'] === $crop) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return array{boxes: array<string, array{width: int, height: int, crop: bool}>, widths: list<int>} */
    private static function all(): array
    {
        $memo = app()->bound(self::MEMO) ? app(self::MEMO) : null;
        if (is_array($memo)) {
            return $memo;
        }

        $max = max(1, (int) config('images.max_side', 2400));
        $theme = app()->bound(self::THEME) ? (array) (app(self::THEME))() : [];
        $boxes = [];
        foreach (array_merge((array) config('images.boxes', []), (array) ($theme['boxes'] ?? [])) as $name => $box) {
            $width = min($max, max(1, (int) ($box['width'] ?? 0)));
            $height = min($max, max(1, (int) ($box['height'] ?? 0)));
            $boxes[(string) $name] = ['width' => $width, 'height' => $height, 'crop' => (bool) ($box['crop'] ?? false)];
        }
        $widths = array_values(array_unique(array_map(
            fn ($width) => min($max, max(1, (int) $width)),
            (array) ($theme['widths'] ?? config('images.widths', [])),
        )));
        sort($widths);

        $sizes = ['boxes' => $boxes, 'widths' => $widths];
        app()->instance(self::MEMO, $sizes);

        return $sizes;
    }

    /** Forgets what was read, for a request or test that changes the sizes. */
    public static function flush(): void
    {
        app()->forgetInstance(self::MEMO);
    }
}
