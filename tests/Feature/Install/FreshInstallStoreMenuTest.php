<?php

namespace Tests\Feature\Install;

use App\Models\Category;
use App\Models\Store;
use Database\Seeders\ThemeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * A store with categories and nothing in its menu has no way to browse it,
 * so seeding switches its top-level categories on for the store menu, up to
 * six, and leaves a store that chose its own menu alone.
 */
class FreshInstallStoreMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Store::firstOrCreate(['code' => 'test'], ['name' => 'Demo Store']);
    }

    private function category(string $name, ?int $parent = null, int $sort = 0): Category
    {
        return Category::create([
            'store_id' => 1, 'parent_id' => $parent, 'name' => $name,
            'slug' => \Illuminate\Support\Str::slug($name), 'sort_order' => $sort, 'is_active' => true,
        ]);
    }

    public function test_seeding_switches_on_up_to_six_top_level_categories(): void
    {
        foreach (range(1, 8) as $n) {
            $top = $this->category('Department ' . $n, null, $n);
        }
        $this->category('Child', $top->id);

        $this->seed(ThemeSeeder::class);

        $this->assertSame(
            ['Department 1', 'Department 2', 'Department 3', 'Department 4', 'Department 5', 'Department 6'],
            Category::where('show_in_menu', true)->orderBy('sort_order')->pluck('name')->all()
        );
    }

    public function test_seeding_again_keeps_the_menu_the_store_chose(): void
    {
        $this->category('Phones', null, 1);
        $this->category('Tablets', null, 2)->update(['show_in_menu' => true]);

        $this->seed(ThemeSeeder::class);

        $this->assertSame(['Tablets'], Category::where('show_in_menu', true)->pluck('name')->all());
    }
}
