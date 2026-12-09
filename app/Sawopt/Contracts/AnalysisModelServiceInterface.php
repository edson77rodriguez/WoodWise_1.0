<?php

namespace App\Sawopt\Contracts;

use App\Sawopt\Data\AnalysisRequestData;
use App\Sawopt\Data\AnalysisResponseData;

interface AnalysisModelServiceInterface
{
    public function analyze(AnalysisRequestData $request): AnalysisResponseData;

    public function health(): array;
}