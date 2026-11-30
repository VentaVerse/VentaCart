<?php

namespace App\Support\MediaAdapters;

use App\Services\ThemeService;
use App\Support\ImageRenditions;
use App\Support\Media\Events\MediaDeleted;
use App\Support\Media\Events\MediaMoved;
use App\Support\Media\Events\MediaUploaded;
use App\Support\Media\MediaPath;

/**
 * Keeps what the storefront derives from library files in step with the library: the smaller
 * copies a page draws (ImageRenditions) and the cached settings and menus that hold paths.
 * The library fires its events after the commit, so a refused write changes none of these.
 */
class KeepStorefrontCopiesInStep
{
    /** A new picture gets its smaller copies made after the response. */
    public function uploaded(MediaUploaded $event): void
    {
        foreach ($event->paths as $path) {
            ImageRenditions::queue($path);
        }
    }

    /**
     * Copies are kept by path, so a moved picture makes its own again the next time it is
     * shown, and the old ones go. Settings and menus are cached as the storefront reads them,
     * and a move may have rewritten paths in them.
     */
    public function moved(MediaMoved $event): void
    {
        $disk = MediaPath::disk();
        foreach ($event->moves as $from => $to) {
            $from = (string) $from;
            if ($disk->directoryExists($to)) {
                foreach ($disk->allFiles($to) as $file) {
                    ImageRenditions::forget($from.substr($file, strlen($to)));
                }
            } else {
                ImageRenditions::forget($from);
            }
        }

        app(ThemeService::class)->clearCache();
    }

    public function deleted(MediaDeleted $event): void
    {
        foreach ($event->paths as $path) {
            ImageRenditions::forget($path);
        }
    }
}
