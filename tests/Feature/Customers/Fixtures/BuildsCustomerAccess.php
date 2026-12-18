<?php

namespace Tests\Feature\Customers\Fixtures;

use App\Models\User;
use Illuminate\Testing\TestResponse;

/**
 * Per app: each app writes its own version of this fixture.
 *
 * customerUser(array $abilities, string $name = 'Maria Santos'): Authenticatable
 *   An admin who holds exactly these abilities, by their full names: any of customers.view,
 *   customers.edit, customer-groups.view and customer-groups.edit (an empty list holds none).
 *   The app grants them its own way (here, a role with the matching admin permissions).
 *
 * assertRefused(TestResponse $response): void
 *   A change the admin may not make was refused the way this app refuses it
 *   (App\Support\PermissionRefusal): a form write goes back with the refusal as the page's
 *   error, a script gets a 403 JSON permission_denied, a page a 403.
 */
trait BuildsCustomerAccess
{
    /** @param  list<string>  $abilities */
    protected function customerUser(array $abilities, string $name = 'Maria Santos'): User
    {
        return CustomerUser::with($abilities, $name);
    }

    protected function assertRefused(TestResponse $response): void
    {
        $response->assertRefused();
    }
}
