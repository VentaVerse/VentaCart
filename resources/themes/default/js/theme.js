/*
 * The default theme's script. Alpine draws the account, cart and checkout
 * forms, the cart panel and the product page's buying panel; the rest is
 * plain JavaScript on data attributes in the markup.
 */
import Alpine from 'alpinejs';
import countdown from './alpine/countdown.js';
import addToCart from './alpine/add-to-cart.js';
import cartPage from './alpine/cart-page.js';
import cartPanel from './alpine/cart-panel.js';
import addressForm from './alpine/address-form.js';
import checkout from './alpine/checkout.js';
import { initHeader } from './ui/header.js';
import { initSearch } from './ui/search.js';
import { initCart } from './ui/cart.js';
import { initWishlist } from './ui/wishlist.js';
import { initHome } from './ui/home.js';
import { initListing } from './ui/listing.js';
import { initProduct } from './ui/product.js';
import { initBusy } from './ui/busy.js';

window.Alpine = Alpine;
initBusy();
[countdown, addToCart, cartPage, cartPanel, addressForm, checkout].forEach((register) => register(Alpine));

function boot() {
  initHeader();
  initSearch();
  initCart();
  initWishlist();
  initHome();
  initListing();
  initProduct();
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', boot, { once: true });
} else {
  boot();
}

// Paint first, then let Alpine walk the page: the server's HTML is complete on its own.
requestAnimationFrame(() => requestAnimationFrame(() => Alpine.start()));
