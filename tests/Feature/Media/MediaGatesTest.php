<?php

namespace Tests\Feature\Media;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\Feature\Media\Fixtures\BuildsMediaAccess;
use Tests\Feature\Media\Fixtures\MediaUser;
use Tests\TestCase;

/** The library authorizes only through these Gate abilities, each granted by the admin permission of the same slug. */
class MediaGatesTest extends TestCase
{
    use BuildsMediaAccess;
    use RefreshDatabase;

    private const KEYS = ['media.view', 'media.upload', 'media.edit', 'media.delete'];

    public function test_media_abilities_follow_the_admin_permissions(): void
    {
        $nobody = $this->userWithKeys([], 'Pedro Reyes');
        $staff = $this->userWithKeys(['media.view', 'media.upload']);
        $super = MediaUser::make();

        foreach (self::KEYS as $key) {
            $this->assertTrue(Gate::has($key), $key.' is defined');
            $this->assertFalse(Gate::forUser($nobody)->allows($key), $key.' without a permission');
            $this->assertFalse(Gate::forUser(null)->allows($key), $key.' for a guest');
            $this->assertTrue(Gate::forUser($super)->allows($key), $key.' for a super admin');
        }

        $this->assertTrue(Gate::forUser($staff)->allows('media.view'));
        $this->assertTrue(Gate::forUser($staff)->allows('media.upload'));
        $this->assertFalse(Gate::forUser($staff)->allows('media.edit'));
        $this->assertFalse(Gate::forUser($staff)->allows('media.delete'));
    }

    public function test_the_old_create_permission_grants_nothing(): void
    {
        $old = $this->userWithKeys(['media.view', 'media.create']);

        $this->assertFalse(Gate::forUser($old)->allows('media.upload'));
        $this->assertFalse(Gate::forUser($old)->allows('media.edit'));
    }
}
