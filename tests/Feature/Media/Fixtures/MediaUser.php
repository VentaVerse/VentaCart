<?php

namespace Tests\Feature\Media\Fixtures;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;

/**
 * Per app: each app writes its own version of this fixture.
 *
 *   MediaUser::make(string $name = 'Juan Dela Cruz'): Authenticatable
 *     an admin who may do everything in the library, with that name (the library records it
 *     as who added or moved a file)
 *
 * with() is the store's own, behind BuildsMediaAccess::mediaUser().
 */
class MediaUser
{
    public static function make(string $name = 'Juan Dela Cruz'): User
    {
        return User::factory()->create(['name' => $name]);
    }

    /** @param  list<string>  $slugs */
    public static function with(array $slugs, string $name = 'Maria Santos'): User
    {
        $role = Role::firstOrCreate(['slug' => 'media-'.md5(implode(',', $slugs))], ['name' => 'Media Tester']);
        $role->permissions()->sync(collect($slugs)->map(fn (string $slug): int => Permission::firstOrCreate(
            ['slug' => $slug],
            ['name' => $slug, 'group' => strtok($slug, '.')],
        )->id));

        return User::factory()->create(['name' => $name, 'role_id' => $role->id]);
    }
}
