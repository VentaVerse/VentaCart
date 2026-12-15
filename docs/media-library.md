# Media library

The media library is the one place a store's pictures and videos live. Every
image field in the admin (product photos, Variant images, category and brand
images, the mega menu banner, a blog post's featured image, the logo and
favicon) and a theme's editor choose files from it, and the **Media library**
page (`{admin prefix}/media`) manages it: folders, uploads, imports from a web
address, renaming, moving and deleting.

Files live on the media disk under one root folder (`media` here), in folders
the admin arranges. A field stores the file's path, such as
`media/products/demo-001.jpg`, and every address is built from it with
`MediaUrl::for()`. The library knows which records use each path, so it
refuses to delete a file that is in use and renames or moves a file without
breaking the records that show it.

The library is shared code: everything under `app/Support/Media`, the
`MediaFile` model, the views `admin/media/index` and `components/media-library`,
the script in `resources/js/media-library` and the styles in
`resources/css/media-library`. An app adds its own side in its own provider
(here `App\Providers\MediaServiceProvider`): the places it stores paths, the
Gate abilities, and optionally its own sizes.

## Config keys

Every key lives in `config/media.php`.

| Key | Default here | Meaning |
|---|---|---|
| `disk` | `public` | The filesystem disk. It must use the local driver. |
| `root` | `media` | One folder name on the disk. Every path the library makes starts with it. |
| `url` | `/storage` | Base address of the disk. Null uses the disk's own `url`. A path keeps every address on the host the page was opened on. |
| `cache_dir` | `cache` | One folder name beside the root, holding the square copies. |
| `sizes` | `thumb` 200, `preview` 500 | Copy sizes by kind. A kind may add `max_bytes`, a cap its copy is re-encoded under and never falls back from. |
| `fixed_folders` | `[]` | Folders under the root that always show and cannot be renamed, moved or deleted. |
| `webp_to_jpeg` | false | Store an uploaded WebP picture as a JPEG. |
| `slug_names` | false | Turn stored names into lower-case slugs. |
| `limits.max_decode_pixels` | 36,000,000 | A picture with more pixels than this is never decoded for a copy. |
| `limits.max_decode_memory` | null | How far decoding a picture may raise PHP's `memory_limit`, in bytes; null is as far as PHP allows. A picture that needs more gets no copy, and its original shows (`DecodeMemory`). |
| `limits.copy_seconds_per_request` | 3 | Seconds of copy making one request may spend, besides the 12-copy cap, before it shows originals instead. |
| `limits.min_free_bytes` | 1,073,741,824 | An upload or import that would leave the media disk with less free space than this (1 GB) is refused. |
| `video.max_bytes` | 104,857,600 | The largest video an upload may be (100 MB). |
| `routes.enabled` | true | Mount the page and its endpoints. |
| `routes.prefix` | `admin` | The path prefix of the page and endpoints. |
| `routes.middleware` | `web`, `auth`, `admin.session.cap` | The middleware every library route carries, before its own rate limiter. |
| `guard` | null (the default guard) | The guard the signed-in admin is read from. |
| `layout` | the app's own admin page component, set per app in media.layout | The component the library page extends. |
| `picker` | the UI kit's `label`, `req`, `help`, `btns`, `btn` classes | The classes the image field's label, required mark, help mark, button row and buttons take; `help_component` names a component that draws the help instead. A key left out gives the field's own plain look. |
| `unused_folder` | `catalog` | The folder under the root whose unused files the page counts. Null hides that panel. |

Values for the two kinds of app the library serves:

| Key | App with a storefront | App with sales channels |
|---|---|---|
| `root` | `media` | `catalog` |
| `url` | `/storage` | null (absolute addresses) |
| `sizes` | thumb 200, preview 500 | from its settings, through its own `MediaSizes`; adds a capped size for channel pushes |
| `webp_to_jpeg` | false | true |

## Host requirements

- **Database: MySQL 8, or MariaDB 10.2 or later.** `media_files.path` uses a
  NO PAD binary collation (`utf8mb4_0900_bin` on MySQL 8, `utf8mb4_nopad_bin`
  on MariaDB), so names that differ by case or by a trailing space are kept
  apart. The tests run on SQLite, which compares exactly.
