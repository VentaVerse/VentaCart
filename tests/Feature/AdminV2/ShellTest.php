<?php

namespace Tests\Feature\AdminV2;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_frame_renders_nav_groups_theme_boot_and_toasts(): void
    {
        $this->actingAs(User::factory()->create());

        $html = (string) $this->blade('<x-admin.page title="Test">Hello content</x-admin.page>');

        // The page sits in the UI kit's frame, its content straight in the
        // kit's region.
        $this->assertStringContainsString('<div class="shell" data-shell>', $html);
        $this->assertStringContainsString('Hello content', $html);
        $this->assertStringNotContainsString('class="v-admin"', $html);
        $this->assertStringContainsString('x-data="vPalette(', $html);
        $this->assertStringContainsString('<span class="nav__label">Catalog</span>', $html); // nav group
        $this->assertStringContainsString('var key = "vTheme"', $html);                       // theme boot
        $this->assertStringContainsString('id="admin-toasts"', $html);                        // toasts
        $this->assertStringContainsString('<title>Test</title>', $html);
        $this->assertStringContainsString('<h1 class="phead__title">Test</h1>', $html);
    }

    public function test_the_page_frame_can_leave_the_header_to_the_page(): void
    {
        $this->actingAs(User::factory()->create());

        $html = (string) $this->blade('<x-admin.page title="Test" :header="false">Hello content</x-admin.page>');

        $this->assertStringContainsString('<title>Test</title>', $html);
        $this->assertStringNotContainsString('class="phead"', $html);
    }
}
