<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class AiService
{
    private string $baseUrl;


    public function __construct()
    {
        $url = config('services.ai.url');

        if (!$url) {
            throw new RuntimeException(
                'AI_API_URL no está configurada.'
            );
        }

        $this->baseUrl = rtrim(
            $url,
            '/'
        );
    }


    private function headers(): array
    {
        $token = trim((string) config('services.ai_v09u.token'));
        if (strlen($token) < 32) throw new RuntimeException('AI_V09U_SHARED_TOKEN no configurado.');
        return ['X-SIGMAD-AI-Key' => $token, 'ngrok-skip-browser-warning' => 'true'];
    }

    /**
     * Verificar disponibilidad de FastAPI.
     */
    public function health(): array
    {
        $response = Http::timeout(10)->withHeaders($this->headers())
            ->acceptJson()
            ->get(
                $this->baseUrl . '/health'
            );

        $response->throw();

        $data = $response->json();

        if (!is_array($data)) {
            throw new RuntimeException(
                'Respuesta inválida del servicio de IA.'
            );
        }

        return $data;
    }


    /**
     * Inferencia YOLO-Seg.
     */
    public function predictYolo(
        UploadedFile $image,
        float $threshold = 0.25
    ): array {
        return $this->sendImage(
            '/predict-yolo',
            $image,
            [
                'threshold' =>
                    $threshold,
            ]
        );
    }


    /**
     * Inferencia Mask R-CNN.
     */
    public function predictMaskRcnn(
        UploadedFile $image,
        float $threshold = 0.40
    ): array {
        return $this->sendImage(
            '/predict-maskrcnn',
            $image,
            [
                'threshold' =>
                    $threshold,
            ]
        );
    }


    /**
     * Comparación YOLO-Seg vs Mask R-CNN.
     */
    public function compareModels(
        UploadedFile $image,
        float $yoloThreshold = 0.25,
        float $maskrcnnThreshold = 0.40,
        float $matchingIou = 0.50
    ): array {
        return $this->sendImage(
            '/compare-models',
            $image,
            [
                'yolo_threshold' =>
                    $yoloThreshold,

                'maskrcnn_threshold' =>
                    $maskrcnnThreshold,

                'matching_iou' =>
                    $matchingIou,
            ]
        );
    }


    /**
     * Método común para enviar imágenes mediante multipart/form-data.
     */
    private function sendImage(
        string $endpoint,
        UploadedFile $image,
        array $parameters = []
    ): array {
        $stream = fopen(
            $image->getRealPath(),
            'r'
        );

        if ($stream === false) {
            throw new RuntimeException(
                'No fue posible abrir la imagen.'
            );
        }

        try {
            $response = Http::timeout(240)->withHeaders($this->headers())
                ->connectTimeout(20)
                ->acceptJson()
                ->attach(
                    'image',
                    $stream,
                    $image->getClientOriginalName()
                )
                ->post(
                    $this->baseUrl . $endpoint,
                    $parameters
                );

            $response->throw();

            $data = $response->json();

            if (!is_array($data)) {
                throw new RuntimeException(
                    'El servicio de IA devolvió una respuesta inválida.'
                );
            }

            return $data;

        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }


    /**
     * Inspeccionar GeoTIFF persistente en R2.
     */
    public function inspectMosaic(
        string $mosaicUuid,
        string $objectKey
    ): array {
        $response = Http::timeout(1150)->withHeaders($this->headers())
            ->connectTimeout(20)
            ->acceptJson()
            ->post(
                $this->baseUrl . '/mosaic/inspect',
                [
                    'mosaic_uuid' =>
                        $mosaicUuid,

                    'object_key' =>
                        $objectKey,
                ]
            );

        $response->throw();

        $data = $response->json();

        if (
            !is_array($data)
            ||
            ($data['status'] ?? null) !== 'ok'
        ) {
            throw new RuntimeException(
                'FastAPI devolvió una inspección de mosaico inválida.'
            );
        }

        return $data;
    }


    /**
     * Generar preview ligera.
     */
    public function generateMosaicPreview(
        string $mosaicUuid,
        string $objectKey
    ): array {
        $response = Http::timeout(300)->withHeaders($this->headers())
            ->connectTimeout(20)
            ->acceptJson()
            ->post(
                $this->baseUrl
                . '/mosaic/preview',
                [
                    'mosaic_uuid' =>
                        $mosaicUuid,

                    'object_key' =>
                        $objectKey,

                    'max_width' =>
                        1400,

                    'max_height' =>
                        1000,

                    'jpeg_quality' =>
                        88,
                ]
            );

        $response->throw();

        $data = $response->json();

        if (
            !is_array($data)
            ||
            ($data['status'] ?? null) !== 'ok'
        ) {
            throw new RuntimeException(
                'FastAPI devolvió una preview inválida.'
            );
        }

        return $data;
    }


    /**
     * V0.8A.WEB.4
     * Generar COG web de alta resolución para CUALQUIER mosaico.
     *
     * El UUID y object_key se reciben dinámicamente desde el modelo Mosaic.
     * No existe ningún UUID hardcodeado.
     */
    public function generateMosaicWebCog(
        string $mosaicUuid,
        string $objectKey
    ): array {
        $response = Http::timeout(3400)->withHeaders($this->headers())
            ->connectTimeout(30)
            ->acceptJson()
            ->post(
                $this->baseUrl
                . '/mosaic/cog',
                [
                    'mosaic_uuid' =>
                        $mosaicUuid,

                    'object_key' =>
                        $objectKey,
                ]
            );

        if (!$response->successful()) {
            throw new RuntimeException(
                'Error generando COG web. HTTP '
                . $response->status()
                . ': '
                . $response->body()
            );
        }

        $data = $response->json();

        if (
            !is_array($data)
            ||
            ($data['status'] ?? null) !== 'ok'
            ||
            empty($data['cog_object_key'])
            ||
            !filter_var(
                $data['verified'] ?? false,
                FILTER_VALIDATE_BOOLEAN
            )
        ) {
            throw new RuntimeException(
                'FastAPI devolvió una respuesta COG inválida o no verificada.'
            );
        }

        return $data;
    }


    /**
     * Generar QA/QC visual de tiling.
     */
    public function generateMosaicTilingPreview(
        string $mosaicUuid,
        string $objectKey
    ): array {
        $response = Http::timeout(300)->withHeaders($this->headers())
            ->connectTimeout(20)
            ->acceptJson()
            ->post(
                $this->baseUrl
                . '/mosaic/tiling/preview',
                [
                    'mosaic_uuid' =>
                        $mosaicUuid,

                    'object_key' =>
                        $objectKey,

                    'tile_size' =>
                        1024,

                    'overlap' =>
                        256,

                    'max_width' =>
                        1400,

                    'max_height' =>
                        1000,

                    'jpeg_quality' =>
                        90,
                ]
            );

        $response->throw();

        $data = $response->json();

        if (!is_array($data)) {
            throw new RuntimeException(
                'FastAPI devolvió una respuesta de tiling inválida.'
            );
        }

        return $data;
    }


    /**
     * Ejecutar análisis wall-to-wall completo
     * sobre un ortomosaico almacenado en R2.
     */
    public function analyzeMosaicWallToWall(
        string $analysisUuid,
        string $mosaicUuid,
        string $objectKey,
        string $projectUuid
    ): array {
        $response = Http::timeout(900)->withHeaders($this->headers())
            ->connectTimeout(30)
            ->acceptJson()
            ->post(
                $this->baseUrl
                . '/mosaic/analyze/wall-to-wall',
                [
                    'analysis_uuid' =>
                        $analysisUuid,

                    'mosaic_uuid' =>
                        $mosaicUuid,

                    'object_key' =>
                        $objectKey,

                    'project_uuid' =>
                        $projectUuid,

                    'analysis_version' =>
                        'V0.7E',

                    'configuration' => [
                        'source_size' =>
                            2144,

                        'output_size' =>
                            1024,

                        'output_overlap' =>
                            256,

                        'yolo_threshold' =>
                            0.25,

                        'maskrcnn_threshold' =>
                            0.40,

                        'mask_threshold' =>
                            0.50,

                        'intramodel_iou' =>
                            0.50,

                        'intermodel_iou' =>
                            0.50,
                    ],
                ]
            );

        if (!$response->successful()) {
            throw new RuntimeException(
                'Error en análisis wall-to-wall. '
                . 'HTTP '
                . $response->status()
                . ': '
                . $response->body()
            );
        }

        $data = $response->json();

        if (
            !is_array($data)
            ||
            ($data['status'] ?? null) !== 'ok'
        ) {
            throw new RuntimeException(
                'FastAPI devolvió una respuesta wall-to-wall inválida.'
            );
        }

        return $data;
    }
}
