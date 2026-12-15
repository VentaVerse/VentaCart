<?php

return [

    /*
    |--------------------------------------------------------------------
    | Routes open while the store is closed for maintenance
    |--------------------------------------------------------------------
    |
    | Route names (wildcards allowed) a shopper may still reach while
    | Settings > Maintenance is on. A payment started before the store
    | closed must still come back and show its order. The admin, webhooks
    | (routes that skip the CSRF check) and everything outside the web
    | group are always open and need no entry here.
    |
    */

    'open_routes' => [
        'checkout.hitpay.return',
        'checkout.confirmation',
        // A shopper may always leave the newsletter, even while the store is closed.
        'newsletter.unsubscribe',
        'newsletter.resubscribe',
    ],

];
