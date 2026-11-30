<?php

namespace Tests\Feature\Media;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Media\Fixtures\BuildsMediaAccess;
use Tests\Feature\Media\Fixtures\ReadsMediaConfig;
use Tests\Feature\Media\Fixtures\Rows;
use Tests\TestCase;

/**
 * The product page's image fields open the shared library: the page prints the library's
 * settings once, its picker buttons are held until the script arrives, and the import from a
 * web address is offered only to an admin who may upload.
 */
class ProductImagePickerTest extends TestCase
{
    use BuildsMediaAccess;
    use ReadsMediaConfig;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** @param  list<string>  $keys */
    private function page(array $keys): string
    {
        $product = Rows::product(['name' => 'Demo Guitar']);

        return $this->actingAs($this->userWithKeys(['products.view', 'products.edit', ...$keys]))
            ->get(route('admin.products.edit', $product->id))
            ->assertOk()
            ->getContent();
    }

    public function test_without_the_upload_permission_there_is_no_import(): void
    {
        $config = $this->mediaConfigIn($this->page(['media.view']));

        $this->assertArrayNotHasKey('import', $config['urls']);
        $this->assertArrayNotHasKey('upload', $config['urls']);
        $this->assertFalse($config['can']['upload']);
        // An admin page loads the UI kit: the library uses the kit's controls.
        $this->assertFalse($config['standalone']);
    }

    public function test_an_uploader_gets_upload_and_import(): void
    {
        $html = $this->page(['media.view', 'media.upload']);
        $config = $this->mediaConfigIn($html);

        $this->assertSame(route('media.upload'), $config['urls']['upload']);
        $this->assertSame(route('media.import'), $config['urls']['import']);
        $this->assertMatchesRegularExpression('~^[A-Za-z0-9]{40}$~', $config['token']);
        // Add images waits for the library's script, as every opener does.
        $this->assertStringContainsString('data-media-pick="photos"', $html);
        $this->assertStringContainsString('data-media-picker="__product_images"', $html);
    }
}
