<?php

namespace App\Sawopt\Data;

readonly class AnalysisResponseData
{
    public function __construct(
        // Species classification
        public ?string $predictedSpecies = null,
        public ?float $speciesConfidence = null,

        // Geometry measurements
        public ?float $estimatedDiameterCm = null,
        public ?float $estimatedAreaCm2 = null,
        public ?float $estimatedPerimeterCm = null,
        public ?float $majorAxisCm = null,
        public ?float $minorAxisCm = null,
        public ?float $circularity = null,
        public ?float $ovalness = null,

        // Volume estimation
        public ?float $estimatedVolumeM3 = null,

        // Recommended product / utilization
        public ?string $recommendedProduct = null,
        public ?float $recoveryPercentage = null,

        // Confidence and status
        public ?float $modelConfidence = null,
        public bool $isDemo = false,
        public bool $successful = true,
        public ?string $errorMessage = null,

        // Complete SAWOPT-AI engine response
        public ?array $resultPayload = null,
    ) {
    }

    public function toAnalysisAttributes(): array
    {
        return [
            'predicted_species' => $this->predictedSpecies,
            'species_confidence' => $this->speciesConfidence,

            'estimated_diameter_cm' => $this->estimatedDiameterCm,
            'estimated_area_cm2' => $this->estimatedAreaCm2,
            'estimated_perimeter_cm' => $this->estimatedPerimeterCm,
            'major_axis_cm' => $this->majorAxisCm,
            'minor_axis_cm' => $this->minorAxisCm,
            'circularity' => $this->circularity,
            'ovalness' => $this->ovalness,

            'estimated_volume_m3' => $this->estimatedVolumeM3,

            'recommended_product' => $this->recommendedProduct,
            'recovery_percentage' => $this->recoveryPercentage,

            'model_confidence' => $this->modelConfidence,
            'is_demo' => $this->isDemo,
            'error_message' => $this->errorMessage,

            'result_payload' => $this->resultPayload,
        ];
    }
}