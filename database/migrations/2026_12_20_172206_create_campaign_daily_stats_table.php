<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_daily_stats', function (Blueprint $table) {
            $table->date('date');
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            // Money is stored in cents: integer sums are exact on every database.
            $table->unsignedBigInteger('spend_cents');
            $table->unsignedInteger('conversions');
            $table->unsignedBigInteger('revenue_cents');
            $table->timestamps();

            // One row per campaign per day, so re-importing a day overwrites its
            // row. Being the primary key, it also makes InnoDB store the rows in
            // date order: the date range every report filters on is one
            // contiguous read. (A unique index beside an auto-increment id made
            // parallel import workers deadlock; the README has the details.)
            $table->primary(['date', 'campaign_id']);

            // The foreign key, and one campaign's history.
            $table->index('campaign_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_daily_stats');
    }
};
