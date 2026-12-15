<?php

namespace Themes\Xelga\Panel;

/**
 * Checks the settings an editor sends for one item and returns them clean:
 * only known keys, the right types, numbers in range, choices from their
 * lists and references that point at items that exist. Errors are keyed by
 * the setting's path under settings (settings.px, settings.rules.2) with a
 * plain sentence each.
 *
 * A reference holds "inherit", the id of an item of its type, or, for a
 * color in a style, "scheme:<role>" (the matching role of the color scheme
 * of the area the part sits in).
 */
final class ItemSettings
{
    public const INHERIT = 'inherit';

    /** @var array<string, string> */
    private array $errors = [];

    public function __construct(private readonly PanelItems $items)
    {
    }

    /**
     * @return array{0: array, 1: array<string, string>}
     */
    public function clean(string $type, mixed $input, ?int $ownId = null): array
    {
        $this->errors = [];
        $in = is_array($input) ? $input : [];

        $clean = match (true) {
            isset(PanelTypes::PX[$type]) => $this->px($type, $in, $ownId),
            $type === 'color' => $this->color($in),
            $type === 'font' => $this->font($in),
            $type === 'items_per_row' => $this->itemsPerRow($in),
            $type === 'color_scheme' => $this->scheme($in),
            PanelTypes::isModule($type) => $this->fields(PanelTypes::styleFields($type), $in, 'settings.')
                + ['status' => $this->fields(PanelTypes::styleFields('status'), (array) ($in['status'] ?? []), 'settings.status.')],
            PanelTypes::isSchema($type) => $this->fields(PanelTypes::styleFields($type), $in, 'settings.'),
            $type === 'footer' => $this->footer($in),
            $type === 'theme_menu' => $this->menu($in),
            default => [],
        };

        return [$clean, $this->errors];
    }

    private function px(string $type, array $in, ?int $ownId): array
    {
        [$min, $max, $message] = PanelTypes::PX[$type];
        $px = self::int($in['px'] ?? null);
        if ($px === null || $px < $min || $px > $max) {
            $this->errors['settings.px'] = $message;

            return ['px' => $min];
        }
        if ($type === 'breakpoint') {
            $same = $this->items->list('breakpoint')->first(fn ($b) => (int) ($b->settings['px'] ?? 0) === $px && (int) $b->getKey() !== $ownId);
            if ($same !== null) {
                $this->errors['settings.px'] = $same->name . ' is already at ' . $px . ' px';
            }
        }

        return ['px' => $px];
    }

    private function color(array $in): array
    {
        $hex = strtoupper(trim((string) ($in['hex'] ?? '')));
        if (preg_match('/\A#[0-9A-F]{6}\z/', $hex) !== 1) {
            $this->errors['settings.hex'] = 'Enter a color like #1F6FEB';
            $hex = '#000000';
        }
        $opacity = self::int($in['opacity'] ?? null);
        if ($opacity === null || $opacity < 0 || $opacity > 100) {
            $this->errors['settings.opacity'] = 'Enter 0 to 100';
            $opacity = 100;
        }

        return ['hex' => $hex, 'opacity' => $opacity];
    }

    private function font(array $in): array
    {
        $source = in_array($in['source'] ?? null, ['google', 'system'], true) ? $in['source'] : 'google';
        $family = is_string($in['family'] ?? null) ? $in['family'] : '';
        $font = PanelTypes::font($source, $family);
        if ($font === null) {
            $this->errors['settings.family'] = 'Pick a family';

            return ['source' => $source, 'family' => '', 'weight' => 400, 'style' => 'normal'];
        }
        $weight = self::int($in['weight'] ?? null);
        $style = ($in['style'] ?? 'normal') === 'italic' ? 'italic' : 'normal';
        if ($weight === null || ! in_array($weight, (array) $font['weights'], true) || ($style === 'italic' && empty($font['italic']))) {
            $this->errors['settings.weight'] = 'Pick a variant the family has';
            $weight = 400;
        }

        return ['source' => $source, 'family' => $font['family'], 'weight' => $weight, 'style' => $style];
    }

