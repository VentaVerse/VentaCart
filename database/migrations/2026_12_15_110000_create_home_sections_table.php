<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The home page list: the sections a theme draws on the home page, top to
 * bottom. Each theme keeps its own list (the theme column holds its slug), so
 * switching themes and back keeps what was set up for each.
 *
 * Show from and show until are stored in the store's time zone, like every
 * other date the admin types.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('home_sections')) {
            return;
        }

        Schema::create('home_sections', function (Blueprint $table) {
            $table->id();
            $table->string('theme', 64);
            $table->string('type', 20);
            $table->string('heading')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();

            $table->index(['theme', 'sort_order'], 'home_sections_theme_sort_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_sections');
    }
};
