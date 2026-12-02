<?php

namespace Tests\Feature\AdminV2;

use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The customer edit page raised Unsaved changes on load in the owner's
 * browser and never in a clean one. Chrome had classified it as a login
 * form (email beside password) and autofilled the admin's saved
 * credentials into the customer's record after the baseline was taken.
 * Two guards: no doctrine form invites autofill or reload-time restoration,
 * and the edit page carries no password field until asked.
 */
class DoctrineFormAutofillTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): Customer
    {
        $group = CustomerGroup::create(['store_id' => 1, 'name' => 'Default', 'is_default' => true]);

        return Customer::create(['store_id' => 1, 'customer_group_id' => $group->id, 'first_name' => 'Pierre', 'last_name' => 'Reyes', 'email' => 'pierre@example.com', 'password' => bcrypt('x')]);
    }

    public function test_the_edit_page_has_no_password_field_until_asked_and_the_form_refuses_autofill(): void
    {
        $customer = $this->customer();

        $page = $this->actingAs(User::factory()->create())
            ->get(route('admin.customers.edit', $customer))
            ->assertOk()
            ->getContent();
        // The customer form alone: the frame's account menu has a password dialog of its own.
        $this->assertStringContainsString('<form id="customer-form"', $page);
        $html = '<form'.\Illuminate\Support\Str::before(\Illuminate\Support\Str::after($page, '<form id="customer-form"'), '</form>');
        $this->assertStringContainsString('Change password', $html);

        // The field lives inside a template Alpine only stamps on request,
        // so a parser sees no live password input.
        $this->assertDoesNotMatchRegularExpression('/<input[^>]*type="password"[^>]*>(?![^<]*<\/template>)/', preg_replace('/<template x-if="changing">.*?<\/template>/s', '', $html));
        $this->assertMatchesRegularExpression('/<form[^>]*autocomplete="off"/', $page);
    }

    /**
     * With no password field until asked, the page can keep the save pattern's unsaved-changes
     * check: nothing a browser fills in on load lands in a field the check watches.
     */
    public function test_the_customer_pages_keep_the_kit_save_pattern(): void
    {
        $customer = $this->customer();
        $admin = User::factory()->create();

        foreach ([route('admin.customers.edit', $customer), route('admin.customers.create')] as $url) {
            $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();

            $this->assertMatchesRegularExpression('/<form[^>]*id="customer-form"[^>]*data-save-mode="page"|<form[^>]*data-save-mode="page"[^>]*id="customer-form"/', $html);
            $this->assertMatchesRegularExpression('/<form[^>]*id="customer-form"[^>]*autocomplete="off"|<form[^>]*autocomplete="off"[^>]*id="customer-form"/', $html);
        }
    }

    public function test_the_create_page_still_requires_a_password(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.customers.create'))
            ->assertOk()
            ->assertSee('type="password"', false)
            ->assertSee('autocomplete="new-password"', false);
    }

    public function test_the_admin_user_edit_page_gets_the_same_guard(): void
    {
        $admin = User::factory()->create();
        $other = User::factory()->create();

        $page = $this->actingAs($admin)->get(route('admin.users.edit', $other))->assertOk()->getContent();
        $html = $this->userForm($page);
        $this->assertStringContainsString('Change password', $html);

        $this->assertDoesNotMatchRegularExpression('/<input[^>]*type="password"/', preg_replace('/<template x-if="changing">.*?<\/template>/s', '', $html));
        $this->assertMatchesRegularExpression('/<form[^>]*id="user-form"[^>]*autocomplete="off"|<form[^>]*autocomplete="off"[^>]*id="user-form"/', $page);
        $this->assertMatchesRegularExpression('/<form[^>]*id="user-form"[^>]*data-save-mode="page"|<form[^>]*data-save-mode="page"[^>]*id="user-form"/', $page);
    }

    /**
     * The user form alone, without the admin frame around it: the frame's account menu carries
     * its own Change password dialog, which is not the page's form.
     */
    private function userForm(string $html): string
    {
        $this->assertStringContainsString('<form id="user-form"', $html);

        return '<form'.\Illuminate\Support\Str::before(\Illuminate\Support\Str::after($html, '<form id="user-form"'), '</form>');
    }
}