    private function itemsPerRow(array $in): array
    {
        $sizes = [];
        $bad = [];
        foreach (PanelTypes::SCREENS as $screen => [$label]) {
            $row = (array) ($in['sizes'][$screen] ?? []);
            $n = self::int($row['items'] ?? null);
            if ($n === null || $n < 1 || $n > 12) {
                $bad[] = $label;
                $n = 1;
            }
            $sizes[$screen] = ['items' => $n, 'spacing' => $this->reference('spacing', $row['spacing'] ?? null, "settings.sizes.{$screen}.spacing")];
        }
        if ($bad !== []) {
            $this->errors['settings.sizes'] = implode(', ', $bad) . ': enter 1 to 12 items';
        }

        $rules = [];
        foreach (array_slice(array_values((array) ($in['rules'] ?? [])), 0, 12) as $i => $rule) {
            $rule = (array) $rule;
            $from = $this->edge($rule['from'] ?? null, 'start');
            $to = $this->edge($rule['to'] ?? null, 'end');
            $n = self::int($rule['items'] ?? null);
            if ($from === false || $to === false) {
                $this->errors["settings.rules.{$i}"] = 'Pick the breakpoints again';
            } elseif ($n === null || $n < 1 || $n > 12) {
                $this->errors["settings.rules.{$i}"] = 'Enter 1 to 12 items';
            } elseif ($this->edgePx($from, false) >= $this->edgePx($to, true)) {
                $this->errors["settings.rules.{$i}"] = 'Start the rule below where it ends';
            }
            $rules[] = [
                'from' => $from === false ? 'start' : $from,
                'to' => $to === false ? 'end' : $to,
                'items' => $n ?? 1,
                'spacing' => $this->reference('spacing', $rule['spacing'] ?? null, "settings.rules.{$i}"),
            ];
        }

        return ['sizes' => $sizes, 'rules' => $rules];
    }

    /** "start", "end" or a breakpoint's id; false when it names nothing. */
    private function edge(mixed $value, string $open): string|int|false
    {
        if ($value === $open) {
            return $open;
        }

        return $this->items->find('breakpoint', $value) !== null ? (int) $value : false;
    }

    private function edgePx(string|int $edge, bool $end): float
    {
        if ($edge === 'start') {
            return 0;
        }
        if ($edge === 'end') {
            return INF;
        }

        return (float) ($this->items->find('breakpoint', $edge)?->settings['px'] ?? 0);
    }

    private function scheme(array $in): array
    {
        $out = [];
        foreach (PanelTypes::ROLES as $role => $label) {
            $id = $in[$role] ?? null;
            if ($this->items->find('color', $id) === null) {
                $this->errors["settings.{$role}"] = 'Pick a color';
                $out[$role] = $this->items->defaultOf('color')?->getKey();

                continue;
            }
            $out[$role] = (int) $id;
        }

        return $out;
    }

