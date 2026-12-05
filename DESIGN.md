# VentaCart admin design record

How the admin is built, written from the code as it stands. Scope: every
admin page, `resources/views/components/admin/**`, `resources/css/pages/**`,
`resources/js/admin/**` and the admin views of the bundled extensions. The
storefront, the themes and the theme editor are outside this record. Where this
file and the code disagree, one of them is fixed in the same change.

## The UI kit

The admin is drawn with a UI kit that VentaCart shares with a sister app. The
kit is a set of files that stay byte-identical in both apps:

- `resources/css/ui/` (plain CSS with custom properties; `accent.css` is the
  one file each app keeps its own, for its accent and sidebar colors),
- `resources/js/ui/`, `resources/fonts/ui/`,
- `resources/views/components/ui/` (`x-ui.*`: button, field, input, select,
  switch, table, pager, modal, drawer, confirm, toast, save actions, settings
  shell and sheet, and the rest),
- `resources/views/layouts/admin.blade.php` and `resources/views/layouts/admin/`
  (the frame: sidebar, header, account menu, theme switch, phone drawer,
  toasts, the shared confirm),
- `resources/views/ui/` (the specimen page at `/admin/ui`, every part in every
  state).

Never edit a kit file from VentaCart. A change the admin needs from the kit is
made in the kit and copied to both apps, or the app draws it with its own
classes. A script compares the two copies and fails on any difference.

The kit's tokens (`resources/css/ui/tokens.css`) are the only source of
color, type, spacing, radius, motion and layering. App CSS reads them and
never restates a value, so both themes (light and dark) follow without a
second rule.

## App CSS

Everything VentaCart adds beside the kit is small and lives in plain
stylesheets, never in Blade:

- `resources/css/pages/*.css`: one stylesheet per admin area (catalog,
  orders, customers, content, marketing, settings, dashboard, profile), each
  its own Vite entry, named by the pages that need it.
- `resources/css/pages/frame.css`: the pieces every admin page carries (the
  `[x-cloak]` rule, the scroll lock behind a dialog, the command palette and
  the stored-secret control). `AdminShell::frameEntries()` lists it with the
  admin script and Alpine, and every frame below loads that list.
- `resources/css/pages/auth.css`: the sign-in pages' layout beside the kit.
- An extension ships its own as `extensions/{name}/resources/css/*.css`.

Tailwind is not part of the admin. `resources/css/app.css` is a storefront
build only.

## Page frames

Every admin page renders through `x-admin.page`, `x-admin.settings-shell` or an
area's side-list component. All of them sit inside the kit's layout and load
the same app entries:

### `x-admin.page`

