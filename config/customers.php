<?php

/*
|--------------------------------------------------------------------------
| Customers and customer groups
|--------------------------------------------------------------------------
|
| The shape is shared between the apps that carry the customers module; the
| values are each app's own. The shared code reaches every model through
| models.* and authorizes with the Gate abilities customers.view,
| customers.edit, customer-groups.view and customer-groups.edit, which the
| app defines.
|
*/

return [
    // The class for each kind. Each extends the matching base model in
    // App\Support\Customers\Models (order excepted).
    'models' => [
        'customer' => App\Models\Customer::class,
        'customer_address' => App\Models\CustomerAddress::class,
        'customer_group' => App\Models\CustomerGroup::class,
        'order' => App\Models\Order::class,
    ],

    'routes' => [
        // Off until the shared customer pages are in place.
        'enabled' => false,
        // The pages sit under {prefix}/customers. The store's own provider
        // replaces this with its admin prefix, which a store may change in
        // its settings.
        'prefix' => 'admin',
        'middleware' => ['web', 'auth', 'admin.session.cap'],
        // Prefixed to every route name.
        'name' => 'admin.',
    ],

    // The guard the signed-in admin is read from; null is the default guard.
    'guard' => null,

    // The component the pages extend.
    'layout' => 'admin.page',

    // The app's own partials, drawn inside the shared pages. Null draws
    // nothing there.
    'views' => [
        'address_fields' => null,
        'details_extra' => null,
        'record_panels' => null,
        'record_actions' => null,
    ],

    'per_page' => [
        'customers' => 20,
        'groups' => 25,
    ],
];
