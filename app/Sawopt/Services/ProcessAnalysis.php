<?php

namespace App\Sawopt\Services;

use App\Sawopt\Data\AnalysisRequestData;
use App\Sawopt\Enums\AnalysisStatus;
use App\Sawopt\Models\Analysis;
use App\Sawopt\Services\AnalysisModel\ExternalAnalysisModelService;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessAnalysis
{
    public function __construct(private ExternalAnalysisModelService $motor) {}

    public function run(Analysis $analysis): bool
    {
        $claimed = Analysis::query()->whereKey($analysis->getKey())
            ->where('status', AnalysisStatus::Pending->value)
            ->update(['status' => AnalysisStatus::Processing->value]);

        if ($claimed !== 1) {
            return false;
        }

        $hasPreviousResult = is_array($analysis->result_payload)
            && $analysis->processed_at !== null;

        try {
            $result = $this->motor->analyze(AnalysisRequestData::fromAnalysis($analysis));
            if (!$result->successful && $hasPreviousResult) {
                $analysis->update([
                    'status' => AnalysisStatus::Completed,
                    'error_message' => $result->errorMessage,
                ]);
                return false;
            }
            $analysis->update($result->toAnalysisAttributes() + [
                'status' => $result->successful ? AnalysisStatus::Completed : AnalysisStatus::Failed,
                'processed_at' => now(),
            ]);

            return $result->successful;
        } catch (Throwable $error) {
            Log::warning('Falló el procesamiento de SAWOPT.', [
                'analysis_id' => $analysis->getKey(),
                'type' => get_class($error),
            ]);
            $analysis->update([
                'status' => $hasPreviousResult ? AnalysisStatus::Completed : AnalysisStatus::Failed,
                'error_message' => 'No fue posible completar el procesamiento de SAWOPT-AI.',
                'processed_at' => now(),
            ]);

            return false;
        }
    }
}
