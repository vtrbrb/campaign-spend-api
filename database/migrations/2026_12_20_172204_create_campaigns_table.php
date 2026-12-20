<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 16);
            $table->string('external_id', 64)->comment("The ad platform's own campaign id");
            $table->string('name');
            $table->timestamps();

            // A platform's campaign id is only unique within that platform. This is
            // the key the import upserts on, and its leading column serves filters
            // by channel.
            $table->unique(['channel', 'external_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campaigns');
    }
};
