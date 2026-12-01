<?php

namespace Tests\Feature\Customers\Fixtures;

use App\Models\User;

/**
 * Per app: each app writes its own version of this fixture.
 *
 * customerUser(array $abilities, string $name = 'Maria Santos'): Authenticatable
 *   An admin who holds exactly these abilities, by their full names: any of customers.view,
 *   customers.edit, customer-groups.view and customer-groups.edit (an empty list holds none).
 *   The app grants them its own way (here, a role with the matching admin permissions).
 */
trait BuildsCustomerAccess
{
    /** @param  list<string>  $abilities */
    protected function customerUser(array $abilities, string $name = 'Maria Santos'): User
    {
        return CustomerUser::with($abilities, $name);
    }
}
