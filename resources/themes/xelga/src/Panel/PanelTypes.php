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

        return $out;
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

    /** The fields of a style type, flat: key => field (with options resolved to [value, label] pairs). */
    public static function styleFields(string $key): array
    {
        $type = self::schema()['types'][$key] ?? null;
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

    /** A style type's groups for the editor, options resolved. */
    public static function styleGroups(string $key): array
    {
        $type = self::schema()['types'][$key] ?? null;
        if ($type === null) {
            return [];
        }

        return array_map(fn (array $group) => [
            'title' => $group['title'],
            'fields' => array_map(fn (array $f) => self::withOptions($f), $group['fields']),
        ], $type['groups']);
    }

    /** The field kinds that hold a reference to another saved item. */
    public static function isReference(string $kind): bool
    {
        return $kind === 'color_scheme' || isset(self::VARIABLES[$kind]) || isset(self::schema()['types'][$kind]);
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
            $field['options'] = self::schema()['options'][$field['options']] ?? [];
        }

        return $field;
    }

    private static function schema(): array
    {
        return self::$schema ??= (array) json_decode((string) File::get(self::root() . '/schemas/panel/styles.json'), true);
    }

    private static function root(): string
    {
        return dirname(__DIR__, 2);
    }
}
