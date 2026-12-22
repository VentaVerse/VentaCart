<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An order keeps the currency it was charged in. Without it every order is
 * shown in whatever the store's default currency is today, so changing the
 * default would relabel every past amount.
 *
 * Orders already placed were charged in the default currency at the time,
 * which is the current default unless it has since changed; that is the best
 * answer the store has, so they take it. A fresh install has no currencies
 * yet and leaves the column empty; an empty column falls back to the default
 * when shown. Only empty rows are filled, so running this again changes
 * nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'currency_code')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('currency_code', 3)->nullable()->after('total');
            });
        }

        if (! Schema::hasTable('currencies')) {
            return;
        }

        $code = DB::table('currencies')->where('is_default', true)->value('code');

        if ($code === null) {
            return;
        }

        DB::table('orders')->whereNull('currency_code')->update(['currency_code' => $code]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'currency_code')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('currency_code');
            });
        }
    }
};
