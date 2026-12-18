<?php

// Which root each admin route belongs to. Read by App\Support\AdminPermissions,
// which explains the value forms; in short:
//
//   'root'          GET needs root.view (Read), any other method root.edit
//                   (Read/Write);
//   'root.view'     that one permission for every method;
//   '@admin'        any signed-in admin;
//   '@super-admin'  super admin only.
//
// A route that no entry covers is super admin only. The test
// tests/Feature/Admin/Permissions/EveryAdminRouteIsMappedTest.php walks every
// registered admin route and fails on one nobody mapped, so a new screen
// gets a decision rather than a default.
//
// Bundled extensions are mapped here so a fresh install is complete; a
// third-party extension or theme declares its own routes (a "permissions"
// block in extension.json or theme.json, see docs/admin-permissions.md).

$any = '@admin';

return [
    'routes' => [
        // Open to every admin: their own profile (changing their own
        // password is the own-password root, set on that route), the search
        // box (which filters its own results by permission), address
        // lookups that forms use, and old URLs that only redirect.
        'admin.' => $any,
        'admin.legacy-*' => $any,
        'admin.profile.*' => $any,
        'admin.palette.search' => $any,
        'admin.impersonate.stop' => $any,
        'admin.address.*' => $any,
        // The UI kit's specimen page: it shows the look and saves nothing.
        'ui.specimen' => $any,

        'admin.dashboard' => 'dashboard.view',
        'admin.dashboard.*' => 'dashboard.view',

        // Sales
        'admin.orders.*' => 'orders',
        'admin.orders.validate-coupon' => 'orders.edit',
        'admin.shipping-couriers.*' => 'couriers',
        'admin.fulfillment.*' => 'orders',
        'admin.fulfillment.settings' => 'extensions',
        'admin.fulfillment.settings.*' => 'extensions',
        'admin.fulfillment.pickup-addresses.*' => 'extensions',
        'admin.fulfillment.test-connection' => 'extensions.edit',
        'admin.reviews.*' => 'reviews',
        'admin.reviews.settings' => 'extensions',
        'admin.abandoned-carts.*' => 'abandoned-carts',
        'admin.abandoned-carts.settings' => 'extensions',
        'admin.abandoned-carts.settings.*' => 'extensions',

        // Catalog
        'admin.products.*' => 'products',
        'admin.categories.*' => 'categories',
        'admin.brands.*' => 'brands',
        'admin.tags.*' => 'tags',
        'admin.attributes.*' => 'attributes',
        // The media library's page and endpoints (App\Support\Media), named media.* and
        // mounted under the admin prefix with the admin middleware.
        'media.index' => 'media.view',
        'media.browse' => 'media.view',
        'media.tree' => 'media.view',
        'media.usage' => 'media.view',
        'media.upload' => 'media.edit',
        'media.import' => 'media.edit',
        'media.folders' => 'media.edit',
        'media.rename' => 'media.edit',
        'media.move' => 'media.edit',
        'media.delete' => 'media.edit',

        // Customers
        'admin.customers.*' => 'customers',
        // Signing in as a customer acts for them, so it needs Read/Write.
        'admin.customers.impersonate' => 'customers.edit',
        // Saving, making default and removing an address change the customer, so they need edit.
        'admin.customers.addresses.*' => 'customers.edit',
        // The address forms open for anyone who may view customers; saving them still needs edit.
        'admin.customers.addresses.create' => 'customers.view',
        'admin.customers.addresses.edit' => 'customers.view',
        'admin.customer-groups.*' => 'customer-groups',
        'admin.store-credit.*' => 'customers',

        // Marketing: one root per page.
        'admin.coupons.*' => 'coupons',
        'admin.coupons.settings' => 'extensions',
        'admin.email-campaigns.*' => 'email-campaigns',
        'admin.stock-notifications.*' => 'stock-alerts',
        'admin.extensions.seo.*' => 'seo',
        'admin.extensions.seo.settings' => 'extensions',
        'admin.extensions.seo.save-settings' => 'extensions.edit',
        'admin.extensions.seo.test-claude' => 'extensions.edit',
        'admin.extensions.seo.test-gsc' => 'extensions.edit',
        'admin.extensions.seo.upload-gsc' => 'extensions.edit',

        // Content
        'admin.pages.*' => 'pages',
        'admin.blog.*' => 'blog',
        'admin.blog-categories.*' => 'blog',

        // Storefront: the active theme's home page list.
        'admin.home-page.*' => 'home-page',

        // Themes. A theme that brings its own editor maps that editor's
        // routes itself (a "permissions" block in its theme.json).
        'admin.theme.*' => 'themes',
        'admin.theme.currencies.*' => 'settings',

        // Extensions: the directory, modules, and each module's own
        // configuration pages.
        'admin.extensions.*' => 'extensions',
        // Uploading a package installs code that runs on the server: super
        // admin only, never offered on the user group screen.
        'admin.extensions.upload' => '@super-admin',
        'admin.extensions.upload.*' => '@super-admin',
        'admin.payment-settings.*' => 'extensions',
        'admin.payment-restrictions.*' => 'extensions',
        'admin.bank-accounts.*' => 'extensions',
        'admin.shipping-settings.*' => 'extensions',
        'admin.flat-rates.*' => 'extensions',
        'admin.free-shipping-rules.*' => 'extensions',
        'admin.weight-based-methods.*' => 'extensions',
        'admin.erp-sync.*' => 'extensions',

        // Settings
        'admin.settings.*' => 'settings',
        'admin.localization.*' => 'settings',
        'admin.order-statuses.*' => 'settings',
        'admin.email-templates.*' => 'settings',
        'admin.scheduled-tasks.*' => 'settings',
        'admin.api-sync-logs.*' => 'settings',

        // Users and user groups. Reading needs users.view; every write is
        // super admin only (see below), so Users offers Read alone.
        'admin.users.*' => 'users',
        'admin.user-groups.*' => 'users',
    ],

    // Writes to these routes are super admin only, whatever a role holds:
    // they decide who can sign in, run code the store did not ship with, or
    // hand out secrets. Reading (GET) still follows the map above.
    'super_admin_only' => [
        'admin.users.*',
        'admin.user-groups.*',
        'admin.extensions.install',
        'admin.extensions.uninstall',
        'admin.theme.package.*',
        'admin.settings.reveal-secret',
        'admin.erp-sync.keys.*',
    ],
];
