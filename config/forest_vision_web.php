<?php

return [
    // Keep disabled until real API/R2 validation, deletion guard and reconciliation are ready.
    'allow_real_jobs' => (bool) env('SIGMAD_VISION_WEB_ENABLE_JOBS', false),
];
