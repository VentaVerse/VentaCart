# Theme contract

A theme is a package that draws the storefront. Core owns the data (products, prices, menus, settings) and the routes; the theme owns every view, its stylesheet, its script and its look, and draws its pages itself. Any package that keeps this contract works with every storefront route. The contract is enforced in code by `App\Support\ThemeContract::check()` at install time; this document is the written form of the same rules.

VentaCart bundles one theme, Default (`resources/themes/default`), named in `config/themes.php` (`'bundled' => 'default'`). It draws every page plainly from core: its only settings are the store's logo, name and accent color in core's Settings, and its home page is the Home page list (Storefront > Home page). It is a theme package like any other: core never loads its classes, and core boots and passes its tests with the folder removed. A fresh store installs and runs the bundled theme; when the stored live theme's folder is gone, the storefront falls back to it; and an upload may not replace it, because its updates ship with VentaCart. Other themes can still be installed beside it.

## 1. Package

A theme lives at `resources/themes/{slug}/`. The slug is lowercase letters, digits and hyphens. The folder is the package; nothing else has to be registered.

```
resources/themes/{slug}/
  theme.json          identity, and settings for a theme's own editor
  css/theme.css       the stylesheet (compiled by Vite)
  js/theme.js         the script (optional, compiled by Vite)
  views/              every view in section 4
  build/              the compiled stylesheets and scripts, for a theme sold as a download (optional)
```

Vite discovers `css/theme.css` and `js/theme.js` on its own; run `npm run build` after adding a theme.

