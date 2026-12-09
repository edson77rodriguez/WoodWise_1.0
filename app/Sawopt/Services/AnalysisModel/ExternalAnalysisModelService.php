<?php

namespace App\Sawopt\Services\AnalysisModel;

use App\Sawopt\Contracts\AnalysisModelServiceInterface;
use App\Sawopt\Data\AnalysisRequestData;
use App\Sawopt\Data\AnalysisResponseData;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class ExternalAnalysisModelService implements AnalysisModelServiceInterface
{
    /**
     * Envia un analisis al motor Python SAWOPT-AI V2.
     *
     * Flujo final:
     * Laravel
     * -> imagen de cara menor
     * -> especie de referencia
     * -> longitud
     * -> FastAPI
     * -> deteccion ArUco
     * -> segmentacion
     * -> geometria
     * -> volumen
     * -> optimizacion.
     */
    public function analyze(AnalysisRequestData $request): AnalysisResponseData
    {
        try {
            $baseUrl = $this->baseUrl();

            if (
                !$request->imagePath ||
                !file_exists($request->imagePath)
            ) {
                return new AnalysisResponseData(
                    successful: false,
                    isDemo: false,
                    errorMessage: 'No se encontro la imagen de la cara menor.'
                );
            }

            if (
                $request->analysisMode === 'individual'
                && (
                    !$request->imagePathB
                    || !file_exists($request->imagePathB)
                )
            ) {
                return new AnalysisResponseData(
                    successful: false,
                    isDemo: false,
                    errorMessage: 'No se encontró la fotografía de la cara B.'
                );
            }

            /*
             * Construccion de la peticion multipart.
             *
             * IMPORTANTE:
             * FastAPI mantiene temporalmente el nombre HTTP
             * "face_a_image" por compatibilidad.
             *
             * Semanticamente representa la CARA MENOR.
             */
            $requestBuilder = $this->httpClient()
                ->attach(
                    'analysis_id',
                    'sigma-' . $request->analysisId
                )
                ->attach(
                    'reference_species',
                    (string) $request->referenceSpecies
                )
                ->attach(
                    'log_length_m',
                    (string) $request->logLengthM
                )
                ->attach(
                    'volume_mode',
                    'circular_automatico_lote'
                )
                ->attach(
                    'analysis_mode',
                    $request->analysisMode
                );

            if ($request->analysisMode === 'truck' && $request->tireDiameterPx !== null && $request->tireDiameterM !== null) {
                $requestBuilder->attach('truck_tire_diameter_px', (string) $request->tireDiameterPx)
                    ->attach('truck_tire_diameter_m', (string) $request->tireDiameterM);
            }

            if ($request->pixelsPerCm !== null) {
                $requestBuilder = $requestBuilder->attach(
                    'px_per_cm',
                    (string) $request->pixelsPerCm
                );
            }

            $requestBuilder = $requestBuilder
                ->attach(
                    'face_a_image',
                    fopen($request->imagePath, 'rb'),
                    basename($request->imagePath)
                );

            if ($request->analysisMode === 'individual') {
                $requestBuilder = $requestBuilder->attach(
                    'face_b_image',
                    fopen($request->imagePathB, 'rb'),
                    basename($request->imagePathB)
                );
            }

            /*
             * Laravel -> FastAPI V2.
             */
            $response = $requestBuilder->post(
                $baseUrl . '/analyze'
            );

            /*
             * Error HTTP.
             */
            if (!$response->successful()) {
                Log::warning(
                    'SAWOPT-AI V2 returned HTTP error',
                    [
                        'status' => $response->status(),
                        'analysis_id' => $request->analysisId,
                        'body' => $response->body(),
                    ]
                );

                return new AnalysisResponseData(
                    successful: false,
                    isDemo: false,
                    errorMessage:
                        'El motor SAWOPT-AI devolvio un error HTTP '
                        . $response->status()
                        . '.'
                );
            }

            /*
             * Decodificacion del JSON.
             */
            $payload = $response->json();

            if (!is_array($payload)) {
                Log::error(
                    'SAWOPT-AI V2 returned invalid JSON payload',
                    [
                        'analysis_id' => $request->analysisId,
                        'body' => $response->body(),
                    ]
                );

                return new AnalysisResponseData(
                    successful: false,
                    isDemo: false,
                    errorMessage:
                        'El motor SAWOPT-AI devolvio una respuesta no valida.'
                );
            }

            /*
             * =====================================================
             * ESTADO
             * =====================================================
             *
             * API V2 puede responder:
             *
             * "estado": "completado"
             *
             * Tambien conservamos compatibilidad con:
             *
             * "estado": {
             *     "codigo": "completado"
             * }
             */
            $estado = data_get($payload, 'estado');

            if (is_array($estado)) {
                $statusCode = (string) (
                    $estado['codigo']
                    ?? 'error'
                );
            } else {
                $statusCode = is_string($estado)
                    ? $estado
                    : 'error';
            }

            $successful = in_array(
                $statusCode,
                [
                    'completado',
                    'completado_con_errores',
                ],
                true
            );

            /*
             * =====================================================
             * CALIBRACION FISICA
             * =====================================================
             *
             * Este indicador es la fuente de verdad.
             *
             * Si fisica_valida=false:
             * - NO guardar volumen fisico.
             * - NO guardar aprovechamiento fisico.
             * - La vista bloqueara piezas/patron/recomendacion.
             */
            $physicalCalibrationValid = data_get(
                $payload,
                'calibracion.fisica_valida'
            );

            $physicalCalibrationValid =
                $physicalCalibrationValid === true;

            /*
             * =====================================================
             * VOLUMEN
             * =====================================================
             */
            $estimatedVolumeM3 = null;

            if ($physicalCalibrationValid) {
                $volume = data_get(
                    $payload,
                    'volumen.volumen_total_m3'
                );

                if (is_numeric($volume)) {
                    $estimatedVolumeM3 = (float) $volume;
                }
            }

            /*
             * =====================================================
             * APROVECHAMIENTO
             * =====================================================
             */
            $recoveryPercentage = null;

            if ($physicalCalibrationValid) {
                $recovery = data_get(
                    $payload,
                    'aprovechamiento.global_pct'
                );

                if (is_numeric($recovery)) {
                    $recoveryPercentage = (float) $recovery;
                }
            }

            /*
             * Las estrategias MIXTO / SOLO TABLAS /
             * SOLO TABLONES / SOLO BARROTES / SOLO POLINES
             * no son valores del enum RecommendedProduct.
             *
             * El detalle queda dentro de resultPayload.
             */
            $recommendedProduct = null;

            /*
             * El pipeline V2 recibe la especie manualmente.
             * Por ahora no realiza clasificacion automatica.
             */
            $predictedSpecies = null;
            $speciesConfidence = null;

            /*
             * Las metricas geometricas detalladas permanecen
             * dentro del payload de cada troza.
             *
             * No inventamos una geometria global.
             */
            $estimatedDiameterCm = null;
            $estimatedAreaCm2 = null;
            $estimatedPerimeterCm = null;
            $majorAxisCm = null;
            $minorAxisCm = null;
            $circularity = null;
            $ovalness = null;

            /*
             * No existe actualmente una confianza global unica.
             */
            $modelConfidence = null;

            /*
             * =====================================================
             * MENSAJE DE ERROR
             * =====================================================
             */
            $errorMessage = null;

            if (!$successful) {
                if (is_array($estado)) {
                    $errorMessage = (string) (
                        $estado['mensaje']
                        ?? 'El motor SAWOPT-AI no pudo completar el analisis.'
                    );
                } else {
                    $errorMessage = (string) (
                        data_get($payload, 'mensaje')
                        ?? data_get($payload, 'error')
                        ?? 'El motor SAWOPT-AI no pudo completar el analisis.'
                    );
                }
            }

            /*
             * =====================================================
             * LOG
             * =====================================================
             *
             * API V2 utiliza conteos principalmente en nivel raiz.
             * Conservamos fallback para payloads V1.
             */
            $processedLogs =
                data_get($payload, 'trozas_procesadas')
                ?? data_get(
                    $payload,
                    'conteo.trozas_procesadas'
                );

            $errors =
                data_get($payload, 'errores')
                ?? data_get(
                    $payload,
                    'conteo.errores'
                );

            $mode =
                data_get($payload, 'calibracion.modo')
                ?? data_get(
                    $payload,
                    'metadatos.modo'
                );

            Log::info(
                'SAWOPT-AI V2 analysis completed',
                [
                    'analysis_id' => $request->analysisId,
                    'status_code' => $statusCode,
                    'physical_calibration_valid' =>
                        $physicalCalibrationValid,
                    'processed_logs' => $processedLogs,
                    'errors' => is_array($errors)
                        ? count($errors)
                        : $errors,
                    'recovery_percentage' =>
                        $recoveryPercentage,
                    'volume_m3' =>
                        $estimatedVolumeM3,
                    'mode' => $mode,
                ]
            );

            /*
             * =====================================================
             * RESPUESTA PARA LARAVEL
             * =====================================================
             */
            return new AnalysisResponseData(
                predictedSpecies: $predictedSpecies,
                speciesConfidence: $speciesConfidence,

                estimatedDiameterCm: $estimatedDiameterCm,
                estimatedAreaCm2: $estimatedAreaCm2,
                estimatedPerimeterCm: $estimatedPerimeterCm,
                majorAxisCm: $majorAxisCm,
                minorAxisCm: $minorAxisCm,
                circularity: $circularity,
                ovalness: $ovalness,

                estimatedVolumeM3: $estimatedVolumeM3,

                recommendedProduct: $recommendedProduct,
                recoveryPercentage: $recoveryPercentage,

                modelConfidence: $modelConfidence,
                isDemo: false,
                successful: $successful,
                errorMessage: $errorMessage,

                /*
                 * Conservamos INTEGRO el JSON del motor.
                 *
                 * Analysis.php y show.blade.php usan este payload
                 * para mostrar calibracion, trozas, productos,
                 * patrones y demas informacion.
                 */
                resultPayload: config('sawopt.mirror_artifacts')
                    ? $this->mirrorArtifacts($payload, $request->analysisId)
                    : $payload,
            );

        } catch (Throwable $exception) {
            Log::error(
                'Failed to call SAWOPT-AI V2',
                [
                    'exception' => $exception->getMessage(),
                    'analysis_id' => $request->analysisId,
                ]
            );

            return new AnalysisResponseData(
                successful: false,
                isDemo: false,
                errorMessage:
                    'No fue posible consultar el motor SAWOPT-AI.'
            );
        }
    }

    /**
     * Comprueba la disponibilidad de FastAPI.
     */
    public function health(): array
    {
        try {
            $baseUrl = $this->baseUrl();

            $response = $this->httpClient()
                ->get($baseUrl . '/health');

            if (!$response->successful()) {
                return [
                    'ok' => false,
                    'driver' => 'external',
                    'message' =>
                        'El motor SAWOPT-AI respondio con HTTP '
                        . $response->status()
                        . '.',
                    'status' => $response->status(),
                ];
            }

            $payload = $response->json();

            /*
             * No basta con HTTP 200.
             * FastAPI tambien debe indicar ok=true.
             */
            $ok = is_array($payload)
                && ($payload['ok'] ?? false) === true;

            return [
                'ok' => $ok,
                'driver' => 'external',

                'message' => $ok
                    ? 'Conexion disponible.'
                    : 'La API respondio, pero el motor SAWOPT-AI no esta disponible.',

                'status' => $response->status(),

                'service' =>
                    $payload['service'] ?? null,

                'api_version' =>
                    $payload['api_version'] ?? null,

                'pipeline_exists' =>
                    $payload['pipeline_exists'] ?? null,

                'workflow' =>
                    $payload['workflow'] ?? null,

                'calibration' =>
                    $payload['calibration'] ?? null,
            ];

        } catch (Throwable $exception) {
            return [
                'ok' => false,
                'driver' => 'external',
                'message' =>
                    'No se pudo conectar con el motor SAWOPT-AI: '
                    . $exception->getMessage(),
            ];
        }
    }

    /**
     * Cliente HTTP comun.
     */
    private function mirrorArtifacts(array $payload, int $analysisId): array
    {
        $paths = [data_get($payload, 'archivos.imagen_numerada')];
        foreach ($payload['trozas'] ?? [] as $troza) {
            $paths[] = data_get($troza, 'archivos.patron_png');
        }
        foreach ($payload['trozas'] ?? [] as $troza) {
            foreach ($troza['alternativas'] ?? [] as $variant) {
                $paths[] = data_get($variant, 'patron_png');
            }
        }
        $paths = array_unique(array_filter($paths, fn ($path) => is_string($path) && $path !== ''));
        $copies = [];
        foreach (array_chunk($paths, 24) as $batch) {
            $copies += $this->downloadBatch($batch, $analysisId);
        }
        $transfer = fn ($path) => is_string($path) ? ($copies[$path] ?? null) : null;

        if (isset($payload['archivos']['imagen_numerada'])) {
            $payload['archivos']['imagen_numerada'] = $transfer($payload['archivos']['imagen_numerada']);
        }

        foreach ($payload['trozas'] ?? [] as $index => $troza) {
            if (isset($troza['archivos']['patron_png'])) {
                $payload['trozas'][$index]['archivos']['patron_png'] = $transfer($troza['archivos']['patron_png']);
            }
            foreach ($troza['alternativas'] ?? [] as $alternative => $variant) {
                if (isset($variant['patron_png'])) {
                    $payload['trozas'][$index]['alternativas'][$alternative]['patron_png'] = $transfer($variant['patron_png']);
                }
            }
        }

        return $payload;
    }

    private function downloadBatch(array $paths, int $analysisId): array
    {
        try {
            $response = $this->httpClient()->withoutRedirecting()->timeout(45)
                ->post($this->baseUrl().'/artifacts/images', ['paths' => $paths]);

            if ($response->status() === 413 && count($paths) > 1) {
                $half = (int) ceil(count($paths) / 2);
                return $this->downloadBatch(array_slice($paths, 0, $half), $analysisId)
                    + $this->downloadBatch(array_slice($paths, $half), $analysisId);
            }

            if ($response->status() === 404) {
                $copies = [];
                foreach ($paths as $path) {
                    $image = $this->httpClient()->withoutRedirecting()->timeout(20)
                        ->post($this->baseUrl().'/artifacts/image', ['path' => $path]);
                    $copies[$path] = $image->successful() ? $this->saveArtifact($image->body(), $analysisId) : null;
                }
                return $copies;
            }

            $images = $response->json('images');
            if (!$response->successful() || !is_array($images) || count($images) !== count($paths)) {
                throw new RuntimeException('No se recibió un lote válido de imágenes.');
            }

            $copies = [];
            foreach ($paths as $index => $path) {
                $encoded = $images[$index] ?? null;
                $image = is_string($encoded) ? base64_decode($encoded, true) : false;
                $copies[$path] = is_string($image) ? $this->saveArtifact($image, $analysisId) : null;
            }
            return $copies;
        } catch (Throwable $exception) {
            Log::warning('No se pudieron copiar imágenes del resultado de SAWOPT.', [
                'analysis_id' => $analysisId,
                'images' => count($paths),
                'type' => get_class($exception),
            ]);
            return [];
        }
    }

    private function saveArtifact(string $image, int $analysisId): ?string
    {
        if (strlen($image) > 16 * 1024 * 1024) {
            return null;
        }
        $extension = match (@getimagesizefromstring($image)[2] ?? null) {
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_JPEG => 'jpg',
            default => null,
        };
        if ($extension === null) {
            return null;
        }

        $directory = rtrim((string) config('sawopt.results_root'), '/\\').DIRECTORY_SEPARATOR.$analysisId;
        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory, 0750);
        $destination = $directory.DIRECTORY_SEPARATOR.hash('sha256', $image).'.'.$extension;
        if (\Illuminate\Support\Facades\File::put($destination, $image, true) !== strlen($image)) {
            throw new RuntimeException('No se pudo guardar la imagen del resultado.');
        }
        return $destination;
    }

    private function httpClient(): PendingRequest
    {
        $http = Http::timeout(
            (int) config(
                'sawopt.timeout',
                1800
            )
        )
            ->connectTimeout(10)
            ->acceptJson();

        $token = config(
            'sawopt.api_token'
        );

        if ($token) {
            $http = $http->withToken(
                (string) $token
            );
        }

        return $http;
    }

    /**
     * URL base de FastAPI.
     */
    private function baseUrl(): string
    {
        $baseUrl = rtrim(
            (string) config(
                'sawopt.base_url'
            ),
            '/'
        );

        if ($baseUrl === '') {
            throw new RuntimeException(
                'ANALYSIS_MODEL_BASE_URL no esta configurado.'
            );
        }

        return $baseUrl;
    }
}