- **A local disk.** `MediaPath::assertConfig()` refuses any other driver at boot.
- **The root must not be a link.** Every write checks that no segment of its
  path is a symbolic link and that it stays inside the root, so a root that is
  a link refuses every write. Point the disk at the real directory instead.

## Adding the library to a page

```blade
<x-media-library />
```

The component prints the library's script and stylesheet and a JSON block,
`#media-library-config`, that the script reads each time it opens. It prints
once per page however many fields include it, and nothing for a guest or while
`routes.enabled` is off. The script and stylesheet print once they are built
(`MediaLibraryConfig::ASSETS`); before that the block alone prints, so a page
still renders. Every admin image field (`<x-media-picker>`) includes it;
a theme editor includes it in its own page.

The library draws its controls with the admin UI kit's classes (`.btn`, `.input`, `.select`,
`.seg`, `.menu` and the rest) and reads every value through `--ml-*` properties mapped onto
the kit's tokens (`resources/css/media-library/tokens.css`), so it follows the kit's look and
dark mode. A page that does not load the kit prints `<x-media-library standalone />` (the theme
editor does): the library then adds `mlib--standalone` and uses its own copy of those control
rules (`controls.css`) and values for the kit tokens that page does not define. Only the first
include on a page prints, so that page passes `standalone` there.

The block holds:

