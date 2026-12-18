# Admin permissions

Every admin route is checked against a permission before it runs. This page
explains the permission set, the shipped roles, how a route is mapped to a
permission, and how an extension or theme declares permissions for its own
screens.

The screen where roles are edited is **Settings > User Groups**. A "user
group" there is a role in the code (`roles` table, `App\Models\Role`).

## Roots and levels

A root is one admin area (Products, Orders, Coupons...). A user group holds
each root at one of three levels:

| Level | Stored as | Allows |
|---|---|---|
| None | nothing | the root's pages and menu items are hidden and answer 403 |
| Read | `{root}.view` | opening every page of the root (GET, HEAD) |
| Read/Write | `{root}.view` and `{root}.edit` | also every change (any other method) |

Read shows every page, button and form, the same as Read/Write; a change
made with Read is refused (see "Refusals" below). A root that never writes
offers None and Read only.

| Section | Root | Label | Levels |
|---|---|---|---|
| Overview | `dashboard` | Dashboard | Read |
| Overview | `reports` | Reports | Read |
| Sales | `orders` | Orders | Read, Read/Write |
| Sales | `couriers` | Couriers | Read, Read/Write |
| Sales | `abandoned-carts` | Abandoned carts | Read, Read/Write |
| Sales | `reviews` | Reviews | Read, Read/Write |
| Catalog | `products` | Products | Read, Read/Write |
| Catalog | `categories` | Categories | Read, Read/Write |
| Catalog | `brands` | Brands | Read, Read/Write |
| Catalog | `media` | Media | Read, Read/Write (upload, import, folders, rename, move, delete); see `docs/media-library.md` |
| Catalog | `tags` | Tags | Read, Read/Write |
| Catalog | `attributes` | Attributes | Read, Read/Write |
| Customers | `customers` | Customers | Read, Read/Write (signing in as a customer included) |
| Customers | `customer-groups` | Customer groups | Read, Read/Write |
| Marketing | `coupons` | Coupons | Read, Read/Write |
| Marketing | `email-campaigns` | Email campaigns | Read, Read/Write |
| Marketing | `stock-alerts` | Stock alerts | Read, Read/Write |
| Marketing | `seo` | SEO | Read, Read/Write |
| Content | `pages` | Pages | Read, Read/Write |
| Content | `blog` | Blog | Read, Read/Write (posts and blog categories) |
| Storefront | `home-page` | Home page | Read, Read/Write |
| Storefront | `themes` | Themes | Read, Read/Write |
| Extensions | `extensions` | Extensions | Read, Read/Write (the directory, modules, payments, shipping, and each module's settings page) |
| Settings | `settings` | Settings | Read, Read/Write |
| Settings | `users` | Users | Read (changing users and groups is the Administrator's alone) |
| Settings | `own-password` | Change own password | Read, Read/Write |

The catalog lives in `App\Support\AdminPermissions::ROOTS`; extensions and
themes add roots of their own (below).

## Shipped roles

| Root | Administrator | Store Manager | Staff |
|---|---|---|---|
| dashboard, reports | all | Read | dashboard Read |
| orders | all | Read/Write | Read/Write |
| couriers | all | Read/Write | Read |
| abandoned-carts, reviews | all | Read/Write | None |
| products | all | Read/Write | Read |
| categories, brands, media, tags, attributes | all | Read/Write | None |
| customers | all | Read/Write | Read |
| customer-groups | all | Read/Write | None |
| coupons, email-campaigns, stock-alerts, seo | all | Read/Write | None |
| pages, blog, home-page | all | Read/Write | None |
| themes, extensions, settings, users | all | None | None |
| own-password | all | Read/Write | Read/Write |

**Administrator** (role slug `super-admin`, `User::isSuperAdmin()`) passes
every check, including routes nobody mapped and roots added later. The user
group screen shows it with no rows. It cannot be deleted.

**A user with no role** can open only the screens every admin can: their own
profile, the search box, and old URLs that redirect. The first-run setup
creates an Administrator, and the users screen requires a role, so this only
happens when a role is taken away on purpose.

## Actions only the Administrator can take

These stay with the Administrator whatever a group holds, and are never
offered on the user group screen:

- creating, changing or deleting users and user groups (Users at Read still
  lets a group read the lists);
- uploading a theme or extension package (Extensions > Upload), installing
  and uninstalling extensions, and installing or removing theme packages:
  each runs code on the server;
- revealing a stored secret, and issuing or revoking API keys;
- writing raw HTML, CSS or script that the storefront prints: a custom
  HTML menu item, and any theme's custom code field.
  This is the `storefront.code` gate.

Rich text (a product's or category's description, a page's body, a blog
post's content) is edited by whoever holds those roots at Read/Write. A
change saved without `storefront.code` passes through an allow-list
(`App\Support\RichText`): headings, paragraphs, lists, links, images,
tables, quotes, code, video and audio, and inline styles for text and box
formatting stay; script, event handlers, forms, `javascript:` links and
styles that load anything are removed, and the admin is told so. Frames are
kept only from the hosts in `RICH_TEXT_EMBED_HOSTS`. Content nobody changes
is left as written, and commands and queued jobs are trusted. A model opts
in with `App\Models\Concerns\HasRichText`.

The route list is `super_admin_only` in `config/admin-permissions.php`. It
applies to writes; reading a reserved screen still follows the group.

## How a route is mapped

`config/admin-permissions.php` maps route name patterns to a requirement:

```php
'admin.products.*' => 'products',              // a root: GET needs Read, anything else Read/Write
'admin.orders.validate-coupon' => 'orders.edit', // one exact permission, whatever the method
'admin.profile.*' => '@admin',                 // any signed-in admin
'admin.extensions.upload' => '@super-admin',   // the Administrator only, said on purpose
```

A single route can also name its root itself with the route default
`permission_key`:

```php
Route::put('password', ...)->name('password.update')->defaults('permission_key', 'own-password');
```

The most specific pattern wins: an exact name, then the longest pattern.
Earlier, finer slugs a declaration may still name are read as their level:
`{root}.create` and `{root}.delete` as `{root}.edit`, `media.upload` as
`media.edit`, `customers.impersonate` as `customers.edit`, and
`extensions.upload` and `storefront.code` as the Administrator only.

**A route that nothing maps is the Administrator's only.** The test
`tests/Feature/Admin/Permissions/EveryAdminRouteIsMappedTest.php` walks every
core and bundled-extension admin route and fails on one nobody mapped.

The middleware (`App\Http\Middleware\EnforceAdminPermission`) runs in the
`web` group for every route named `admin.*`, carrying the `admin.session.cap`
middleware or a `permission_key` default, so extension and theme routes are
checked without registering anything.

## Refusals

A refused request gets one of three answers, with the words "You don't have
permission to change this." (`App\Support\PermissionRefusal`):

| Request | Answer |
|---|---|
| fetch, JSON or ajax | 403 `{"success": false, "error": "permission_denied", "message": "...", "data": null}` |
| form write (POST, PUT, PATCH, DELETE) | back to the same-site Referer (else the user's first admin page) with the typed input, never a password field, and the message as the session `error`, shown as a toast |
| opening a page (GET, HEAD) | 403 |

An authorization error raised inside an admin controller, policy or form
request (`$this->authorize()`, `Gate::authorize()`, a form request's
`authorize()`) answers the same way. The UI kit shows a JSON refusal once as
a toast for every `fetch`; a page script only stops, and can tell a refusal
apart with `resources/js/ui/permission-denied.js`.

## Declaring permissions in an extension or theme

Name your admin routes `admin.{your-slug}.*` and declare their roots with a
`permissions` block in `extension.json` (or a theme's `theme.json`). It is
read while the extension is enabled, or while the theme is installed and on
(`App\Support\PackagePermissions`):

```json
"permissions": {
  "sections": { "loyalty": { "label": "Loyalty", "priority": 100 } },
  "roots": [
    { "key": "points", "label": "Points", "section": "loyalty",
      "route": "admin.loyalty.points.index", "controllers": ["PointsController"] },
    { "key": "report", "label": "Points report", "section": "loyalty", "levels": ["view"],
      "route": "admin.loyalty.report", "routes": ["admin.loyalty.report", "admin.loyalty.report.*"] },
    { "key": "extensions", "routes": ["admin.loyalty.settings"] }
  ],
  "aliases": { "points_ledger": "points" }
}
```

- A short key becomes `{package}/{key}` (`loyalty/points`, stored as
  `loyalty/points.view` and `loyalty/points.edit`); a key with `/` is used
  as written. Keys hold letters, digits, `-`, `_` and `/`.
- `label` names the row on the user group screen. A root with no `label`
  joins an existing root instead: a core root by its own key (`extensions`
  above), or a package's by its full or short key.
- `section` names a section core has (`marketing`, `settings`...) or one the
  block declares; it defaults to a section named after the package. A
  section's `priority` places it among core's (core's run 10 to 80, Settings
  1000; 500 when left out). `group` is an optional subheading in the section.
- `levels` is `["view"]` for a root that only reads (its writes stay with
  the Administrator); it defaults to `["view", "edit"]`.
- `route` is the root's main page; `routes` are route name patterns. Both
  must start `admin.` and a literal segment (`admin.loyalty`), as below.
- `controllers` are controller classes inside the package's own namespace
  (its provider's): a short name is any class of that name there, a full
  name is used as written, and a name ending in `\` is a whole namespace.
  Core's controllers can never be claimed.
- `aliases` map a key the package used before to the one it uses now: a
  route default that names the old key keeps working, and the next sync
  hands the old key's grants to the new one.

One route can join any root with the route default `permission_key`:

```php
Route::get('/ledger', ...)->name('admin.loyalty.ledger')->defaults('permission_key', 'loyalty/points');
```

**No block.** A package that declares no `permissions` block gets one root
of its own, `{package}/all`, labeled with its name, covering every admin
route its own controllers serve that nothing else maps. It is never left to
the Administrator alone. The row is listed only while it covers a route, so
a bundled extension whose screens core maps (`config/admin-permissions.php`)
adds no empty row.

**Rows.** The permission rows of package roots are made when the package is
installed or enabled, and checked on every signed-in admin request against a fingerprint of the
declarations (`App\Support\PackagePermissionRows`); they are granted to the
Administrator. Uninstalling a package removes its `{package}/...` rows with
every group's grant of them.

**Still read, deprecated.** The earlier `admin_permissions` map in a
manifest (route name pattern => root or slug) is still read, for one release
cycle; a root it names that no longer exists falls to the package's own
root. `AdminPermissions::map()` from a service provider keeps working:

```php
use App\Support\AdminPermissions;

AdminPermissions::map(['admin.my-theme.*' => 'themes.edit']);
```

Core's own entries win any collision, and a declaration can never relax the
super-admin-only list. A declared route pattern must start with `admin.` and
a literal segment of its own (`admin.my-theme`, `admin.my-theme.*`); a
broader one such as `admin.*` is ignored.

## Checking permissions in code

Every permission slug is a gate ability (Read/Write includes Read:
`hasPermission('x.view')` is true for a group that holds `x.edit`), and the Administrator passes every gate:

```php
Gate::allows('orders.edit');
$user->hasPermission('orders.edit');
$user->isSuperAdmin();
@can('storefront.code') ... @endcan
```

A field that saves HTML, CSS or script the storefront prints must check
`Gate::allows('storefront.code')` before it writes a changed value. Leaving
an unchanged value as it is should stay allowed, so a manager can still save
the rest of the form.
