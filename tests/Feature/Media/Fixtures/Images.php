<?php

namespace Tests\Feature\Media\Fixtures;

use GdImage;
use Illuminate\Http\UploadedFile;

/** Pictures made with GD when a test asks, so no binary file lives in the repository. */
class Images
{
    /** @param array{int, int, int} $rgb */
    public static function png(int $w, int $h, array $rgb = [200, 30, 30]): string
    {
        $image = imagecreatetruecolor($w, $h);
        imagefill($image, 0, 0, imagecolorallocate($image, ...$rgb));

        return static::capture(fn () => imagepng($image));
    }

    /**
     * Saved at quality 100 so a cap has something to squeeze. With noise the picture
     * stays large at high quality but fits a tight cap at low quality.
     */
    public static function jpeg(int $w, int $h, bool $noise = false): string
    {
        $image = imagecreatetruecolor($w, $h);
        imagefill($image, 0, 0, imagecolorallocate($image, 40, 90, 160));

        if ($noise) {
            static::addNoise($image, $w, $h);
        }

        return static::capture(fn () => imagejpeg($image, null, 100));
    }

    public static function webp(int $w, int $h): string
    {
        $image = imagecreatetruecolor($w, $h);
        imagefill($image, 0, 0, imagecolorallocate($image, 30, 160, 60));

        return static::capture(fn () => imagewebp($image));
    }

    public static function upload(string $name, string $bytes): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    /** A smooth wave with a little grain on every pixel, the same on every run. */
    private static function addNoise(GdImage $image, int $w, int $h): void
    {
        mt_srand($w * 7919 + $h);

        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $base = (int) (128 + 100 * sin($x / 90) * cos($y / 70));
                $red = max(0, min(255, $base + mt_rand(-24, 24)));
                $blue = max(0, min(255, $base + mt_rand(-24, 24)));
                imagesetpixel($image, $x, $y, ($red << 16) | ((255 - $red) << 8) | $blue);
            }
        }

        mt_srand();
    }

    private static function capture(callable $write): string
    {
        ob_start();
        $write();

        return (string) ob_get_clean();
    }
}
