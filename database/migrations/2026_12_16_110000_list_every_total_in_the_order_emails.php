<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The order emails listed the subtotal, the shipping and the total only, so an order with a
 * coupon or store credit did not add up, and they had no order date, billing address or link to
 * the order. The templates a store saved take the new parts where the parts beside them stand:
 *
 * - the rows of subtotal, shipping and total become {totals}, which lists every amount;
 * - {order_details} goes before the shipping address, {billing_details} after it;
 * - {order_link} goes before the closing words, or at the end.
 *
 * Everything else a merchant wrote is left as it is. A totals table with rows of its own, or an
 * address outside a box, is not touched. Safe to run again: a part already there is not added.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('email_templates')) {
            return;
        }
        foreach (DB::table('email_templates')->whereIn('slug', ['order_confirmation', 'new_order_admin'])->get(['id', 'slug', 'body']) as $row) {
            $body = $this->withEveryTotal((string) $row->body);
            $body = $this->aroundTheAddress($body, $row->slug === 'order_confirmation');
            $body = $this->withTheLink($body);
            if ($body !== $row->body) {
                DB::table('email_templates')->where('id', $row->id)->update(['body' => $body, 'updated_at' => now()]);
            }
        }
    }

    /** The wording before is not kept; the older placeholders still work, so the emails do too. */
    public function down(): void
    {
    }

    private function withEveryTotal(string $body): string
    {
        $table = str_contains($body, '{totals}') ? null : $this->tableHolding($body, '{order_total}');
        if ($table === null || ! str_contains($table, '{subtotal}')) {
            return $body;
        }
        $words = html_entity_decode(strip_tags((string) preg_replace('/\{[a-z_]+\}/', '', $table)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = preg_match('/\A(?:sub\s*-?total|shipping|grand|order|total|[\s:()\x{00A0}])*\z/iu', $words) === 1;

        return $plain ? $this->replaceOnce($body, $table, '{totals}') : $body;
    }

    private function aroundTheAddress(string $body, bool $details): string
    {
        $table = $this->tableHolding($body, '{shipping_address}');
        // A box of its own, not a table the whole email is laid out in.
        if ($table === null || str_contains($table, '{order_items}') || str_contains($table, '{order_id}')) {
            return $body;
        }
        $before = $details && ! str_contains($body, '{order_details}') ? "{order_details}\n" : '';
        $after = str_contains($body, '{billing_details}') || str_contains($body, '{billing_address}') ? '' : "\n{billing_details}";

        return $this->replaceOnce($body, $table, $before . $table . $after);
    }

    private function withTheLink(string $body): string
    {
        if (str_contains($body, '{order_link}') || str_contains($body, '{order_url}')) {
            return $body;
        }
        $at = strripos($body, '<p>Thank you,');

        return $at === false ? rtrim($body) . "\n<p>{order_link}</p>" : substr($body, 0, $at) . "<p>{order_link}</p>\n" . substr($body, $at);
    }

    /** The innermost table around a placeholder, or null when it stands in none. */
    private function tableHolding(string $body, string $placeholder): ?string
    {
        $inside = '(?:(?!<table\b|<\/table>).)*';
        $found = preg_match('/<table\b' . $inside . preg_quote($placeholder, '/') . $inside . '<\/table>/is', $body, $m);

        return $found === 1 ? $m[0] : null;
    }

    private function replaceOnce(string $body, string $part, string $with): string
    {
        $at = strpos($body, $part);

        return $at === false ? $body : substr_replace($body, $with, $at, strlen($part));
    }
};
