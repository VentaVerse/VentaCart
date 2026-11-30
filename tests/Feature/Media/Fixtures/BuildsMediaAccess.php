<?php

namespace Tests\Feature\Media\Fixtures;

use App\Models\User;

/**
 * Per app: each app writes its own version of this fixture.
 *
 * mediaUser(array $abilities, string $name = 'Maria Santos'): Authenticatable
 *   A signed-in admin who holds exactly these media abilities, by their short names: any of
 *   'view', 'upload', 'edit' and 'delete' (an empty list holds none). The app grants them its
 *   own way (here, a role with the media.* admin permissions).
 */
trait BuildsMediaAccess
{
    /** @param  list<string>  $abilities  view, upload, edit, delete */
    protected function mediaUser(array $abilities, string $name = 'Maria Santos'): User
    {
        return MediaUser::with(array_map(fn (string $ability): string => 'media.'.$ability, $abilities), $name);
    }

    /** Admin permission slugs as they are, for the store's own tests. @param  list<string>  $keys */
    protected function userWithKeys(array $keys, string $name = 'Maria Santos', ?string $group = null): User
    {
        return MediaUser::with($keys, $name);
    }
}
