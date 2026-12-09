<?php
return [
    'base_url' => env('SAWOPT_API_URL', 'http://127.0.0.1:8001'),
    'api_token' => env('SAWOPT_API_TOKEN'),
    'timeout' => (int) env('SAWOPT_API_TIMEOUT', 1800),
    'defer_processing' => (bool) env('SAWOPT_DEFER_PROCESSING', false),
    'mirror_artifacts' => (bool) env('SAWOPT_MIRROR_ARTIFACTS', false),
    'results_root' => env('SAWOPT_RESULTS_ROOT', env('SAWOPT_MIRROR_ARTIFACTS', false)
        ? storage_path('app/private/sawopt/results')
        : 'C:/xampp/htdocs/SAWOPT-AI/resultados_sawopt_completo'),
];
