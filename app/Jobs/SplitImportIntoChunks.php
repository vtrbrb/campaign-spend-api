<?php

namespace App\Jobs;

use App\Imports\CsvFile;
use App\Imports\SpendRowParser;
use App\Models\Import;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;
use LogicException;

/**
 * The first job in an import's batch. It checks the header, then streams
 * through the file once and adds an ImportChunk job per chunk to the batch.
 *
 * It runs once: a retry would add every chunk a second time. If splitting
 * fails, the import fails, and importing the file again is safe.
 */
#[Tries(1)]
class SplitImportIntoChunks implements ShouldQueue
{
    use Batchable, Queueable;

    /**
     * Chunk jobs go to the batch in groups of this many, so a huge file never
     * holds all of its jobs in memory at once.
     */
    private const JOBS_PER_ADD = 100;

    public function __construct(public Import $import) {}

    public function handle(): void
    {
        $batch = $this->batch() ?? throw new LogicException('This job only runs inside a batch.');

        if ($batch->cancelled()) {
            return;
        }

        $this->import->markProcessing();

        $csv = CsvFile::open($this->import->localPath());
        $header = $csv->header();

        if ($missing = SpendRowParser::missingColumns($header)) {
            $this->import->markFailed('Missing required columns: '.implode(', ', $missing));

            return;
        }

        $jobs = [];
        $rows = 0;

        foreach ($csv->chunks(config()->integer('imports.chunk_size')) as $chunk) {
            $jobs[] = new ImportChunk($this->import, $header, $chunk);
            $rows += $chunk->rows;

            if (count($jobs) === self::JOBS_PER_ADD) {
                $batch->add($jobs);
                $jobs = [];
            }
        }

        if ($jobs !== []) {
            $batch->add($jobs);
        }

        $this->import->update(['rows_total' => $rows]);
    }
}
