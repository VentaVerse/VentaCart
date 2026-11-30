<?php

namespace Tests\Feature\AdminV2;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_shell_renders_nav_groups_theme_boot_and_toasts(): void
    {
        $this->actingAs(User::factory()->create());

        $html = (string) $this->blade('<x-admin.shell title="Test">Hello content</x-admin.shell>');

        // The page sits in the UI kit's frame, its content in the wrapper
        // its own stylesheets are scoped to.
        $this->assertStringContainsString('<div class="shell" data-shell>', $html);
        $this->assertStringContainsString('<div class="v-admin" x-data data-confirm-own>', $html);
        $this->assertStringContainsString('Hello content', $html);
        $this->assertStringContainsString('<span class="nav__label">Catalog</span>', $html); // nav group
        $this->assertStringContainsString('var key = "vTheme"', $html);                       // theme boot
        $this->assertStringContainsString('id="admin-toasts"', $html);                        // toasts
        $this->assertStringContainsString('<title>Test: ', $html);
    }

    // The x-admin.page primitive retired with the v2 layer; the v
    // pages carry their own head band (v-head / v-day__head).
}
