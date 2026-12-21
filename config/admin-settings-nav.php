<?php

/*
 * The Settings area: the list beside every settings page, its search, the
 * command palette's Settings entries and the settings trails all read this
 * one list.
 *
 * Each item: 'key' is its URL segment (settings/{key}); 'label' is the page
 * title, word for word; 'keywords' are extra words the settings search and
 * the command palette match; 'icon' is the row's icon. A non-null 'section' is a page drawn by
 * admin.settings.section; null means the item is a page of its own at
 * 'route'.
 *
 * Settings lists only what is set here. A page kept in another part of the
 * admin is reached there, never through a second row here. A module's
 * settings live with the module, in the Extensions area.
 */
return [
    [
        'label' => 'Store',
        'items' => [
            ['key' => 'general', 'label' => 'General', 'icon' => 'building', 'route' => 'admin.settings.section', 'section' => 'general', 'keywords' => ['site name', 'store name', 'timezone', 'time zone', 'meta', 'contact', 'email', 'phone', 'address', 'sender', 'from address', 'search console']],
            ['key' => 'branding', 'label' => 'Branding', 'icon' => 'palette', 'route' => 'admin.settings.section', 'section' => 'branding', 'keywords' => ['logo', 'favicon', 'icon', 'brand', 'image', 'identity']],
            ['key' => 'mail', 'label' => 'Email', 'icon' => 'mail', 'route' => 'admin.settings.section', 'section' => 'mail', 'keywords' => ['mail', 'smtp', 'email', 'notifications', 'host', 'port', 'encryption', 'test']],
            ['key' => 'email-templates', 'label' => 'Email templates', 'icon' => 'mail-text', 'route' => 'admin.email-templates.index', 'section' => null, 'keywords' => ['order confirmation', 'notification', 'template', 'shipped', 'password']],
            ['key' => 'currencies', 'label' => 'Currencies', 'icon' => 'coins', 'route' => 'admin.settings.section', 'section' => 'currencies', 'keywords' => ['currency', 'exchange rate', 'forex', 'symbol', 'money', 'default']],
            ['key' => 'localization', 'label' => 'Localization', 'icon' => 'globe', 'route' => 'admin.localization.index', 'section' => null, 'keywords' => ['countries', 'provinces', 'geo zones', 'regions', 'country', 'province', 'zone']],
        ],
    ],
    [
        'label' => 'Selling',
        'items' => [
            ['key' => 'order-statuses', 'label' => 'Order statuses', 'icon' => 'steps', 'route' => 'admin.order-statuses.index', 'section' => null, 'keywords' => ['status', 'workflow', 'stock action', 'pending', 'shipped', 'canceled']],
            ['key' => 'catalog', 'label' => 'Catalog', 'icon' => 'tag', 'route' => 'admin.settings.section', 'section' => 'catalog', 'keywords' => ['products per page', 'sort', 'filters', 'badges', 'new', 'hot', 'best sellers']],
            ['key' => 'checkout', 'label' => 'Checkout and stock', 'icon' => 'cart', 'route' => 'admin.settings.section', 'section' => 'checkout', 'keywords' => ['guest', 'guest checkout', 'out of stock', 'low stock', 'threshold', 'order messages']],
        ],
    ],
    [
        'label' => 'Access',
        'items' => [
            ['key' => 'users', 'label' => 'Users', 'icon' => 'users', 'route' => 'admin.users.index', 'section' => null, 'keywords' => ['admins', 'accounts', 'password', 'staff', 'login']],
            ['key' => 'user-groups', 'label' => 'User groups', 'icon' => 'shield', 'route' => 'admin.user-groups.index', 'section' => null, 'keywords' => ['roles', 'access', 'permissions', 'rights']],
            ['key' => 'api', 'label' => 'API', 'icon' => 'key', 'route' => 'admin.settings.section', 'section' => 'api', 'keywords' => ['api', 'keys', 'api key', 'token', 'log', 'api log', 'erp', 'sync', 'integration']],
            ['key' => 'security', 'label' => 'Security', 'icon' => 'lock', 'route' => 'admin.settings.section', 'section' => 'security', 'keywords' => ['turnstile', 'captcha', 'admin prefix', 'admin path', 'login', 'bot']],
        ],
    ],
    [
        'label' => 'System',
        'items' => [
            ['key' => 'scheduled-tasks', 'label' => 'Scheduled tasks', 'icon' => 'clock', 'route' => 'admin.settings.section', 'section' => 'scheduled-tasks', 'keywords' => ['cron', 'schedule', 'jobs', 'run now', 'sitemap', 'currency update', 'queue']],
            ['key' => 'maintenance', 'label' => 'Maintenance', 'icon' => 'wrench', 'route' => 'admin.settings.section', 'section' => 'maintenance', 'keywords' => ['maintenance mode', 'closed', 'offline', 'down', 'coming soon', 'store closed']],
            ['key' => 'logs', 'label' => 'Logs', 'icon' => 'history', 'route' => 'admin.settings.section', 'section' => 'logs', 'keywords' => ['log', 'output', 'errors', 'history', 'scheduled task output']],
        ],
    ],
];
