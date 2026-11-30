<?php

namespace App\Support\Media;

/**
 * Takes the metadata a camera or phone writes into a JPEG out of it, losslessly, before the
 * library stores it: every file in the library is public, and EXIF can carry where a photo
 * was taken, the device and its owner. The picture data is copied byte for byte; only the
 * header segments go.
 *
 * Dropped: APP1 (EXIF and XMP), APP13 (IPTC) and comments. Kept: everything else, the colour
 * profile (APP2) among them. A photo whose EXIF says it is turned keeps a minimal EXIF block
 * holding only that orientation, so it still shows the right way up.
 */
final class JpegMetadata
{
    private const SOI = "\xFF\xD8";

    /** APP1, APP13 and COM. */
    private const DROPPED = [0xE1, 0xED, 0xFE];

    /** The bytes without that metadata, or the bytes as given when they are not a JPEG this can read. */
    public static function strip(string $bytes): string
    {
        if (! str_starts_with($bytes, self::SOI)) {
            return $bytes;
        }

        $kept = [];
        $orientation = 1;
        $at = 2;
        $length = strlen($bytes);
        while ($at + 4 <= $length) {
            if ($bytes[$at] !== "\xFF") {
                return $bytes;
            }
            $marker = ord($bytes[$at + 1]);
            if ($marker === 0xFF) {
                // A fill byte before a marker.
                $at++;

                continue;
            }
            if ($marker === 0xDA || $marker === 0xD9) {
                // Start of scan (or an image with none): the rest is picture data, copied whole.
                break;
            }
            $size = unpack('n', substr($bytes, $at + 2, 2))[1];
            if ($size < 2 || $at + 2 + $size > $length) {
                return $bytes;
            }
            $segment = substr($bytes, $at, 2 + $size);
            if ($marker === 0xE1 && str_starts_with(substr($segment, 4), "Exif\0\0")) {
                $orientation = self::orientation(substr($segment, 10)) ?? $orientation;
            }
            if (! in_array($marker, self::DROPPED, true)) {
                $kept[] = $segment;
            }
            $at += 2 + $size;
        }

        $exif = $orientation === 1 ? '' : self::orientationSegment($orientation);
        // A JFIF header must stay first, so the orientation goes right after it.
        if ($exif !== '' && $kept !== [] && ord($kept[0][1]) === 0xE0) {
            array_splice($kept, 1, 0, [$exif]);
        } elseif ($exif !== '') {
            array_unshift($kept, $exif);
        }

        return self::SOI.implode('', $kept).substr($bytes, $at);
    }

    /** The orientation tag (0x0112) of a TIFF block, 1 to 8, or null. */
    private static function orientation(string $tiff): ?int
    {
        $order = substr($tiff, 0, 2);
        if ($order !== 'II' && $order !== 'MM' || strlen($tiff) < 8) {
            return null;
        }
        $short = $order === 'II' ? 'v' : 'n';
        $long = $order === 'II' ? 'V' : 'N';
        $ifd = unpack($long, substr($tiff, 4, 4))[1];
        if ($ifd + 2 > strlen($tiff)) {
            return null;
        }
        $count = unpack($short, substr($tiff, $ifd, 2))[1];
        for ($i = 0; $i < $count; $i++) {
            $entry = $ifd + 2 + $i * 12;
            if ($entry + 12 > strlen($tiff)) {
                return null;
            }
            if (unpack($short, substr($tiff, $entry, 2))[1] === 0x0112) {
                $value = unpack($short, substr($tiff, $entry + 8, 2))[1];

                return $value >= 1 && $value <= 8 ? $value : null;
            }
        }

        return null;
    }

    /** An APP1 EXIF segment holding one tag, the orientation. */
    private static function orientationSegment(int $orientation): string
    {
        $tiff = 'MM'.pack('n', 42).pack('N', 8)
            .pack('n', 1)
            .pack('n', 0x0112).pack('n', 3).pack('N', 1).pack('n', $orientation).pack('n', 0)
            .pack('N', 0);
        $payload = "Exif\0\0".$tiff;

        return "\xFF\xE1".pack('n', 2 + strlen($payload)).$payload;
    }
}
