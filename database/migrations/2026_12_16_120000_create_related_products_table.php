<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Related products picked by hand on a product's Links tab. A pair is held from both sides, so
 * each product lists the other, and each side keeps an order of its own. Deleting a product
 * takes its pairs with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_related')) {
            return;
        }

        Schema::create('product_related', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('related_id')->constrained('products')->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);

            $table->primary(['product_id', 'related_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_related');
    }
};
