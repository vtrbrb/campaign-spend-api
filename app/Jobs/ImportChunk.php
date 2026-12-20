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
 * The daily stats, the import's counters and the rejected-row details are
 * written in one transaction, so a failed attempt counts nothing and its
 * retry starts clean. Only new campaigns are created before that, and a
 * retry simply finds them.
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

        $campaignIds = $writer->campaignIds($valid);

        DB::transaction(function () use ($writer, $valid, $campaignIds, $rejected) {
            $writer->writeStats($valid, $campaignIds);

            // Counters before rejected rows: each rejected row's foreign key takes
            // a shared lock on the import, and two chunks holding one each while
            // waiting to update the counters would deadlock.
            $this->import->incrementEach([
                'rows_imported' => count($valid),
                'rows_rejected' => count($rejected),
            ]);

            ImportRowError::insert(array_slice($rejected, 0, self::MAX_RECORDED_ERRORS));
        }, attempts: 3);
    }
}
