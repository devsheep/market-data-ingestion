<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_chunks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('import_process_id')
                ->constrained('import_processes')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('start_offset');
            $table->unsignedBigInteger('end_offset');
            $table->unsignedBigInteger('start_line');
            $table->unsignedInteger('total_rows');
            $table->unsignedInteger('processed_rows');
            $table->unsignedInteger('failed_rows');
            $table->json('instrument_ids');
            $table->timestamp('completed_at');
            $table->timestamp('cache_invalidated_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['import_process_id', 'start_offset', 'end_offset'],
                'import_chunks_range_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_chunks');
    }
};