A theme sold as a download cannot count on the store running that build, so it may carry one: `build/manifest.json` (a Vite manifest whose keys are the theme's entries, `resources/themes/{slug}/css/theme.css` and so on) beside the files it names. Installing or updating the theme copies `build/` to `public/packages/theme-{slug}/`, keeping only stylesheets, scripts, fonts, pictures, maps and JSON, and `@vite` serves an entry from there whenever the store's own build lacks it. A store that builds its front end compiles the theme with everything else, and its own build wins. Uninstalling removes the copy. An extension may carry a `build/` the same way (`public/packages/{name}/`).

### Install, uninstall, live

Themes are discovered like extensions and recorded in the same registry under the name `theme-{slug}`. The Themes page (Themes, in the admin sidebar) lists every package on disk with Install, Use this theme and Uninstall. Installing runs the contract check and refuses a package that fails it, naming what is missing. Uninstalling rolls back every migration the theme ran (whichever batch each ran in, so tables from an earlier version go too) and removes the registry row. The folder and the theme's settings in core stay, so installing it again finds them. A theme's own extensions follow the same rule when they are uninstalled.

### Upload

The Administrator (no other group, since a package runs PHP on the server) installs a theme or an extension from a `.zip` on **Extensions > Upload** (`admin.extensions.upload`), and updates it by uploading a newer one. The zip holds one folder named after the package (`my-theme/` for a theme with slug `my-theme`), with its `theme.json` or `extension.json` directly inside; an extension's `name` must equal its folder. `App\Services\PackageUploader` does the work:

1. The upload is recorded in `package_uploads` as `pending` before anything on disk changes.
2. The archive is read without unpacking it (`App\Support\PackageArchive`) and refused when it is not a zip, holds an absolute path, a backslash, a `..`, `.` or empty segment, a control character, a name with `:` `*` `?` `"` `<` `>` `|`, a trailing dot or space, a Windows device name (`CON`, `NUL`, `COM1`), two entries whose names differ only in case, a link, a device file or an encrypted entry, more entries than `extensions.upload.max_files`, a file over `max_file_mb` or more than `max_unpacked_mb` in all, or more than one top folder, or when its manifest is missing, is not JSON, or has no version of at most 40 characters (`1.2.3`, `1.2.3-beta.1`). An entry that unpacks to more bytes than the archive declares is stopped while it is written. The upload itself is capped at `max_size_mb` (`config/extensions.php`) and by PHP's own upload limits.
3. A provider (`"provider"` in the manifest) must be in a namespace of the package's own: never one of the application's, the framework's or any library Composer loads (`App\`, `Illuminate\`, `GuzzleHttp\`, `Psr\` and the rest), and never one another package's provider is in, or that holds or sits inside it. Namespaces are compared without regard to case, as PHP compares them.
4. The target folder is checked: the bundled theme, a name core keeps for its own pages under `extensions/`, a folder that is a link, a folder on disk that no earlier upload put there, and a version older than the one on disk are refused. An extension the package brings is checked like an uploaded one (name, provider, version) and must not take a name another package already uses, nor be older than the version of it installed.
5. A migration file may not share its name with one of core's, one of another package's, or one that already ran on the store from somewhere else: Laravel knows a migration by its file name alone, so it would be skipped as already run, and uninstalling the package would roll back the other one.
6. The archive is unpacked byte by byte into a hidden `.upload-*` folder beside the target. A theme is checked against the contract (`ThemeContract::check`), and a `build/` folder holding a file a web server could run or read as its settings (any part of the name being `php`, `phtml`, `phar`, `cgi` and the like, `.htaccess`, `.user.ini`, any name starting with a dot) or that can run script in the browser (`.svg`, `.html`, `.xml`) is refused.
7. The target is checked again, since unpacking takes time and a deploy may have put a folder there. Then the folder is moved into place with a rename (the previous files are moved aside), and the package is installed through `ExtensionManager::install`, the same code as the Install and Update buttons, which runs its migrations and publishes its `build/`. The extensions a theme brings that are already installed are updated with it, so their migrations run and their version is recorded.

When installing fails, the upload is recorded as `failed` and everything it changed is undone: the migrations it ran are rolled back (every batch after the one the store had before, for the package's own migration files only), the previous files are put back, or a new package is removed, and the registry rows and published builds are what they were. When the previous files cannot be put back, nothing is deleted: they stay in the hidden folder, the log says where, and the message on the screen says so. A successful install is never recorded as refused or failed.

Every upload, installed, updated, refused or failed, is recorded in `package_uploads` (who, the file name and its SHA-256, the package, the version before and after) and in the log. Text from a manifest has control characters and line breaks removed before it is shown or logged, so a package cannot forge log lines, and every value is cut to its column's length (`PackageUpload::LENGTHS`), so a strict database never refuses the record. Uploads are limited to `extensions.upload.per_minute` a minute per admin.

**Interrupted uploads.** An upload raises PHP's time limit to `extensions.upload.max_seconds` (900 by default, never lower than the server's own) and keeps going when the admin closes the page. A web server's own limits (nginx `fastcgi_read_timeout`, PHP-FPM `request_terminate_timeout`) still apply and should allow as long. When PHP stops part way anyway, on a timeout, running out of memory or another fatal error, a shutdown handler undoes the upload as above and releases the lock. When the process is killed outright, nothing runs at that moment; a journal file in the hidden folder says what the upload had done, and the next upload, or the next visit to the Upload screen, finishes the undo and closes the `pending` record.

**One change at a time.** Uploads and the Install, Update, Enable, Disable and Uninstall buttons take one lock (`App\Support\PackageLock`), an `flock()` on `storage/framework/package-changes.lock` (`extensions.upload.lock_file`). It holds across processes whatever cache store the store runs, and the operating system releases it when the process ends. A store with several web servers must keep that file on a shared disk. A change waits up to `extensions.upload.lock_wait_seconds` (10) for another one, then is refused.

**What installing runs.** Installing a package runs its code: its migrations during the upload, and from the next request on, its provider, which boots whenever the package is installed and switched on. For a theme that is true whether or not it is the live theme, so its editor and admin pages work before it goes live; a theme's provider should only register routes, views and listeners, never change data as it boots. A first install is switched on at once, the same as the Install button. Upload only packages from someone you trust.

**Folders.** Uploads need the web server to write to `resources/themes`, `extensions` and `public/packages`.

**Published builds.** Only stylesheets, scripts, fonts, raster images, source maps and JSON are copied from `build/` to `public/packages/{name}`, and a new copy replaces the old one with two renames, so a failure part way leaves the earlier copy. The folder gets an `.htaccess` that switches PHP off for Apache, and `docker/nginx.conf` serves `/packages/` as static files only. A package's Vite entries must be its own source files (`resources/themes/{slug}/...` for a theme, `extensions/{name}/...` or the theme folder that brings it for an extension); entries naming another package's or the store's sources are dropped, so one package's build can never stand in for another's.

### Updates

When a theme's files carry a higher `version` than the one installed, the theme is awaiting an update. The storefront keeps drawing with it, and the Themes and Extensions screens show "Update available" with an Update button, which records the new version and runs any migrations the new files bring (`database/migrations`). Only a theme whose new files fail the contract check stops being served until it is updated or fixed.

Exactly one installed theme is live (`identity.active_theme`). When the live theme is not installed, the storefront answers every GET with core's plain "No theme installed" page (HTTP 503); the admin keeps working, and POSTs (webhooks, callbacks) pass through.

The bundled theme is installed with the other essentials on a fresh store. A store whose live theme can no longer draw (its folder is gone, or it is not installed) is moved onto the bundled theme by the upgrade migration `2026_11_18_110000_switch_storefront_to_the_bundled_theme`.

### 1.1 Extensions a theme brings

A theme may ship extensions of its own under `extensions/{name}/`, each with
the same `extension.json`, `src/`, `database/migrations` and routes as a
store extension. The kernel discovers them with everything else and tags
them `for_theme: {slug}`; they install, enable, disable and uninstall through
the same registry and the same admin routes. The theme's own panel lists
them; the store's Extensions page files them under the theme's name. A theme
cannot be uninstalled while one of its extensions is still installed.

## 2. theme.json

```json
{
  "name": "Demo Theme",
  "version": "1.0.0",
  "author": "Venta",
  "description": "…",
  "thumbnail": "thumbnail.png",
  "provider": "Themes\\Demo\\DemoThemeServiceProvider",
  "editor": "admin.demo.editor",
  "storage": "own",
  "settings": { "header_layout": { "type": "layout", "label": "Header", "default": "marketplace", "options": { … } } }
}
```

Required: `name` and `version`; every theme carries its own version, the bundled one included. Every entry in `settings` needs a `type` and a `label`. Keys from older themes (`regions`, `widgets`, `page_settings`, `grid`, `layouts/*.json`) are ignored.

### 2.1 Colors and fonts

A theme's colors and fonts are its own. It sets them in its stylesheet (as CSS custom properties on `:root` in `css/theme.css`, for example) and loads its fonts itself. Core neither stores nor prints them. A theme that lets the merchant change them does so in an editor of its own (section 2.4), keeping the values in its own storage.

### 2.2 Settings

Settings are for a theme with an editor of its own (`editor` in theme.json): each entry is a control in that editor, read as `theme_settings.{slug}_{key}` with the declared `default`. Core has no editor for them. The types a theme's editor is expected to draw:

| type | draws |
|---|---|
| `layout` | a row of illustrated choices (`options` keyed by value, each with `label` and optionally `description`) |
| `select` | a select (`options` keyed by value) |
| `toggle` | on/off (`default` `1`/`0`) |
| `text` | one line |
| `textarea` | many lines (for example `custom_css`) |
| `number` | a number (`min`, `max`, optional `unit`) |
| `color` | a color swatch |
| `font` | a font family name; empty inherits the theme's heading or body font |
| `media` | a storage path chosen from the media library |
| `box` | four numbers in px as one value, `"top right bottom left"` |
| `multi` | a set of keys from `options`, stored comma separated |
| `rules` | a JSON list of rows whose columns are named in `fields` (color rules, page backgrounds) |
| `images` | a JSON list of storage paths chosen from the media library (payment marks) |

Every setting may also carry `section`, `tab` and `heading` to say where the theme's editor shows it.

**Images.** A `media` or `images` setting holds storage paths from core's media library (`docs/media-library.md`). Theme settings are stored in core's `settings` table, which the library already watches, so an image a setting holds counts as used, cannot be deleted from the library while the setting shows it, and is rewritten when the merchant renames or moves it. The theme registers nothing for these.

A theme's editor opens the library through `window.MediaLibrary.open()` on a page that includes `<x-media-library />`, and stores the `path` it is given. It never calls core's `media.*` routes itself and never keeps a media table of its own. A theme that stores paths in its own tables (section 2.4: page designs, drafts, saved versions) registers those columns with `app(MediaReferences::class)->register()` in its provider, so the library counts and moves them too; a saved earlier version is registered with `countsAsUse: false`, since it should follow a move but never keep an image from being deleted.

Read a setting from any view with `\App\Support\ThemeOptions::get('key', $default)`. It is memoised per request and safe in views that render before the layout.

### 2.3 Demo products and posts

A theme may install demo `products` and `posts` with `App\Services\DemoContentService::install($slug, $definition)`, which adds them only while the catalog is empty or entirely demo content. A product entry takes `name`, `price`, `sale`, `quantity`, `views`, `image` and `description`, and may also carry:

- `images`: more pictures after the main one (storage paths);
- `categories`: category names; a category the store lacks is made and removed again with the demo;
- `attributes`: `{"Origin": "Sagada"}` or `[{"group": "Roast", "name": "Level", "value": "Light", "card": true, "filter": true}]`; an attribute the store lacks is made (group default Details) and removed again with the demo.

A theme or extension adds its own extras with `DemoContentService::afterProduct(fn (Product $product, array $definition, string $slug) => …)`.

### 2.4 A theme with storage of its own

```json
{ "editor": "admin.example.panel", "storage": "own" }
```

A theme that declares `"storage": "own"` keeps its settings and page designs in tables of its own (from its `database/migrations`, named with its own prefix) and only reads core. Switching to it sets `identity.active_theme` and nothing else. Uninstalling it rolls its migrations back, so its tables go with it.

`editor` names the route of the theme's own editor; the Themes page links to it. A theme that brings code of its own (an editor, routes, listeners) names its `provider`; its `src/` is autoloaded at runtime by the extension kernel, not by Composer, and the provider boots whenever the theme is installed, live or not, so it must act only while the theme is live and never write data as it boots. A theme with its own editor, such as Xelga (installed beside core from its own repository), is the worked example of all three.

### 2.5 An entry in the admin menu

An extension (in `extension.json`) and a theme (in `theme.json`) may add entries to the admin side menu with `admin_nav`, a list of entries:

```json
"admin_nav": [
  {
    "group": "Storefront",
    "after": "themes",
    "key": "demo",
    "label": "Demo Theme",
    "route": "admin.demo.panel.index",
    "icon": "layers",
    "permission": null,
    "keywords": ["demo", "theme editor"]
  }
]
```

- `group` names a group the menu already has (Sales, Catalog, Storefront, Marketing and so on); a package never creates a group, and an entry for a group that does not exist is dropped. With no `group`, `after` may name a group's segment (`sales`) to stand on its own directly below that group, or a top-level entry (`dashboard`) to stand directly after it (see below).
- `after` is the `key` of the entry to sit behind; otherwise the entry goes last in its group.
- `key`, `label` and `route` are required. Core's own entries win a key collision, so pick a key of your own (the package's slug). An entry whose route is not registered is left out.
- `icon` is one of the menu's icon names (`layers`, `monitor`, `modules` and so on; `modules` when left out). `permission`, when set, is a permission the admin must also hold; the route's own permission (see `docs/admin-permissions.md`) is always checked.
- `keywords` are extra words the command palette finds the entry by.
- `enabled_setting` (`{"group": ..., "key": ...}`) hides the entry while that row of core's `settings` table is `'0'`.

