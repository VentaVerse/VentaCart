<?php

namespace App\Support\Images;

use App\Models\HomeSection;
use App\Models\MediaFile;
use App\Support\Media\MediaPath;
use Illuminate\Support\Facades\Storage;

/**
 * The size a banner is drawn at (a banner slider's slides, a banner row's
 * banners), and how a photo measures against it.
 *
 * The width and height set the shape of the banner's area on every screen. A
 * photo at least that big in both directions fills the area; a smaller one is
 * never enlarged, it shows at its own size on white. A section saved before
 * banners had a size has none, and draws as it always did.
 */
final class BannerSize
{
    public const WIDTH_MIN = 200;

    public const WIDTH_MAX = 2400;

    public const HEIGHT_MIN = 100;

    public const HEIGHT_MAX = 2400;

    /** Starting sizes by section type: the slider is about as wide as the page, a row's banners a third to a half of it. */
    private const DEFAULTS = [
        HomeSection::TYPE_SLIDER => ['width' => 1280, 'height' => 560],
        HomeSection::TYPE_BANNERS => ['width' => 640, 'height' => 400],
    ];

    /** @return array{width: int, height: int} */
    public static function defaults(string $type): array
    {
        return self::DEFAULTS[$type] ?? self::DEFAULTS[HomeSection::TYPE_SLIDER];
    }

    /**
     * The size a section's settings hold, or null for a section saved before
     * banners had one.
     *
     * @return array{width: int, height: int}|null
     */
    public static function of(array $settings): ?array
    {
        $width = (int) ($settings['width'] ?? 0);
        $height = (int) ($settings['height'] ?? 0);
        if ($width < 1 || $height < 1) {
            return null;
        }

        return [
            'width' => max(self::WIDTH_MIN, min(self::WIDTH_MAX, $width)),
            'height' => max(self::HEIGHT_MIN, min(self::HEIGHT_MAX, $height)),
        ];
    }

    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return [
            'width' => ['required', 'integer', 'min:'.self::WIDTH_MIN, 'max:'.self::WIDTH_MAX],
            'height' => ['required', 'integer', 'min:'.self::HEIGHT_MIN, 'max:'.self::HEIGHT_MAX],
        ];
    }

    /** "1280 x 560". */
    public static function label(int $width, int $height): string
    {
        return $width.' x '.$height;
    }

    /**
     * The pixel size of each photo, by path: from the media library's own
     * record, else read from the file's header. A photo that cannot be
     * measured is left out.
     *
     * @param  iterable<string>  $paths
     * @return array<string, array{width: int, height: int}>
     */
    public static function measure(iterable $paths): array
    {
        $paths = array_values(array_unique(array_filter(
            is_array($paths) ? $paths : iterator_to_array($paths, false),
            fn ($path) => is_string($path) && MediaPath::readable($path) !== null,
        )));
        if ($paths === []) {
            return [];
        }

        $sizes = [];
        foreach (MediaFile::query()->whereIn('path', $paths)->where('width', '>', 0)->where('height', '>', 0)->get(['path', 'width', 'height']) as $file) {
            $sizes[$file->path] = ['width' => (int) $file->width, 'height' => (int) $file->height];
        }

        foreach (array_diff($paths, array_keys($sizes)) as $path) {
            $absolute = Storage::disk('public')->path($path);
            $info = is_file($absolute) ? @getimagesize($absolute) : false;
            if (is_array($info) && $info[0] > 0 && $info[1] > 0) {
                $sizes[$path] = ['width' => (int) $info[0], 'height' => (int) $info[1]];
            }
        }

        return $sizes;
    }

    /**
     * Whether a photo of this size fills a banner of $size. An unmeasured
     * photo, or a banner with no size, is drawn filling, as banners always were.
     *
     * @param  array{width: int, height: int}|null  $photo
     * @param  array{width: int, height: int}|null  $size
     */
    public static function fills(?array $photo, ?array $size): bool
    {
        if ($photo === null || $size === null) {
            return true;
        }

        return $photo['width'] >= $size['width'] && $photo['height'] >= $size['height'];
    }
}
