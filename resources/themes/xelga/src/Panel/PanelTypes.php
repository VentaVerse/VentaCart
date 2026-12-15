<?php

namespace Themes\Xelga\Panel;

use Illuminate\Support\Facades\File;

/**
 * Every kind of saved item the panel edits so far, and where it lives.
 * A type key (color, font_size, button, product_grid...) is what the rows
 * store in their type column, what references name and what the panel's
 * JSON speaks; the slug is the page's address.
 *
 * Variables are raw named values, color schemes give nine roles a color
 * each, and styles are named looks of one kind of part, made of variables
 * and other styles. Style fields come from schemas/panel/styles.json.
 */
final class PanelTypes
{
    public const STORE_VARIABLE = 'variable';

    public const STORE_SCHEME = 'scheme';

    public const STORE_STYLE = 'style';

    public const STORE_HEADER = 'header';

    public const STORE_FOOTER = 'footer';

    public const STORE_MENU = 'theme_menu';

    public const STORE_MODULE = 'module';

    /** The parts of a page built from styles and variables, by menu section. */
    private const PARTS = [
        'header' => ['section' => 'header', 'slug' => 'headers', 'label' => 'Headers', 'one' => 'header', 'store' => self::STORE_HEADER],
        'theme_menu' => ['section' => 'header', 'slug' => 'menus', 'label' => 'Menus', 'one' => 'menu', 'store' => self::STORE_MENU],
        'footer' => ['section' => 'footer', 'slug' => 'footers', 'label' => 'Footers', 'one' => 'footer', 'store' => self::STORE_FOOTER],
    ];

    /** The core menus a theme menu pick may name; they are read, never written. */
    public const STORE_MENUS = ['store:main' => ['main', 'Store menu'], 'store:footer' => ['footer', 'Store footer menu']];

    /** The nine roles of a color scheme, in the order the editor shows them. */
    public const ROLES = [
        'background' => 'Background',
        'text' => 'Text',
        'secondary_text' => 'Secondary text',
        'accent' => 'Accent',
        'text_on_accent' => 'Text on accent',
        'button' => 'Button',
        'button_text' => 'Button text',
        'lines' => 'Lines and borders',
        'card' => 'Card and photo background',
    ];

    /**
     * Screen sizes, widest first, each up to the width given (px). The widths
     * are only the fallback: screens() reads them from the Breakpoints named
     * Laptop, Tablet and Phone.
     */
    public const SCREENS = [
        'desktop' => ['Desktop', null],
        'laptop' => ['Laptop', 1300],
        'tablet' => ['Tablet', 1024],
        'phone' => ['Phone', 760],
    ];

    /** Variable pages, in menu order. */
    private const VARIABLES = [
        'breakpoint' => ['slug' => 'breakpoints', 'label' => 'Breakpoints', 'one' => 'breakpoint', 'store' => self::STORE_VARIABLE],
        'color' => ['slug' => 'colors', 'label' => 'Colors', 'one' => 'color', 'store' => self::STORE_VARIABLE],
        'color_scheme' => ['slug' => 'color-schemes', 'label' => 'Color schemes', 'one' => 'color scheme', 'store' => self::STORE_SCHEME],
        'font' => ['slug' => 'font-family', 'label' => 'Font family', 'one' => 'font', 'store' => self::STORE_VARIABLE],
        'font_size' => ['slug' => 'font-size', 'label' => 'Font size', 'one' => 'font size', 'store' => self::STORE_VARIABLE],
        'spacing' => ['slug' => 'spacing', 'label' => 'Spacing', 'one' => 'spacing', 'store' => self::STORE_VARIABLE],
        'items_per_row' => ['slug' => 'items-per-row', 'label' => 'Items per row', 'one' => 'items per row', 'store' => self::STORE_VARIABLE],
    ];

    /** Number limits of the px variables: [min, max, message]. */
    public const PX = [
        'breakpoint' => [240, 3840, 'Enter a width from 240 to 3840 px'],
        'font_size' => [6, 200, 'Enter a size from 6 to 200 px'],
        'spacing' => [0, 200, 'Enter a value from 0 to 200 px'],
    ];

    private static ?array $schema = null;

    /**
     * The screen sizes with their upper widths taken from the Breakpoints of
     * the same name (Laptop, Tablet, Phone, any case), each falling back to
     * SCREENS when the store has no Breakpoint of that name.
     *
     * @return array<string, array{0: string, 1: ?int}>
     */
    public static function screens(PanelItems $items): array
    {
        $byName = [];
        foreach ($items->list('breakpoint') as $bp) {
            $byName[mb_strtolower(trim((string) $bp->name))] ??= (int) ($bp->settings['px'] ?? 0);
        }
        $out = [];
        foreach (self::SCREENS as $key => [$label, $max]) {
            $out[$key] = [$label, $max === null ? null : ($byName[mb_strtolower($label)] ?? $max)];
        }

        return $out;
    }

