<?php

namespace App\Imports;

use Generator;
use RuntimeException;

/**
 * Streams a CSV file record by record, so memory stays flat however large
 * the file is.
 *
 * Rows are numbered like a spreadsheet: the header is row 1 and the first
 * record is row 2. Blank lines are skipped but still take a row number, so
 * the numbers match what the person who made the file sees.
 */
final class CsvFile
{
    /**
     * @param  resource  $handle
     */
    private function __construct(private $handle) {}

    public static function open(string $path): self
    {
        // Checked before fopen(): its warning reads "No such file or directory",
        // which Laravel's queue worker mistakes for a lost database connection,
        // and it stops.
        $handle = is_file($path) && is_readable($path) ? fopen($path, 'rb') : false;

        if ($handle === false) {
            throw new RuntimeException('The import file '.basename($path).' is missing or unreadable.');
        }

        return new self($handle);
    }

    public function __destruct()
    {
        fclose($this->handle);
    }

    /**
     * The column names, trimmed and lower-cased. A UTF-8 byte order mark,
     * which Excel adds on export, is skipped.
     *
     * @return list<string>
     */
    public function header(): array
    {
        rewind($this->handle);

        if (fread($this->handle, 3) !== "\u{FEFF}") {
            rewind($this->handle);
        }

        return array_map(
            fn (?string $column) => strtolower(trim((string) $column)),
            $this->read() ?? [],
        );
    }

    /**
     * Splits the records after the header into chunks of at most $size records.
     *
     * @return Generator<int, CsvChunk>
     */
    public function chunks(int $size): Generator
    {
        $this->header();

        $row = 2; // the row number of the next record
        $start = $this->position();
        $firstRow = $row;
        $records = 0;

        while (($fields = $this->read()) !== null) {
            $row++;

            if ($this->isBlank($fields)) {
                continue;
            }

            if (++$records === $size) {
                yield $chunk = new CsvChunk($start, $this->position(), $firstRow, $records);

                // The caller may have read rows() in between: continue where this chunk ended.
                fseek($this->handle, $chunk->end);
                $start = $chunk->end;
                $firstRow = $row;
                $records = 0;
            }
        }

        if ($records > 0) {
            yield new CsvChunk($start, $this->position(), $firstRow, $records);
        }
    }

    /**
     * The records of one chunk, keyed by row number.
     *
     * @return Generator<int, list<string|null>>
     */
    public function rows(CsvChunk $chunk): Generator
    {
        fseek($this->handle, $chunk->start);
        $row = $chunk->firstRow;

        while ($this->position() < $chunk->end && ($fields = $this->read()) !== null) {
            if (! $this->isBlank($fields)) {
                yield $row => $fields;
            }

            $row++;
        }
    }

    /**
     * @return list<string|null>|null
     */
    private function read(): ?array
    {
        // An empty escape character makes quoting follow RFC 4180: "" inside quotes.
        $fields = fgetcsv($this->handle, null, ',', '"', '');

        return $fields === false ? null : $fields;
    }

    /**
     * @param  list<string|null>  $fields
     */
    private function isBlank(array $fields): bool
    {
        return $fields === [null];
    }

    private function position(): int
    {
        $position = ftell($this->handle);

        if ($position === false) {
            throw new RuntimeException('Cannot read the position in the CSV file.');
        }

        return $position;
    }
}
