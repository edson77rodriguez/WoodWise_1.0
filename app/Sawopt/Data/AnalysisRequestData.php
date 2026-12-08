<?php

namespace App\Sawopt\Data;

use App\Sawopt\Models\Analysis;
use Illuminate\Support\Facades\Storage;

readonly class AnalysisRequestData
{
    public function __construct(
        public int $analysisId,
        public ?string $imagePath,
        public ?string $imagePathB,
        public string $referenceSpecies,
        public float $logLengthM,
        public ?float $pixelsPerCm = null,
        public string $analysisMode = 'truck',
        public ?float $tireDiameterPx = null,
        public ?float $tireDiameterM = null,
    ) {
    }

    public static function fromAnalysis(Analysis $analysis): self
    {
        return new self(
            analysisId: $analysis->id,

            // En el flujo V2, face_a_image_path representa
            // exclusivamente la fotografia de la cara menor.
            imagePath: $analysis->face_a_image_path
                ? Storage::disk('local')->path($analysis->face_a_image_path)
                : null,

            imagePathB: $analysis->face_b_image_path
                ? Storage::disk('local')->path($analysis->face_b_image_path)
                : null,

            referenceSpecies: (string) (
                $analysis->reference_species
                ?? $analysis->species?->value
                ?? ''
            ),

            logLengthM: (float) $analysis->log_length_m,

            pixelsPerCm: self::pixelsPerCm($analysis),
            tireDiameterPx: $analysis->calibration_method === 'tire' ? (float) $analysis->reference_pixel_distance : null,
            tireDiameterM: $analysis->calibration_method === 'tire' ? self::distanceCm($analysis) / 100.0 : null,
            analysisMode: (string) ($analysis->analysis_mode ?: 'truck'),
        );
    }

    private static function pixelsPerCm(Analysis $analysis): ?float
    {
        if (
            $analysis->calibration_method !== 'two_point'
            || !is_numeric($analysis->reference_pixel_distance)
            || !is_numeric($analysis->reference_measurement)
        ) {
            return null;
        }

        $distanceCm = self::distanceCm($analysis);

        return $distanceCm > 0.0 ? (float) $analysis->reference_pixel_distance / $distanceCm : null;
    }

    private static function distanceCm(Analysis $analysis): float
    {
        return match ($analysis->reference_unit) {
            'm' => (float) $analysis->reference_measurement * 100.0,
            'mm' => (float) $analysis->reference_measurement / 10.0,
            'cm' => (float) $analysis->reference_measurement,
            default => 0.0,
        };


    }
}
