<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Email becomes one page that writes and sends: a send is a row of
 * email_campaigns that records its progress (how far it got and how many
 * were sent or refused), so an interrupted send continues where it stopped.
 *
 * The audience and status columns become plain strings, so "products" is an
 * audience and a send can be "sending" or "stopped". Rows already on file
 * keep every value they hold; a send carries a start time, and rows without
 * one are no longer listed or sent. Saved templates are no longer used: the
 * table goes only when it holds nothing, so no store loses text it wrote.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('email_campaigns')) {
            Schema::table('email_campaigns', function (Blueprint $table) {
                $table->string('audience_type', 32)->change();
                $table->string('status', 16)->default('draft')->change();
            });

            Schema::table('email_campaigns', function (Blueprint $table) {
                if (! Schema::hasColumn('email_campaigns', 'started_at')) {
                    $table->timestamp('started_at')->nullable()->after('sent_at');
                }
                if (! Schema::hasColumn('email_campaigns', 'sent_count')) {
                    $table->unsignedInteger('sent_count')->default(0)->after('recipients_total');
                }
                if (! Schema::hasColumn('email_campaigns', 'refused_count')) {
                    $table->unsignedInteger('refused_count')->default(0)->after('sent_count');
                }
                if (! Schema::hasColumn('email_campaigns', 'last_customer_id')) {
                    $table->unsignedBigInteger('last_customer_id')->default(0)->after('refused_count');
                }
            });
        }

        if (Schema::hasTable('email_campaign_templates') && ! DB::table('email_campaign_templates')->exists()) {
            Schema::drop('email_campaign_templates');
        }
    }

    /** The columns the sends added. The wider audience and status columns stay strings: narrowing them could not keep a row that says "products" or "sending". */
    public function down(): void
    {
        if (! Schema::hasTable('email_campaigns')) {
            return;
        }

        Schema::table('email_campaigns', function (Blueprint $table) {
            foreach (['started_at', 'sent_count', 'refused_count', 'last_customer_id'] as $column) {
                if (Schema::hasColumn('email_campaigns', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