    /** The values of a set of schema fields; error keys start with $prefix (settings.rows.0.settings.). */
    private function fields(array $fields, array $in, string $prefix): array
    {
        $out = [];
        foreach ($fields as $key => $field) {
            $value = $in[$key] ?? null;
            $path = $prefix . $key;
            $kind = $field['kind'];
            $out[$key] = match (true) {
                $kind === 'color' => $this->colorReference($value, $path),
                $kind === 'theme_menu' => $this->menuReference($field, $value, $path),
                $kind === 'module' => $this->moduleReference($field, $value, $path),
                PanelTypes::isReference($kind) => $this->reference($kind, $value, $path),
                $kind === 'choice' || $kind === 'pictures' || $kind === 'select' => $this->choice($field, $value, $path),
                $kind === 'list' => $this->listItems($field, $value, $path),
                $kind === 'records' => $this->records($field, $value, $path),
                $kind === 'textarea' => $this->text($field + ['optional' => true], $value, $path, $in, true),
                $kind === 'richtext' => $this->richText($field, $value, $path),
                $kind === 'link' => $this->link($value, $path, true, ! empty($field['absolute'])),
                $kind === 'datetime' => $this->dateTime($value, $path),
                $kind === 'position' => $this->position($value),
                $kind === 'effect' => $this->effect($field, $value),
                $kind === 'toggle' => filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? (bool) ($field['default'] ?? false),
                $kind === 'text' => $this->text($field, $value, $path, $in),
                $kind === 'number' => $this->number($field, $value, $path),
                $kind === 'blocks' => $this->blocks($field, $value, $path),
                $kind === 'icon' => $this->icon($value, $path),
                $kind === 'image' => $this->image($value, $path),
                $kind === 'date' => $this->date($value, $path),
                $kind === 'checks' => $this->checks($field, $value, $path),
                $kind === 'customer_groups' => $this->customerGroups($value),
                default => $field['default'] ?? null,
            };
        }
        if (isset($out['show_from'], $out['show_until']) && $out['show_from'] !== '' && $out['show_until'] !== '' && $out['show_until'] < $out['show_from']) {
            $this->errors[$prefix . 'show_until'] = 'End on or after the start date';
        }

        return $out;
    }

    /** A footer: its own settings, then rows of columns placing saved modules. */
    private function footer(array $in): array
    {
        $out = $this->fields(PanelTypes::styleFields('footer'), $in, 'settings.');
        $out['rows'] = $this->rows($in['rows'] ?? [], 'settings.rows.');

        return $out;
    }

    /** Rows of the shared row editor (footers now, layouts later): up to 20 rows of 1 to 6 columns. */
    public function rows(mixed $rows, string $prefix): array
    {
        $out = [];
        foreach (array_slice(array_values(is_array($rows) ? $rows : []), 0, 20) as $r => $row) {
            $row = is_array($row) ? $row : [];
            $columns = [];
            foreach (array_slice(array_values((array) ($row['columns'] ?? [])), 0, 6) as $c => $column) {
                $column = is_array($column) ? $column : [];
                $width = self::int($column['width'] ?? null);
                $modules = [];
                foreach ((array) ($column['modules'] ?? []) as $id) {
                    if ($this->items->moduleExists($id) && ! in_array((int) $id, $modules, true)) {
                        $modules[] = (int) $id;
                    }
                }
                $columns[] = [
                    'width' => $width === null ? 12 : max(1, min(12, $width)),
                    'settings' => $this->fields(PanelTypes::styleFields('column'), (array) ($column['settings'] ?? []), "{$prefix}{$r}.columns.{$c}.settings."),
                    'status' => $this->fields(PanelTypes::styleFields('status'), (array) ($column['status'] ?? []), "{$prefix}{$r}.columns.{$c}.status."),
                    'modules' => $modules,
                ];
            }
            if ($columns === []) {
                $columns[] = PanelTypes::newColumn(12);
            }
            $out[] = [
                'settings' => $this->fields(PanelTypes::styleFields('row'), (array) ($row['settings'] ?? []), "{$prefix}{$r}.settings."),
                'status' => $this->fields(PanelTypes::styleFields('status'), (array) ($row['status'] ?? []), "{$prefix}{$r}.status."),
                'columns' => $columns,
            ];
        }

        return $out;
    }

