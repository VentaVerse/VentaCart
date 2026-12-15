<?php

namespace App\Support\Images;

use App\Support\Media\MediaCache;
use App\Support\Media\MediaPath;
use App\Support\Media\MediaUrl;

/**
 * The addresses pages give their pictures: sized copies in the media cache, never the
 * original. Working an address out reads no file, so a page of pictures costs nothing to
 * draw. A copy that is not there yet is made when its address is first asked for (see
 * ImageCacheController), so the cache folder may be deleted at any time.
 */
final class ImageCache
{
    /** The copy for a named box, such as product_card, or null for no picture. */
    public static function url(?string $path, string $box = 'product_card'): ?string
    {
        $path = self::clean($path);
        if ($path === null) {
            return null;
        }
        $size = ImageSizes::box($box);

        return MediaUrl::for(MediaCache::sizedTarget($path, $size['width'], $size['height'], $size['crop']));
    }

    /** The box at its own size and at twice it, as a srcset with width descriptors. */
    public static function srcset(?string $path, string $box = 'product_card'): string
    {
        $path = self::clean($path);
        if ($path === null) {
            return '';
        }
        $size = ImageSizes::box($box);
        $parts = [];
        foreach ([1, 2] as $times) {
            $width = $size['width'] * $times;
            $parts[] = MediaUrl::for(MediaCache::sizedTarget($path, $width, $size['height'] * $times, $size['crop'])).' '.$width.'w';
        }

        return implode(', ', $parts);
    }

    /**
     * A picture that keeps its shape, such as a banner: the configured widths as a srcset.
     * With the picture's own width known, no width wider than it is listed beyond the first.
     */
    public static function widthSrcset(?string $path, ?int $ownWidth = null): string
    {
        $path = self::clean($path);
        if ($path === null) {
            return '';
        }
        $parts = [];
        foreach (ImageSizes::widths() as $width) {
            $parts[] = MediaUrl::for(MediaCache::sizedTarget($path, $width)).' '.$width.'w';
            if ($ownWidth !== null && $ownWidth > 0 && $width >= $ownWidth) {
                break;
            }
        }

        return implode(', ', $parts);
    }

    /** The narrowest width copy at least this wide, for a src that needs one address. */
    public static function widthUrl(?string $path, int $atLeast = 960): ?string
    {
        $path = self::clean($path);
        if ($path === null) {
            return null;
        }
        $widths = ImageSizes::widths();
        $pick = end($widths) ?: $atLeast;
        foreach ($widths as $width) {
            if ($width >= $atLeast) {
                $pick = $width;
                break;
            }
        }

        return MediaUrl::for(MediaCache::sizedTarget($path, $pick));
    }

    /** A library path the cache can copy, or null. A full address or a cache path is left alone. */
    private static function clean(?string $path): ?string
    {
        $path = ltrim(trim((string) $path), '/');
        if ($path === '' || str_contains($path, '://') || str_starts_with($path, MediaPath::cacheDir().'/')) {
            return null;
        }

        return MediaPath::readable($path) === null ? null : $path;
    }
}
