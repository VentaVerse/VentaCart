<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Webhooks: addresses the store tells about order events, and every message
 * it sends them. A delivery copies the address it went to, so the log still
 * reads after its webhook is deleted, and keeps its own try count, since the
 * retries are scheduled from it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhooks', function (Blueprint $table) {
            $table->id();
            $table->string('url', 2000);
            $table->json('events');
            // Encrypted, not hashed: the store signs every message with it.
            $table->text('secret');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_failing')->default(false);
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('webhook_id')->nullable()->constrained('webhooks')->nullOnDelete();
            $table->string('url', 2000);
            $table->string('event', 40);
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->unsignedTinyInteger('attempt')->default(0);
            $table->string('status', 20);
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->unsignedInteger('response_time_ms')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('webhooks');
    }
};
