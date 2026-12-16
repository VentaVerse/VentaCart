<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A store that uninstalled Reviews and installed it again got its tables back without these
 * indexes. A unique one is left out where the rows gathered meanwhile already repeat.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('reviews', ['product_id', 'status', 'published_at'])) {
            Schema::table('reviews', fn (Blueprint $table) => $table->index(['product_id', 'status', 'published_at'], 'reviews_product_status_index'));
        }
        if (! Schema::hasIndex('reviews', ['platform', 'platform_review_id'], 'unique') && ! $this->repeats('reviews', ['platform', 'platform_review_id'])) {
            Schema::table('reviews', fn (Blueprint $table) => $table->unique(['platform', 'platform_review_id'], 'reviews_platform_unique'));
        }
        if (! Schema::hasIndex('review_coupons', ['coupon_code'], 'unique') && ! $this->repeats('review_coupons', ['coupon_code'])) {
            Schema::table('review_coupons', fn (Blueprint $table) => $table->unique('coupon_code'));
        }
    }

    /** @param list<string> $columns */
    private function repeats(string $table, array $columns): bool
    {
        return DB::table($table)->select($columns)->whereNotNull($columns)->groupBy($columns)->havingRaw('count(*) > 1')->exists();
    }

    /** The indexes go with their tables, which the create migration drops. */
    public function down(): void
    {
    }
};
