<?php

declare(strict_types=1);

namespace App\Services\ForestVision;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** V3.1 HTTP client. POST is never retried automatically. */
final class ForestVisionClient
{
    public function health(): array
    {
        $data = $this->get('/health', false);
        if (($data['status'] ?? null) !== 'ok' || ($data['service'] ?? null) !== 'SIGMAD'
            || !is_string($data['version'] ?? null) || $data['version'] === '') {
            throw new ForestVisionException('Respuesta health incompatible con SIGMAD.');
        }
        return $data;
    }

    public function capabilities(): array
    {
        $data = $this->get('/forest/v31/capabilities', true);
        if (!is_string($data['runtime_version'] ?? null) || $data['runtime_version'] === ''
            || !is_string($data['release_id'] ?? null) || $data['release_id'] === ''
            || !is_array($data['available_modes'] ?? null) || !array_is_list($data['available_modes'])
            || !is_array($data['features'] ?? null)) {
            throw new ForestVisionException('Respuesta capabilities incompatible con el contrato V3.1.');
        }
        foreach ($data['available_modes'] as $mode) {
            if (!is_string($mode) || $mode === '') {
                throw new ForestVisionException('Perfil de procesamiento inválido.');
            }
        }
        return $data;
    }

    public function startJob(string $projectUuid, string $mosaicUuid, string $objectKey): array
    {
        if (!\Illuminate\Support\Str::isUuid($projectUuid) || !\Illuminate\Support\Str::isUuid($mosaicUuid)
            || $objectKey !== "projects/{$projectUuid}/mosaics/{$mosaicUuid}/original/orthomosaic.tif") {
            throw new ForestVisionException('Identidad o ruta R2 inválida.');
        }
        $url = $this->baseUrl().'/forest/v31/jobs';
        $request = $this->request(true);
        // After sending a POST, any unconfirmed outcome is ambiguous. Never retry it.
        try {
            $response = $request->post($url, [
                'project_uuid' => $projectUuid, 'mosaic_uuid' => $mosaicUuid,
                'object_key' => $objectKey, 'mode' => 'VISION_ONLY',
            ]);
        } catch (\Throwable $e) {
            throw new ForestVisionSubmissionException('No se confirmó la recepción remota. No reenviar.', false);
        }
        $status = $response->status();
        if (in_array($status, [401, 403, 422, 429], true)) {
            throw new ForestVisionSubmissionException("Solicitud rechazada (HTTP {$status}).", true);
        }
        $data = $response->json();
        if ($status !== 202 || !is_array($data) || !self::validRemoteId($data['job_id'] ?? null)
            || ($data['state'] ?? null) !== 'QUEUED' || ($data['mode'] ?? null) !== 'VISION_ONLY') {
            throw new ForestVisionSubmissionException('Confirmación remota inválida o incierta. No reenviar.', false);
        }
        return $data;
    }

    public static function validRemoteId(mixed $id): bool
    {
        // Opaque path-safe identifier; the current API issues 32 hexadecimal characters.
        return is_string($id) && preg_match('/\A[A-Za-z0-9_-]{1,128}\z/D', $id) === 1;
    }

    public function jobStatus(string $remoteId, string $projectUuid, string $mosaicUuid): array
    {
        if (!self::validRemoteId($remoteId)) {
            throw new ForestVisionException('Identificador remoto inválido.');
        }
        $data = $this->get('/forest/v31/jobs/'.$remoteId, true);
        if (($data['job_id'] ?? null) !== $remoteId || ($data['project_uuid'] ?? null) !== $projectUuid
            || ($data['mosaic_uuid'] ?? null) !== $mosaicUuid || ($data['mode'] ?? null) !== 'VISION_ONLY'
            || !in_array($data['state'] ?? null, ['QUEUED','RUNNING','SUCCEEDED','FAILED'], true)
            || !is_string($data['stage'] ?? null) || !preg_match('/\A[A-Z0-9_]{1,64}\z/D', $data['stage'])
            || !is_string($data['runtime_version'] ?? null) || $data['runtime_version'] === ''
            || !is_string($data['release_id'] ?? null) || $data['release_id'] === '') {
            throw new ForestVisionException('Estado remoto incompatible con la identidad o contrato solicitado.');
        }
        return $data;
    }

