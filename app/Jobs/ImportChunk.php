<?php

namespace App\Jobs;

use App\Imports\CsvChunk;
use App\Imports\CsvFile;
use App\Imports\InvalidRow;
use App\Imports\SpendRowParser;
use App\Imports\SpendRowWriter;
use App\Models\Import;
use App\Models\ImportRowError;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\DB;

/**
 * Imports one chunk of a spend CSV.
 *
 * The valid rows, the rejected-row details and the import's counters are
 * written in one transaction. A failed attempt therefore leaves nothing
 * behind, and its retry starts clean.
 */
#[Tries(3)]
#[Backoff(10, 60)]
class ImportChunk implements ShouldQueue
{
    use Batchable, Queueable;

    /**
     * Rejected rows recorded per chunk with their reason; any further ones
     * are only counted.
     */
    public const MAX_RECORDED_ERRORS = 10;

    /**
     * @param  list<string>  $header  the file's column names
     */
    public function __construct(
        public Import $import,
        public array $header,
        public CsvChunk $chunk,
    ) {}

    public function handle(SpendRowParser $parser, SpendRowWriter $writer): void
    {
        if ($this->batch()?->cancelled()) {
            return;
        }

        $valid = [];
        $rejected = [];

        foreach (CsvFile::open($this->import->localPath())->rows($this->chunk) as $row => $fields) {
            try {
                $valid[] = $parser->parse($this->header, $fields);
            } catch (InvalidRow $e) {
                $rejected[] = ['import_id' => $this->import->id, 'row' => $row, 'message' => $e->getMessage()];
            }
        }

        DB::transaction(function () use ($writer, $valid, $rejected) {
            $writer->write($valid);

            ImportRowError::insert(array_slice($rejected, 0, self::MAX_RECORDED_ERRORS));

            $this->import->incrementEach([
                'rows_imported' => count($valid),
                'rows_rejected' => count($rejected),
            ]);
        }, attempts: 3);
    }
}
