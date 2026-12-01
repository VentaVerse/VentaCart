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
        'enabled' => true,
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
        // The address page's fields: the country select and its province, city, district and
        // barangay lists.
        'address_fields' => 'admin.customers.app.address-fields',
        // Newsletter and Password, after the shared details.
        'details_extra' => 'admin.customers.app.details-extra',
        // Activity, and Store credit while that extension is on.
        'record_panels' => 'admin.customers.app.record-panels',
        // Sign in as, in the page header.
        'record_actions' => 'admin.customers.app.record-actions',
    ],

    'per_page' => [
        'customers' => 20,
        'groups' => 25,
    ],
];
