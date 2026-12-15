<?php

namespace App\Http\Controllers;

use App\Support\Images\ImageSizes;
use App\Support\Media\MediaCache;
use App\Support\Media\MediaPath;
use App\Support\Media\MediaUrl;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes a sized copy the first time its address is asked for. The web server serves a copy
 * that exists, so a request only reaches here when it is missing: never made yet, or the
 * cache folder was deleted. Only the sizes the store uses are made.
 */
class ImageCacheController extends Controller
{
    /** The extensions an original may have, tried in this order. */
    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'JPG', 'JPEG', 'PNG', 'WEBP', 'GIF'];

    public function __invoke(string $path, MediaCache $cache): Response
    {
        $sized = str_contains($path, '\\') ? null : MediaCache::parseSized(MediaPath::cacheDir().'/'.$path);
        if ($sized === null || ! ImageSizes::allows($sized['width'], $sized['height'], $sized['crop'])
            || str_starts_with($sized['stem'].'/', MediaPath::cacheDir().'/')) {
            abort(404);
        }

        $source = $this->original($sized['stem']);
        if ($source === null) {
            abort(404);
        }

        $copy = $cache->sized($source, $sized['width'], $sized['height'], $sized['crop']);
        if ($copy === null) {
            // A picture too large to copy here still shows, as it is.
            return redirect()->to((string) MediaUrl::for($source))->setPublic()->setMaxAge(300);
        }

        return response()->file(MediaPath::disk()->path($copy), [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'public, max-age=2592000',
        ]);
    }

    private function original(string $stem): ?string
    {
        $disk = MediaPath::disk();
        foreach (self::EXTENSIONS as $extension) {
            $candidate = MediaPath::readable($stem.'.'.$extension);
            if ($candidate !== null && $disk->fileExists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
