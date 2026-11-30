<?php

namespace Tests\Feature\AdminV2;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The admin's light, dark and system theme: the kit layout's boot script
 * sets it before the first paint, kept under the admin's own storage key so
 * a choice made on any admin page holds on every other.
 */
class ThemeTest extends TestCase
{
    use RefreshDatabase;

    public function test_theme_boot_sets_data_theme_before_paint(): void
    {
        $html = (string) $this->blade('<x-layouts::admin title="T">Body</x-layouts::admin>');

        $this->assertStringContainsString('var key = "vTheme"', $html);
        $this->assertStringContainsString("root.setAttribute('data-theme'", $html);
        $this->assertStringContainsString('prefers-color-scheme', $html);
        // The boot runs in <head>, ahead of the stylesheets.
        $this->assertLessThan(strpos($html, '</head>'), strpos($html, 'var key = "vTheme"'));
    }

    public function test_theme_toggle_offers_three_states(): void
    {
        $html = (string) $this->blade('<x-layouts::admin title="T">Body</x-layouts::admin>');

        foreach (['light', 'dark', 'system'] as $mode) {
            $this->assertStringContainsString('data-theme-set="' . $mode . '"', $html);
        }
    }
}
