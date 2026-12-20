<?php

namespace App\Models;

use App\Enums\ImportStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * One run of the spend import, from queued file to imported rows.
 */
#[Fillable(['original_name', 'path', 'rows_total'])]
class Import extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => ImportStatus::Pending->value,
        'rows_imported' => 0,
        'rows_rejected' => 0,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ImportStatus::class,
            'rows_total' => 'integer',
            'rows_imported' => 'integer',
            'rows_rejected' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<ImportRowError, $this>
     */
    public function rowErrors(): HasMany
    {
        return $this->hasMany(ImportRowError::class)->orderBy('row');
    }

    /**
     * Where a worker can open the file. Chunk jobs seek into it by byte offset.
     */
    public function localPath(): string
    {
        return Storage::disk(config()->string('imports.disk'))->path($this->path);
    }

    public function markProcessing(): void
    {
        $this->forceFill(['status' => ImportStatus::Processing, 'started_at' => now()])->save();
    }

    /**
     * Every chunk has run. The update is conditional, so an import that has
     * already failed stays failed.
     */
    public function markCompleted(): void
    {
        static::whereKey($this->getKey())
            ->where('status', ImportStatus::Processing)
            ->update(['status' => ImportStatus::Completed, 'finished_at' => now()]);
    }

    public function markFailed(string $reason): void
    {
        static::whereKey($this->getKey())
            ->whereIn('status', [ImportStatus::Pending, ImportStatus::Processing])
            ->update(['status' => ImportStatus::Failed, 'failure_reason' => $reason, 'finished_at' => now()]);
    }
}
