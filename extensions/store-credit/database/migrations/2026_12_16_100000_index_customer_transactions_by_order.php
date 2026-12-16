<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What an order still holds is read under a lock, by order and customer. With an index on each
 * column alone the lock covers rows of other orders too, and checkouts wait for each other.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('customer_transactions', ['order_id', 'customer_id'])) {
            Schema::table('customer_transactions', fn (Blueprint $table) => $table->index(['order_id', 'customer_id'], 'customer_transactions_order_customer_index'));
        }
    }

    /** The indexes go with their tables, which the create migration drops. */
    public function down(): void
    {
    }
};
