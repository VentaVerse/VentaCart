<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get(route('admin.profile.edit'));

        $response->assertOk();
    }

    public function test_profile_page_is_a_kit_page_with_its_three_sections(): void
    {
        $user = User::factory()->create(['name' => 'Maria Santos', 'email' => 'maria@example.com']);

        $html = $this->actingAs($user)->get(route('admin.profile.edit'))->assertOk()->getContent();

        $this->assertStringContainsString('<h1 class="phead__title">My profile</h1>', $html);
        $this->assertStringNotContainsString('v-ui v-embed', $html);

        // Profile: its own form, saving beside its fields.
        $this->assertMatchesRegularExpression('~<form[^>]*id="profile-form"[^>]*action="' . preg_quote(route('admin.profile.update'), '~') . '"[^>]*data-save-mode="beside"~', $html);
        $this->assertStringContainsString('value="Maria Santos"', $html);
        $this->assertStringContainsString('value="maria@example.com"', $html);

        // Password: the same endpoint as the account menu's dialog, under ids of its own.
        $this->assertMatchesRegularExpression('~<form[^>]*id="profile-password-form"[^>]*action="' . preg_quote(route('password.update'), '~') . '"[^>]*data-save-mode="beside"~', $html);
        $this->assertStringContainsString('id="profile-current-password"', $html);
        $this->assertStringContainsString('id="profile-new-password"', $html);
        $this->assertStringContainsString('id="profile-confirm-password"', $html);

        // Delete account: a password, and a button that asks through the kit's confirm.
        $this->assertStringContainsString('action="' . route('admin.profile.destroy') . '"', $html);
        $this->assertStringContainsString('id="delete-account-password"', $html);
        $this->assertMatchesRegularExpression('~<button type="submit"[^>]*data-confirm="Delete your account\?"[^>]*data-confirm-label="Delete account"~', $html);
    }

    public function test_a_wrong_password_on_delete_shows_under_the_delete_field_only(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('admin.profile.edit'))
            ->delete(route('admin.profile.destroy'), ['password' => 'wrong-password']);

        $html = $this->get(route('admin.profile.edit'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('~id="delete-account-password"[^>]*aria-invalid="true"~', $html);
        $this->assertStringContainsString('id="delete-account-password-error"', $html);
        $this->assertStringNotContainsString('id="profile-new-password-error"', $html);
    }

    public function test_profile_information_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('admin.profile.update'), [
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.profile.edit'));

        $user->refresh();

        $this->assertSame('Test User', $user->name);
        $this->assertSame('test@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_verification_status_is_unchanged_when_the_email_address_is_unchanged(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->patch(route('admin.profile.update'), [
                'name' => 'Test User',
                'email' => $user->email,
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.profile.edit'));

        $this->assertNotNull($user->refresh()->email_verified_at);
    }

    public function test_user_can_delete_their_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->delete(route('admin.profile.destroy'), [
                'password' => 'password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertGuest();
        $this->assertNull($user->fresh());
    }

    public function test_correct_password_must_be_provided_to_delete_account(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('admin.profile.edit'))
            ->delete(route('admin.profile.destroy'), [
                'password' => 'wrong-password',
            ]);

        $response
            ->assertSessionHasErrorsIn('userDeletion', 'password')
            ->assertRedirect(route('admin.profile.edit'));

        $this->assertNotNull($user->fresh());
    }
}