    private static ?array $fonts = null;

    private static ?array $parts = null;

    private static ?array $modules = null;

    /** @return array<string, array> every type by key, variables first, then styles */
    public static function all(): array
    {
        $out = [];
        foreach (self::VARIABLES as $key => $type) {
            $out[$key] = ['key' => $key, 'section' => 'variables'] + $type;
        }
        foreach (self::schema()['types'] as $key => $type) {
            $out[$key] = [
                'key' => $key, 'section' => 'styles', 'store' => self::STORE_STYLE,
                'slug' => $type['slug'], 'label' => $type['label'], 'one' => $type['one'],
            ];
        }
        foreach (self::PARTS as $key => $type) {
            $out[$key] = ['key' => $key] + $type;
        }
        foreach (self::modules()['types'] as $key => $type) {
            $out[$key] = [
                'key' => $key, 'section' => 'modules', 'store' => self::STORE_MODULE, 'group' => $type['group'],
                'slug' => str_replace('_', '-', $key), 'label' => $type['label'], 'one' => mb_strtolower($type['label']) . ' module',
            ];
        }

        return $out;
    }

    public static function isModule(string $key): bool
    {
        return isset(self::modules()['types'][$key]);
    }

    /** Types whose settings come from a field schema (styles and headers). */
    public static function isSchema(string $key): bool
    {
        return self::isStyle($key) || $key === 'header' || self::isModule($key);
    }

    /** The settings every field of a schema starts with: references on Inherit, the rest their default. */
    public static function schemaDefaults(string $key): array
    {
        $out = [];
        foreach (self::styleFields($key) as $k => $field) {
            $out[$k] = self::fieldDefault($field);
        }

        return $out;
    }

    /** A field's starting value: its default, an empty list, a position or an effect, else Inherit. */
    public static function fieldDefault(array $field): mixed
    {
        return match (true) {
            array_key_exists('default', $field) => $field['default'],
            $field['kind'] === 'list' => [],
            $field['kind'] === 'records' => ! empty($field['multiple']) ? [] : null,
            $field['kind'] === 'position' => array_fill_keys(['desktop', 'tablet', 'phone'], ['anchor' => 'middle_center', 'x' => 0, 'y' => 0]),
            $field['kind'] === 'effect' => ['effect' => $field['default_effect'] ?? 'fade', 'delay' => 0, 'duration' => 600, 'distance' => 40, 'angle' => 0, 'easing' => 'ease'],
            default => 'inherit',
        };
    }

    /** The defaults of a list field's item. */
    public static function itemDefaults(array $listField): array
    {
        $out = [];
        foreach ((array) ($listField['fields'] ?? []) as $f) {
            $out[$f['key']] = self::fieldDefault($f);
        }
        if (! empty($listField['status'])) {
            $out['status'] = self::schemaDefaults('status');
        }

        return $out;
    }

    /** A new footer row: one full-width column. */
    public static function newRow(): array
    {
        return [
            'settings' => self::schemaDefaults('row'),
            'status' => self::schemaDefaults('status'),
            'columns' => [self::newColumn(12)],
        ];
    }

    public static function newColumn(int $width): array
    {
        return ['width' => $width, 'settings' => self::schemaDefaults('column'), 'status' => self::schemaDefaults('status'), 'modules' => []];
    }

    /** The tabs of a schema (Desktop, Mobile for headers), or none. */
    public static function tabs(string $key): array
    {
        return (array) (self::parts()[$key]['tabs'] ?? []);
    }

    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /** @return list<string> the type keys of one menu section */
    public static function inSection(string $section): array
    {
        return array_keys(array_filter(self::all(), fn (array $t) => $t['section'] === $section));
    }

    public static function bySlug(string $section, string $slug): ?array
    {
        foreach (self::all() as $type) {
            if ($type['section'] === $section && $type['slug'] === $slug) {
                return $type;
            }
        }

        return null;
    }

    public static function isStyle(string $key): bool
    {
        return (self::get($key)['store'] ?? null) === self::STORE_STYLE;
    }

    /**
     * The fields of a schema, flat: key => field (with options resolved to [value, label] pairs).
     * A schema is a style type, or a part: header, footer, row, column, status.
     */
    public static function styleFields(string $key): array
    {
        $type = self::schemaOf($key);
        if ($type === null) {
            return [];
        }
        $out = [];
        foreach ($type['groups'] as $group) {
            foreach ($group['fields'] as $field) {
                $out[$field['key']] = self::withOptions($field);
            }
        }

        return $out;
    }

