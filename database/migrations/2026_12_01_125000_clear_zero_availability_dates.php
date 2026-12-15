<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Empties product availability dates stored as 0000-00-00.
 *
 * Catalogs imported from older carts can hold that date to mean "no date". MySQL in strict mode
 * refuses to rebuild a table that holds one, so the next schema change to products would stop.
 * It is dated before those changes so they find the column clean; on a store that already ran
 * them it only tidies the values.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        // Compared as text: strict mode refuses the zero date as a date literal.
        DB::table('products')
            ->whereRaw("CAST(date_available AS CHAR) LIKE '0000-00-00%'")
            ->update(['date_available' => null]);
    }

    /** Nothing to undo: an empty date and the zero date both mean no date. */
    public function down(): void
    {
    }
};
