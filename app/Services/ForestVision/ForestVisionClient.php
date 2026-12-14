<?php

declare(strict_types=1);

namespace App\Services\ForestVision;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Read-only V3.1 client. No submission or database writes in phase 09B. */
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

    private function get(string $path, bool $authenticated): array
    {
        $url = $this->baseUrl().$path;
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
        // Only safe GET operations. At most one retry for connection errors or transient 502/503/504.
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $request = Http::acceptJson()->connectTimeout($connect)->timeout($timeout)
                ->withOptions(['allow_redirects' => false]);
            if ($authenticated) {
                $request = $request->withHeaders(['x-sigmad-ai-key' => $key]);
            }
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
