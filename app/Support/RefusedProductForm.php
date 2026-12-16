<?php

namespace App\Support;

use App\Support\Images\ImageCache;

/**
 * The Variations and photos of a product form whose save was refused, as they were submitted.
 *
 * The form draws these from data rather than from plain fields, so without this a refused save
 * would show the stored ones again, and the next save would write those over what was typed.
 * The answers have the shapes the form is drawn from (see ProductController::edit).
 */
final class RefusedProductForm
{
    /** Whether the form is drawn after a refused save. The photos field is always posted, so it tells. */
    public static function was(): bool
    {
        return session()->hasOldInput('images_json');
    }

    /** @return list<array{name: string, values: list<string>}> */
    public static function types(): array
    {
        return array_map(fn (array $type) => [
            'name' => self::text($type['name'] ?? ''),
            'values' => array_map(self::text(...), array_values((array) ($type['values'] ?? []))),
        ], self::rows('variant_types'));
    }

    /** One row per submitted combination, in the submitted order, which the error messages count by. */
    public static function variations(): array
    {
        $types = self::types();

        return array_map(function (array $row) use ($types) {
            $keys = array_map(self::text(...), array_values((array) ($row['value_keys'] ?? [])));
            $names = array_map(function (string $key) use ($types) {
                [$type, $value] = array_pad(explode('_', $key, 2), 2, '');

                return $types[$type]['values'][$value] ?? '';
            }, $keys);

            return [
                'id' => ctype_digit(self::text($row['id'] ?? '')) ? (int) $row['id'] : null,
                'sku' => self::text($row['sku'] ?? ''),
                'price' => self::text($row['price'] ?? ''),
                'modifier_sign' => ($row['modifier_sign'] ?? '+') === '-' ? '-' : '+',
                'modifier_amount' => self::text($row['modifier_amount'] ?? ''),
                'quantity' => self::text($row['quantity'] ?? ''),
                'weight' => self::text($row['weight'] ?? ''),
                'cost_amount' => self::text($row['cost_amount'] ?? ''),
                'cost_additional' => self::text($row['cost_additional'] ?? ''),
                'is_active' => self::text($row['is_active'] ?? '') === '1',
                'image' => self::text($row['image'] ?? ''),
                'label' => implode(' / ', array_filter($names, fn (string $name) => $name !== '')),
                'value_keys' => $keys,
            ];
        }, self::rows('variants'));
    }

    /** @return list<array{path: string, url: string}> the photos in the submitted order, the main one first */
    public static function images(): array
    {
        $images = json_decode(self::text(old('images_json')), true);
        $paths = array_map(fn ($image) => is_array($image) ? self::text($image['path'] ?? '') : '', is_array($images) ? array_values($images) : []);

        return array_map(fn (string $path) => [
            'path' => $path,
            'url' => ImageCache::url($path, 'admin_thumb') ?? storage_url($path),
        ], array_values(array_filter($paths, fn (string $path) => $path !== '')));
    }

    /** @return list<array> */
    private static function rows(string $field): array
    {
        return array_values(array_filter((array) old($field, []), 'is_array'));
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }
}
