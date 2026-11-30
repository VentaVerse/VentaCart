<?php

namespace Tests\Feature\Media\Fixtures;

use App\Models\User;

/** Admins holding only the media permissions a test names. */
trait BuildsMediaAccess
{
    /** @param  list<string>  $keys */
    protected function userWithKeys(array $keys, string $name = 'Maria Santos', ?string $group = null): User
    {
        return MediaUser::with($keys, $name);
    }
}