| Key | Meaning |
|---|---|
| `version` | `1`. |
| `token` | The CSRF token for the write endpoints. |
| `root` | The library root, such as `media`. |
| `urls` | An object, `{}` when empty: the endpoints the admin may call, by name. `browse`, `tree` and `usage` need `media.view`; `upload` and `import` need `media.upload`; `folder`, `rename` and `move` need `media.edit`; `delete` needs `media.delete`. An endpoint is listed only when its route is mounted and the admin holds its ability. Without `media.view` none is listed. |
| `can` | `{ view, upload, edit, delete }`: the abilities the admin holds. The script draws only the tools these allow; the server checks every request anyway. |
| `limits` | `maxBytes`, `maxSide`, `maxFiles` (per upload), `maxPaths` (per move or delete), `perPage`, `pathMax`, `folderNameMax`, `folderDepthMax`, `fileNameMax`, `searchMax`, `accept` (the listed picture extensions), `uploadAccept` (the picture types an upload or import may be), `videoAccept`, `videoMaxBytes` (the effective video cap) and `videoServerLimited` (true when PHP's upload settings set that cap). |

## The image field

```blade
<x-media-picker name="image" :value="$brand?->image" root="brands" kind="brands" label="Image" />
```

`<x-media-picker>` is a form field that stores library paths: it prints the library
(`<x-media-library />`), a hidden input named `name`, a preview of what it holds with
Remove, and a button that opens the library. Its props are `name`, `value`, `root` (the
folder it opens in when nothing is remembered, `products` or `media/products` alike),
`kind`, `mode` (`single`, or `multi` for a JSON array of paths), `limit`, `label`,
`trigger` (the button's words), `help`, `required`, `accept` (extensions it may choose)
and `bare`, which draws nothing and opens the library on a `media:open` event dispatched
at the field, with the control that asked as `detail.from`. A choice dispatches
`media:picked` (`{ paths, files }`) and an `input` event on the form.

Its behavior is the Alpine component `mediaPicker`, in
`resources/js/media-library/picker.js`; an app registers it once on its own Alpine with
`registerMediaPicker(Alpine)`. Its look comes from the `picker` config (the UI kit's classes) and `field.css`.
A form validates a field's value with `App\Support\Media\MediaImage`: a picture inside
the library that exists, never a video; values the record already held pass unchanged.

## Opening the library from script

The script sets `window.MediaLibrary` and then dispatches `media:ready` on
`document`, with the hook as `event.detail`. Code that may run first waits for
the event:

```js
function withMedia(use) {
    if (window.MediaLibrary) return use(window.MediaLibrary);
    document.addEventListener('media:ready', (e) => use(e.detail), { once: true });
}
```

The admin UI kit's `resources/js/ui/media-fields.js` gives other scripts `withMedia()` and
`openMedia()`, and holds every button marked `data-media-pick` (grayed with
`aria-disabled`) until the script has arrived. Every admin page loads it once, and the
library's own scripts use the same copy. `window.MediaLibrary.version` is
`1`.

### open(options)

Opens the library in a dialog and returns `{ close() }`.

```js
MediaLibrary.open({
    mode: 'multi',
    limit: 4,
    inUse: ['media/banners/summer.jpg'],
    kind: 'banners',
    folder: 'media/banners',
    title: 'Add photos',
    where: ['Main banner', 'Slides'],
    onChoose(files) {
        files.forEach((file) => addSlide(file.path));
    },
});
```

| Option | Meaning |
|---|---|
| `mode` | `'single'` (the default for `open()`) picks one file; `'multi'` picks several, numbered in the order they were picked. |
| `limit` | In `multi` mode, the most files that may be picked; `null` (the default) is no limit. |
| `value` | The path, or paths, the field already holds. They start picked, and the library opens in the folder of the first. |
| `inUse` | In `multi` mode, paths the field already shows. They are marked "Already added" and cannot be picked again. |
| `kind` | The kind of field, such as `'products'` or `'brands'`. The last folder is remembered per kind in the browser. Defaults to `'default'`. |
| `start` | The folder to open in when `value` holds nothing, before the folder remembered for its kind. The product form passes the main image's folder. |
| `folder` | The folder to open in when the field holds nothing and no folder is remembered for its kind. A folder that does not exist falls back to the root. |
| `accept` | Extensions that may be chosen. Other files stay visible but cannot be picked. Defaults to `limits.accept`, pictures only. Only an opener that passes video extensions may pick a video, and only then does Upload take videos. |
| `title` | The dialog's heading. |
| `where` | Strings that say what the file is for, shown under the heading: the first in bold. |
| `opener` | The element focus returns to on close. Defaults to the element that had focus when `open()` was called. |
| `onChoose` | Called once with the chosen files, in the order picked. Not called on cancel. |
| `onClose` | Called every time the dialog closes, after `onChoose`. |

`open()` throws when the page has no settings block. An admin without
`media.view` gets a small dialog saying they need it, and `onClose` still runs.

### mount(element, options)

Shows the library inside `element` and returns `{ go(path), refresh(), destroy() }`.
It takes the same options; `mode` defaults to `'multi'`, and the choose button
shows only with `onChoose`. `manage`, set to `true`, adds the management tools (rename,
move, delete, folder menus and the details panel), drawn only as `can` allows.
An element marked `data-media-mount` is mounted by the script itself, in manage
mode with `data-media-manage`, where videos may be uploaded too, and a button
marked `data-media-go="{folder}"` opens that folder in it. In both, Upload becomes a menu with "Import from a web
address" whenever the `import` endpoint is listed.

### The chosen file

Each item `onChoose` receives is the browse answer's entry:

| Field | Meaning |
|---|---|
| `path` | The library path. Store this. |
| `url` | The file's address, or `null`. |
| `thumb` | The square copy's address, or the picture's own when no copy could be made. Always `null` for a video. |
| `name` | The file name. |
| `folder` | The folder path. |
| `width`, `height` | Pixels, or `null` when not known (and always for a video). |
| `size` | Bytes. |
| `usedBy` | `{ total, label }`: how many records use the file and, when they are all one kind, that kind (`"products"`); `label` is `null` for a mix. |
| `type` | `image` or `video`. |
| `mime` | The stored type, or `null`. |
| `durationMs` | A video's length in milliseconds, or `null`. |
| `indexed` | Whether the file has a `media_files` row. A picker never offers a video without one until `php artisan media:index` runs. |

Store `path`, never `url`: the address depends on the disk and the domain, and
a path is what the library can find again when the file moves.

## Building addresses

`MediaUrl::for($path)` is the one place a file's address is built: each segment
is encoded on its own and nothing is decoded first. It returns null for a path
the guard refuses, so a template prints `MediaUrl::for($path) ?? ''`. No code in
the library builds a storage address by hand; `NoRawStorageUrlTest` scans for it.

`app(MediaCache::class)->url($path, 'thumb')` gives a square JPEG copy on a white
ground, `{cache_dir}/{path}-{side}x{side}.jpg`, made with GD the first time it is
asked for and remade when the original is newer. `url($path, 'thumb', true)` gives
the center square of the picture instead, filling the copy edge to edge
(`{side}x{side}c.jpg`); the admin's small list tiles use it, so a picture that is
not square is never shown with white bands. A page makes at most 12
uncapped copies per request and shows the original for the rest, so a cold page
still answers in time.

Pages show sized WebP copies, never an original. `MediaCache::sizedTarget($path, $width,
$height, $crop)` names one without touching the disk: `{stem}-{w}x{h}.webp` fitted on white
in a box, `{stem}-{w}x{h}c.webp` cropped to fill it, `{stem}-{w}w.webp` at a width that keeps
the picture's shape. `sized()` makes one, and never copies a copy. The store's
`App\Support\Images\ImageCache` gives pages those addresses for the sizes in
`config/images.php` (which the theme may replace), and a route under
`{media.url}/{cache_dir}` makes a missing copy the first time it is asked for, only at those
sizes. The cache folder can be deleted at any time; `php artisan media:cache` makes every
copy ahead of time.

Copies an earlier version of the library wrote beside each original, named
`{stem}_thumb.{ext}`, are no longer read or listed. `php artisan media:index
--prune` removes the ones whose original is beside them.

## Uploads, imports and videos

| Rule | Value |
|---|---|
| Picture types | JPG, PNG and WebP, decided by the file's content, never its name or the type a client or a remote server claims. The stored extension comes from the content. |
| Largest picture | 5 MB (`MediaRules::MAX_BYTES`) |
| Largest picture side | 6,000 pixels (`MediaRules::MAX_SIDE`) |
| Files per upload | 20 (`MediaRules::MAX_FILES`), at most one of them a video |
| Files per move or delete | 200 (`MediaRules::MAX_MOVE`) |
| Files per page when browsing | 60 (`MediaRules::PER_PAGE`) |
| Longest path | 255 characters (`MediaRules::PATH_MAX`); a write that would make a longer one is refused |
| Folder names | 1 to 60 characters, starting with a letter or number; at most 8 levels below the root |
| Video types | MP4, MOV and WebM, sniffed from the bytes (`VideoProbe`), up to the smallest of `video.max_bytes`, `upload_max_filesize` and `post_max_size` |

A stored name keeps the admin's own name, made safe: only the extension taken
from the content keeps a dot (so `shell.php.jpg` is stored as
`shell-php.jpg`), characters a path cannot hold become dashes, and a name
already taken in the folder, in any case and with any extension, gets `-2`,
`-3` and so on. The library never overwrites a file.

Every file in the library is public, so a JPEG loses its metadata when it is stored, by an
upload or an import (`JpegMetadata`). The primary picture is copied byte for byte keeping
only a JFIF header, the colour profile (APP2 ICC_PROFILE) and the Adobe marker (APP14):
EXIF, XMP, IPTC, the multi-picture index and comments go, between scans too, and the file
ends at the primary picture's end, so the secondary pictures a phone appends (each with its
own EXIF) go as well. A photo whose EXIF says it is turned keeps a minimal EXIF block
holding only that orientation. A JPEG whose structure cannot be read is drawn again with GD,
turned upright, which writes no metadata; one GD cannot draw either is refused.

A video is streamed to its file, never read whole into memory, and probed again
after it is stored. The server makes no thumbnail and no transcode; the
duration is read from the file's header when it can be. The web server serves
videos as static files and answers Range requests itself.

**Import from a web address** fetches one public picture for the server
(`Import\PinnedFetcher`). The host is looked up once, every address it gives
must be public, and the connection is pinned to the first, so a second lookup
that answers with an inside address is never made. Redirects are refused, only
the body is read, and the body stops at the picture cap. The picture is then
stored exactly as an upload is.

## Permissions

The shared code authorizes only through four Gate abilities. This store defines
each from the admin permission of the same slug (`MediaServiceProvider`), and a
super admin passes every one:

| Ability | Allows |
|---|---|
| `media.view` | browsing, searching, the folder tree and where a file is used |
| `media.upload` | uploading and importing from a web address |
| `media.edit` | making folders, renaming and moving |
| `media.delete` | deleting files and empty folders |

On **Settings > User Groups** they show as Media: View, Upload, Edit and Delete.
Making a folder needs `media.edit`, not `media.upload`, on purpose: a folder arranges the
library and uploads nothing, so a role that may only add files cannot reshape where
everyone's files live.
A migration renamed the earlier `media.create` permission to `media.upload`, so
every role that could add images can still upload; making a folder now needs
`media.edit`. The admin permission map (`config/admin-permissions.php`) names
the same permission for each route, so a request is refused before it reaches
the library too.

## Routes

The page and its endpoints are named `media.*` and mounted under
`routes.prefix` with `routes.middleware`:

| Route | Method and path | Ability | Limiter |
|---|---|---|---|
| `media.index` | GET `admin/media` | `media.view` | |
| `media.browse` | GET `admin/media/browse` | `media.view` | `media-reads` |
| `media.tree` | GET `admin/media/tree` | `media.view` | `media-reads` |
| `media.usage` | GET `admin/media/usage` | `media.view` | `media-reads` |
| `media.upload` | POST `admin/media/upload` | `media.upload` | `media-writes` |
| `media.import` | POST `admin/media/import` | `media.upload` | `media-writes`, `media-imports` |
| `media.folders` | POST `admin/media/folders` | `media.edit` | `media-writes` |
| `media.rename` | POST `admin/media/rename` | `media.edit` | `media-writes` |
| `media.move` | POST `admin/media/move` | `media.edit` | `media-writes` |
| `media.delete` | DELETE `admin/media/files` | `media.delete` | `media-writes` |

Each controller also reads `routes.enabled` on every request and answers 404
when it is off, so a cached route list cannot keep an endpoint open. The old
page address, `admin/catalog/media`, redirects to the page.

Counted per signed-in admin, per minute:

| Limiter | Requests | Covers |
|---|---|---|
| `media-reads` | 240 | browse, folder tree, where a file is used |
| `media-writes` | 60 | upload, import, new folder, rename, move, delete |
| `media-imports` | 10 | import from a web address, on top of `media-writes` |

Reads are generous because the library searches as the admin types; an import
makes the server download someone else's file, so it has the tightest limit. A
refused request answers 429 with a JSON `message` and a `Retry-After` header.

### What the endpoints answer

- `browse` takes `folder`, `page`, `sort` (`name` or `newest`) and `q`, and gives
  `folders` (each with `count`, the files inside at any depth), `foldersMore`,
  `files`, `total`, `page` and `lastPage`. A search looks through the whole root
  and, on its first page, also gives at most 50 folders whose own name matches.
  A missing folder answers 404; a read never makes a folder or writes a row.
- `tree` gives the folders as nested `{ path, name, count, fixed, children }`;
  `fixed` marks the root and the fixed folders.
- `usage` takes `paths[]` and gives, per path, `total`, `label` and `uses`, each
  kind with its count (`[{ label: 'products', count: 2 }]`).
- `upload` (`files[]` and `folder`) and `import` (`url` and `folder`) give the
  stored paths and their browse entries as `files`; `rename` gives `moved` and
  `path`, where the file or folder now is.
- A delete that holds files back answers 422 with `message`, `usage` (each held
  file with its `uses`) and `deleted`, what the same call did delete. A folder
  is deleted only when it is empty.
- Between a deploy and its migration, a write answers 503 with "The media
  library is being updated." before the disk is touched.
- Every refusal carries a JSON `message`; a validation refusal also carries `errors`.

The folder tree, the counts and search read one cached listing. Every write
through the library refreshes it at once; a change made on the disk by other
means shows within ten minutes (`MediaRules::TREE_TTL`).

## Telling the library where you store paths

The library protects only the paths it knows about. A package (an extension or
a theme) that stores library paths in its own tables registers them in its
service provider's `boot()`, so the library counts those records as uses,
refuses to delete a file they show, and rewrites them when the file is renamed
or moved:

```php
use App\Support\Media\ColumnReference;
use App\Support\Media\MediaReferences;

public function boot(): void
{
    $references = app(MediaReferences::class);

    // A column whose whole value is a path.
    $references->register(ColumnReference::path('lookbook_items', 'image', 'lookbook items'));

    // A JSON column; any string inside it may be a path.
    $references->register(ColumnReference::json('lookbook_pages', 'content', 'lookbook pages'));
}
```

The registry is one shared instance: always reach it through
`app(MediaReferences::class)`.

- `ColumnReference::path($table, $column, $label, $owner = null, $countsAsUse = true, $alsoIn = [])`
  is a column whose whole value is a path. `$label` is the kind of record as
  the admin reads it, plural. With `$owner`, uses that share an owner count
  once: the store registers a product's main image (`products.image` by `id`),
  its gallery (`product_images.path` by `product_id`) and its Variant images
  under "products", so a product that shows a picture three times is one
  product. `$alsoIn` names more path columns of the same table, read and
  rewritten in the same pass.
- `ColumnReference::json($table, $column, $label, $countsAsUse = true)` is a
  column holding JSON; every string inside it is compared. Every row is read on
  each lookup and move, so use it only for small tables (settings, page
  designs). A rewrite that would lose an integer too large for PHP is refused.
- A source on a table or column that does not exist yet skips itself.
- Anything else implements `App\Support\Media\Contracts\MediaReferenceSource`:
  `label()`, `countsAsUse()`, `owners(array $paths)` and
  `repointMany(array $moves)`, which points every stored copy of each `from`
  at its `to` in one pass and returns how many rows changed.

This store registers products, product images, Variant images, categories,
brands, menu items, settings, blog posts' featured images and order lines; the
bundled theme registers its page designs, drafts and saved versions. Settings
are registered whole, so a theme setting of type `media` or `images` is
protected without registering anything.

A source registered with `countsAsUse: false` is a record, not a use: its
copies follow a move, but it never stops a delete. Order lines are the
example; an order keeps showing the photo it was sold with after a move, and
shows a blank tile after the photo is deleted.

Comparison is exact: case-sensitive, and `_` and `%` are ordinary characters.
SQL only narrows the rows; every candidate is checked in PHP before it counts
or is written, and every write goes by primary key. A custom source must follow
the same rule. Every registered path column must hold at least 255 characters.

Pictures placed inside rich text (a description, a page's body, a blog post's
content) are not tracked: they do not count as uses, and a rename or move does
not rewrite them.

## Events

After the commit, the library fires `App\Support\Media\Events\MediaUploaded`
(`paths`, `userId`, `userName`, `source`: `upload` or `import`), `MediaMoved`
(`moves`, `from => to`) and `MediaDeleted` (`paths`). This store listens to
keep the storefront's smaller copies and its cached settings in step. A
`MediaMoved` listener must not call `move()` or `rename()`: the event fires
while the move lock is held.

## Writes and the caller's own transactions

The disk cannot roll back with the database. `delete()`, `move()` and
`rename()` throw a `LogicException` when called inside an open transaction;
call them after the caller's own transaction commits. `upload()`, `store()` and
the import are allowed inside one: if it rolls back, the file stays on disk
without a row and shows as unused.

## Commands

```bash
php artisan media:index
```

Adds a `media_files` row for every picture and video under the root that has
none, such as files copied onto the disk. A file whose content is not what its
extension says is skipped. It can run at any time.

- `--prune` also removes rows whose file is gone, and the `{stem}_thumb.{ext}`
  copies whose original is beside them. It removes no row while the root is
  missing, unreadable or empty, and keeps any row whose path it cannot check.
- `--force` lets `--prune` go ahead when most rows would go, which more often
  means the disk is unavailable than that the library was emptied.

```bash
php artisan media:recover
```

A rename or move writes its plan to `media-moves/` on the local disk before
the first file moves and removes it after the commit. A plan left behind by a
killed request or a power loss is reversed by this command, oldest first. It
refuses while a rename or move is running. Run it after any crash during a
rename or move.

## Upgrading

After updating the code, run the migrations:

```bash
php artisan migrate
```

They add `bytes`, `mime`, `duration_ms`, `created_by` and `created_by_name` to
`media_files`, let `width` and `height` be empty (a video has none), move
`path` to a NO PAD binary collation, rename `media.create` to `media.upload`,
and drop the `store_media` and `media_folders` tables, which nothing wrote. The
drop refuses while either table holds rows, and the column migration refuses to
roll back while `media_files` holds rows. No file moves and no stored path
changes.

Then `php artisan media:index` fills rows for files that have none, and
`php artisan media:index --prune` removes the old `_thumb` copies when you are
ready.

## Boundaries

The library writes only under the root, under the cache folder and under
`media-moves/` on the local disk. Nothing outside the root (the store's logo,
payment QR codes, a theme's files) can be listed, changed or deleted through it.
