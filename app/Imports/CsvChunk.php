<?php

namespace App\Imports;

/**
 * A run of consecutive records in a CSV file, located by byte offsets so a
 * queued job can seek straight to it instead of re-reading the file.
 */
final readonly class CsvChunk
{
    public function __construct(
        /** Byte offset of the chunk's first record. */
        public int $start,
        /** Byte offset just past its last record. */
        public int $end,
        /** Row number of the first record; the header is row 1. */
        public int $firstRow,
        /** Number of records, blank lines not counted. */
        public int $rows,
    ) {}
}
