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

    /**
     * A JPEG carrying what a phone writes into one: EXIF with a turned orientation and a GPS
     * position, a colour profile, IPTC and a comment naming the device.
     */
    public static function jpegWithMetadata(int $w = 8, int $h = 6, int $orientation = 6): string
    {
        // Big-endian TIFF: IFD0 at 8 with Orientation and a GPS pointer, the GPS IFD after it.
        $gpsAt = 8 + 2 + 2 * 12 + 4;
        $tiff = 'MM'.pack('n', 42).pack('N', 8)
            .pack('n', 2)
            .pack('nnN', 0x0112, 3, 1).pack('nn', $orientation, 0)
            .pack('nnNN', 0x8825, 4, 1, $gpsAt)
            .pack('N', 0)
            .pack('n', 1)
            .pack('nnN', 0x0001, 2, 2).'N'."\0\0\0"
            .pack('N', 0);
        $segment = fn (int $marker, string $payload): string => "\xFF".chr($marker).pack('n', 2 + strlen($payload)).$payload;

        $plain = static::jpeg($w, $h);
        $extra = $segment(0xE1, "Exif\0\0".$tiff)
            .$segment(0xE2, "ICC_PROFILE\0\x01\x01".'demo-profile')
            .$segment(0xED, "Photoshop 3.0\0".'8BIM demo caption')
            .$segment(0xFE, 'DemoCam serial DEMO-001');

        return "\xFF\xD8".$extra.substr($plain, 2);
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
