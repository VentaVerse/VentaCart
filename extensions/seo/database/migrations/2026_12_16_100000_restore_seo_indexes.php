<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A store that uninstalled the SEO extension and installed it again got its tables back without
 * these indexes.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'seo_suggestions' => [['entity_type', 'entity_id', 'status'], ['product_id', 'status']],
            'redirects' => [['is_active', 'source_path']],
            'not_found_logs' => [['hits'], ['last_hit_at']],
        ] as $name => $indexes) {
            foreach ($indexes as $columns) {
                if (! Schema::hasIndex($name, $columns)) {
                    Schema::table($name, fn (Blueprint $table) => $table->index($columns));
                }
            }
        }
    }

    /** The indexes go with their tables, which the create migration drops. */
    public function down(): void
    {
    }
};
