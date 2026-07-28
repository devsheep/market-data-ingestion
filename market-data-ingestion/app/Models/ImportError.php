<?php

namespace App\Models;

use Database\Factories\ImportErrorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $import_process_id
 * @property int $row_number
 * @property array $errors
 * @property array|null $raw_data
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['import_process_id', 'row_number', 'errors', 'raw_data'])]
class ImportError extends Model
{
    use HasFactory;

    public function importProcess(): BelongsTo
    {
        return $this->belongsTo(ImportProcess::class);
    }

    protected function casts(): array
    {
        return [
            'import_process_id' => 'integer',
            'row_number' => 'integer',
            'errors' => 'array',
            'raw_data' => 'array',
        ];
    }
}
