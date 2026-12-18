<?php

namespace Tests\Feature\Admin\Permissions;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\PermissionRefusal;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Changing your own password is a root of its own, Change own password. The rest of the profile
 * stays open to every signed-in admin.
 */
class OwnPasswordTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    /** @param  list<string>  $slugs */
    private function member(array $slugs): User
    {
        $role = Role::create(['slug' => 'demo-' . uniqid(), 'name' => 'Demo ' . uniqid()]);
        $role->permissions()->sync(Permission::whereIn('slug', $slugs)->pluck('id'));

        return User::factory()->create(['role_id' => $role->id, 'password' => Hash::make('old-password')]);
    }

    private function change(): \Illuminate\Testing\TestResponse
    {
        return $this->from(route('admin.profile.edit'))->put(route('password.update'), [
            'current_password' => 'old-password',
            'password' => 'New-password-123',
            'password_confirmation' => 'New-password-123',
        ]);
    }

    public function test_without_the_root_the_form_is_gone_and_the_change_is_refused(): void
    {
        $user = $this->member(['dashboard.view']);
        $this->actingAs($user);

        $this->get(route('admin.profile.edit'))->assertOk()
            ->assertDontSee('profile-password-form', false)
            ->assertDontSee('data-open="account-password"', false);

        $this->change()->assertRedirect(route('admin.profile.edit'))
            ->assertSessionHas('error', PermissionRefusal::MESSAGE)
            ->assertSessionMissing('_old_input.password');
        $this->assertTrue(Hash::check('old-password', $user->fresh()->password));
    }

    public function test_with_read_write_the_admin_changes_their_own_password(): void
    {
        $user = $this->member(['own-password.view', 'own-password.edit']);
        $this->actingAs($user);

        $this->get(route('admin.profile.edit'))->assertOk()->assertSee('profile-password-form', false);
        $this->change()->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertTrue(Hash::check('New-password-123', $user->fresh()->password));
    }

    public function test_without_read_write_the_email_a_reset_link_goes_to_cannot_change(): void
    {
        $user = $this->member(['own-password.view']);
        $this->actingAs($user);

        $this->from(route('admin.profile.edit'))->patch(route('admin.profile.update'), [
            'name' => 'Maria Santos', 'email' => 'other@example.com',
        ])->assertRedirect(route('admin.profile.edit'))->assertSessionHas('error', PermissionRefusal::MESSAGE);
        $this->assertNotSame('other@example.com', $user->fresh()->email);

        // The name alone still saves.
        $this->flushSession();
        $this->patch(route('admin.profile.update'), ['name' => 'Maria Santos', 'email' => $user->fresh()->email])
            ->assertSessionMissing('error');
        $this->assertSame('Maria Santos', $user->fresh()->name);
    }

    public function test_a_reset_link_is_neither_sent_nor_honored_without_it_and_the_answer_reveals_nothing(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $held = $this->member(['dashboard.view']);
        $allowed = $this->member(['own-password.view', 'own-password.edit']);

        $answers = [];
        foreach ([$held->email, $allowed->email, 'nobody@example.com'] as $email) {
            $response = $this->post(route('password.email'), ['email' => $email]);
            $answers[] = [$response->status(), session('status'), session('errors')?->all()];
            $this->flushSession();
        }
        $this->assertCount(1, array_unique(array_map('serialize', $answers)), 'Every address gets the same answer.');
        \Illuminate\Support\Facades\Notification::assertNotSentTo($held, \Illuminate\Auth\Notifications\ResetPassword::class);
        \Illuminate\Support\Facades\Notification::assertSentTo($allowed, \Illuminate\Auth\Notifications\ResetPassword::class);

        // A link made before the group changed is refused like a stale one.
        $token = \Illuminate\Support\Facades\Password::broker()->createToken($held);
        $this->post(route('password.store'), [
            'token' => $token, 'email' => $held->email,
            'password' => 'New-password-123', 'password_confirmation' => 'New-password-123',
        ])->assertSessionHasErrors(['email' => __(\Illuminate\Support\Facades\Password::INVALID_TOKEN)]);
        $this->assertTrue(Hash::check('old-password', $held->fresh()->password));
    }

    public function test_under_and_over_each_limit_every_address_gets_the_same_answer(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $held = $this->member(['dashboard.view']);
        $allowed = $this->member(['own-password.view', 'own-password.edit']);
        $emails = [$held->email, $allowed->email, 'nobody@example.com'];

        $answer = function (string $email, string $ip): array {
            $response = $this->withServerVariables(['REMOTE_ADDR' => $ip])->post(route('password.email'), ['email' => $email]);
            $out = [$response->status(), session('status'), session('errors')?->all()];
            $this->flushSession();

            return $out;
        };
        $same = fn (array $answers, string $why) => $this->assertCount(1, array_unique(array_map('serialize', $answers)), $why);
        $sent = [302, __(\Illuminate\Support\Facades\Password::RESET_LINK_SENT), null];

        // The first ask and a repeat inside a minute (over the per-address limit: nothing more
        // is sent) answer as sent, for all three kinds of address.
        foreach (['first' => '192.0.2.10', 'repeat' => '192.0.2.10'] as $round => $ip) {
            $answers = array_map(fn (string $email) => $answer($email, $ip), $emails);
            $same($answers, "{$round}: every address gets the same answer");
            $this->assertSame($sent, $answers[0], $round);
        }
        \Illuminate\Support\Facades\Notification::assertSentToTimes($allowed, \Illuminate\Auth\Notifications\ResetPassword::class, 1);
        \Illuminate\Support\Facades\Notification::assertNotSentTo($held, \Illuminate\Auth\Notifications\ResetPassword::class);

        // A caller over its own limit gets the throttle answer, the same whatever address it types.
        for ($i = 0; $i < 10; $i++) {
            $answer("someone{$i}@example.com", '192.0.2.20');
        }
        $over = array_map(fn (string $email) => $answer($email, '192.0.2.20'), $emails);
        $same($over, 'over the caller limit: every address gets the same answer');
        $this->assertSame([__(\Illuminate\Support\Facades\Password::RESET_THROTTLED)], $over[0][2]);
    }

    public function test_requests_from_others_never_lock_an_owner_out_of_a_link(): void
    {
        \Illuminate\Support\Facades\Notification::fake();
        $allowed = $this->member(['own-password.view', 'own-password.edit']);

        for ($i = 0; $i < 30; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.' . (50 + $i)])->post(route('password.email'), ['email' => $allowed->email]);
        }
        $this->travel(2)->minutes();
        \Illuminate\Support\Facades\Notification::fake();

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])->post(route('password.email'), ['email' => $allowed->email])
            ->assertSessionHas('status', __(\Illuminate\Support\Facades\Password::RESET_LINK_SENT));
        \Illuminate\Support\Facades\Notification::assertSentTo($allowed, \Illuminate\Auth\Notifications\ResetPassword::class);
    }

    public function test_the_shipped_groups_hold_it(): void
    {
        foreach (['store-manager', 'staff'] as $slug) {
            $this->assertContains('own-password.edit', Role::where('slug', $slug)->first()->permissions()->pluck('slug')->all(), $slug);
        }
    }
}
