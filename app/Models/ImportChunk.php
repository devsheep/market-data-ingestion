<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $import_process_id
 * @property int $start_offset
 * @property int $end_offset
 * @property int $start_line
 * @property int $total_rows
 * @property int $processed_rows
 * @property int $failed_rows
 * @property list<int> $instrument_ids
 * @property Carbon $completed_at
 * @property Carbon|null $cache_invalidated_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'import_process_id',
    'start_offset',
    'end_offset',
    'start_line',
    'total_rows',
    'processed_rows',
    'failed_rows',
    'instrument_ids',
    'completed_at',
    'cache_invalidated_at',
])]
class ImportChunk extends Model
{
    /** @return BelongsTo<ImportProcess, $this> */
    public function importProcess(): BelongsTo
    {
        return $this->belongsTo(ImportProcess::class);
    }

    protected function casts(): array
    {
        return [
            'import_process_id' => 'integer',
            'start_offset' => 'integer',
            'end_offset' => 'integer',
            'start_line' => 'integer',
            'total_rows' => 'integer',
            'processed_rows' => 'integer',
            'failed_rows' => 'integer',
            'instrument_ids' => 'array',
            'completed_at' => 'datetime',
            'cache_invalidated_at' => 'datetime',
        ];
    }
}
