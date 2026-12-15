<?php

namespace Themes\Xelga\Rendering;

use App\Support\Images\ImageCache;
use App\Support\SafeInput;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Themes\Xelga\Settings\Sanitizer;

/**
 * A photo stored in the media library, ready for an <img>: its address and,
 * when the file can be read, its width and height, so the page keeps its
 * place while the photo loads. A path that no longer names a file, or
 * names one that is not a JPG, PNG, WebP, AVIF or GIF, gives null, and the
 * view leaves the photo out.
 *
 * The address and srcset name copies from core's image cache at the store's
 * widths, never the upload; a view prints the srcset with sources(), giving
 * the width the photo is drawn at, so the browser downloads the copy nearest
 * its own size. A GIF or AVIF is shown as it is: a copy would lose its
 * animation, or could not be made.
 */
final class Picture
{
    /** The widest the page's content is drawn, in CSS pixels (the --page-width token). */
    public const PAGE_WIDTH = 1280;

    /** The window width from which photos are sized in pixels for PAGE_WIDTH rather than in vw. */
    private const WIDE_FROM = 1320;

    /** Extensions shown through the cache's copies. */
    private const COPIED = ['jpg', 'jpeg', 'png', 'webp'];

    /** @var array<string, ?array> */
    private static array $memo = [];

