<?php

use App\Imports\CsvFile;

it('reads chunks back by byte offset, numbering rows like a spreadsheet', function () {
    $path = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($path,
        "\u{FEFF}Date, Channel \r\n".             // Excel's byte order mark, untidy column names
        "2026-11-01,google\r\n".                  // row 2
        "\r\n".                                   // row 3: blank, skipped
        "2026-11-02,\"meta, with a comma\"\r\n".  // row 4
        "2026-11-03,\"tiktok\nline break\"\r\n".  // row 5: a quoted line break stays in the field
        "2026-11-04,google\r\n"                   // row 6
    );
    $csv = CsvFile::open($path);

    $header = $csv->header();
    $rowsByChunk = [];
    foreach ($csv->chunks(2) as $chunk) {
        $rowsByChunk[] = iterator_to_array($csv->rows($chunk));
    }
    unlink($path);

    expect($header)->toBe(['date', 'channel'])
        ->and($rowsByChunk)->toBe([
            [2 => ['2026-11-01', 'google'], 4 => ['2026-11-02', 'meta, with a comma']],
            [5 => ['2026-11-03', "tiktok\nline break"], 6 => ['2026-11-04', 'google']],
        ]);
});

it('says which file is missing instead of passing on the fopen warning', function () {
    expect(fn () => CsvFile::open('/tmp/does-not-exist.csv'))
        ->toThrow(RuntimeException::class, 'The import file does-not-exist.csv is missing or unreadable.');
});