An extension's entries count while it is enabled. A theme's count while it is installed, live or not, so a theme's editor can be reached before the theme goes live. Pages under the entry's own address (its route and the pages below it) light the entry in the menu and the breadcrumbs.

**A top-level dropdown.** An entry with no `group` whose `after` names a top-level entry stands at the top level of the menu, directly after it. It may carry `children`, which makes it a dropdown that opens them in the given order:

```json
"admin_nav": [
  {
    "after": "dashboard",
    "key": "demo",
    "label": "Demo Theme",
    "route": "admin.demo.panel.index",
    "icon": "layers",
    "children": [
      { "key": "colors", "label": "Colors", "route": "admin.demo.panel.show", "params": { "section": "colors" } },
      { "key": "blog", "label": "Blog", "children": [
        { "key": "categories", "label": "Categories", "route": "admin.blog-categories.index" },
        { "key": "posts", "label": "Posts", "route": "admin.blog.index" }
      ] }
    ]
  }
]
```

- A child is a link (`key`, `label`, `route`, and `params` for the route when it takes any) or, at the first level only, a `label` with `children` of its own, which are links. Deeper levels and malformed children are left out.
- Each child is checked like an entry: its route must be registered (a link into an extension that is switched off is left out), the admin must be allowed to open it, and its own `permission` and `enabled_setting` apply. A label whose children are all hidden is left out, and so is a dropdown with nothing left to open.
- The dropdown is not a link itself; its `route` is still required: it is checked like any entry's, and the pages under its address light the dropdown. On those pages the child whose route is the page's and whose `params` all match the page's own lights (the one naming the most parameters wins); with none, the dropdown opens.
- The command palette finds each link, under the dropdown's label.
- A theme's top-level entry counts only while the theme is live. Its editor stays reachable from the Themes page either way.

## 3. Page types

`home`, `category`, `product`, `search`, `brand`, `blog`, `page`, `cart`, `checkout`, `account`, `auth`. `App\Support\StorefrontPageType::current()` resolves the current one from the route, so a theme can tell its pages apart.

An extension with storefront pages of its own adds a page type for them from its service provider's `boot()`:

```php
\App\Support\StorefrontPageType::register('shop', 'Shop pages', ['marketplace.shop.']);
```

