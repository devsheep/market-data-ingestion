<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_errors', function (Blueprint $table): void {
            $table->index(
                ['import_process_id', 'row_number', 'id'],
                'import_errors_process_row_id_index',
            );
        });
    }

    public function down(): void
    {
        Schema::table('import_errors', function (Blueprint $table): void {
            $table->dropIndex('import_errors_process_row_id_index');
        });
    }
};
