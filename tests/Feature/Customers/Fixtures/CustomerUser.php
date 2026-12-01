<?php

namespace Tests\Feature\Customers\Fixtures;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;

/**
 * Per app: each app writes its own version of this fixture.
 *
 *   CustomerUser::make(string $name = 'Juan Dela Cruz'): Authenticatable
 *     an admin holding all four abilities: customers.view, customers.edit,
 *     customer-groups.view and customer-groups.edit
 *
 * with() is the store's own, behind BuildsCustomerAccess::customerUser().
 */
class CustomerUser
{
    public const ABILITIES = ['customers.view', 'customers.edit', 'customer-groups.view', 'customer-groups.edit'];

    public static function make(string $name = 'Juan Dela Cruz'): User
    {
        return self::with(self::ABILITIES, $name);
    }

    /**
     * An admin whose role holds the permissions behind each ability: the view permission for a
     * view, and every write permission of the area (create, edit and delete) for an edit, since
     * the admin routes ask the exact permission of each request.
     *
     * @param  list<string>  $abilities
     */
    public static function with(array $abilities, string $name = 'Maria Santos'): User
    {
        $slugs = collect($abilities)->flatMap(fn (string $ability): array => str_ends_with($ability, '.edit')
            ? array_map(fn (string $action): string => strtok($ability, '.').'.'.$action, ['create', 'edit', 'delete'])
            : [$ability]);

        $role = Role::firstOrCreate(['slug' => 'customers-'.md5(implode(',', $abilities))], ['name' => 'Customers Tester']);
        $role->permissions()->sync($slugs->map(fn (string $slug): int => Permission::firstOrCreate(
            ['slug' => $slug],
            ['name' => $slug, 'group' => strtok($slug, '.')],
        )->id));

        return User::factory()->create(['name' => $name, 'role_id' => $role->id]);
    }
}
