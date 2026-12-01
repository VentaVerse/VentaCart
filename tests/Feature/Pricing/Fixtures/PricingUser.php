<?php

namespace Tests\Feature\Pricing\Fixtures;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;

/**
 * Per app: each app writes its own version of this fixture.
 *
 *   PricingUser::make(string $name = 'Juan Dela Cruz'): Authenticatable
 *     an admin holding products.create and products.edit
 *
 * with() is the store's own, behind BuildsPricingAccess::pricingUser().
 */
class PricingUser
{
    public const ABILITIES = ['products.create', 'products.edit'];

    public static function make(string $name = 'Juan Dela Cruz'): User
    {
        return self::with(self::ABILITIES, $name);
    }

    /**
     * An admin whose role holds exactly these permissions, plus products.view so the product
     * page opens for them.
     *
     * @param  list<string>  $abilities
     */
    public static function with(array $abilities, string $name = 'Maria Santos'): User
    {
        $slugs = array_values(array_unique(['products.view', ...$abilities]));

        $role = Role::firstOrCreate(['slug' => 'pricing-'.md5(implode(',', $slugs))], ['name' => 'Pricing Tester']);
        $role->permissions()->sync(array_map(fn (string $slug): int => Permission::firstOrCreate(
            ['slug' => $slug],
            ['name' => $slug, 'group' => strtok($slug, '.')],
        )->id, $slugs));

        return User::factory()->create(['name' => $name, 'role_id' => $role->id]);
    }
}
