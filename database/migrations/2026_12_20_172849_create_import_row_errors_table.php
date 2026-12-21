<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_row_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('row');
            $table->string('message');

            // An import's rejected rows, in file order.
            $table->index(['import_id', 'row']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_row_errors');
    }
};
