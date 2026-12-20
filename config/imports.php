<?php

return [

    /*
    | The disk import files are stored on. Workers open them by path, so in
    | production it must be shared by every worker.
    */

    'disk' => env('IMPORTS_DISK', 'imports'),

    /*
    | Rows per chunk job. A chunk is written with one upsert, so this also caps
    | the statement size: 1,000 rows bind 7,000 values, far below MySQL's limit
    | of 65,535 placeholders.
    */

    'chunk_size' => (int) env('IMPORT_CHUNK_SIZE', 1000),

];
