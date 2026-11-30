<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Drops store_media and media_folders, and the product_images.store_media_id column that
 * pointed into them. The media library keeps its files on the disk and its index in
 * media_files; nothing has written these tables since it did.
 *
 * Refuses while either table holds rows, so a store that still has records there keeps them
 * until someone has looked. Safe on a fresh install and safe to run again.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['store_media', 'media_folders'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("{$table} still holds rows: back them up and empty the table, then run the migrations again");
            }
        }

        if (Schema::hasColumn('product_images', 'store_media_id')) {
            Schema::table('product_images', function (Blueprint $table) {
                $table->dropConstrainedForeignId('store_media_id');
            });
        }

        Schema::dropIfExists('store_media');
        Schema::dropIfExists('media_folders');
    }

    /** Puts the tables back empty, in the shape they had. */
    public function down(): void
    {
        if (! Schema::hasTable('media_folders')) {
            Schema::create('media_folders', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->string('name');
                $table->string('slug');
                $table->foreignId('parent_id')->nullable()->constrained('media_folders')->cascadeOnDelete();
                $table->boolean('is_auto')->default(false);
                $table->timestamps();

                $table->unique(['store_id', 'slug', 'parent_id']);
            });
        }

        if (! Schema::hasTable('store_media')) {
            Schema::create('store_media', function (Blueprint $table) {
                $table->id();
                $table->foreignId('store_id')->constrained()->cascadeOnDelete();
                $table->foreignId('media_folder_id')->nullable()->constrained()->nullOnDelete();
                $table->string('path');
                $table->string('disk', 20)->default('public');
                $table->string('original_filename');
                $table->string('mime_type', 50);
                $table->unsignedInteger('file_size')->default(0);
                $table->unsignedSmallInteger('width')->nullable();
                $table->unsignedSmallInteger('height')->nullable();
                $table->boolean('is_temp')->default(false);
                $table->timestamps();

                $table->index(['store_id', 'media_folder_id']);
            });
        }

        if (! Schema::hasColumn('product_images', 'store_media_id')) {
            Schema::table('product_images', function (Blueprint $table) {
                $table->foreignId('store_media_id')->nullable()->after('product_id')->constrained('store_media')->nullOnDelete();
            });
        }
    }
};
