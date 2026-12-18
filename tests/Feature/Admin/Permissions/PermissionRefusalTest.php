<?php

namespace Tests\Feature\Admin\Permissions;

use App\Models\Category;
use App\Models\User;
use App\Support\PermissionRefusal;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\StoreSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * A refused request gets one of three answers, with the same words wherever it was refused:
 * JSON for a script, back to the form for a form write, 403 for a page.
 */
class PermissionRefusalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([StoreSeeder::class, RolePermissionSeeder::class]);
    }

    private function staff(): User
    {
        $user = User::factory()->role('staff')->create();
        $this->actingAs($user);

        return $user;
    }

    public function test_a_script_gets_json_with_the_error_code(): void
    {
        $this->staff();

        $this->postJson(route('admin.categories.store'), ['name' => 'Demo'])
            ->assertForbidden()
            ->assertExactJson([
                'success' => false,
                'error' => 'permission_denied',
                'message' => "You don't have permission to change this.",
                'data' => null,
            ]);

        $this->post(route('admin.categories.store'), ['name' => 'Demo'], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertForbidden()
            ->assertJsonPath('error', 'permission_denied');
    }

    public function test_a_form_write_goes_back_to_the_form_with_what_was_typed(): void
    {
        $this->staff();
        $form = route('admin.orders.index');

        $this->from($form)
            ->post(route('admin.categories.store'), [
                'name' => 'Demo Category',
                'password' => 'secret-value',
                'password_confirmation' => 'secret-value',
                'current_password' => 'old-value',
            ])
            ->assertRedirect($form)
            ->assertSessionHas('error', PermissionRefusal::MESSAGE)
            ->assertSessionHasInput('name', 'Demo Category')
            ->assertSessionMissing('_old_input.password')
            ->assertSessionMissing('_old_input.password_confirmation')
            ->assertSessionMissing('_old_input.current_password');

        $this->assertSame(0, Category::count());
    }

    public function test_a_referer_from_another_site_is_not_followed(): void
    {
        $this->staff();

        $response = $this->withHeader('Referer', 'https://example.com/elsewhere')
            ->post(route('admin.settings.update'), []);

        $response->assertRedirect()->assertSessionHas('error', PermissionRefusal::MESSAGE);
        $this->assertStringStartsWith(url('/'), (string) $response->headers->get('Location'));
    }

    public function test_opening_a_page_is_a_plain_403(): void
    {
        $this->staff();

        $this->get(route('admin.settings.index'))->assertForbidden();
    }

    public function test_a_check_inside_a_controller_answers_the_same_way(): void
    {
        Route::middleware(['web', 'auth'])->prefix('admin/demo-refusal')->name('admin.demo-refusal.')->group(function () {
            Route::post('/', function () {
                throw new \Illuminate\Auth\Access\AuthorizationException('Not yours.');
            })->name('store');
        });
        app('router')->getRoutes()->refreshNameLookups();
        \App\Support\AdminPermissions::map(['admin.demo-refusal.*' => '@admin']);

        $this->staff();

        $this->from(route('admin.orders.index'))->post('/admin/demo-refusal', ['note' => 'kept'])
            ->assertRedirect(route('admin.orders.index'))
            ->assertSessionHas('error', PermissionRefusal::MESSAGE)
            ->assertSessionHasInput('note', 'kept');

        $this->postJson('/admin/demo-refusal')->assertForbidden()->assertJsonPath('error', 'permission_denied');

        \App\Support\AdminPermissions::flushRegistered();
    }

    public function test_the_admin_page_shows_the_refusal_as_a_toast(): void
    {
        $this->staff();

        $this->withSession(['error' => PermissionRefusal::MESSAGE])
            ->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('toast--bad', false)
            ->assertSee(e(PermissionRefusal::MESSAGE), false);
    }
}