The first argument is the type (lower case letters, digits and underscores; core's own types are refused), the second its label, the third the route name prefixes it covers. Core's prefixes are matched first, so an extension never takes over a core page. `StorefrontPageType::all()` lists it and `current()` returns it on those routes. A type whose extension is switched off is not registered.

The extension's controller draws such a page through `App\Support\StorefrontPage::render()`, so the live theme can lay it out:

```php
return \App\Support\StorefrontPage::render('shop', 'marketplace::shop.show', [
    'title' => $shop->name,
    'subject' => $shop,
    'breadcrumbs' => [['label' => 'Shops', 'url' => route('marketplace.shop.index')], ['label' => $shop->name]],
    'shop' => $shop,
]);
```

When the live theme provides the optional view `extension-page` (section 4), that view draws the page; otherwise the extension's own view (the second argument) gets the data as given. A page type no extension registered always gets the extension's view.

## 4. Views the theme must provide

Core routes render these view names; the theme's `views/` folder is prepended to the view finder, so `home` is `views/home.blade.php`.

Always:

```
layouts.store  home  category.index  product.show  brand.index  brand.show  search.results
cart.index  checkout.index  checkout.confirmation  page.show  contact
account.dashboard  account.login  account.register  account.forgot-password  account.reset-password
account.profile  account.orders  account.order-detail  account.addresses  account.address-form
partials.product-card
```

While the extension exists on disk: `blog.index`, `blog.show` (blog); `review.submit`, `review.thankyou` (reviews).

Optional: `product.quick-view` (the quick view fragment; core answers 404 without it), `maintenance` (section 4.3), `not-found` (section 4.4), `sitemap`, `wishlist.index` (core draws its own inside the theme's layout with `partials.product-card`).

Optional, for extensions (section 9): `extension-page`, a page of an extension's page type. It receives `pageType` (the type), `title` (string or null), `subject` (the model the page is about, or null), `breadcrumbs` (a list of `{label, url}`, labels as plain text and links already through `SafeInput::link`, `url` null when there is none) and `page` (every value the extension passed, for the page's sections to read).


### 2.6 Who may use its admin screens

A theme declares its admin screens' roots the way an extension does, with a `permissions` block in `theme.json`; the keys start with the theme's folder name (`demo/panel`). A theme that declares none gets one root of its own, `{folder}/all`, labeled with the theme's name, covering every admin route its own controllers serve. `docs/admin-permissions.md` has the block's shape and rules.

### 4.1 The layout

`layouts/store.blade.php` is rendered through the core component `x-store-layout` (`App\View\Components\StoreLayout`), which hands it `siteName`, `navTree` (the composed main menu), `currencies`, `defaultCurrency`, `activeCurrency`, `cartCount`, `cartSubtotal`, `customerLoggedIn`, `customerUser`, `wishlistIds`, `wishlistCount` and the page title. The same bundle is shared with every view the page draws.

Pages start with `<x-store-layout :title="…">` and yield their content inside it.

### 4.2 Stylesheets

`css/theme.css` and `js/theme.js` are the theme's bundles, loaded on every page. CSS that only some pages need may live in `css/pages/*.css`; each file is its own build entry, and the page's view loads it, so the shared bundle stays small:

```blade
@push('head')
    @vite('resources/themes/{slug}/css/pages/checkout.css')
@endpush
```

### 4.3 Maintenance

Settings > Maintenance closes the storefront to shoppers. It is a store setting, not Laravel's `down` mode, and it never closes the admin or its sign-in. While it is on:

- Every storefront request from a shopper (signed-in customers included) is answered with status 503, a `Retry-After` header and `X-Robots-Tag: noindex`. Page views get the maintenance page; JSON requests and form posts that do not ask for HTML get `{"success": false, "message": …}`. Adding to the cart, checkout and every other storefront write are refused the same way.
- A signed-in admin sees and uses the whole store, with a small note above the page that the store is closed to shoppers. Core adds the note to any theme's page.
- Always open: the admin, routes outside the web group (the API, images, built assets), routes that skip the CSRF check (payment and courier webhooks), and the routes `config/maintenance.php` lists (the payment return page and the order confirmation).

The page is the live theme's `maintenance` view when it has one, else core's plain page. The view receives `$heading` and `$message`, both from core (`App\Support\Maintenance`), so every theme says the same words; print them as text. It is a whole page of its own (not inside `layouts.store`): links into the store would only lead back to it.

### 4.4 Not found

A storefront page that is not there (a GET from a shopper, not the admin, not JSON) is drawn by the live theme's `not-found` view when it has one, with status 404; otherwise core's error page. It receives nothing and draws inside the theme's own layout.

## 5. Reading core data

Product pages publish their data through `App\Support\PageContext` (`extract(\App\Support\PageContext::all(), EXTR_SKIP)`), which `ProductController::show` fills: `product`, `variantMatrix`, `variantTypes`, `effectivePrice`, `priceTiers`, `relatedProducts`, `sameBrandProducts`, `belowModules`, `reviewCount`, `averageRating`, and the rest of the product view's data. `CategoryController::show` publishes the category page's: `category`, `products` (the paginator), `subcategories`, `sort`, `settings`, `breadcrumbs` and the filter data. The price, variants, volume pricing and add to cart parts of a product page change together when a variant or a quantity is chosen, so a theme gives them one shared script scope.

### 5.1 Product attributes

Products carry attributes (Catalog > Attributes): named facts in groups, one value per product. Themes read them through `App\Support\ProductAttributes`:

- `ProductAttributes::card($product)`: the attributes marked "show on product cards", in order, as `[['name' => 'Origin', 'value' => 'Sagada'], …]`. Core's listings (category, search, brand, product grids, related products) eager load the `cardAttributes` relation (`ProductAttributes::CARD_RELATION`), so a grid costs no extra query.
- `$attributeGroups` on the product page (and in `PageContext`): `[['name' => 'Farm', 'attributes' => [['name' => 'Origin', 'value' => 'Sagada'], …]], …]`.
- `$availableAttributes` on category pages: the filterable attributes among the category's products, `[['slug' => 'origin', 'name' => 'Origin', 'values' => [['value' => 'Sagada', 'count' => 3], …]], …]`. A filter form sends `attr[{slug}][]={value}`; values of one attribute widen the match, different attributes narrow it.

### 5.2 Prices

A theme never picks a special itself. `App\Support\Pricing::display(Product $product, ?int $variantId = null, int $quantity = 1)` answers what the cart will charge and why, through the same shared resolver the cart uses (`App\Support\Pricing\PriceResolver`): the lowest of the regular price, every special running now for the shopper's customer group (the default group for guests) and every quantity discount the group and quantity reach; a special wins a tie. Specials and discounts may be for every customer group or one, and for every Variation or one: a Variation's own rows apply to that variant only. A fixed rule for every variant keeps the variant's difference from the product price, as the cart does. A variant that is switched off prices as the product.

It returns an `App\Support\DisplayPrice`:

| member | meaning |
|---|---|
| `price` (float) | what the cart charges for one unit |
| `regularPrice` (float) | the product's or variant's own price, before any special |
| `special` (`ProductSpecial` or null) | the special that set the price |
| `source` (`'special'`, `'discount'` or null) | which rule set the price |
| `endsAt` (Carbon or null) | the special's last moment, inclusive, in the store's time zone: count down to this, never to the end of its day |
| `endsAtIso()` | `endsAt` as ISO 8601 with the store's offset (`2026-10-31T21:30:00+08:00`), for a countdown script |
| `isSale()` | true when the regular price should be struck through beside `price` |
| `isSpecial()` | true when a running special set the price below the regular price (the Sale badge follows this) |
| `savingPercent()` | the saving as a whole percentage, 0 when none |
| `toArray()` | the same as plain values, for JSON and script data (`ends_at` is `endsAtIso()`) |

Format amounts with `money()`. A card draws:

```blade
@php $price = \App\Support\Pricing::display($product); @endphp
@if ($price->isSale())
    <s>{{ money($price->regularPrice) }}</s> {{ money($price->price) }}
@else
    {{ money($price->price) }}
@endif
```

`Pricing::tierQuantities(Product $product, ?int $customerGroupId)` lists every minimum quantity above 1 that a discount for the group names (its variants' own included), and `Pricing::tiers(Product $product, ?int $customerGroupId, ?int $variantId = null)` the "buy more, pay less" steps of the product (or one variant) as `[['qty' => 5, 'price' => 900.0], …]`. A page that shows several variants prices each with `display()` at those quantities.

A special runs from `starts_at` to `ends_at` (both store time, either may be empty). A special saved with a date and no time covers that whole day: it starts at 00:00:00 and ends at 23:59:59. To ask whether a special applies, use `$special->isRunningAt()` or the `ProductSpecial::runningAt()` and `forGroup()` query scopes rather than comparing the dates in a view. A discount's minimum quantity is `min_quantity`.

Core's listings eager load `specials`, so a grid costs no extra query. The product page also publishes the result as `$displayPrice` (and in `PageContext`), with `$activeSpecial` set when the price is below the regular price and a special set it.

### 5.3 Wishlist

The wishlist is stored for signed-in customers and kept in the session for guests; signing in merges the guest's list into the account (`App\Services\WishlistService`).

- Page: `GET /wishlist` (`wishlist.index`), view `wishlist.index` with `$products`.
- State: `GET /wishlist/state` (`wishlist.state`) answers `{"ids": [12, 7], "count": 2}`.
- Add: `POST /wishlist/items` (`wishlist.add`) with `product_id`; remove: `DELETE /wishlist/items/{product}` (`wishlist.remove`). Both need the CSRF token, are limited to 30 a minute, and answer `{"in": true|false, "count": n}`. Only an active product the shopper may see can be added.
- Every storefront view has `$wishlistIds` and `$wishlistCount` (shared by `x-store-layout`).

### 5.4 Product listings

A theme that lists products outside a category, brand or search page (a carousel, a tab, a block of its own) gets them from `App\Support\ProductFeed::get(array $criteria): Collection`, never from its own query.

| criterion | meaning |
|---|---|
| `filter` | `new` (default, newest by date available), `best_sellers` (most revenue, then most viewed), `on_sale` (an active sale special), `most_viewed`, `random`. An unknown value reads as `new`. |
| `ids` | hand-picked product ids, returned in the order given; unknown, inactive or hidden ids are dropped; an empty list returns nothing. `ProductFeed::parseIds('12, 7 31')` reads a typed list. |
| `category` | a category id; `subcategories` (default true) includes its descendants. A missing or switched-off category returns nothing. |
| `brand` | a brand id. A missing or switched-off brand returns nothing. |
| `limit` | 1 to 48, default 12, clamped. |
| `variants` | true also loads the active variants. |

Only active products are listed, through the customer-group visibility scope: a product kept for a group never reaches a guest or another group. The products carry `images`, `specials`, `brand` and the card attributes, plus `reviews_avg_rating` and `reviews_count` while reviews are enabled. Prices still come from `Pricing::display()` (section 5.2).

### 5.5 The cart

A cart keeps every line until the shopper removes it or buys it, whatever happens to its product, and the shopper ticks the lines to order. Core answers each line's state in one place (`App\Support\CartLineState`); a theme reads it and never works it out:

| `state` | when | `note` | can be ticked | links to its product | variation can be changed |
|---|---|---|---|---|---|
| `ok` | can be ordered | none | yes | yes | yes, when the product has variations |
| `short` | stock is tracked, the store blocks orders beyond stock, and fewer are left than the line asks for | `Only N left` | no | yes | yes |
| `out` | as `short`, with none left | `Out of stock` | no | yes | yes |
| `variation` | the product is for sale but the line's variation is not (deleted, switched off, or the product now needs one) | `Variation unavailable` | no | yes | yes |
| `gone` | the product is deleted, switched off or hidden from this shopper | `Product unavailable` | no | no | no |

The chosen lines are those ticked and `ok`. They alone are ordered and priced: the subtotal, the shipping estimate, the checkout page, shipping rates, coupons, free shipping rules and payment rules all work on them. The item count in the header counts every line. A `short` line that is brought down to what is left is ticked again; adding a product already in the cart ticks its line.

Each line reaches a theme in one shape (`CartService::presentLine()`), on the cart page, in the mini cart and in every cart write's answer:

| key | |
|---|---|
| `id`, `name`, `variant_label`, `quantity` | the line |
| `price`, `line_total` | the unit price for this shopper and the line's total, as floats |
| `image`, `image_url` | the picture's path, and its cart-sized copy (null when none). A gone product keeps the picture the line was added with. |
| `url` | the product page, or null for `gone` |
| `state`, `note` | as above; `note` is null for `ok` |
| `selected` | the checkbox is ticked (always false unless `ok`) |
| `selectable` | the checkbox can be ticked |
| `can_change_variation` | the line offers the variation window |
| `max` | how many can be had, given only for a `short` line or when five or fewer are left; null otherwise |

The `cart.index` view receives `cartLines` (the presented lines, in cart order), `lineStates` (state by line id) and `subtotal` (the chosen lines'), beside what older themes read: `items` (the `CartItem` models), `outOfStockIds` (`short` and `out` lines), `unavailableIds` (`variation` and `gone`), `hasOutOfStock`, `hasUnavailable` and `cartGroups`. A theme that knows nothing of ticking still works: every line starts ticked, and checkout orders what can be bought.

Routes (storefront, CSRF; a line must be in the visitor's own cart, else 403):

| route | name | body | |
|---|---|---|---|
| `PATCH /cart/selection` | `cart.selection` | `{items: [ids], selected: bool}` | ticks or unticks lines; only buyable lines are ticked |
| `GET /cart/{line}/variations` | `cart.variations` | | what a variation window needs (below); 422 when the line has no variation to change to |
| `PATCH /cart/{line}/variation` | `cart.variation` | `{variant_id}` | changes the line's variation; answers `line_id` and `merged` too |
| `PATCH /cart/{line}` | `cart.update` | `{quantity}` | raising stops at the stock (`stock_warning`, `available_stock`); a line over it can come down |
| `DELETE /cart/{line}` | `cart.remove` | | |
| `POST /cart/add` | `cart.add` | `{product_id, quantity, variant_id}` | answers `line_id` too; refused with 422 and core's reason in `message` |
| `GET /cart/mini` | `cart.mini` | | `{items, subtotal, count, groups}`, `items` as presented lines |

The cart page, `cart.mini` and `cart.variations` are sent with `Cache-Control: no-store`, so a browser never shows a kept copy of a cart. A page brought back from the browser's history reads `cart.mini` again for its header count.

Every cart write (`cart.add` included) answers `{success, count, subtotal, lines, groups}`, plus what the route adds, so a page draws the server's answer rather than working the cart out itself. `cart.add` adds `line_id`, the line it made or grew, so a page can show the product just added first.

`cart.variations` answers `{success, message, data}`, where `data` is:

```json
{
  "line": { "id": 41, "variant_id": 7, "quantity": 1 },
  "name": "Demo Shirt",
  "image_url": "https://example.com/img/cache/cart/shirt.webp",
  "types": [ { "id": 3, "name": "Size", "values": [ { "id": 11, "name": "S" }, { "id": 12, "name": "M" } ] } ],
  "variants": [
    { "id": 7, "values": [11], "label": "S", "price": 300.0, "stock": "in", "left": null, "image_url": "..." },
    { "id": 8, "values": [12], "label": "M", "price": 310.0, "stock": "low", "left": 3, "image_url": "..." }
  ],
  "current": [11]
}
```

Only switched-on variations are listed, with the values they use. `stock` is `in`, `low` or `out` (`in` whenever stock is not counted); `left` is given only for `low`. Costs and stock counts above five are never sent. Choosing a variation the cart already holds merges the two lines, their quantities added and capped at the stock.

The window is the theme's: a native dialog with focus moved into it, kept inside it and returned to the line afterwards, closed with Escape. With groups (section 9.2), a line that cannot be bought stays in its own group, at its end.

A guest's cart is kept for 30 days (`cart.guest_days`) by an encrypted, server-only cookie named after the session cookie with `_cart` added. Signing in or registering moves it into the account; signing out drops the cookie.

### 5.6 Orders from the cart (checkout and payment extensions)

- An order is made from `CartService::checkoutItems()`, the chosen lines. Never read `$cart->items` to price or place an order.
- The lines an order bought carry its id (`cart_items.placed_order_id`). When an order is paid or placed, call `CheckoutService::clearPlacedLines($order)`; never delete a cart's lines wholesale, which would remove what the shopper left unticked or added while paying. It may be called from both a return page and a webhook, in any order.
- An order given up on goes through `UnpaidOrderAbandonment::abandon()`, which lets go of its lines too.
- An order total provider works on `TotalsContext::$items`, the lines being ordered.

### 5.7 Delivery options at checkout

Every order needs a delivery method: core has no "no shipping needed" product or setting, so a cart with no delivery option for its address cannot be ordered. The options come from the enabled shipping extensions, quoted on the server for the chosen lines and the address.

- The `checkout.index` view receives `$shippingMethods` (the quotes for the default address: `key`, `name`, `cost`, and `estimated_days` when known) and `$shippingMessage`, which is null while there are options and otherwise the sentence to show.
- `POST /checkout/shipping-rates` (`checkout.shipping-rates`, body `{"address_id": …}`) answers status 200 with `{"methods": [...], "message": null}`. With no option it answers status 200 with `"methods": []` and one of these in `message`:
  - `No delivery option is available for this address. Check the address, or contact the store for help.` when no method the store offers covers the address and lines.
  - `We could not get delivery options for this address right now. Please try again in a few minutes.` when a rate provider failed while quoting.

  It is rate limited (status 429 when asked too often).
- `POST /checkout/place` (`checkout.place`) refuses an order whose delivery method is not one quoted now, and makes no order. A form post is redirected back with the error under the field `shipping_method` (`$errors->first('shipping_method')`); a request that asks for JSON gets status 422 with `{"message": …, "errors": {"shipping_method": [ … ]}}`. The message is one of the two above when there is no option at all, `That delivery option is no longer available. Choose one again.` when the key sent is not among the quotes, and Laravel's required message when no key is sent.
- A theme says the message where the shopper chooses the address, and does not let them go on to payment or place the order while there is no option. The default theme also returns to the address step if the options disappear on the payment step (after a quantity change, say).

## 6. Menus

Menus are core data, edited at Content > Menus (`nav_menus`, nested `nav_menu_items` with ten item kinds and mega menu options). The theme draws the main menu from `$navTree` (`App\Support\NavTree::for('main')`), a list of resolved nodes with `label`, `url`, `children`, `accent`, `mega`, `banner`, `html`, and any other menu from `NavTree::for($key)`, for example the `footer` menu. A theme links its "Edit menus" button to `route('admin.menus')` behind `Route::has()`.

## 7. Behavior the theme must keep

- Prices come from `App\Support\Pricing::display()` (section 5.2); the theme never computes a price.
- Add-to-cart, variant selection, quantity, ticking and a line's variation post to core's `cart.add`, `cart.update`, `cart.remove`, `cart.selection` and `cart.variation`; a theme never changes a cart any other way.
- A cart page or drawer draws each line's state and note from core (section 5.5) and draws the server's answer after every change.
- Checkout from a cart page or drawer waits until every cart write still being saved is answered, then goes on only if a line is still ticked, so the checkout page never shows a line the order will not contain.
- A button that makes the page wait on the server (a request or a navigation) shows at once that it is working, and a second press does nothing unless repeats are meant (add to cart adds one more each time). The default theme does this with one class, `is-busy` (`css/parts/busy.css`: a spinner in place of the label, same size, still under reduced motion), always paired with `aria-busy="true"`, set from Alpine bindings or by `busy(el, on)` in `js/ui/busy.js`; that file also marks the pressed button of every plain POST form and ignores a second submit (opt out with `data-no-busy`), and clears every busy button when a page comes back from the browser's history.
- A cart page or drawer draws the groups `CartGroups::for()` returns when they are not null (section 9.2), each line once, under its group.
- The reviews block renders only when `\App\Support\Reviews::enabled()`.
- SKU and model are internal and never shown.
- Sale countdowns hide when the end date is more than a year away.
- Phone numbers print with the country dialling code (`App\Support\Phone::display`).
- Order status badges use the status's tone (`App\Support\StatusTone`).
- Every page works on phone, tablet and desktop.
- Links and pictures a merchant enters go through `App\Support\SafeInput` (a path, an anchor or an http(s), mailto or tel address; storage paths for pictures). Print them with `{{ }}`, never `{!! !!}`, and pass anything that goes into a script through `@js()`.
- No CSS or JavaScript inline in Blade; everything goes through `css/theme.css` and `js/theme.js`. The only exception is a merchant's own `custom_css` setting, which a theme prints filtered.

## 8. Checklist for a new theme

1. Start from a copy of a theme that keeps the contract: `tests/fixtures/themes/sample` is a plain one, `resources/themes/default` the bundled one. Change `name`, `version`, `description` in `theme.json`.
2. Set the theme's colors and fonts in `css/theme.css`.
3. Keep every view in section 4.
4. `npm run build`, then Themes > Install. The install check names anything missing.
5. `php artisan test --filter=ThemePackagesTest` passes with the new theme on disk (the contract test checks every theme in `resources/themes`).

## 9. Extensions inside a theme (hooks API 1)

An extension can add to the storefront without editing a theme, and a theme can show what extensions add without knowing them. Every hook below is optional on both sides: with no extension registered, every theme draws as before, and a theme that ignores a hook still works.

These names are API 1 of the hooks. Renaming or removing any of them, or changing a shape below, is a new API version.

### 9.1 Pages of an extension's page type

Section 3: the extension registers a page type and draws its pages with `StorefrontPage::render()`; a theme that wants to lay such pages out provides `extension-page` (section 4).

### 9.2 Cart groups

An extension may split the cart's lines into groups a theme draws under their own header, such as one group per seller. It implements `App\Contracts\CartLineGrouper` and registers the class from its provider's `boot()`:

```php
\App\Support\CartGroups::use(\Extensions\Marketplace\Cart\SellerGrouper::class);
```

One grouper per store: a second, different one is refused and logged. The grouper receives the cart's `CartItem` lines and returns a list of groups. Core checks the answer and hands themes `CartGroups::for($items)`, which is null for the plain cart (no grouper, a grouper that threw or answered nonsense, an empty cart) or:

```json
[
  { "key": "other", "label": "", "url": null, "image": null, "lines": [43], "shipping": null },
  { "key": "shop-12", "label": "Demo Store", "url": "https://example.com/shops/demo-store",
    "image": "https://example.com/storage/shops/demo-store-logo.png",
    "lines": [41, 42],
    "shipping": { "label": "Shipping from this shop", "amount": 120.0, "note": "Ships in 2 days" } }
]
```

- Every cart line is in exactly one group, in cart order: the first group that names a line keeps it, and lines no group names are collected in a first group with the key `other` and an empty label. A theme draws it first, under a neutral header of its own ("Other items") when other groups follow, so those lines never read as part of a seller's group; when `other` is the only group, it may draw it as the plain list.
- `key` is 1 to 40 lower case letters, digits or hyphens, unique; `other` is core's. At most 50 groups (`other` among them); lines of groups past that go to `other`.
- `label` is plain text up to 80 characters, `note` up to 160; `url` is a link `SafeInput::link` keeps, else null; `amount` is a non-negative number or null; `shipping` is null when it says nothing.
- `image` is optional: a small picture for the group's header, such as a seller's logo. Core keeps an http(s) address or a path from the site's root (`/storage/...`), else null. Send a square picture of about 100 pixels or more; a theme draws it small (about 32 pixels) beside the title, fitted inside a square, with empty alt text since the name is beside it, and hides it when it fails to load.
- Shipping in a group is information for the shopper. What the order costs is still worked out by core's checkout.

Where it reaches a theme: the `cart.index` view receives `$cartGroups`, `GET /cart/mini` (`cart.mini`) answers `groups` beside `items`, and every cart write answers `groups` too. A theme that draws a cart draws a header per group when `groups` is not null (section 7); the totals, the coupon and the checkout button are unchanged. A line that cannot be bought stays in its own group, drawn at the group's end, never in a shared "Unavailable" block; a group with a title may have its own checkbox for its lines.

### 9.3 Account menu

An extension adds links to the customer's account menu from its provider's `boot()`:

```php
\App\Support\AccountMenu::add('marketplace.account.shops', 'My shops', 'store');
// add(string $route, string $label, string $icon = 'file', ?string $match = null, int $position = 100)
```

A link is a route name, never an address. `AccountMenu::links()` returns, by position (then in the order added), the links whose route exists and needs no parameters: `[{url, label, icon, match, current}]`. `label` is plain text up to 40 characters, to be printed with `{{ }}`. `icon` is one of `file`, `wallet`, `return`, `store`, `star`, `gift`; a theme draws one it lacks as `file`. `match` is the route name pattern (`{route}*` by default) and `current` is true on a route it matches, for `aria-current`.

Core's own links (dashboard, orders, addresses, wishlist, profile) are not in the list: a theme keeps drawing them, then draws these after them.

### 9.4 Checkout page

One extension may draw the checkout page itself (a checkout split by seller, say), from its provider's `boot()`:

```php
\App\Support\CheckoutPage::use(\Extensions\Marketplace\Http\CheckoutController::class);
```

While it is registered, the `checkout.index` route calls that controller: its `__invoke()`, else its public `index()`, with method injection. The controller's own middleware (from `HasMiddleware::middleware()`, or `getMiddleware()` for one registered in its constructor) runs first, after the route's, as it would on a route of its own; `only` and `except` are read against the method called. Only that page changes hands. The route, its middleware (signed-in customers only, not indexed) and every other checkout route (`checkout.place`, `checkout.address.save`, `checkout.shipping-rates`, `checkout.confirmation`, the payment returns) stay core's, so the order is placed, priced and paid through core's checks, CSRF included. The extension's page posts to them as core's page does.

The controller handles every state the page can be opened in, an empty cart included: core's page sends a shopper with an empty cart, or with nothing chosen, back to `cart.index` before anything else, and the extension's page must do the same (or draw its own empty state), since core's check does not run for it. It draws `CartService::settleForCheckout()`, the chosen lines after unticking any that can no longer be bought (section 5.6).

When the class is missing, or is neither invokable nor has a public `index()`, core draws its own checkout and logs the problem. One registration per store: a second, different one is refused and logged. Unregistered, nothing changes.

The extension's view draws inside the live theme's page frame when the theme has one (section 9.6):

```blade
@extends(view()->exists('extension.page') ? 'extension.page' : 'marketplace::layouts.plain')
```

### 9.5 Order panels

An extension adds fragments to the customer's order pages from its provider's `boot()`:

```php
use App\Support\OrderPanels;

OrderPanels::add(OrderPanels::ROW_AFTER, fn (\Illuminate\Support\Collection $orders) => [/* order id => fragment */]);
OrderPanels::add(OrderPanels::DETAIL_SUMMARY, fn (\App\Models\Order $order) => new \Illuminate\Support\HtmlString('…'));
OrderPanels::add(OrderPanels::DETAIL_ACTIONS, fn (\App\Models\Order $order) => view('marketplace::orders.actions', ['order' => $order]));
```

| slot | where a theme draws it | the callable receives | it returns |
|---|---|---|---|
| `order.row.after` | under each row of `account.orders` | the page's orders, once (so it can read what it needs in one query) | fragments keyed by order id |
| `order.detail.summary` | inside the order summary of `account.order-detail` | the `Order` | one fragment |
| `order.detail.actions` | with the actions of `account.order-detail` (back to orders, cancel) | the `Order` | one fragment |

A fragment is an `Htmlable` (a rendered view, an `HtmlString`), printed as given, so the extension escapes every value it puts in one, as any Blade view does. A plain string is text: core escapes it, so `"Sold by {$shop->name}"` is safe, and markup comes only from an `Htmlable`. A fragment for an order not on the page, or anything that is neither, is dropped. A callable that throws, or a view that fails to draw, is reported and left out; the page still draws. Fragments of one slot are joined in the order they were added. Unregistered, nothing is drawn.

A theme draws them with:

```blade
@php $orderPanels = \App\Support\OrderPanels::rows($orders); @endphp   {{-- once, before the rows --}}
{{ $orderPanels[$order->id] ?? '' }}                                       {{-- under a row --}}
{{ \App\Support\OrderPanels::render('order.detail.summary', $order) }}
{{ \App\Support\OrderPanels::render('order.detail.actions', $order) }}
```

The order pages are the customer's own: core's controller has already checked the order belongs to the signed-in customer before the theme draws it. A callable reads only what that customer may see.

### 9.6 Pages an extension draws itself: frames, snippets, classes

Checkout steps, account pages (returns, store credit, "My shops") and similar pages keep a fixed layout: no template, no sections. The extension's controller returns its own view, and that view draws inside the live theme's frame when the theme has one:

```blade
@extends(view()->exists('extension.account') ? 'extension.account' : 'marketplace::layouts.plain')
@section('title', 'Returns')
@section('content') … @endsection
```

These views are un-namespaced, so they exist only while the theme that provides them draws the store (its `views/` folder is first in the view finder). They are optional in this contract; a theme that provides them keeps their names and inputs within an API version.

| view | draws | input |
|---|---|---|
| `extension.page` | the page frame: header and footer, the trail, the title, the content | sections `title`, `content`; optional `$trail`, a list of `{label, url?}` after Home |
| `extension.account` | the same with the account menu beside it (the theme's links, then `AccountMenu::links()`) | as `extension.page`; `$trail` comes after "Your account" |
| `extension.status` | a status badge | `name`, `tone` (`StatusTone`: info, success, warning, danger, neutral), `large` (optional) |
| `extension.flash` | the session's `success`, `status` and `error` messages and validation errors | none |
| `extension.empty` | an empty state | `title`, `text` (optional), `link` (optional `{label, url}`, the url through `SafeInput::link`) |
| `extension.address` | one of the customer's addresses | `address` (`CustomerAddress`) |

A `CustomerAddress` carries `first_name`, `last_name`, `company`, `address_1`, `address_2`, `barangay`, `district`, `city`, `state`, `postcode`, `country` (the country's name), `country_code` (two letters), `country_id`, `telephone`, `telephone_display` (the number with its dialling code) and `is_default`. Any of them may be empty. `country` and `country_code` follow `country_id`; the country's row is `countryRecord`. A theme's address form posts the number as `telephone`.

Every input is printed as text. Inside the content, an extension that wants to look native uses the theme's published class list; for any other theme it uses its own view (`@includeFirst(["marketplace::themes.{$theme}.returns", 'marketplace::returns'])`). Its CSS goes in its own build entry pushed to `head`, never inline.

These class names are published for API 1 (the bundled theme draws them in its own style); renaming one is a new API version:

| area | classes |
|---|---|
| layout | `acct__block`, `acct__block-head`, `acct__head`, `acct__head--row`, `acct__title`, `acct__subtitle`, `acct__card`, `acct__pair`, `acct__pages` |
| buttons | `btn`, `btn--secondary`, `btn--accent`, `btn--danger`, `btn--sm`, `btn--lg`, `btn--block` |
| forms | `acct__form`, `acct__form-acts`, `field`, `field--full`, `field__row`, `field__label`, `field__error`, `input`, `select`, `select--sm` |
| money | `summary`, `summary__title`, `totals`, `totals--grand`, `totals__discount`, `totals__hint` |
| text | `muted` |
| color tokens | `--c-bg`, `--c-text`, `--c-muted`, `--c-accent`, `--c-accent-text`, `--c-button`, `--c-button-text`, `--c-border`, `--c-card`, `--c-error`, `--c-success` (each color scheme sets them, so extension CSS that uses them stays readable) |

### 9.8 The store credit page (bundled extension)

The `store-credit` extension gives the signed-in customer **Account > Store credit** (`GET /account/store-credit`, route `store-credit.account`, behind `customer.auth`): their balance, then their own ledger, newest first, 20 lines a page (Newer / Older): date, description, amount (+ or −) and the balance after it. It exists only while the extension is switched on, as does its account menu link (`AccountMenu`, icon `wallet`). It draws inside `extension.account` (section 9.6) when the theme has it, else in a plain page of its own, and every value is printed as text.

Other extensions may name ledger entries and fold runs of them into one line. They register from a listener of `store-credit.history`, which the page fires the first time it draws a history, so the order extensions boot in does not matter and no class is needed while store credit is off:

```php
use Extensions\StoreCredit\Models\CustomerTransaction;
use Extensions\StoreCredit\StoreCreditHistory;

Event::listen('store-credit.history', function (): void {
    StoreCreditHistory::describe(fn (CustomerTransaction $entry): ?string => $entry->order_id ? "Order {$entry->order_id}" : null);
    StoreCreditHistory::group(fn (CustomerTransaction $entry): ?string => $entry->order_id ? "order-{$entry->order_id}" : null);
});
```

- `describe($fn)`: `$fn(CustomerTransaction)` returns the line's text, or null for the entry's own description. Plain text, up to 200 characters.
- `group($fn)`: `$fn(CustomerTransaction)` returns a group key, or null. Consecutive entries with the same key become one line: the amounts added up, the text `describe` gives the first (oldest) entry, the date of the last (newest) one and the balance after it.
- With several registrations, the first that answers wins; one that throws is reported and skipped.
- Paging: lines are built from the newest entry on every page, so a folded line always sits whole on one page and pages never shift.

### 9.7 A theme's own hooks

A theme may let extensions add to its own editor (section types, blocks, page templates). Core knows nothing of these; each theme documents its own hooks in its own repository, and they are absent in any other theme.

### 9.9 Product card lines (API 1 addition)

An extension adds a short line to product cards ("Sold by Demo Shop", "Ships from Cebu") from its provider's `boot()`:

```php
use App\Support\ProductCardLines;

ProductCardLines::add('marketplace', fn (\Illuminate\Support\Collection $products) => [/* product id => fragment */]);
```

- `add(string $name, callable $fn)`: the name is 1 to 40 lower case letters, digits or hyphens, starting with a letter, usually the extension's name. A name that breaks this, or one already taken, is refused and logged.
- `$fn` receives the products of one list of cards at once (a page of a category, a product row, the wishlist), so it can read what it needs in one query, and answers fragments keyed by product id. A fragment is as in section 9.5: an `Htmlable` is printed as given, a plain string is text and core escapes it. A fragment for a product not in the list, an empty one or anything else is dropped. A callable that throws, or a view that fails to draw, is reported and left out; the page still draws.
- `ProductCardLines::for($products)` returns `[product id => HtmlString]` for the products that have a line: each extension's fragment inside `<div class="card__ext-line" data-ext="{name}">`, joined in the order the lines were added. Each callable runs once per call. With nothing registered it returns `[]` without looking at the products.

A theme calls `for()` once per list, where it has the list (a section's data, a listing page's paginator), never once per card, and draws a product's lines in one fixed place on its card: under the product name, before the price, inside `<div class="card__ext">`. Nothing is drawn for a product with no line. `ProductCardLines::has()` tells a theme whether any line is registered, so it can skip the call and any setting it reads for it.

A theme that ignores this hook still works. A theme that draws lines may offer a setting to hide them (Xelga does: Product cards > Show details from extensions); hidden, it does not call `for()`, so no extension is asked.

Where cards are drawn by script, in API 1 they do not show lines. The bundled theme draws every product card on the server (pages loaded with Load more included); the cart drawer and the cart page list cart lines, not product cards, and have no lines.

### 9.10 Sitemap URLs

An extension adds its own pages (a seller's shop at `/shop/{slug}`, say) to the store's XML sitemap from its provider's `boot()`. Themes take no part: the sitemap is written by the SEO extension's `sitemap:generate`.

```php
use App\Support\SitemapUrls;

SitemapUrls::add('marketplace', function (): iterable {
    foreach (Shop::where('is_active', true)->lazyById() as $shop) {
        yield ['loc' => route('marketplace.shop', $shop->slug), 'lastmod' => $shop->updated_at, 'changefreq' => 'weekly', 'priority' => '0.6'];
    }
});
```

- `add(string $name, callable $fn)`: the name follows section 9.9's rule; a bad or taken name is refused and logged. `$fn()` returns any iterable of entries; a generator suits a large set, since entries are read one at a time and never kept.
- An entry is `['loc' => …, 'lastmod' => …, 'changefreq' => …, 'priority' => …]`; only `loc` is required.
  - `loc`: an absolute `http` or `https` address on the store's own host and port (`APP_URL`), at most 2,048 characters, with no login and no `#fragment`.
  - `lastmod`: a `DateTimeInterface` or a date string, written as a W3C date.
  - `changefreq`: one of `always`, `hourly`, `daily`, `weekly`, `monthly`, `yearly`, `never`.
  - `priority`: a number, held between 0.0 and 1.0.
  - An entry that fails a check (another site, `javascript:`, a priority that is not a number, an unknown `changefreq`, a date that does not read) is skipped, and each source's skipped count is logged once.
- An address core already lists (home, categories, products, brands, blog posts, pages, contact) or that an earlier entry gave is listed once.
- A callable that throws is reported; the entries it gave before that stay, and the other sources still run.
- `SitemapUrls::all(array $listed = [])` yields the checked entries, `[loc, lastmod, changefreq, priority]` (unset values null). `$listed` holds addresses already written, as keys.

The sitemap lists core's pages first, then these, in the order the sources were added. A file holds at most 50,000 addresses; past that, the entries go into `sitemap-1.xml`, `sitemap-2.xml`, … and `sitemap.xml` becomes their index. With no source registered, the sitemap is what it was.

The storefront's `/sitemap` page (route `sitemap`) is a page for shoppers that the theme draws from named groups (categories, brands, pages, posts). Entries have no title to show there, so they reach the XML sitemap only.

### 9.11 Product panels (API 1 addition)

An extension adds fragments to the product page (who sells it, a delivery estimate, a size guide) from its provider's `boot()`:

```php
use App\Support\ProductPanels;

ProductPanels::add(ProductPanels::BUY_AFTER, fn (\App\Models\Product $product) => "Ships from {$city}");
ProductPanels::add(ProductPanels::DETAILS_AFTER, fn (\App\Models\Product $product) => view('marketplace::product.shop', compact('product')));
```

| slot | constant | where a theme draws it |
|---|---|---|
| `product.buy.after` | `BUY_AFTER` | in the buying column of `product.show`, after the add to cart controls |
| `product.details.after` | `DETAILS_AFTER` | full width, below the description, specifications and reviews and before related products |

- `add(string $slot, callable $fn)`: an unknown slot is refused and logged. `$fn` receives the `Product` the page shows and returns one fragment, or null for none.
- A fragment is as in section 9.5: an `Htmlable` is printed as given, a plain string is text and core escapes it, anything else is dropped. A callable that throws, or a view that fails to draw, is reported and left out; the page still draws.
- `render(string $slot, Product $product)` returns an `HtmlString`: the slot's fragments joined in the order they were added, with no element of core's around them. It is empty when nothing is registered or every fragment is. `has(string $slot)` tells whether anything is registered.
- A view may push its styles and scripts to the page's `head` and `scripts` stacks.

A theme draws a slot once, in a wrapper of its own, and no wrapper when there is nothing to draw:

```blade
@php $panel = \App\Support\ProductPanels::render('product.buy.after', $product); @endphp
@if ($panel->isNotEmpty())
    <div class="product__ext product__ext--buy">{{ $panel }}</div>
@endif
```

The bundled theme wraps the first in `<div class="product__ext product__ext--buy">` and the second in `<div class="wrap product__ext product__ext--details">`, where `wrap` is its page width. These class names are published for API 1. A theme that ignores this hook still works.