The standard page. The layout draws the page header from `title`, `line` and
the `actions` slot; `trail` (the page's ancestors, each `[label, url]`) and
`stamp` (a record's ids and dates) go to the layout as they are; `banners`
sit under the header. `styles` adds the page's own entries after the frame's.
The content sits straight in the kit's content region, so only the kit's
styles and the page's own apply.

`header` false draws no page header, for a page that draws its own. The
media library uses it: its view is shared with the sister app, so it draws its
own head with the kit's classes, and `config('media.layout')` names
`admin.page` as its frame.

### The editor page

A record editor (product, category, brand, attribute, page, order, customer
group) is an `x-admin.page` whose form is a `.pform` grid: the fields in
`.pform__main`, and a side column (`.pform__side`) with the record's status,
visibility and other short facts in sheets. Below 1200px the side card follows
the form; on a phone it shows on the first tab only. One form, one save: the
header's Save (`x-ui.save-actions`) is the only Save, and the back link in the
header is the way out, warning first when there are unsaved edits.

### `x-admin.settings-shell`

Every page under Settings sits in the kit's settings shell: the list of
settings on the left (`config/admin-settings-nav.php`, filtered to what the
user may open, with a search over each item's name, line and keywords) and
the page's own content in sheets on the right. Each setting keeps its own
address, form and save route. `/settings` shows the list with General beside
it; on a phone it shows the list alone, and every other settings page shows
its pane under a link back to the list. `back` turns the pane's header into a
record's header (one user, one template) with a link back to that setting's
list.

### Settings-shell side lists for areas with several pages

An area with several pages of its own uses the same kit settings shell with its
own list, through a component the area's extension ships:

- Fulfillment (`x-courier-fulfillment::space`): its settings, status mapping,
  pickup addresses and one item per courier integration.
- SEO (`x-seo::space`): the overview, review queue and slugs, each kind of
  content's meta, the traffic pages and the setup.
- Abandoned carts (`x-abandoned-carts::space`): the carts, notifications and
  recovered carts, then the rules, templates and settings.

The list is the area's own navigation. It never repeats pages that live in
another area of the sidebar.

## Extensions in lists

Wherever an extension is listed (Extensions, Payments, Shipping), its actions
come from one partial, `admin/extensions/partials/row-actions`: one main
button (Install or Update, Enable, or Disable) and a row menu with Configure
and Uninstall behind the kit's confirm. Configure shows but is unavailable
while an extension is off, because its pages only exist while it is on. A
required extension has no Disable or Uninstall. An extension's own settings
page puts the same partial in its header actions, so the switch reads the same
in the list and on the page.

## One door per page

Every admin page is reached from exactly one place: its sidebar entry, its
settings list item, or its area's side list. No row, card, button or link
points to a page that lives in another area. A second way in splits where a
merchant expects to find a page and doubles every label, permission and test
that has to agree. When two areas need the same data, each shows it in place,
or one names where the other lives in plain text.

## Components the app keeps

- `x-admin.page`, `x-admin.settings-shell`: the frames above.
- `x-admin.auth-shell`: the sign-in, forgot, reset, confirm and first-admin
  pages, on the kit's auth pattern.
- `x-admin.command-palette`: the dialog the header search (and Ctrl K)
  opens; destinations come from the sidebar and settings registries, records
  from a search endpoint.
- `x-admin.frame-bridge`: tells a framing admin page (the theme editor's
  panel) what the framed page shows.
- `x-admin.secret`: a stored secret drawn as one input-shaped box. Saved, it
  shows sixteen bullets plus the last four characters (passwords: bullets
  only), with show, copy, Change and a menu holding Remove behind a confirm.
  Show and copy fetch the value on demand, so a rendered page never carries
  it. A saved, untouched field posts nothing, so the server keeps the stored
  value; Remove is the only way to clear one. Logic in
  `resources/js/admin/secret.js`.
- `x-admin.scheduled-task`: one scheduled job's switch, frequency, last run
  and Run now, dropped into the owning extension's settings form and posted
  with it. The store runs every job from one `schedule:run` cron line; when
  that heartbeat has not fired for an hour the component says so and shows
  the line, because a job that is off and a server that runs nothing are
  fixed in different places.
- `x-admin.picklist`: a searchable multi-pick over a long list, with a live
  count.
- `x-admin.icon`: the icons the palette and the secret control use.

## Saving

One page is one save scope. A form the page names in its Save button and save
bar snapshots its fields on load; the bar shows when a field differs from the
snapshot, and leaving the page while it shows asks first. Submit releases the
guard; Discard reloads, because the server's copy is the only clean state.
Nothing auto-saves: a switch or checkbox never talks to the server by itself.
One-shot actions (Run now, Delete, Set default, test sends) are buttons with
their own confirm or toast. Validation failures bring the merchant's edits
back, and a toast states only what was saved.

## Rules

1. No CSS in Blade, including `style=` attributes. App CSS reads the kit's
   tokens.
2. No instructional text on a page. A field's explanation sits behind the
   label's question mark; placeholders show live state, never examples.
3. A list page's rows are plain server HTML, visible before any script runs.
4. A boolean setting is a switch; a checkbox means picking several; a radio
   means one of many.
5. Both themes, 390px to 1440px, every page, with no sideways scroll.
6. No em dashes anywhere, comments included.
