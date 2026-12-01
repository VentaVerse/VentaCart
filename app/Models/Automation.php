<?php

namespace App\Models;

use Illuminate\Support\Facades\Schema;

/**
 * The scheduled task model under its earlier name, kept only for the
 * migrations written before the table was renamed to scheduled_tasks. Those
 * migrations have shipped and are never edited, and on a fresh install they
 * run while the table still has its old name, so this reads whichever of the
 * two tables exists. Use ScheduledTask everywhere else.
 *
 * @deprecated
 */
class Automation extends ScheduledTask
{
    public function getTable(): string
    {
        return Schema::hasTable('automations') ? 'automations' : 'scheduled_tasks';
    }
}
