<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A cart line stays in the cart until the shopper removes it or buys it,
 * and the shopper chooses which lines to order.
 *
 * - is_selected: the line is ticked for the next order. Every existing line
 *   starts ticked, which is how every cart behaved before.
 * - image: the picture the line showed, kept for when its product is gone.
 *   Backfilled from the variant, then the product's primary image, then its
 *   first gallery image.
 * - placed_order_id: the order this line was last placed as, so paying that
 *   order removes only the lines it bought. Backfilled from the cart's own
 *   link for orders still waiting for their payment, so an order paid after
 *   this update still clears its lines. No foreign key: a deleted order
 *   simply stops being found.
 * - product_id becomes nullable and both product keys set null on delete,
 *   so deleting a product or a variant keeps the line (shown as
 *   unavailable) instead of silently emptying it from carts.
 *
 * Safe on a fresh install and on a store that already has carts; each step
 * checks what is already there.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('cart_items', 'is_selected')) {
            Schema::table('cart_items', function (Blueprint $table) {
                $table->boolean('is_selected')->default(true);
                $table->string('image', 2048)->nullable();
                $table->unsignedBigInteger('placed_order_id')->nullable()->index('cart_items_placed_order_id_index');
            });

            $this->backfillImages();
            $this->backfillPlacedOrders();
        }

        if (! $this->productIsNullable()) {
            Schema::table('cart_items', function (Blueprint $table) {
                $table->dropForeign(['product_id']);
                $table->dropForeign(['product_variant_id']);
            });

            Schema::table('cart_items', function (Blueprint $table) {
                $table->unsignedBigInteger('product_id')->nullable()->change();
                $table->foreign('product_id')->references('id')->on('products')->nullOnDelete();
                $table->foreign('product_variant_id')->references('id')->on('product_variants')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if ($this->productIsNullable()) {
            // A line whose product is gone cannot live under a required key.
            DB::table('cart_items')->whereNull('product_id')->delete();

            Schema::table('cart_items', function (Blueprint $table) {
                $table->dropForeign(['product_id']);
                $table->dropForeign(['product_variant_id']);
            });

            Schema::table('cart_items', function (Blueprint $table) {
                $table->unsignedBigInteger('product_id')->nullable(false)->change();
                $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
                $table->foreign('product_variant_id')->references('id')->on('product_variants')->cascadeOnDelete();
            });
        }

        if (Schema::hasColumn('cart_items', 'is_selected')) {
            Schema::table('cart_items', function (Blueprint $table) {
                $table->dropIndex('cart_items_placed_order_id_index');
                $table->dropColumn(['is_selected', 'image', 'placed_order_id']);
            });
        }
    }

    private function productIsNullable(): bool
    {
        foreach (Schema::getColumns('cart_items') as $column) {
            if ($column['name'] === 'product_id') {
                return (bool) $column['nullable'];
            }
        }

        return false;
    }

    /** The picture each line shows today, written onto the line. */
    private function backfillImages(): void
    {
        DB::table('cart_items')
            ->whereNull('image')
            ->orderBy('id')
            ->select(['id', 'product_id', 'product_variant_id'])
            ->chunkById(500, function ($lines) {
                $variantImages = DB::table('product_variants')
                    ->whereIn('id', $lines->pluck('product_variant_id')->filter()->unique())
                    ->pluck('image', 'id');
                $productIds = $lines->pluck('product_id')->filter()->unique();
                $productImages = DB::table('products')->whereIn('id', $productIds)->pluck('image', 'id');
                $galleryImages = DB::table('product_images')
                    ->whereIn('product_id', $productIds)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get(['product_id', 'path'])
                    ->groupBy('product_id')
                    ->map(fn ($images) => $images->first()->path);

                foreach ($lines as $line) {
                    $image = ($line->product_variant_id ? ($variantImages[$line->product_variant_id] ?? null) : null)
                        ?: ($productImages[$line->product_id] ?? null)
                        ?: ($galleryImages[$line->product_id] ?? null);

                    if ($image) {
                        DB::table('cart_items')->where('id', $line->id)->update(['image' => $image]);
                    }
                }
            });
    }

    /** Lines of a cart whose order still waits for its payment belong to that order. */
    private function backfillPlacedOrders(): void
    {
        $waiting = DB::table('carts')
            ->join('orders', 'orders.id', '=', 'carts.placed_order_id')
            ->whereNull('orders.order_status_id')
            ->whereNull('orders.order_status_name')
            ->pluck('carts.placed_order_id', 'carts.id');

        foreach ($waiting as $cartId => $orderId) {
            DB::table('cart_items')->where('cart_id', $cartId)->update(['placed_order_id' => $orderId]);
        }
    }
};
