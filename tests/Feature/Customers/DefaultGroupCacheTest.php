<?php

namespace Tests\Feature\Customers;

use App\Models\CustomerGroup;
use App\Support\Customers\CustomerGroups;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** The cached default group follows every change the group writer makes. */
class DefaultGroupCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_making_another_group_the_default_refreshes_the_cached_id(): void
    {
        $writer = app(CustomerGroups::class);
        $default = $writer->defaultId() ?? $writer->create(['name' => 'Default', 'is_default' => true])->id;
        $this->assertSame($default, (int) CustomerGroup::defaultId());

        $resellers = $writer->create(['name' => 'Resellers']);
        $writer->makeDefault($resellers);

        $this->assertSame($resellers->id, (int) CustomerGroup::defaultId());
        $this->assertSame($resellers->id, (int) CustomerGroup::effectiveId(null));
    }

    public function test_every_change_forgets_the_cached_id(): void
    {
        $writer = app(CustomerGroups::class);
        $writer->defaultId() ?? $writer->create(['name' => 'Default', 'is_default' => true]);
        $group = $writer->create(['name' => 'Resellers']);

        foreach ([
            fn () => $writer->update($group, ['name' => 'Wholesale']),
            fn () => $writer->create(['name' => 'Retail']),
            fn () => $writer->delete($group),
        ] as $change) {
            Cache::put(CustomerGroup::DEFAULT_ID_CACHE_KEY, 999999, 3600);
            $change();
            $this->assertFalse(Cache::has(CustomerGroup::DEFAULT_ID_CACHE_KEY));
        }
    }
}
