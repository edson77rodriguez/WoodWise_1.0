<?php

return [
    // Use the existing trusted HTTPS endpoint (services.ai.url).
    'key' => env('SIGMAD_REGRESSION_API_KEY'),
    'timeout' => 120,
    'auto_strict_from' => env('SIGMAD_B08_AUTO_STRICT_FROM'),
];
