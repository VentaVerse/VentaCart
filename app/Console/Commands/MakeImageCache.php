<?php

namespace App\Console\Commands;

use App\Support\Images\ImageSizes;
use App\Support\Media\MediaCache;
use App\Support\Media\MediaPath;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Makes the sized copies pages show ahead of time, after an import, a size change or a
 * deleted cache folder. Pages make any copy that is missing on their own; this only saves
 * the first visitors the wait.
 */
class MakeImageCache extends Command
{
    protected $signature = 'media:cache
        {--widths : Also make every picture in the library at each width, for banners and slides}';

    protected $description = 'Make the sized picture copies pages show';

    /** Extensions a copy is made of. */
    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    public function handle(MediaCache $cache): int
    {
        $made = $failed = 0;
        $sizes = [];
        foreach (ImageSizes::boxes() as $box) {
            foreach ([1, 2] as $times) {
                $sizes[$box['width'] * $times.'x'.$box['height'] * $times.($box['crop'] ? 'c' : '')] = [$box['width'] * $times, $box['height'] * $times, $box['crop']];
            }
        }

        foreach ($this->productPictures() as $path) {
            foreach ($sizes as [$width, $height, $crop]) {
                $cache->sized($path, $width, $height, $crop) === null ? $failed++ : $made++;
            }
        }

        if ($this->option('widths')) {
            foreach ($this->libraryPictures() as $path) {
                foreach (ImageSizes::widths() as $width) {
                    $cache->sized($path, $width) === null ? $failed++ : $made++;
                }
            }
        }

        $this->info("{$made} copies ready.".($failed > 0 ? " {$failed} could not be made; those pictures show as they are." : ''));

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function productPictures(): array
    {
        $paths = DB::table('products')->whereNotNull('image')->pluck('image')
            ->merge(DB::table('product_images')->pluck('path'))
            ->merge(DB::table('product_variants')->whereNotNull('image')->pluck('image'));

        return $paths->map(fn ($path) => (string) $path)
            ->filter(fn (string $path) => $this->copyable($path) && MediaPath::disk()->fileExists($path))
            ->unique()->values()->all();
    }

    /** @return list<string> */
    private function libraryPictures(): array
    {
        $disk = MediaPath::disk();
        $root = MediaPath::root();
        if (! $disk->directoryExists($root)) {
            return [];
        }

        return array_values(array_filter($disk->allFiles($root), fn (string $path) => $this->copyable($path)));
    }

    private function copyable(string $path): bool
    {
        return $path !== '' && MediaPath::readable($path) !== null
            && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EXTENSIONS, true);
    }
}
