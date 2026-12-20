<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_daily_stats', function (Blueprint $table) {
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            // Money is stored in cents: integer sums are exact on every database.
            $table->unsignedBigInteger('spend_cents');
            $table->unsignedInteger('conversions');
            $table->unsignedBigInteger('revenue_cents');
            $table->timestamps();

            // One row per campaign per day, so re-importing a day overwrites its
            // row. It is the primary key rather than a unique index next to an
            // auto-increment id: with a surrogate id, an upsert of an existing
            // row first inserts at the end of the id index and rolls back,
            // leaving a gap lock that parallel import workers deadlock on.
            $table->primary(['campaign_id', 'date']);

            // Date-range reports across all campaigns.
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_daily_stats');
    }
};
