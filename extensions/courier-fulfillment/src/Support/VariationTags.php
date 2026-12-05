<?php

namespace Extensions\CourierFulfillment\Support;

use App\Models\OrderProduct;

/**
 * The Variation an order line was bought in, as tags of a type and a value ("Color" and
 * "Graphite"), for the picking rows.
 *
 * The line stores only the combined label it was sold under ("Graphite / 256GB"), so the type
 * names come from the line's Variation as it is now. They are used only while that Variation's
 * values still spell exactly the stored label; a Variation edited or deleted since the sale
 * would otherwise name a choice the customer never made. In that case, and for a line with no
 * Variation record, the stored label is shown whole, as one tag with no type.
 *
 * Expects productVariant.values.variantType eager loaded, so a page of lines costs no query per
 * line.
 */
final class VariationTags
{
    /** How the storefront joins a Variation's values into its label. */
    private const JOIN = ' / ';

    /**
     * @return list<array{name: string, value: string}>
     */
    public static function for(OrderProduct $line): array
    {
        $label = trim((string) $line->variant_label);
        if ($label === '') {
            return [];
        }

        $pairs = self::livePairs($line);
        if ($pairs !== null) {
            $ordered = self::inLabelOrder($label, $pairs);
            if ($ordered !== null) {
                return $ordered;
            }
        }

        return [['name' => '', 'value' => $label]];
    }

    /**
     * The line's Variation values with their type names, or null when the relation is absent.
     *
     * @return list<array{name: string, value: string}>|null
     */
    private static function livePairs(OrderProduct $line): ?array
    {
        if ($line->product_variant_id === null || ! $line->relationLoaded('productVariant')) {
            return null;
        }
        $variant = $line->productVariant;
        if ($variant === null || ! $variant->relationLoaded('values') || $variant->values->isEmpty()) {
            return null;
        }

        $pairs = [];
        foreach ($variant->values as $value) {
            $type = $value->relationLoaded('variantType') ? $value->variantType : null;
            $pairs[] = [
                'name' => trim((string) ($type?->name ?? '')),
                'value' => trim((string) $value->value),
            ];
        }

        return $pairs;
    }

    /**
     * The pairs in the order the stored label names their values, or null when the label does not
     * name exactly these values.
     *
     * @param  list<array{name: string, value: string}>  $pairs
     * @return list<array{name: string, value: string}>|null
     */
    private static function inLabelOrder(string $label, array $pairs): ?array
    {
        $parts = array_map('trim', explode(self::JOIN, $label));
        if (count($parts) !== count($pairs)) {
            return null;
        }

        $left = $pairs;
        $ordered = [];
        foreach ($parts as $part) {
            $found = null;
            foreach ($left as $i => $pair) {
                if ($pair['value'] === $part) {
                    $found = $i;
                    break;
                }
            }
            if ($found === null) {
                return null;
            }
            $ordered[] = $left[$found];
            unset($left[$found]);
        }

        return $ordered;
    }
}
