<?php

return [
    // A reserved code that is not reported good/bad within this many minutes goes back to the pool.
    'reserve_minutes' => (int) env('PRINT_STATION_RESERVE_MINUTES', 30),

    // Most serials one GET /serials/next call can take.
    'max_count' => (int) env('PRINT_STATION_MAX_COUNT', 1000),

    // URL printed inside the QR code (same as the CSV file today).
    'verify_url' => env('PRINT_STATION_VERIFY_URL', 'https://qrc.ssgbd.com/verify/'),
];
