<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('instrument_statistics', function (Blueprint $table) {

            $table->id();

            $table->foreignId('instrument_id')
                ->constrained()
                ->cascadeOnDelete();


            $table->dateTime('period');


            $table->enum('resolution', [
                'hour',
                'day',
                'month'
            ]);


            $table->unsignedBigInteger('trades');

            $table->unsignedBigInteger('total_volume');


            // fondamentale per VWAP
            $table->decimal(
                'price_volume_sum',
                20,
                4
            );


            $table->integer('min_price');

            $table->integer('max_price');


            $table->timestamps();


            $table->unique([
                'instrument_id',
                'period',
                'resolution'
            ]);

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('instrument_statistics');
    }
};