    /** The manifest service validates every object key and descriptor against R2. */
    public function jobArtifacts(string $remoteId): array
    {
        if (!self::validRemoteId($remoteId)) {
            throw new ForestVisionException('Identificador remoto inválido.');
        }
        $data = $this->get('/forest/v31/jobs/'.$remoteId.'/artifacts', true);
        if (($data['job_id'] ?? null) !== $remoteId || ($data['state'] ?? null) !== 'SUCCEEDED'
            || ($data['storage'] ?? null) !== 'R2' || !is_string($data['manifest_object_key'] ?? null)
            || !is_array($data['artifacts'] ?? null) || !array_is_list($data['artifacts'])) {
            throw new ForestVisionException('Contrato de artefactos remoto incompatible.');
        }
        return $data;
    }

    private function baseUrl(): string
    {
        $url = rtrim(trim((string) config('forest_vision.url')), '/');
        $parts = parse_url($url);
        if (!filter_var($url, FILTER_VALIDATE_URL) || !is_array($parts)
            || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query'])
            || isset($parts['fragment']) || !empty($parts['path'])) {
            throw new ForestVisionException('Configure SIGMAD_AI_URL con el origen HTTPS del servicio, sin rutas ni credenciales.');
        }
        return $url;
    }

    private function request(bool $authenticated): \Illuminate\Http\Client\PendingRequest
    {
        $timeout = (int) config('forest_vision.timeout', 30);
        $connect = (int) config('forest_vision.connect_timeout', 10);
        if ($timeout < 1 || $timeout > 60 || $connect < 1 || $connect > $timeout) {
            throw new ForestVisionException('Timeouts SIGMAD inválidos: conexión <= total, total de 1 a 60 segundos.');
        }
        $key = '';
        if ($authenticated) {
            $key = (string) config('forest_vision.key');
            if (trim($key) === '' || preg_match('/[\x00-\x20\x7f]/', $key)) {
                throw new ForestVisionException('Configure SIGMAD_AI_KEY sin espacios ni caracteres de control.');
            }
        }
        $request = Http::acceptJson()->connectTimeout($connect)->timeout($timeout)
            ->withOptions(['allow_redirects' => false]);
        return $authenticated ? $request->withHeaders(['x-sigmad-ai-key' => $key]) : $request;
    }

    private function get(string $path, bool $authenticated): array
    {
        $url = $this->baseUrl().$path;
        // Only safe GET operations. At most one retry for connection errors or transient 502/503/504.
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $request = $this->request($authenticated);
            try {
                $response = $request->get($url);
            } catch (ConnectionException $e) {
                if ($attempt === 1) {
                    usleep(300000);
                    continue;
                }
                throw new ForestVisionException('No fue posible conectar con SIGMAD (red o timeout).');
            }
            $status = $response->status();
            if ($attempt === 1 && in_array($status, [502, 503, 504], true)) {
                usleep(300000);
                continue;
            }
            if ($status !== 200) {
                $reason = match ($status) {
                    401, 403 => 'Autenticación o autorización rechazada',
                    404 => 'Endpoint no disponible',
                    429 => 'Límite de solicitudes alcanzado',
                    502, 503, 504 => 'Servicio temporalmente no disponible',
                    default => 'Respuesta HTTP inesperada',
                };
                // Never include raw upstream body, token, URL or exception trace in this message.
                throw new ForestVisionException("{$reason} (HTTP {$status}).");
            }
            $data = $response->json();
            if (!is_array($data) || array_is_list($data)) {
                throw new ForestVisionException('SIGMAD no devolvió un objeto JSON válido.');
            }
            return $data;
        }
        throw new ForestVisionException('Consulta SIGMAD no completada.');
    }
}
