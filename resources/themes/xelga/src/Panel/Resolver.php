<?php

namespace Themes\Xelga\Panel;

use Illuminate\Database\Eloquent\Model;

/**
 * Follows a reference to the item it means.
 *
 * - A reference to an item that no longer exists means its type's Default.
 * - Inherit in a style: a color takes the matching role of the area's color
 *   scheme; anything else takes the value the type's Default style holds,
 *   and failing that the Default of the variable or style type.
 * - "scheme:<role>" is that role of the area's color scheme.
 */
final class Resolver
{
    public function __construct(private readonly PanelItems $items)
    {
    }

    /** The item a reference means, never null while the type has a Default. */
    public function item(string $type, mixed $ref): ?Model
    {
        return $this->items->find($type, $ref) ?? $this->items->defaultOf($type);
    }

    /**
     * The item a style field means. Colors are not resolved here, see colorRole().
     */
    public function styleField(string $styleType, Model $style, string $key, string $kind): ?Model
    {
        $ref = $style->settings[$key] ?? ItemSettings::INHERIT;
        if ($ref !== ItemSettings::INHERIT && ($found = $this->items->find($kind, $ref)) !== null) {
            return $found;
        }
        $default = $this->items->defaultOf($styleType);
        if ($default !== null && (int) $default->getKey() !== (int) $style->getKey()) {
            $fromDefault = $default->settings[$key] ?? ItemSettings::INHERIT;
            if ($fromDefault !== ItemSettings::INHERIT && ($found = $this->items->find($kind, $fromDefault)) !== null) {
                return $found;
            }
        }

        return $this->items->defaultOf($kind);
    }

    /**
     * A style color as the role it follows ("accent"), or null when it
     * names a color of its own (see colorItem()).
     */
    public function colorRole(array $field, mixed $ref): ?string
    {
        if (is_string($ref) && str_starts_with($ref, 'scheme:')) {
            return substr($ref, 7);
        }
        if ($ref === ItemSettings::INHERIT || $ref === null) {
            return (string) ($field['role'] ?? 'text');
        }

        return null;
    }

    public function colorItem(mixed $ref): ?Model
    {
        return $this->item('color', $ref);
    }

    /** "rgba(...)" or "#RRGGBB" for a color item's settings. */
    public static function colorCss(array $settings): string
    {
        $hex = (string) ($settings['hex'] ?? '#000000');
        $opacity = (int) ($settings['opacity'] ?? 100);
        if ($opacity >= 100) {
            return $hex;
        }
        $n = hexdec(ltrim($hex, '#'));

        return sprintf('rgba(%d, %d, %d, %s)', ($n >> 16) & 255, ($n >> 8) & 255, $n & 255, rtrim(rtrim(number_format($opacity / 100, 2, '.', ''), '0'), '.') ?: '0');
    }

    /** The font stack for a font item's settings. */
    public static function fontStack(array $settings): string
    {
        $source = (string) ($settings['source'] ?? 'system');
        $family = (string) ($settings['family'] ?? '');
        $font = PanelTypes::font($source, $family);
        if ($source === 'system') {
            return (string) ($font['stack'] ?? 'system-ui, sans-serif');
        }
        $fallback = match ($font['category'] ?? 'Sans') {
            'Serif' => 'serif',
            'Mono' => 'monospace',
            'Handwriting' => 'cursive',
            default => 'sans-serif',
        };

        return '"' . str_replace(['"', '\\', ';', '{', '}'], '', $family) . '", ' . $fallback;
    }
}
