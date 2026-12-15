<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The theme panel's storage: one table per kind of saved item (variables,
 * color schemes, styles, headers, footers, menus, modules, product extras,
 * layouts and their assignments, skins), the panel's own settings and its
 * backups. Every item has an automatic id that references use, a name, its
 * settings as JSON and timestamps; types with an undeletable Default mark
 * it with is_default.
 *
 * Installing creates exactly one Default per variable type, per style type,
 * one Default color scheme, one Default header and one Default footer (from
 * database/panel-defaults.json), so every reference has something to fall
 * back to. Running it again on a store that
 * already has a Default adds nothing. Uninstalling the theme drops it all.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('xelga_variables', function (Blueprint $table) {
            $table->id();
            $table->string('type', 24);
            $table->string('name', 40);
            $table->json('settings');
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(['type', 'is_default'], 'xelga_variables_type_default_index');
        });

        Schema::create('xelga_color_schemes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40);
            $table->json('settings');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('xelga_styles', function (Blueprint $table) {
            $table->id();
            $table->string('type', 24);
            $table->string('name', 40);
            $table->json('settings');
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->index(['type', 'is_default'], 'xelga_styles_type_default_index');
        });

        foreach (['xelga_headers', 'xelga_footers', 'xelga_menus'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name', 40);
                $table->json('settings');
                $table->boolean('is_default')->default(false);
                $table->timestamps();
            });
        }

        // The id is also the module's visible number, for custom CSS (.module-12).
        Schema::create('xelga_modules', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32);
            $table->string('group', 24);
            $table->string('name', 80);
            $table->json('settings');
            $table->boolean('enabled')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->json('status')->nullable();
            $table->timestamps();

            $table->index(['type'], 'xelga_modules_type_index');
        });

        Schema::create('xelga_product_extras', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 8);
            $table->string('name', 80);
            $table->json('settings');
            $table->boolean('enabled')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->json('status')->nullable();
            $table->timestamps();

            $table->index(['kind'], 'xelga_product_extras_kind_index');
        });

        // A built-in layout names the store page it serves (home, category...);
        // a layout of the merchant's own has none and is assigned instead.
        Schema::create('xelga_layouts', function (Blueprint $table) {
            $table->id();
            $table->string('page', 40)->nullable()->unique('xelga_layouts_page_unique');
            $table->string('name', 80);
            $table->json('settings');
            $table->timestamps();
        });

        Schema::create('xelga_layout_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('layout_id')->constrained('xelga_layouts')->cascadeOnDelete();
            $table->string('subject_type', 16);
            $table->unsignedBigInteger('subject_id');
            $table->timestamps();

            $table->unique(['subject_type', 'subject_id'], 'xelga_layout_assignments_subject_unique');
        });

        Schema::create('xelga_skins', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40);
            $table->json('settings');
            $table->string('starting_look', 32)->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('xelga_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 64)->unique('xelga_settings_key_unique');
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::create('xelga_backups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('reason', 24);
            $table->longText('content');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        $this->createDefaults();
    }

    public function down(): void
    {
        foreach ([
            'xelga_backups', 'xelga_settings', 'xelga_skins', 'xelga_layout_assignments', 'xelga_layouts',
            'xelga_product_extras', 'xelga_modules', 'xelga_menus', 'xelga_footers', 'xelga_headers',
            'xelga_styles', 'xelga_color_schemes', 'xelga_variables',
        ] as $name) {
            Schema::dropIfExists($name);
        }
    }

    /**
     * One Default per variable type, per style type, and one Default color
     * scheme whose roles all point at the Default color. A type that already
     * has its Default is left alone.
     */
    private function createDefaults(): void
    {
        $file = dirname(__DIR__) . '/panel-defaults.json';
        $defaults = json_decode((string) @file_get_contents($file), true);
        if (! is_array($defaults)) {
            return;
        }
        $now = now();

        foreach ((array) ($defaults['variables'] ?? []) as $type => $settings) {
            if (! DB::table('xelga_variables')->where('type', $type)->where('is_default', true)->exists()) {
                DB::table('xelga_variables')->insert([
                    'type' => $type, 'name' => 'Default', 'settings' => json_encode($settings),
                    'is_default' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        if (! DB::table('xelga_color_schemes')->where('is_default', true)->exists()) {
            $color = DB::table('xelga_variables')->where('type', 'color')->where('is_default', true)->value('id');
            $roles = array_fill_keys((array) ($defaults['scheme_roles'] ?? []), $color === null ? null : (int) $color);
            DB::table('xelga_color_schemes')->insert([
                'name' => 'Default', 'settings' => json_encode($roles),
                'is_default' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        foreach ((array) ($defaults['parts'] ?? []) as $part => $settings) {
            $table = ['header' => 'xelga_headers', 'footer' => 'xelga_footers'][$part] ?? null;
            if ($table !== null && ! DB::table($table)->where('is_default', true)->exists()) {
                DB::table($table)->insert([
                    'name' => 'Default', 'settings' => json_encode($settings),
                    'is_default' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        foreach ((array) ($defaults['styles'] ?? []) as $type => $settings) {
            if (! DB::table('xelga_styles')->where('type', $type)->where('is_default', true)->exists()) {
                DB::table('xelga_styles')->insert([
                    'type' => $type, 'name' => 'Default', 'settings' => json_encode($settings),
                    'is_default' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }
};
