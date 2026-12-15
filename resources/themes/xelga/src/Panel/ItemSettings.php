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
            PanelTypes::isStyle($type) => $this->style($type, $in),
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

    private function style(string $type, array $in): array
    {
        $out = [];
        foreach (PanelTypes::styleFields($type) as $key => $field) {
            $value = $in[$key] ?? null;
            $path = "settings.{$key}";
            $kind = $field['kind'];
            $out[$key] = match (true) {
                $kind === 'color' => $this->colorReference($value, $path),
                PanelTypes::isReference($kind) => $this->reference($kind, $value, $path),
                $kind === 'choice' => $this->choice($field, $value, $path),
                $kind === 'toggle' => filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? (bool) ($field['default'] ?? false),
                $kind === 'text' => $this->text($field, $value, $path, $in),
                $kind === 'number' => $this->number($field, $value, $path),
                $kind === 'blocks' => $this->blocks($field, $value, $path),
                $kind === 'icon' => $this->icon($value, $path),
                default => $field['default'] ?? null,
            };
        }

        return $out;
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

    private function text(array $field, mixed $value, string $path, array $in): string
    {
        $text = trim(strip_tags((string) (is_scalar($value) ? $value : '')));
        $max = (int) ($field['max'] ?? 40);
        if (mb_strlen($text) > $max) {
            $this->errors[$path] = 'Use ' . $max . ' characters or fewer';
            $text = mb_substr($text, 0, $max);
        }
        if ($text === '' && $this->shown($field, $in)) {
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
