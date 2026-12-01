<?php

namespace Tests\Feature\Pricing\Fixtures;

use App\Models\User;

/**
 * Per app: each app writes its own version of this fixture.
 *
 * pricingUser(array $abilities, string $name = 'Maria Santos'): Authenticatable
 *   An admin who holds exactly these abilities: any of products.create and products.edit (an
 *   empty list holds neither). The app grants them its own way (here, a role with the matching
 *   admin permissions).
 */
trait BuildsPricingAccess
{
    /** @param  list<string>  $abilities */
    protected function pricingUser(array $abilities, string $name = 'Maria Santos'): User
    {
        return PricingUser::with($abilities, $name);
    }
}
