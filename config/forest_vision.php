<?php

return [
    'url' => env('SIGMAD_AI_URL', ''),
    'key' => env('SIGMAD_AI_KEY', ''),
    'timeout' => (int) env('SIGMAD_AI_TIMEOUT', 30),
    'connect_timeout' => (int) env('SIGMAD_AI_CONNECT_TIMEOUT', 10),
];
