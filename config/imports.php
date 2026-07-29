<?php

return [
    'trade_csv' => [
        'chunk_size' => (int) env('TRADE_IMPORT_CHUNK_SIZE', 1000),
        'max_upload_size_kb' => (int) env('TRADE_IMPORT_MAX_UPLOAD_SIZE_KB', 524288),
        'queue' => env('TRADE_IMPORT_QUEUE', 'trade-imports'),
    ],
];
