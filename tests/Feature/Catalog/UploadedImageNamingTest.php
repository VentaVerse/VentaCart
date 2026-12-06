<?php

namespace Tests\Feature\Catalog;

use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * An uploaded image is named by what its bytes are, never by the name the
 * browser sent. The public disk is served by the web server, so a file that
 * keeps a client-chosen ending such as .php, .pht or .html could be run as
 * code or rendered as a page on the store's own domain.
 *
 * Real uploaded files are used rather than fakes, because a fake reports its
 * content type from its name, which is exactly what must not be trusted.
 */
class UploadedImageNamingTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = Store::firstOrCreate(['code' => 'demo'], ['name' => 'Demo Store']);
        Storage::fake('public');
        // No folder is fixed, so the one uploads go to must exist first.
        Storage::disk('public')->makeDirectory('media/products');
        $this->actingAs(User::factory()->create());
    }

    private function upload(string $name, string $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, $bytes);

        return new UploadedFile($path, $name, null, null, true);
    }

    private function jpeg(): string
    {
        ob_start();
        imagejpeg(imagecreatetruecolor(40, 40));

        return (string) ob_get_clean();
    }

    private function png(): string
    {
        ob_start();
        imagepng(imagecreatetruecolor(40, 40));

        return (string) ob_get_clean();
    }

    private function assertNamedAsImage(string $path, string $extension): void
    {
        $this->assertSame($extension, pathinfo($path, PATHINFO_EXTENSION), $path);
        Storage::disk('public')->assertExists($path);
    }

    private function assertNothingStoredEndingIn(string ...$endings): void
    {
        foreach (Storage::disk('public')->allFiles() as $file) {
            foreach ($endings as $ending) {
                $this->assertStringEndsNotWith('.' . $ending, $file);
            }
        }
    }

    // ------------------------------------------------------------ media library

    public function test_media_library_names_an_image_by_its_content_whatever_it_was_called(): void
    {
        foreach (['shell.php', 'shell.html', 'shell.pht', 'shell.php.jpg'] as $name) {
            $path = $this->post(route('media.upload'), [
                'files' => [$this->upload($name, $this->jpeg())],
                'folder' => 'media/products',
            ], ['Accept' => 'application/json'])->assertOk()->json('files.0.path');

            $this->assertNamedAsImage($path, 'jpg');
        }

        $this->assertNothingStoredEndingIn('php', 'html', 'pht');
        foreach (Storage::disk('public')->allFiles() as $file) {
            $this->assertStringNotContainsString('.php', $file);
        }
    }

    public function test_media_library_refuses_a_file_that_is_not_an_image(): void
    {
        $this->post(route('media.upload'), [
            'files' => [$this->upload('photo.jpg', '<?php echo 1;')],
            'folder' => 'media/products',
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_media_library_still_keeps_a_normal_png(): void
    {
        $path = $this->post(route('media.upload'), [
            'files' => [$this->upload('Red Pedal.png', $this->png())],
            'folder' => 'media/products',
        ], ['Accept' => 'application/json'])->assertOk()->json('files.0.path');

        $this->assertNamedAsImage($path, 'png');
        $this->assertSame('Red Pedal.png', basename($path));
    }

    // ------------------------------------------------------------ store identity

    public function test_logo_named_shell_php_is_stored_by_its_content(): void
    {
        $this->post(route('admin.settings.identity.update'), [
            'site_name' => 'Demo Store',
            'logo' => $this->upload('shell.php', $this->pngOfSize(480, 120)),
        ])->assertSessionHasNoErrors();

        $path = (string) Setting::where('group', 'identity')->where('key', 'logo')->value('value');
        $this->assertNamedAsImage($path, 'png');
        $this->assertNothingStoredEndingIn('php');
    }

    private function pngOfSize(int $width, int $height): string
    {
        ob_start();
        imagepng(imagecreatetruecolor($width, $height));

        return (string) ob_get_clean();
    }
}
