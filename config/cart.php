<?php

/*
|--------------------------------------------------------------------------
| Cart
|--------------------------------------------------------------------------
*/

return [

    // How many days a guest's cart is kept for them by a cookie, counted
    // from their last visit. Signing in moves it into their account.
    'guest_days' => (int) env('CART_GUEST_DAYS', 30),

];
