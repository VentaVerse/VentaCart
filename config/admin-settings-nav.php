<?php

/*
 * The Settings area: the list beside every settings page, its search, the
 * command palette's Settings entries and the settings trails all read this
 * one list.
 *
 * Each item: 'key' is its URL segment (settings/{key}); 'label' is the page
 * title, word for word; 'line' is its one-line description; 'keywords' are
 * extra words the settings search and the command palette match; 'icon' is
 * the row's icon. A non-null 'section' is a page drawn by
 * admin.settings.section; null means the item is a page of its own at
 * 'route'.
 *
 * An item with 'elsewhere' is kept in another part of the admin: its row is
 * a plain link to 'route', with the note in place of its line.
 *
 * A module's settings live with the module, in the Extensions area.
 */
return [
    [
        'label' => 'Store',
        'items' => [
            ['key' => 'general', 'label' => 'General', 'line' => 'Your store details, time zone and search defaults.', 'icon' => 'building', 'route' => 'admin.settings.section', 'section' => 'general', 'keywords' => ['site name', 'store name', 'timezone', 'time zone', 'meta', 'contact', 'email', 'phone', 'address', 'sender', 'from address', 'search console']],
            ['key' => 'branding', 'label' => 'Branding', 'line' => 'Logo and browser icon.', 'icon' => 'palette', 'route' => 'admin.settings.section', 'section' => 'branding', 'keywords' => ['logo', 'favicon', 'icon', 'brand', 'image', 'identity']],
            ['key' => 'mail', 'label' => 'Email', 'line' => 'The mail server email is sent through.', 'icon' => 'mail', 'route' => 'admin.settings.section', 'section' => 'mail', 'keywords' => ['mail', 'smtp', 'email', 'notifications', 'host', 'port', 'encryption', 'test']],
            ['key' => 'email-templates', 'label' => 'Email templates', 'line' => 'The words in each email the store sends.', 'icon' => 'mail-text', 'route' => 'admin.email-templates.index', 'section' => null, 'keywords' => ['order confirmation', 'notification', 'template', 'shipped', 'password']],
            ['key' => 'currencies', 'label' => 'Currencies', 'line' => 'The default currency and exchange rates.', 'icon' => 'coins', 'route' => 'admin.settings.section', 'section' => 'currencies', 'keywords' => ['currency', 'exchange rate', 'forex', 'symbol', 'money', 'default']],
            ['key' => 'localization', 'label' => 'Localization', 'line' => 'Countries, provinces and shipping zones.', 'icon' => 'globe', 'route' => 'admin.localization.index', 'section' => null, 'keywords' => ['countries', 'provinces', 'geo zones', 'regions', 'country', 'province', 'zone']],
        ],
    ],
    [
        'label' => 'Selling',
        'items' => [
            ['key' => 'order-statuses', 'label' => 'Order statuses', 'line' => 'The steps an order moves through.', 'icon' => 'steps', 'route' => 'admin.order-statuses.index', 'section' => null, 'keywords' => ['status', 'workflow', 'stock action', 'pending', 'shipped', 'canceled']],
            ['key' => 'catalog', 'label' => 'Catalog', 'line' => 'How products list on the storefront.', 'icon' => 'tag', 'route' => 'admin.settings.section', 'section' => 'catalog', 'keywords' => ['products per page', 'sort', 'filters', 'badges', 'new', 'hot', 'best sellers']],
            ['key' => 'checkout', 'label' => 'Checkout and stock', 'line' => 'Who may check out, and low stock alerts.', 'icon' => 'cart', 'route' => 'admin.settings.section', 'section' => 'checkout', 'keywords' => ['guest', 'guest checkout', 'out of stock', 'low stock', 'threshold', 'order messages']],
        ],
    ],
    [
        'label' => 'Access',
        'items' => [
            ['key' => 'users', 'label' => 'Users', 'line' => 'People who can sign in to the admin.', 'icon' => 'users', 'route' => 'admin.users.index', 'section' => null, 'keywords' => ['admins', 'accounts', 'password', 'staff', 'login']],
            ['key' => 'user-groups', 'label' => 'User groups', 'line' => 'What each group of people may see and change.', 'icon' => 'shield', 'route' => 'admin.user-groups.index', 'section' => null, 'keywords' => ['roles', 'access', 'permissions', 'rights']],
            ['key' => 'security', 'label' => 'Security', 'line' => 'The admin address and sign-in protection.', 'icon' => 'lock', 'route' => 'admin.settings.section', 'section' => 'security', 'keywords' => ['turnstile', 'captcha', 'admin prefix', 'admin path', 'login', 'bot']],
        ],
    ],
    [
        'label' => 'System',
        'items' => [
            ['key' => 'scheduled-tasks', 'label' => 'Scheduled tasks', 'line' => 'The jobs that run on their own, and the line that starts them.', 'icon' => 'clock', 'route' => 'admin.settings.section', 'section' => 'scheduled-tasks', 'keywords' => ['cron', 'schedule', 'jobs', 'run now', 'sitemap', 'currency update', 'queue']],
            ['key' => 'logs', 'label' => 'Logs', 'line' => 'ERP sync calls and each scheduled task\'s last output.', 'icon' => 'history', 'route' => 'admin.settings.section', 'section' => 'logs', 'keywords' => ['log', 'erp', 'erp sync', 'api', 'output', 'errors', 'history']],
        ],
    ],
    [
        'label' => 'Set elsewhere',
        'items' => [
            ['key' => 'payments', 'label' => 'Payments', 'line' => 'Payment methods and their keys.', 'elsewhere' => 'In Extensions', 'icon' => 'wallet', 'route' => 'admin.payment-settings.index', 'section' => null, 'keywords' => ['payment', 'gateway', 'cash on delivery', 'bank transfer']],
            ['key' => 'shipping', 'label' => 'Shipping', 'line' => 'Shipping methods and their rates.', 'elsewhere' => 'In Extensions', 'icon' => 'truck', 'route' => 'admin.shipping-settings.index', 'section' => null, 'keywords' => ['shipping', 'delivery', 'rates', 'flat rate']],
            ['key' => 'couriers', 'label' => 'Couriers', 'line' => 'The couriers orders are booked with.', 'elsewhere' => 'In Sales', 'icon' => 'box', 'route' => 'admin.shipping-couriers.index', 'section' => null, 'keywords' => ['courier', 'booking', 'tracking']],
        ],
    ],
];
