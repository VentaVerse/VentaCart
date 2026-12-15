<?php

namespace Themes\Xelga\Panel;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Turns Variables and Styles into the store's stylesheet: custom
 * properties for every variable, a class per color scheme, items per row
 * and style. Built once and kept in the cache until the panel saves
 * something.
 *
 * - Variables: --var-color-12, --var-font-3 (with -weight and -style),
 *   --var-font-size-4, --var-spacing-5, --var-breakpoint-2; the Defaults
 *   also as --var-color, --var-font... on :root.
 * - Color schemes: .color-scheme-7 sets the nine roles, --role-background
 *   to --role-card; :root holds the Default scheme's.
 * - Items per row: .items-per-row-9 sets --row-items and --row-gap per
 *   screen size, then its extra rules.
 * - Styles: .style-button-5 sets --style-button-background and the rest of
 *   its fields. A color left on Inherit or "From the scheme" is the role of
 *   the scheme the part sits in, so the same style follows any area.
 *   Fields that pick other styles (a card's badges) are read by the
 *   templates, not drawn as CSS.
 */
final class PanelCss
{
    private const KEY = 'xelga:panel:css';

    public function __construct(
        private readonly PanelItems $items,
        private readonly Resolver $resolver,
    ) {
    }

    public static function forget(): void
    {
        Cache::forget(self::KEY);
    }

    public function css(): string
    {
        return Cache::rememberForever(self::KEY, fn () => $this->build());
    }

    /** The Google Fonts address for every Google font saved, or null when there is none. */
    public function googleFontsUrl(): ?string
    {
        $families = [];
        foreach ($this->items->list('font') as $font) {
            $s = (array) $font->settings;
            if (($s['source'] ?? null) !== 'google' || PanelTypes::font('google', (string) ($s['family'] ?? '')) === null) {
                continue;
            }
            $families[$s['family']][] = [($s['style'] ?? 'normal') === 'italic' ? 1 : 0, (int) ($s['weight'] ?? 400)];
        }
        if ($families === []) {
            return null;
        }
        ksort($families);
        $parts = [];
        foreach ($families as $family => $variants) {
            $variants = array_unique(array_map(fn ($v) => $v[0] . ',' . $v[1], $variants));
            sort($variants);
            $parts[] = 'family=' . str_replace(' ', '+', $family) . ':ital,wght@' . implode(';', $variants);
        }

        return 'https://fonts.googleapis.com/css2?' . implode('&', $parts) . '&display=swap';
    }

    public function build(): string
    {
        $out = [];
        if (($url = $this->googleFontsUrl()) !== null) {
            $out[] = '@import url("' . $url . '");';
        }

        $root = [];
        foreach ($this->items->list('color') as $c) {
            $root['--var-color-' . $c->getKey()] = Resolver::colorCss((array) $c->settings);
        }
        foreach ($this->items->list('font') as $f) {
            $id = $f->getKey();
            $root['--var-font-' . $id] = Resolver::fontStack((array) $f->settings);
            $root['--var-font-' . $id . '-weight'] = (string) (int) ($f->settings['weight'] ?? 400);
            $root['--var-font-' . $id . '-style'] = ($f->settings['style'] ?? 'normal') === 'italic' ? 'italic' : 'normal';
        }
        foreach (['font_size' => 'font-size', 'spacing' => 'spacing', 'breakpoint' => 'breakpoint'] as $type => $prefix) {
            foreach ($this->items->list($type) as $v) {
                $root['--var-' . $prefix . '-' . $v->getKey()] = (int) ($v->settings['px'] ?? 0) . 'px';
            }
        }
        foreach (['color' => 'color', 'font_size' => 'font-size', 'spacing' => 'spacing'] as $type => $prefix) {
            if ($d = $this->items->defaultOf($type)) {
                $root['--var-' . $prefix] = 'var(--var-' . $prefix . '-' . $d->getKey() . ')';
            }
        }
        if ($d = $this->items->defaultOf('font')) {
            foreach (['', '-weight', '-style'] as $suffix) {
                $root['--var-font' . $suffix] = 'var(--var-font-' . $d->getKey() . $suffix . ')';
            }
        }
        if ($scheme = $this->items->defaultOf('color_scheme')) {
            $root += $this->schemeRoles($scheme);
        }
        $out[] = $this->rule(':root', $root);

        foreach ($this->items->list('color_scheme') as $scheme) {
            $out[] = $this->rule('.color-scheme-' . $scheme->getKey(), $this->schemeRoles($scheme));
        }
        foreach ($this->items->list('items_per_row') as $row) {
            $out[] = $this->itemsPerRow($row);
        }
        foreach (array_keys(PanelTypes::all()) as $type) {
            if (PanelTypes::isStyle($type)) {
                foreach ($this->items->list($type) as $style) {
                    $out[] = $this->style($type, $style);
                }
            }
        }

        return implode("\n", array_filter($out)) . "\n";
    }

    private function schemeRoles(Model $scheme): array
    {
        $out = [];
        foreach (array_keys(PanelTypes::ROLES) as $role) {
            $color = $this->resolver->item('color', $scheme->settings[$role] ?? null);
            $out['--role-' . str_replace('_', '-', $role)] = $color ? 'var(--var-color-' . $color->getKey() . ')' : 'transparent';
        }

        return $out;
    }

    private function itemsPerRow(Model $row): string
    {
        $class = '.items-per-row-' . $row->getKey();
        $s = (array) $row->settings;
        $props = fn (array $size) => [
            '--row-items' => (string) max(1, min(12, (int) ($size['items'] ?? 1))),
            '--row-gap' => $this->spacingVar($size['spacing'] ?? null),
        ];
        $css = [$this->rule($class, $props((array) ($s['sizes']['desktop'] ?? [])))];
        $screens = PanelTypes::screens($this->items);
        foreach (['laptop', 'tablet', 'phone'] as $screen) {
            $max = $screens[$screen][1];
            $css[] = '@media (max-width: ' . $max . 'px) { ' . $this->rule($class, $props((array) ($s['sizes'][$screen] ?? []))) . ' }';
        }
        foreach ((array) ($s['rules'] ?? []) as $rule) {
            $from = $this->edgePx($rule['from'] ?? 'start');
            $to = $this->edgePx($rule['to'] ?? 'end');
            $query = array_filter([
                $from !== null ? '(min-width: ' . ($from + 1) . 'px)' : null,
                $to !== null ? '(max-width: ' . $to . 'px)' : null,
            ]);
            $body = $this->rule($class, $props((array) $rule));
            $css[] = $query === [] ? $body : '@media ' . implode(' and ', $query) . ' { ' . $body . ' }';
        }

        return implode("\n", $css);
    }

    private function edgePx(mixed $edge): ?int
    {
        if ($edge === 'start' || $edge === 'end') {
            return null;
        }
        $bp = $this->items->find('breakpoint', $edge);

        return $bp ? (int) ($bp->settings['px'] ?? 0) : null;
    }

    private function spacingVar(mixed $ref): string
    {
        $item = $this->resolver->item('spacing', $ref === ItemSettings::INHERIT ? null : $ref);

        return $item ? 'var(--var-spacing-' . $item->getKey() . ')' : '0px';
    }

    private function style(string $type, Model $style): string
    {
        $prefix = '--style-' . str_replace('_', '-', $type) . '-';
        $props = [];
        foreach (PanelTypes::styleFields($type) as $key => $field) {
            $name = $prefix . str_replace('_', '-', $key);
            $value = $style->settings[$key] ?? ($field['default'] ?? ItemSettings::INHERIT);
            switch ($field['kind']) {
                case 'color':
                    $role = $this->resolver->colorRole($field, $value);
                    $color = $role === null ? $this->resolver->colorItem($value) : null;
                    $props[$name] = $role !== null ? 'var(--role-' . str_replace('_', '-', $role) . ')' : ($color ? 'var(--var-color-' . $color->getKey() . ')' : 'transparent');
                    break;
                case 'font':
                    $font = $this->resolver->styleField($type, $style, $key, 'font');
                    if ($font) {
                        $props[$name] = 'var(--var-font-' . $font->getKey() . ')';
                        $props[$name . '-weight'] = 'var(--var-font-' . $font->getKey() . '-weight)';
                        $props[$name . '-style'] = 'var(--var-font-' . $font->getKey() . '-style)';
                    }
                    break;
                case 'font_size':
                case 'spacing':
                    $item = $this->resolver->styleField($type, $style, $key, $field['kind']);
                    if ($item) {
                        $props[$name] = 'var(--var-' . str_replace('_', '-', $field['kind']) . '-' . $item->getKey() . ')';
                    }
                    break;
                case 'choice':
                    $props[$name] = $this->choiceCss($key, (string) $value);
                    break;
                case 'toggle':
                    $props[$name] = $value ? '1' : '0';
                    break;
                case 'number':
                    $props[$name] = (int) $value . (($field['unit'] ?? '') === 'px' ? 'px' : '');
                    break;
            }
        }

        return $this->rule('.style-' . str_replace('_', '-', $type) . '-' . $style->getKey(), $props);
    }

    /** A choice as a CSS value where it has one (corners, case, padding), else its plain key. */
    private function choiceCss(string $key, string $value): string
    {
        return match (true) {
            $key === 'corners' => ['skin' => 'var(--skin-radius, 8px)', 'square' => '0px', 'soft' => '8px', 'round' => '999px'][$value] ?? '0px',
            $key === 'case' => $value === 'upper' ? 'uppercase' : 'none',
            $key === 'padding' || $key === 'height' => ['small' => '6px 12px', 'regular' => '10px 20px', 'large' => '14px 28px'][$value] ?? '10px 20px',
            default => preg_replace('~[^a-z0-9/ -]~', '', $value) ?: 'none',
        };
    }

    private function rule(string $selector, array $props): string
    {
        if ($props === []) {
            return '';
        }
        $lines = [];
        foreach ($props as $name => $value) {
            $lines[] = '  ' . $name . ': ' . $value . ';';
        }

        return $selector . " {\n" . implode("\n", $lines) . "\n}";
    }
}
