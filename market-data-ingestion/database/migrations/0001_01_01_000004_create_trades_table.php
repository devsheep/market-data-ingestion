<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trades', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('instrument_id')->constrained('instruments')->cascadeOnDelete();
            $table->unsignedBigInteger('price');
            $table->unsignedBigInteger('quantity');
            $table->dateTime('executed_at');
            $table->timestamps();

            $table->index(['instrument_id', 'executed_at']);
            $table->index('executed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trades');
    }
};