    /**
     * A menu of the theme's own: items (a category, a page, the brand list or a link), one level of
     * children, an icon each, and for top items a mega panel of 2 to 4 columns.
     */
    private function menu(array $in): array
    {
        $item = function (mixed $raw, string $path, bool $top) use (&$item): array {
            $raw = is_array($raw) ? $raw : [];
            $kind = in_array($raw['kind'] ?? null, ['category', 'page', 'brands', 'link'], true) ? $raw['kind'] : 'link';
            $label = trim(strip_tags((string) (is_scalar($raw['label'] ?? null) ? $raw['label'] : '')));
            if ($label === '' || mb_strlen($label) > 60) {
                $this->errors[$path] = $label === '' ? 'Enter a name' : 'Use 60 characters or fewer';
            }
            $target = match ($kind) {
                'category' => $this->exists(\App\Models\Category::class, $raw['target'] ?? null, $path, 'Pick a category'),
                'page' => $this->exists(\App\Models\Page::class, $raw['target'] ?? null, $path, 'Pick a page'),
                'link' => $this->link($raw['target'] ?? null, $path),
                default => null,
            };
            $out = ['kind' => $kind, 'label' => mb_substr($label, 0, 60), 'target' => $target, 'icon' => $this->icon($raw['icon'] ?? '', $path)];
            if ($top) {
                $out['children'] = [];
                foreach (array_slice(array_values((array) ($raw['children'] ?? [])), 0, 40) as $j => $child) {
                    $out['children'][] = $item($child, $path . '.' . $j, false);
                }
                $out['mega'] = $this->mega((array) ($raw['mega'] ?? []), $path);
            }

            return $out;
        };
        $items = [];
        foreach (array_slice(array_values((array) ($in['items'] ?? [])), 0, 40) as $i => $raw) {
            $items[] = $item($raw, 'settings.items.' . $i, true);
        }

        return ['items' => $items];
    }

    private function mega(array $in, string $path): array
    {
        $on = (bool) filter_var($in['on'] ?? false, FILTER_VALIDATE_BOOL);
        $count = self::int($in['columns'] ?? null);
        $count = $count === null ? 3 : max(2, min(4, $count));
        $cols = [];
        foreach (array_slice(array_values((array) ($in['cols'] ?? [])), 0, $count) as $c => $col) {
            $col = is_array($col) ? $col : [];
            $kind = ($col['kind'] ?? 'category') === 'links' ? 'links' : 'category';
            $links = [];
            foreach (array_slice(array_values((array) ($col['links'] ?? [])), 0, 12) as $l => $link) {
                $label = trim(strip_tags((string) (is_scalar($link['label'] ?? null) ? $link['label'] : '')));
                $links[] = ['label' => mb_substr($label, 0, 60), 'url' => $this->link($link['url'] ?? null, "{$path}.mega.{$c}.{$l}")];
            }
            $cols[] = [
                'kind' => $kind,
                'category' => $kind === 'category' ? $this->exists(\App\Models\Category::class, $col['category'] ?? null, "{$path}.mega.{$c}", 'Pick a category', true) : null,
                'links' => $kind === 'links' ? $links : [],
            ];
        }

        return [
            'on' => $on, 'columns' => $count, 'cols' => $cols,
            'photo' => $this->image($in['photo'] ?? '', $path . '.mega.photo'),
            'photo_link' => $this->link($in['photo_link'] ?? '', $path . '.mega.photo', true),
        ];
    }

    /** A repeating list (banners, slides, messages...): each item's fields, and its Status when the list has one. */
    private function listItems(array $field, mixed $value, string $path): array
    {
        $out = [];
        $fields = [];
        foreach ((array) ($field['fields'] ?? []) as $f) {
            $fields[$f['key']] = $f;
        }
        foreach (array_slice(array_values(is_array($value) ? $value : []), 0, (int) ($field['max'] ?? 50)) as $i => $raw) {
            $raw = is_array($raw) ? $raw : [];
            $item = $this->fields($fields, $raw, "{$path}.{$i}.");
            if (! empty($field['status'])) {
                $item['status'] = $this->fields(PanelTypes::styleFields('status'), (array) ($raw['status'] ?? []), "{$path}.{$i}.status.");
            }
            $out[] = $item;
        }

        return $out;
    }

