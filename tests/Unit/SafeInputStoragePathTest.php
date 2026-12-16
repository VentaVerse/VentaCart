<?php

namespace Tests\Unit;

use App\Support\SafeInput;
use PHPUnit\Framework\TestCase;

/** A stored path keeps every name the media library gives a file, and nothing that leaves the disk or breaks out of markup. */
class SafeInputStoragePathTest extends TestCase
{
    public function test_names_the_media_library_keeps_are_paths(): void
    {
        foreach (['media/a/photo (1).png', "media/a/it's here.jpg", 'media/a/Red, blue & green_2.webp', 'media/a/Café.jpg'] as $path) {
            $this->assertSame($path, SafeInput::storagePath($path));
        }
    }

    public function test_paths_that_leave_the_disk_or_break_markup_are_refused(): void
    {
        foreach (['/etc/a.png', 'media/../a.png', 'https://example.com/a.png', 'media/a".png', 'media/<a>.png', 'media\\a.png', "media/a\n.png", ''] as $path) {
            $this->assertSame('', SafeInput::storagePath($path));
        }
    }
}
