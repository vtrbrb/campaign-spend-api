<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaign_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            // Money is stored in cents: integer sums are exact on every database.
            $table->unsignedBigInteger('spend_cents');
            $table->unsignedInteger('conversions');
            $table->unsignedBigInteger('revenue_cents');
            $table->timestamps();

            // One row per campaign per day. Re-importing a day overwrites this row
            // instead of adding a second one, and the index also serves
            // per-campaign date ranges.
            $table->unique(['campaign_id', 'date']);

            // Date-range reports across all campaigns.
            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaign_daily_stats');
    }
};
