<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The media library keeps more than a picture's size in pixels: its size in bytes, its type,
 * a video's length and who added it. A video has no size in pixels, so width and height may
 * be empty.
 *
 * The path moves to a NO PAD binary collation on MySQL and MariaDB. The binary collation the
 * table had already tells case apart, but it pads trailing spaces, so `a.jpg` and `a.jpg `
 * would be one row while the disk holds two files. The unique index kept such twins out, so
 * no existing row conflicts.
 *
 * Existing rows keep their width and height and get no bytes or type: the library reads a
 * missing type from the file's extension, and media:index fills new files only. Safe on a
 * fresh install and safe to run again: a column already there is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('media_files')) {
            return;
        }

        $collation = $this->pathCollation(DB::connection()->getDriverName(), (string) DB::connection()->getServerVersion());
        if ($collation !== null && $this->currentCollation() !== $collation) {
            Schema::table('media_files', function (Blueprint $table) use ($collation) {
                $table->string('path', 512)->charset('utf8mb4')->collation($collation)->change();
            });
        }

        Schema::table('media_files', function (Blueprint $table) {
            $table->unsignedInteger('width')->nullable()->change();
            $table->unsignedInteger('height')->nullable()->change();
        });

        $add = array_values(array_filter(
            ['bytes', 'mime', 'duration_ms', 'created_by', 'created_by_name'],
            fn (string $column): bool => ! Schema::hasColumn('media_files', $column),
        ));
        if ($add === []) {
            return;
        }

        Schema::table('media_files', function (Blueprint $table) use ($add) {
            if (in_array('bytes', $add, true)) {
                $table->unsignedBigInteger('bytes')->nullable();
            }
            if (in_array('mime', $add, true)) {
                $table->string('mime', 50)->nullable();
            }
            if (in_array('duration_ms', $add, true)) {
                $table->unsignedInteger('duration_ms')->nullable();
            }
            if (in_array('created_by', $add, true)) {
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            }
            if (in_array('created_by_name', $add, true)) {
                $table->string('created_by_name', 255)->nullable();
            }
        });
    }

    /**
     * Refuses while rows remain: the new columns are the only record of each file's type,
     * length and creator, and a video row has no size in pixels to fall back to.
     */
    public function down(): void
    {
        if (! Schema::hasTable('media_files')) {
            return;
        }
        if (DB::table('media_files')->exists()) {
            throw new RuntimeException('media_files still holds rows: back up and empty the media index before rolling back');
        }

        Schema::table('media_files', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['bytes', 'mime', 'duration_ms', 'created_by_name']);
        });
        Schema::table('media_files', function (Blueprint $table) {
            $table->unsignedInteger('width')->nullable(false)->change();
            $table->unsignedInteger('height')->nullable(false)->change();
        });
    }

    /**
     * MySQL 8 and MariaDB each name their NO PAD binary collation differently, and MariaDB's
     * plain utf8mb4_bin pads trailing spaces, so the server decides. SQLite compares exactly.
     */
    public function pathCollation(string $driver, string $version): ?string
    {
        if ($driver === 'mariadb' || ($driver === 'mysql' && stripos($version, 'mariadb') !== false)) {
            return 'utf8mb4_nopad_bin';
        }

        return $driver === 'mysql' ? 'utf8mb4_0900_bin' : null;
    }

    private function currentCollation(): ?string
    {
        return DB::selectOne(
            'select collation_name as c from information_schema.columns where table_schema = database() and table_name = ? and column_name = ?',
            ['media_files', 'path']
        )->c ?? null;
    }
};