    /** A schema's groups for the editor, options resolved. */
    public static function styleGroups(string $key): array
    {
        $type = self::schemaOf($key);
        if ($type === null) {
            return [];
        }

        return array_map(fn (array $group) => [
            'title' => $group['title'],
            'tab' => $group['tab'] ?? null,
            'hidden' => (bool) ($group['hidden'] ?? false),
            'fields' => array_map(fn (array $f) => self::withOptions($f), $group['fields']),
        ], $type['groups']);
    }

    /**
     * A schema by key: a style type, a part, or a module type (its own groups, then the
     * Module section every module has; a slider also carries its slides, edited on their own tab).
     */
    private static function schemaOf(string $key): ?array
    {
        if (isset(self::schema()['types'][$key])) {
            return self::schema()['types'][$key];
        }
        if (isset(self::parts()[$key])) {
            return self::parts()[$key];
        }
        $module = self::modules()['types'][$key] ?? null;
        if ($module === null) {
            return null;
        }
        $groups = array_merge($module['groups'], self::modules()['common']['groups']);
        if ($key === 'slider') {
            $layers = ['key' => 'layers', 'label' => 'Layers', 'kind' => 'list', 'one' => 'layer', 'max' => 30, 'status' => true, 'fields' => $module['layer']];
            $groups[] = ['title' => 'Slides', 'hidden' => true, 'fields' => [
                ['key' => 'slides', 'label' => 'Slides', 'kind' => 'list', 'one' => 'slide', 'max' => 20, 'status' => true, 'fields' => array_merge($module['slide'], [$layers])],
            ]];
        }

        return ['groups' => $groups];
    }

    /** The field kinds that hold a reference to another saved item. */
    public static function isReference(string $kind): bool
    {
        return $kind === 'color_scheme' || isset(self::VARIABLES[$kind]) || isset(self::schema()['types'][$kind]) || isset(self::PARTS[$kind]);
    }

    /** The Google and system font lists. */
    public static function fonts(): array
    {
        return self::$fonts ??= (array) json_decode((string) File::get(self::root() . '/schemas/panel/fonts.json'), true);
    }

    /** One font of the lists, or null when the family is not offered. */
    public static function font(string $source, string $family): ?array
    {
        foreach ((array) (self::fonts()[$source] ?? []) as $font) {
            if (($font['family'] ?? null) === $family) {
                return $font;
            }
        }

        return null;
    }

    /** The settings a new item of the type starts with: its Default's shape, references on Inherit. */
    public static function starting(string $key): array
    {
        $defaults = self::defaults();
        if (self::isStyle($key)) {
            return (array) ($defaults['styles'][$key] ?? []);
        }
        if ($key === 'header') {
            return self::schemaDefaults('header');
        }
        if ($key === 'footer') {
            return self::schemaDefaults('footer') + ['rows' => [self::newRow()]];
        }
        if ($key === 'theme_menu') {
            return ['items' => []];
        }
        if (self::isModule($key)) {
            return self::schemaDefaults($key) + ['status' => self::schemaDefaults('status')];
        }

        return match ($key) {
            'breakpoint' => ['px' => 1200],
            'color' => ['hex' => '#1F6FEB', 'opacity' => 100],
            'font' => ['source' => 'google', 'family' => 'Inter', 'weight' => 400, 'style' => 'normal'],
            'font_size' => ['px' => 14],
            'spacing' => ['px' => 20],
            'items_per_row' => (array) ($defaults['variables']['items_per_row'] ?? []),
            'color_scheme' => array_fill_keys(array_keys(self::ROLES), null),
            default => [],
        };
    }

    /** database/panel-defaults.json: what the installer seeds. */
    public static function defaults(): array
    {
        return (array) json_decode((string) File::get(self::root() . '/database/panel-defaults.json'), true);
    }

    private static function withOptions(array $field): array
    {
        if (isset($field['options']) && is_string($field['options'])) {
            $field['options'] = self::schema()['options'][$field['options']] ?? self::parts()['options'][$field['options']] ?? self::modules()['options'][$field['options']] ?? [];
        }
        if (isset($field['fields'])) {
            $field['fields'] = array_map(fn (array $f) => self::withOptions($f), $field['fields']);
        }
        if ($field['kind'] === 'position') {
            $field['options'] = self::modules()['options']['anchors'];
        }
        if ($field['kind'] === 'effect') {
            $field['options'] = self::modules()['options']['effects'];
            $field['easing'] = self::modules()['options']['easing'];
        }

        return $field;
    }

    private static function modules(): array
    {
        return self::$modules ??= (array) json_decode((string) File::get(self::root() . '/schemas/panel/modules.json'), true);
    }

    private static function schema(): array
    {
        return self::$schema ??= (array) json_decode((string) File::get(self::root() . '/schemas/panel/styles.json'), true);
    }

    private static function parts(): array
    {
        return self::$parts ??= (array) json_decode((string) File::get(self::root() . '/schemas/panel/parts.json'), true);
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
