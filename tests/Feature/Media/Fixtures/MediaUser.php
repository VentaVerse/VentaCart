<?php

namespace Tests\Feature\Media\Fixtures;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Per app: each app writes its own version of this fixture.
 *
 *   MediaUser::make(string $name = 'Juan Dela Cruz'): Authenticatable
 *     an admin who may do everything in the library, with that name (the library records it
 *     as who added or moved a file)
 *
 * with() and withPermissions() are the store's own, behind BuildsMediaAccess.
 */
class MediaUser
{
    public static function make(string $name = 'Juan Dela Cruz'): User
    {
        return User::factory()->create(['name' => $name]);
    }

    /**
     * An admin who holds exactly these library abilities (media.view, media.upload, media.edit,
     * media.delete). The store's Media area has two levels, Read and Read/Write, and Read/Write
     * grants upload, edit and delete together; so the group holds the levels the abilities need,
     * and for tests only a Gate::before rule narrows the library's abilities for this one user.
     * The store's own gates are untouched.
     *
     * @param  list<string>  $abilities
     */
    public static function with(array $abilities, string $name = 'Maria Santos'): User
    {
        $abilities = array_values(array_unique($abilities));
        $slugs = [];
        if ($abilities !== []) {
            $slugs[] = 'media.view';
        }
        if (array_intersect($abilities, ['media.upload', 'media.edit', 'media.delete']) !== []) {
            $slugs[] = 'media.edit';
        }

        $user = self::withPermissions($slugs, $name);
        self::narrow($user, $abilities);

        return $user;
    }

    /**
     * An admin whose group holds exactly these admin permission slugs, as they are.
     *
     * @param  list<string>  $slugs
     */
    public static function withPermissions(array $slugs, string $name = 'Maria Santos'): User
    {
        $role = Role::create(['slug' => 'media-'.uniqid(), 'name' => 'Media Tester '.uniqid()]);
        $role->permissions()->sync(collect($slugs)->map(fn (string $slug): int => Permission::firstOrCreate(
            ['slug' => $slug],
            ['name' => $slug, 'group' => strtok($slug, '.')],
        )->id));

        return User::factory()->create(['name' => $name, 'role_id' => $role->id]);
    }

    /** @param  list<string>  $abilities */
    private static function narrow(User $user, array $abilities): void
    {
        $app = app();
        if (! $app->bound('tests.media.grants')) {
            $app->instance('tests.media.grants', new \ArrayObject);
            Gate::before(function ($who, string $ability) use ($app): ?bool {
                $grants = $app->make('tests.media.grants');
                if (! $who instanceof User || ! str_starts_with($ability, 'media.') || ! isset($grants[$who->getKey()])) {
                    return null;
                }

                return in_array($ability, $grants[$who->getKey()], true);
            });
        }
        $app->make('tests.media.grants')[$user->getKey()] = $abilities;
    }
}