    /** @return array{src: string, path: string, srcset: string, width: ?int, height: ?int}|null */
    public static function of(mixed $path): ?array
    {
        $path = SafeInput::storagePath($path);
        // Checked again here, not only on save: a path can also come from a
        // core record or an older draft, and only a photo is drawn as one.
        if ($path === '' || ! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), Sanitizer::IMAGE_EXTENSIONS, true)) {
            return null;
        }
        if (array_key_exists($path, self::$memo)) {
            return self::$memo[$path];
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($path)) {
            return self::$memo[$path] = null;
        }

        $width = $height = null;
        try {
            $size = @getimagesize($disk->path($path));
            if (is_array($size)) {
                [$width, $height] = [(int) $size[0], (int) $size[1]];
            }
        } catch (\Throwable) {
            // A disk without local paths: draw the photo without its size.
        }

        $copied = in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::COPIED, true);

        return self::$memo[$path] = [
            'src' => $copied ? (string) ImageCache::widthUrl($path, (int) ($width ?: 960)) : storage_url($path),
            'path' => $path,
            'srcset' => $copied ? ImageCache::widthSrcset($path, $width ?: null) : '',
            'width' => $width ?: null,
            'height' => $height ?: null,
        ];
    }

    /**
     * The srcset and sizes attributes for a photo (a Picture, a product
     * card's image or a product photo), or nothing for a photo shown as
     * it is. $sizes is the CSS width the photo is drawn at.
     */
    public static function sources(?array $picture, string $sizes): HtmlString
    {
        $srcset = (string) ($picture['srcset'] ?? '');
        if ($srcset === '') {
            return new HtmlString('');
        }

        return new HtmlString('srcset="' . e($srcset) . '" sizes="' . e($sizes) . '"');
    }

    /**
     * The width a photo that fills its section is drawn at, for a section
     * $span twelfths wide (a column of a row, or the whole page), as the
     * rows' grid lays it out: from 990 pixels every column at its share of
     * the page (at most PAGE_WIDTH wide), from 750 pixels a column of a
     * two-column row keeps its share while three or four columns go two to
     * a line, and below 750 pixels every column fills the screen ($phone).
     * The last of three columns draws across both halves between 750 and
     * 989 pixels; half is the closer guess for the others and costs that
     * one photo a little sharpness only.
     */
    public static function spanSizes(int $span, string $phone = '100vw'): string
    {
        $span = max(1, min(12, $span));
        $wide = (int) ceil(self::PAGE_WIDTH * $span / 12);
        $desktop = (int) ceil(100 * $span / 12);
        $tablet = self::tabletShare($span);

        // A step that draws as wide as the next one says nothing more.
        $steps = [['(min-width: 990px) ', "{$desktop}vw"], ['(min-width: 750px) ', "{$tablet}vw"], ['', $phone]];
        $out = ["(min-width: " . self::WIDE_FROM . "px) {$wide}px"];
        foreach ($steps as $i => [$query, $width]) {
            if (isset($steps[$i + 1]) && $steps[$i + 1][1] === $width) {
                continue;
            }
            $out[] = $query . $width;
        }

        return implode(', ', $out);
    }

    /**
     * The sizes of a photo that takes part of its section: $fullWidth (a
     * width written for a section the whole page wide) on a full-width
     * row, and the column's own share when the section sits in a column,
     * where the photo can be as wide as the column. In a page side
     * ($inSide) it is the side's share from 990 pixels and $fullWidth
     * below, where sides stack the whole page wide.
     */
    public static function columnSizes(int $span, string $fullWidth, bool $inSide = false): string
    {
        if ($inSide) {
            return self::contentSizes($span, $fullWidth);
        }

        return $span >= 12 ? $fullWidth : self::spanSizes($span);
    }

    /**
     * The sizes of a photo in a section drawn across the page's content
     * area, $span twelfths of the page wide (less than 12 when sides are
     * drawn beside it). $fullWidth is written for a content area the whole
     * page wide; $share is the part of the content area the photo takes.
     * Sides stand beside the content only from 990 pixels, so below that
     * the content area is the whole page and $fullWidth applies as it is.
     */
    public static function contentSizes(int $span, string $fullWidth, float $share = 1.0): string
    {
        if ($span >= 12) {
            return $fullWidth;
        }
        $part = max(1, $span) / 12 * $share;
        $wide = (int) ceil(self::PAGE_WIDTH * $part);
        $desktop = (int) ceil(100 * $part);

        return "(min-width: " . self::WIDE_FROM . "px) {$wide}px, (min-width: 990px) {$desktop}vw, {$fullWidth}";
    }

    /**
     * The sizes of a photo in a grid of $cols to a line (one to a line on a
     * phone when $mobileCols is 1): $fullWidth (written for a section the
     * whole page wide) on a full-width row, and the column's own share of
     * the grid when the section sits in a column. In a page side
     * ($inSide), whose grids hold one to a line, it is the side's share
     * from 990 pixels and $fullWidth below, where sides stack the whole
     * page wide.
     */
    public static function gridSizes(int $span, string $fullWidth, mixed $mobileCols, mixed $cols, bool $inSide = false): string
    {
        if ($inSide) {
            return self::contentSizes($span, $fullWidth);
        }

        return $span >= 12 ? $fullWidth : self::cardSizes($mobileCols, $cols, $span);
    }

    /**
     * The width a shared product card's photo is drawn at: the card grid's
     * share of the page (at most PAGE_WIDTH wide) for its columns, inside a
     * section $span twelfths wide.
     */
    public static function cardSizes(mixed $mobileCols = 2, mixed $cols = 4, int $span = 12): string
    {
        $phone = (int) $mobileCols === 1 ? '100vw' : '50vw';
        $cols = max(1, min(6, (int) $cols ?: 4));
        $span = max(1, min(12, $span));
        // A column too narrow to reach the width where the grid opens up draws the phone's number of cards to a line.
        if ($span < 8) {
            $cols = min($cols, (int) $mobileCols === 1 ? 1 : 2);
        }
        $wide = (int) ceil(self::PAGE_WIDTH * $span / 12 / $cols);
        $vw = (int) ceil(100 * $span / 12 / $cols);
        // Three cards to a line on a tablet, across the section's share of the screen.
        $tablet = (int) round(self::tabletShare($span) / ($span < 8 ? $cols : 3));

        return "(min-width: " . self::WIDE_FROM . "px) {$wide}px, (min-width: 990px) {$vw}vw, (min-width: 750px) {$tablet}vw, {$phone}";
    }

    /** The share of the screen, in vw, a section $span twelfths wide takes between 750 and 989 pixels. */
    private static function tabletShare(int $span): int
    {
        return match (true) {
            $span >= 12 => 100,
            $span >= 8 => 67,
            default => 50,
        };
    }

    public static function flush(): void
    {
        self::$memo = [];
    }
}