    /** Core records by id (products, categories, brands, blog posts and categories), read only. */
    private function records(array $field, mixed $value, string $path): int|array|null
    {
        $model = match ($field['record'] ?? '') {
            'products' => \App\Models\Product::class,
            'categories' => \App\Models\Category::class,
            'brands' => \App\Models\Brand::class,
            'blog-posts' => class_exists(\Extensions\Blog\Models\BlogPost::class) ? \Extensions\Blog\Models\BlogPost::class : null,
            'blog-categories' => class_exists(\Extensions\Blog\Models\BlogCategory::class) ? \Extensions\Blog\Models\BlogCategory::class : null,
            default => null,
        };
        $multiple = ! empty($field['multiple']);
        $ids = array_values(array_unique(array_filter(array_map(fn ($v) => self::int($v), $multiple ? (array) $value : [$value]), fn ($v) => $v !== null && $v > 0)));
        if ($model === null || $ids === []) {
            return $multiple ? [] : null;
        }
        $ids = array_slice($ids, 0, (int) ($field['max'] ?? 48));
        $found = $model::query()->whereKey($ids)->pluck((new $model)->getKeyName())->map(fn ($i) => (int) $i)->all();
        $kept = array_values(array_filter($ids, fn ($id) => in_array($id, $found, true)));
        if (count($kept) < count($ids)) {
            $this->errors[$path] = 'Something picked here no longer exists; pick again';
        }

        return $multiple ? $kept : ($kept[0] ?? null);
    }

    private function richText(array $field, mixed $value, string $path): string
    {
        $clean = \Themes\Xelga\Settings\RichTextPolicy::clean($value);
        if ($clean === null) {
            $this->errors[$path] = 'This text is too long';

            return '';
        }

        return $clean;
    }

    /** A date and time (YYYY-MM-DDTHH:MM, store time). */
    private function dateTime(mixed $value, string $path): string
    {
        $d = trim((string) (is_scalar($value) ? $value : ''));
        if ($d === '') {
            return '';
        }
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $d);
        if ($parsed === false || $parsed->format('Y-m-d\TH:i') !== $d) {
            $this->errors[$path] = 'Enter a date and time';

            return '';
        }

