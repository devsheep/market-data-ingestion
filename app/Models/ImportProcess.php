<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $user_id
 * @property string $disk
 * @property string $file_path
 * @property string $status
 * @property int $total_rows
 * @property int $processed_rows
 * @property int $failed_rows
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'disk', 'file_path', 'status', 'total_rows', 'processed_rows', 'failed_rows'])]
class ImportProcess extends Model
{
    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<ImportError, $this> */
    public function errors(): HasMany
    {
        return $this->hasMany(ImportError::class);
    }

    /** @return HasMany<ImportChunk, $this> */
    public function chunks(): HasMany
    {
        return $this->hasMany(ImportChunk::class);
    }

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'total_rows' => 'integer',
            'processed_rows' => 'integer',
            'failed_rows' => 'integer',
        ];
    }
}
