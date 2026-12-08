<?php

namespace App\Sawopt\Services;

use App\Sawopt\Enums\AnalysisStatus;
use App\Sawopt\Models\Analysis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AnalysisReportDataBuilder
{
    private const PRODUCT_LABELS = [
        'tabla' => 'Tablas',
        'tablon' => 'Tablones',
        'barrote' => 'Barrotes',
        'polin' => 'Polines',
    ];

    public function build(Analysis $analysis): array
    {
        $analysis->loadMissing(['user', 'parcel']);

        $payload = is_array($analysis->result_payload)
            ? $analysis->result_payload
            : [];
        $payloadTrozas = $analysis->payloadTrozas();
        $allTrozasAreArrays = $payloadTrozas->every(
            fn (mixed $troza): bool => is_array($troza)
        );
        $physicalCalibrationValid = $analysis->status === AnalysisStatus::Completed
            && $this->physicalCalibrationStatus($analysis) === true;
        $calibrationMode = $analysis->calibrationMode();
        $calibrationMethod = $this->calibrationMethod(
            $analysis,
            $payload,
            $calibrationMode
        );
        $errorCount = data_get(
            $payload,
            'errores',
            data_get($payload, 'conteo.errores')
        );

        if (is_array($errorCount)) {
            $errorCount = count($errorCount);
        } elseif (! is_numeric($errorCount)) {
            $errorCount = null;
        } else {
            $errorCount = (int) $errorCount;
        }

        $volume = $analysis->totalVolumeM3();
        $recovery = $analysis->globalRecoveryPercentage();
        $products = array_values(array_filter(
            $this->productSummary($analysis),
            fn (array $product): bool => $product['quantity'] > 0
        ));

        return [
            'analysis' => $analysis,
            'ownerName' => $analysis->user?->name ?? 'No disponible',
            'parcelName' => $analysis->parcel?->nom_parcela ?? 'Sin parcela (histórico)',
            'analysisDate' => ($analysis->processed_at ?? $analysis->created_at)?->format('d/m/Y H:i'),
            'calibrationMethod' => $calibrationMethod,
            'physicalCalibrationValid' => $physicalCalibrationValid,
            'calibrationLabel' => $analysis->calibration_method === 'tire' && $physicalCalibrationValid
                ? 'Escala aproximada por llanta'
                : ($physicalCalibrationValid
                ? 'Medición con calibración física'
                : 'Estimación visual sin calibración física'),
            'inputFields' => $this->inputFields(
                $analysis,
                $payload,
                $calibrationMethod,
                $physicalCalibrationValid
            ),
            'faceAImage' => $this->storedImageDataUri(
                $analysis->face_a_image_path ?: $analysis->original_image_path
            ),
            'faceBImage' => $this->storedImageDataUri(
                $analysis->face_b_image_path
            ),
            'summary' => [
                'detected' => $analysis->detectedLogsCount(),
                'processed' => $analysis->processedLogsCount(),
                'errors' => $errorCount,
                'volume' => $volume,
                'recovery' => $recovery,
                'totalPieces' => $analysis->totalPieces(),
                'products' => $products,
            ],
            'trozas' => $payloadTrozas
                ->filter(fn (mixed $troza): bool => is_array($troza))
                ->values()
                ->map(fn (array $troza): array => $this->trozaData(
                    $analysis,
                    $troza,
                    $physicalCalibrationValid,
                    $allTrozasAreArrays
                ))
                ->all(),
            'observations' => $this->stringValue($analysis->observations),
            'visualDisclaimer' => 'Los resultados de volumen, aprovechamiento, cantidades y patrones corresponden a una estimación visual y no representan una medición física calibrada.',
        ];
    }

    public function productSummary(Analysis $analysis): array
    {
        foreach (['productos.totales_piezas', 'productos.totales', 'productos', 'products'] as $path) {
            $raw = $analysis->payloadValue($path);
            $normalized = is_array($raw) ? $this->normalizeProductSummary($raw) : [];
            if ($normalized !== []) {
                return $normalized;
            }
        }

        // Históricos que solamente guardaron cantidades por troza.
        $totals = [];
        foreach ($analysis->payloadTrozas() as $troza) {
            $raw = data_get($troza, 'piezas.por_producto');
            foreach (is_array($raw) ? $this->normalizeProductSummary($raw) : [] as $product) {
                $key = $product['key'];
                $totals[$key] = ($totals[$key] ?? 0) + $product['quantity'];
            }
        }

        return $this->normalizeProductSummary($totals);
    }

    private function normalizeProductSummary(array $rawTotals): array
    {
        $counts = [];
        foreach ($rawTotals as $key => $quantity) {
            if (is_array($quantity)) {
                $key = is_string($key) ? $key : ($quantity['nombre'] ?? $quantity['producto'] ?? $quantity['name'] ?? null);
                $quantity = $quantity['cantidad'] ?? $quantity['quantity'] ?? null;
            }
            $normalizedKey = is_string($key)
                ? str_replace([' ', '_', '-'], '', Str::ascii(Str::lower($key)))
                : null;

            $productKey = match ($normalizedKey) {
                'tabla', 'tablas' => 'tabla',
                'tablon', 'tablones' => 'tablon',
                'barrote', 'barrotes' => 'barrote',
                'polin', 'polines' => 'polin',
                default => null,
            };

            if ($productKey === null || ! is_numeric($quantity) || ! is_finite((float) $quantity) || $quantity < 0) {
                continue;
            }

            $quantity = (int) $quantity;

            $counts[$productKey] = ($counts[$productKey] ?? 0) + $quantity;
        }

        $normalized = [];
        foreach (self::PRODUCT_LABELS as $key => $label) {
            if (array_key_exists($key, $counts)) {
                $normalized[] = ['key' => $key, 'label' => $label, 'quantity' => $counts[$key]];
            }
        }
        return $normalized;
    }

    public function physicalCalibrationStatus(Analysis $analysis): ?bool
    {
        $explicitStatus = $analysis->payloadValue('calibracion.fisica_valida');

        if ($explicitStatus !== null) {
            return filter_var(
                $explicitStatus,
                FILTER_VALIDATE_BOOLEAN,
                FILTER_NULL_ON_FAILURE
            );
        }

        $mode = $analysis->calibrationMode();

        if ($mode === 'visual_no_calibrado') {
            return false;
        }

        if (in_array($mode, ['calibrado_aruco', 'calibrado_manual', 'calibrado'], true)) {
            return true;
        }

        return is_numeric($analysis->getRawOriginal('reference_measurement'))
            && in_array(
                $analysis->getRawOriginal('reference_unit'),
                ['cm', 'mm', 'm'],
                true
            ) ? true : null;
    }

    private function calibrationMethod(
        Analysis $analysis,
        array $payload,
        ?string $mode
    ): ?string {
        $method = $mode
            ?? data_get($payload, 'calibracion.metodo')
            ?? data_get($payload, 'metadatos.modo');

        if (is_string($method) && trim($method) !== '') {
            return match ($method) {
                'calibrado_aruco' => 'ArUco',
                'calibrado_manual' => 'Manual',
                'visual_no_calibrado' => 'Visual sin calibración',
                default => $method,
            };
        }

        if (
            is_numeric($analysis->getRawOriginal('reference_measurement'))
            && is_string($analysis->getRawOriginal('reference_unit'))
        ) {
            return 'Manual';
        }

        return null;
    }

    private function inputFields(
        Analysis $analysis,
        array $payload,
        ?string $calibrationMethod,
        bool $physicalCalibrationValid
    ): array {
        $referenceSpecies = $this->stringValue($analysis->reference_species)
            ?? $this->stringValue($analysis->getRawOriginal('species'));
        $predictedSpecies = $this->stringValue($analysis->predicted_species)
            ?? $this->firstString($payload, [
                'especie_predicha',
                'clasificacion.especie',
            ]);
        $fields = [];

        $this->appendInputField($fields, 'Especie de referencia', $referenceSpecies);
        $this->appendInputField($fields, 'Especie identificada / predicha', $predictedSpecies);
        $this->appendInputField(
            $fields,
            'Longitud de la troza',
            $analysis->log_length_m,
            'm'
        );
        $this->appendInputField($fields, 'Método de calibración', $calibrationMethod);

        $pixelsPerCm = $physicalCalibrationValid
            ? $analysis->pixelsPerCm()
            : null;

        $this->appendInputField($fields, 'Escala', $pixelsPerCm, 'px/cm');
        $this->appendInputField(
            $fields,
            'Estado de calibración física',
            $physicalCalibrationValid ? 'Válida' : 'No válida / no disponible'
        );

        return $fields;
    }

    private function appendInputField(
        array &$fields,
        string $label,
        mixed $value,
        ?string $unit = null
    ): void {
        if (! is_scalar($value) || (is_string($value) && trim($value) === '')) {
            return;
        }

        $fields[] = [
            'label' => $label,
            'value' => $value,
            'unit' => $unit,
        ];
    }

    private function trozaData(
        Analysis $analysis,
        array $troza,
        bool $physicalCalibrationValid,
        bool $allTrozasAreArrays
    ): array {
        $number = data_get($troza, 'numero');
        $number = is_numeric($number) ? (int) $number : null;
        $recommendation = $this->stringValue(
            data_get($troza, 'recomendacion.nombre')
                ?? data_get($troza, 'recomendacion.producto')
        );
        $volume = data_get($troza, 'volumen.m3');
        $recovery = data_get($troza, 'aprovechamiento.porcentaje');
        $totalPieces = data_get($troza, 'piezas.total');

        return [
            'number' => $number,
            'fields' => $this->trozaFields($troza),
            'volume' => is_numeric($volume) ? (float) $volume : null,
            'recovery' => is_numeric($recovery) ? (float) $recovery : null,
            'totalPieces' => is_numeric($totalPieces) ? (int) $totalPieces : null,
            'recommendation' => $recommendation,
            'products' => $this->productCounts(
                data_get($troza, 'piezas.por_producto', [])
            ),
            'variants' => $this->variants(
                data_get($troza, 'piezas.variantes', [])
            ),
            'patternImage' => $number !== null
                ? $this->patternImageDataUri(
                    $analysis,
                    $troza,
                    $number,
                    $allTrozasAreArrays
                )
                : null,
            'estimated' => ! $physicalCalibrationValid,
        ];
    }

    private function trozaFields(array $troza): array
    {
        $definitions = [
            ['Especie', [['especie', null], ['especie_predicha', null], ['clasificacion.especie', null]]],
            ['Longitud', [['longitud_m', 'm'], ['geometria.longitud_m', 'm'], ['longitud_cm', 'cm']]],
            ['Área', [['geometria.area_cm2', 'cm²'], ['area_cm2', 'cm²'], ['geometria.area_m2', 'm²'], ['area_m2', 'm²'], ['geometria.area', null]]],
            ['Perímetro', [['geometria.perimetro_cm', 'cm'], ['perimetro_cm', 'cm'], ['geometria.perimetro', null]]],
            ['Diámetro equivalente', [['geometria.diametro_equivalente_cm', 'cm'], ['diametro_equivalente_cm', 'cm'], ['diametro_equivalente', null]]],
            ['Eje mayor', [['geometria.eje_mayor_cm', 'cm'], ['eje_mayor_cm', 'cm'], ['geometria.ejes_cm.mayor', 'cm']]],
            ['Eje menor', [['geometria.eje_menor_cm', 'cm'], ['eje_menor_cm', 'cm'], ['geometria.ejes_cm.menor', 'cm']]],
            ['Circularidad', [['geometria.circularidad', null], ['circularidad', null]]],
            ['Ovalidad / excentricidad', [['geometria.ovalidad', null], ['geometria.excentricidad', null], ['ovalidad', null], ['excentricidad', null]]],
        ];
        $fields = [];

        foreach ($definitions as [$label, $paths]) {
            foreach ($paths as [$path, $unit]) {
                $value = data_get($troza, $path);

                if (! is_scalar($value) || (is_string($value) && trim($value) === '')) {
                    continue;
                }

                $fields[] = [
                    'label' => $label,
                    'value' => $value,
                    'unit' => $unit,
                ];
                break;
            }
        }

        return $fields;
    }

    private function productCounts(mixed $rawProducts): array
    {
        if (! is_array($rawProducts)) {
            return [];
        }

        $counts = [];

        foreach ($rawProducts as $name => $quantity) {
            $normalized = str_replace(
                [' ', '_', '-'],
                '',
                Str::ascii(Str::lower((string) $name))
            );
            $productKey = match ($normalized) {
                'tabla', 'tablas' => 'tabla',
                'tablon', 'tablones' => 'tablon',
                'barrote', 'barrotes' => 'barrote',
                'polin', 'polines' => 'polin',
                default => null,
            };
            $quantity = is_array($quantity)
                ? data_get($quantity, 'cantidad')
                : $quantity;

            if ($productKey === null || ! is_numeric($quantity)) {
                continue;
            }

            $counts[$productKey] = ($counts[$productKey] ?? 0) + (int) $quantity;
        }

        $result = [];

        foreach (self::PRODUCT_LABELS as $key => $label) {
            if (($counts[$key] ?? 0) > 0) {
                $result[] = ['label' => $label, 'quantity' => $counts[$key]];
            }
        }

        return $result;
    }

    private function variants(mixed $rawVariants): array
    {
        if (! is_array($rawVariants)) {
            return [];
        }

        $variants = [];

        foreach ($rawVariants as $name => $details) {
            $variantName = is_string($name)
                ? $name
                : (is_array($details) ? data_get($details, 'nombre') : null);
            $quantity = is_array($details)
                ? data_get($details, 'cantidad')
                : $details;

            if (! is_string($variantName) || ! is_numeric($quantity)) {
                continue;
            }

            $normalized = str_replace(
                ['_', '-'],
                ' ',
                Str::ascii(Str::lower($variantName))
            );

            if (
                preg_match('/\b(viga|gualdra)s?\b/', $normalized)
                || ! preg_match('/\b(tabla|tablon|barrote|polin)s?\b/', $normalized)
            ) {
                continue;
            }

            $variants[] = [
                'name' => $variantName,
                'quantity' => (int) $quantity,
            ];
        }

        return $variants;
    }

    private function patternImageDataUri(
        Analysis $analysis,
        array $troza,
        int $number,
        bool $allTrozasAreArrays
    ): ?string {
        if (! $allTrozasAreArrays || ! $analysis->patternImageAvailable($number)) {
            return null;
        }

        $patternPath = data_get($troza, 'archivos.patron_png');
        $allowedRoot = config('sawopt.results_root');

        if (! is_string($patternPath) || ! is_string($allowedRoot) || trim($allowedRoot) === '') {
            return null;
        }

        return $this->localImageDataUri($patternPath, $allowedRoot);
    }

    private function storedImageDataUri(mixed $relativePath): ?string
    {
        if (! is_string($relativePath) || trim($relativePath) === '') {
            return null;
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($relativePath)) {
            return null;
        }

        return $this->localImageDataUri(
            $disk->path($relativePath),
            $disk->path('')
        );
    }

    private function localImageDataUri(string $path, string $allowedRoot): ?string
    {
        $realPath = realpath($path);
        $realRoot = realpath($allowedRoot);

        if (
            ! $realPath
            || ! $realRoot
            || ! is_file($realPath)
            || ! is_readable($realPath)
            || ! $this->isWithinRoot($realPath, $realRoot)
        ) {
            return null;
        }

        $extension = strtolower(pathinfo($realPath, PATHINFO_EXTENSION));

        if (! in_array($extension, ['png', 'jpg', 'jpeg'], true)) {
            return null;
        }

        $mimeType = (new \finfo(FILEINFO_MIME_TYPE))->file($realPath);

        if (! in_array($mimeType, ['image/png', 'image/jpeg'], true)) {
            return null;
        }

        $contents = @file_get_contents($realPath);

        if (! is_string($contents)) {
            return null;
        }

        return 'data:'.$mimeType.';base64,'.base64_encode($contents);
    }

    private function isWithinRoot(string $path, string $root): bool
    {
        $prefix = rtrim($root, '/\\').DIRECTORY_SEPARATOR;

        return DIRECTORY_SEPARATOR === '\\'
            ? strncasecmp($path, $prefix, strlen($prefix)) === 0
            : str_starts_with($path, $prefix);
    }

    private function firstString(array $source, array $paths): ?string
    {
        foreach ($paths as $path) {
            $value = $this->stringValue(data_get($source, $path));

            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    private function stringValue(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== ''
            ? trim($value)
            : null;
    }
}