        return $d;
    }

    /** Where a slide layer sits per device: one of nine anchors, then an offset in px. */
    private function position(mixed $value): array
    {
        $anchors = ['top_start', 'top_center', 'top_end', 'middle_start', 'middle_center', 'middle_end', 'bottom_start', 'bottom_center', 'bottom_end'];
        $out = [];
        foreach (['desktop', 'tablet', 'phone'] as $device) {
            $p = (array) (((array) $value)[$device] ?? []);
            $out[$device] = [
                'anchor' => in_array($p['anchor'] ?? null, $anchors, true) ? $p['anchor'] : 'middle_center',
                'x' => max(-4000, min(4000, self::int($p['x'] ?? 0) ?? 0)),
                'y' => max(-4000, min(4000, self::int($p['y'] ?? 0) ?? 0)),
            ];
        }

        return $out;
    }

    /** A show or hide effect: which, and its delay, duration, distance, angle and easing. */
    private function effect(array $field, mixed $value): array
    {
        $v = (array) $value;
        $effects = array_map(fn ($o) => $o[0], (array) $field['options']);
        $easing = array_map(fn ($o) => $o[0], (array) ($field['easing'] ?? []));
        $n = fn (string $k, int $min, int $max, int $default) => max($min, min($max, self::int($v[$k] ?? null) ?? $default));

        return [
            'effect' => in_array($v['effect'] ?? null, $effects, true) ? $v['effect'] : ($field['default_effect'] ?? 'fade'),
            'delay' => $n('delay', 0, 30000, 0),
            'duration' => $n('duration', 0, 10000, 600),
            'distance' => $n('distance', 0, 2000, 40),
            'angle' => $n('angle', -360, 360, 0),
            'easing' => in_array($v['easing'] ?? null, $easing, true) ? $v['easing'] : 'ease',
        ];
    }

    /** A record's id when it exists (read through core's model, never written). */
    private function exists(string $model, mixed $id, string $path, string $message, bool $optional = false): ?int
    {
        $n = self::int($id);
        if ($n !== null && $model::query()->whereKey($n)->exists()) {
            return $n;
        }
        if (! $optional || ($id !== null && $id !== '')) {
            $this->errors[$path] = $message;
        }

        return null;
    }

    /** A link: a path on this store (/sale) or an http(s) address. */
    private function link(mixed $value, string $path, bool $optional = false, bool $absolute = false): string
    {
        $url = trim((string) (is_scalar($value) ? $value : ''));
        if ($url === '') {
            if (! $optional) {
                $this->errors[$path] = 'Enter a link';
            }

            return '';
        }
        $local = ! $absolute && preg_match('~\A/(?!/)[^\s<>"]*\z~', $url);
        if (mb_strlen($url) > 255 || ! ($local || preg_match('~\Ahttps?://[^\s<>"]+\z~i', $url))) {
            $this->errors[$path] = $absolute ? 'Enter an address like https://example.com' : 'Enter a link like /sale or https://example.com';

            return '';
        }

        return $url;
    }

    /** "inherit" (none picked), a core menu ("store:main") or a menu of the theme's own. */
    private function menuReference(array $field, mixed $value, string $path): string|int
    {
        if ($value === '' || $value === null) {
            return array_key_exists('empty', $field) ? '' : 'store:main';
        }
        if (is_string($value) && isset(PanelTypes::STORE_MENUS[$value])) {
            return $value;
        }
        if ($this->items->find('theme_menu', $value) === null) {
            $this->errors[$path] = 'Pick one of the list';

            return array_key_exists('empty', $field) ? '' : 'store:main';
        }

        return (int) $value;
    }

    private function moduleReference(array $field, mixed $value, string $path): string|int
    {
        if ($value === '' || $value === null) {
            return '';
        }
        if (! $this->items->moduleExists($value, $field['module_type'] ?? null)) {
            $this->errors[$path] = 'Pick one of the list';

            return '';
        }

        return (int) $value;
    }

    /** A media library path: relative, no climbing out, an image file. */
    private function image(mixed $value, string $path): string
    {
        $p = trim((string) (is_scalar($value) ? $value : ''));
        if ($p === '') {
            return '';
        }
        if (mb_strlen($p) > 255 || str_contains($p, '..') || str_starts_with($p, '/') || preg_match('~\A[\w\-./ ]+\.(jpe?g|png|gif|webp|avif|svg)\z~i', $p) !== 1) {
            $this->errors[$path] = 'Pick an image from the media library';

            return '';
        }

        return $p;
    }

    private function date(mixed $value, string $path): string
    {
        $d = trim((string) (is_scalar($value) ? $value : ''));
        if ($d === '') {
            return '';
        }
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $d);
        if ($parsed === false || $parsed->format('Y-m-d') !== $d) {
            $this->errors[$path] = 'Enter a date';

            return '';
        }

        return $d;
    }

    /** Several of a field's options, in the field's order. */
    private function checks(array $field, mixed $value, string $path): array
    {
        $allowed = array_map(fn ($o) => (string) $o[0], (array) $field['options']);
        $picked = array_map('strval', array_filter((array) $value, 'is_scalar'));

        return array_values(array_filter($allowed, fn ($a) => in_array($a, $picked, true)));
    }

    /** Core's customer groups by id; an empty list means every group. */
    private function customerGroups(mixed $value): array
    {
        $ids = array_values(array_unique(array_filter(array_map(fn ($v) => self::int($v), (array) $value), fn ($v) => $v !== null)));

        return $ids === [] ? [] : \App\Models\CustomerGroup::query()->whereKey($ids)->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    private function colorReference(mixed $value, string $path): string|int
    {
        if (is_string($value) && str_starts_with($value, 'scheme:') && isset(PanelTypes::ROLES[substr($value, 7)])) {
            return $value;
        }

        return $this->reference('color', $value, $path);
    }

    private function reference(string $type, mixed $value, string $path): string|int
    {
        if ($value === self::INHERIT || $value === null || $value === '') {
            return self::INHERIT;
        }
        if ($this->items->find($type, $value) === null) {
            $this->errors[$path] = 'Pick one of the list';

            return self::INHERIT;
        }

        return (int) $value;
    }

    private function choice(array $field, mixed $value, string $path): string
    {
        $allowed = array_map(fn ($o) => (string) $o[0], (array) $field['options']);
        if (! in_array((string) $value, $allowed, true)) {
            $this->errors[$path] = 'Pick one of the choices';

            return (string) $field['default'];
        }

        return (string) $value;
    }

    private function text(array $field, mixed $value, string $path, array $in, bool $lines = false): string
    {
        $text = trim(strip_tags((string) (is_scalar($value) ? $value : '')));
        if (! $lines) {
            $text = preg_replace('/\s+/u', ' ', $text) ?? '';
        }
        $max = (int) ($field['max'] ?? 40);
        if (mb_strlen($text) > $max) {
            $this->errors[$path] = 'Use ' . $max . ' characters or fewer';
            $text = mb_substr($text, 0, $max);
        }
        if ($text === '' && empty($field['optional']) && $this->shown($field, $in)) {
            $this->errors[$path] = 'Enter a ' . mb_strtolower($field['label']);
        }

        return $text;
    }

    private function number(array $field, mixed $value, string $path): int
    {
        $n = self::int($value);
        if ($n === null || $n < $field['min'] || $n > $field['max']) {
            $this->errors[$path] = 'Enter ' . $field['min'] . ' to ' . $field['max'];

            return (int) $field['default'];
        }

        return $n;
    }

    /** An icon of the store's set by name, or "" for none. */
    private function icon(mixed $value, string $path): string
    {
        $name = is_string($value) ? $value : '';
        if ($name !== '' && ! StoreIcons::has($name)) {
            $this->errors[$path] = 'Pick an icon from the list';

            return '';
        }

        return $name;
    }

    /** The list of blocks in the order given, each once, each known block present. */
    private function blocks(array $field, mixed $value, string $path): array
    {
        $known = array_map(fn ($o) => (string) $o[0], (array) $field['options']);
        $out = [];
        foreach ((array) $value as $block) {
            $key = (string) ($block['key'] ?? '');
            if (in_array($key, $known, true) && ! isset($out[$key])) {
                $out[$key] = ['key' => $key, 'on' => (bool) filter_var($block['on'] ?? false, FILTER_VALIDATE_BOOL)];
            }
        }
        if (count($out) !== count($known)) {
            $this->errors[$path] = 'Every block must be listed once';
            foreach ((array) $field['default'] as $block) {
                $out[$block['key']] ??= $block;
            }
        }

        return array_values($out);
    }

    /** Whether a field shows for these settings (its "when" conditions hold). */
    public static function shown(array $field, array $values): bool
    {
        foreach ((array) ($field['when'] ?? []) as [$key, $op, $expected]) {
            $actual = $values[$key] ?? null;
            if (is_bool($expected)) {
                $actual = filter_var($actual, FILTER_VALIDATE_BOOL);
            }
            $same = $actual === $expected || (is_string($expected) && (string) $actual === $expected);
            if (($op === 'is') !== $same) {
                return false;
            }
        }

        return true;
    }

    private static function int(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && preg_match('/\A\s*-?\d{1,6}\s*\z/', $value) === 1) {
            return (int) trim($value);
        }
        if (is_float($value) && floor($value) === $value) {
            return (int) $value;
        }

        return null;
    }
}
