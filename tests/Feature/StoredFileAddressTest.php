<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * A stored file's name may hold spaces, &, #, % or ?. Its address must have each part encoded, or
 * the picture breaks, so every address is made by storage_url() or the media classes.
 */
class StoredFileAddressTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_part_of_the_path_is_encoded(): void
    {
        $encoded = '/storage/Sale%20%26%20more/50%25%20%231%3F.jpg';

        $this->assertSame($encoded, storage_url('Sale & more/50% #1?.jpg'));
        $this->assertSame(rtrim(config('app.url'), '/') . $encoded, url(storage_url('Sale & more/50% #1?.jpg')));
        $this->assertSame(rtrim(config('app.url'), '/') . $encoded, asset(storage_url('Sale & more/50% #1?.jpg')));
    }

    public function test_the_store_logo_in_an_email_is_encoded(): void
    {
        Setting::updateOrCreate(['group' => 'identity', 'key' => 'logo'], ['value' => 'logos/Sale & more #1.png']);

        $html = view('emails.template', ['body' => '<p>Hello</p>', 'subject' => 'Hello'])->render();

        $this->assertStringContainsString('/storage/logos/Sale%20%26%20more%20%231.png', $html);
    }

    public function test_no_code_joins_a_stored_path_into_an_address_by_hand(): void
    {
        $found = [];
        $files = Finder::create()->files()->name('*.php')->in([app_path(), base_path('extensions'), resource_path('views')])->exclude(['tests', 'vendor']);
        foreach ($files as $file) {
            if (preg_match('#(asset|url)\(\s*[\'"]/?storage/|Storage::url\(|disk\([^)]*\)->url\(#', $file->getContents())) {
                $found[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $found, 'Use storage_url() for a stored file\'s address.');
    }
}
