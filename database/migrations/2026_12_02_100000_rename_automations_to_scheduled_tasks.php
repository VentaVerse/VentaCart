<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The admin calls these jobs scheduled tasks, so the table carries the same
 * name. Only the table is renamed: its rows, ids and columns stay as they are.
 *
 * Safe to run more than once: a store whose table already has the new name
 * is left alone, and so is a store that somehow has neither table.
 */
return new class extends Migration
{
    /** MySQL cannot roll back a rename, so a transaction would only pretend to. */
    public $withinTransaction = false;

    public function up(): void
    {
        if (Schema::hasTable('automations') && ! Schema::hasTable('scheduled_tasks')) {
            Schema::rename('automations', 'scheduled_tasks');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('scheduled_tasks') && ! Schema::hasTable('automations')) {
            Schema::rename('scheduled_tasks', 'automations');
        }
    }
};
