<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ForestVision\ForestVisionClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use App\Services\ForestVision\ForestVisionException;
use Throwable;

final class ForestVisionCheck extends Command
{
    protected $signature = 'sigmad:vision-check {--mock : Ejecuta una prueba simulada sin conexión externa}';
    protected $description = 'Comprueba health y capabilities de SIGMAD Vision sin crear trabajos';

    public function handle(ForestVisionClient $client): int
    {
        $mock = (bool) $this->option('mock');
        $this->info('SIGMAD FOREST VISION — 09B / '.($mock ? 'SIMULACION LOCAL' : 'CONEXION REAL'));
        if ($mock) {
            $this->setupMock();
        }
        try {
            $health = $client->health();
            $this->info('[OK] Health');
            $cap = $client->capabilities();
            $this->info('[OK] Capabilities autenticado');
            if ($health['version'] !== $cap['runtime_version']) {
                throw new ForestVisionException('Versiones de health y capabilities no coinciden.');
            }
            $this->line('Runtime: '.$this->safeLabel($cap['runtime_version']));
            $this->line('Release: '.$this->safeLabel($cap['release_id']));
            $this->line('Modos: '.implode(', ', array_map(fn ($v) => $this->safeLabel($v), $cap['available_modes'])));
            foreach (['historical_parity_verified', 'uncached_smoke_test_passed', 'independent_field_validation', 'production_ready', 'external_jobs_enabled'] as $field) {
                $this->line($field.': '.$this->flag($cap[$field] ?? null));
            }
            foreach (['maximum_parallel_jobs', 'queued_jobs'] as $field) {
                $this->line($field.': '.(is_int($cap[$field] ?? null) ? (string) $cap[$field] : 'ND'));
            }
            $gpu = $cap['gpu'] ?? null;
            $this->line('GPU: '.(is_string($gpu) ? $this->safeLabel($gpu) : (is_bool($gpu) ? $this->flag($gpu) : 'ND / estructura no confirmada')));
            $active = $cap['active_job'] ?? null;
            $this->line('Trabajo activo: '.(array_key_exists('active_job', $cap) ? ($active === null || $active === false ? 'NO' : 'REPORTADO') : 'ND'));
            foreach (['maskrcnn_dominant','yolo_support','multiscale','dino_visual_audit','forest_units','species_intelligence','geospatial_export','sam','forest_regression'] as $feature) {
                $this->line('  '.$feature.': '.$this->flag($cap['features'][$feature] ?? null));
            }
            if ($mock) {
                $this->verifyMock($client);
                $this->info('[OK] Contrato simulado, cabeceras, reintento GET y rechazo 401 comprobados');
                $this->warn('SIMULACION: no demuestra conectividad real ni disponibilidad de GPU.');
            }
            $this->line('VISION_ONLY: '.(in_array('VISION_ONLY', $cap['available_modes'], true) ? 'ANUNCIADO' : 'NO ANUNCIADO'));
            $this->info('[OK] Diagnostico completado. No se crearon trabajos ni se modificaron registros.');
            return self::SUCCESS;
        } catch (ForestVisionException $e) {
            // Only our own controlled messages are printed, not third-party exceptions.
            $this->error('[ERROR] '.$this->safeLabel($e->getMessage()));
            return self::FAILURE;
        } catch (Throwable $e) {
            $this->error('[ERROR] Fallo inesperado de diagnóstico ('.class_basename($e).').');
            return self::FAILURE;
        }
    }

    private function flag(mixed $value): string
    {
        return $value === true ? 'SI' : ($value === false ? 'NO' : 'ND');
    }

    private function safeLabel(string $value): string
    {
        return mb_substr(preg_replace('/[\x00-\x1f\x7f<>]/', '', $value) ?? '', 0, 180);
    }

    private function setupMock(): void
    {
        config(['forest_vision.url' => 'https://sigmad-test.invalid', 'forest_vision.key' => 'mock-only-key', 'forest_vision.timeout' => 5, 'forest_vision.connect_timeout' => 2]);
        Http::preventStrayRequests();
        Http::fake([
            'https://sigmad-test.invalid/health' => Http::response(['status' => 'ok', 'service' => 'SIGMAD', 'version' => 'SIGMAD_VISION_V314'], 200),
            'https://sigmad-test.invalid/forest/v31/capabilities' => Http::sequence()
                ->push(['error' => 'mock transient'], 503)
                ->push([
                    'runtime_version' => 'SIGMAD_VISION_V314', 'release_id' => 'MOCK_RELEASE',
                    'available_modes' => ['VISION_ONLY'],
                    'historical_parity_verified' => true, 'uncached_smoke_test_passed' => true,
                    'independent_field_validation' => false, 'production_ready' => false,
                    'external_jobs_enabled' => false, 'gpu' => null, 'maximum_parallel_jobs' => 1,
                    'queued_jobs' => 0, 'active_job' => null,
                    'features' => ['maskrcnn_dominant' => true, 'yolo_support' => true, 'multiscale' => true,
                        'dino_visual_audit' => true, 'forest_units' => true, 'species_intelligence' => true,
                        'geospatial_export' => true, 'sam' => false, 'forest_regression' => false],
                ], 200)
                ->push(['error' => 'mock unauthorized'], 401),
        ]);
    }

    private function verifyMock(ForestVisionClient $client): void
    {
        $records = Http::recorded();
        if ($records->count() !== 3) {
            throw new ForestVisionException('Mock: número de solicitudes inesperado.');
        }
        foreach ($records as $i => [$request, $response]) {
            if ($request->method() !== 'GET'
                || ($i === 0 && ($request->url() !== 'https://sigmad-test.invalid/health' || $request->hasHeader('x-sigmad-ai-key')))
                || ($i > 0 && ($request->url() !== 'https://sigmad-test.invalid/forest/v31/capabilities' || !$request->hasHeader('x-sigmad-ai-key', 'mock-only-key')))) {
                throw new ForestVisionException('Mock: método, destino o cabecera incorrectos.');
            }
        }
        $rejected = false;
        try {
            $client->capabilities();
        } catch (ForestVisionException $e) {
            $rejected = str_contains($e->getMessage(), 'HTTP 401');
        }
        if (!$rejected || Http::recorded()->count() !== 4) {
            throw new ForestVisionException('Mock: no se confirmó rechazo 401 sin reintento.');
        }
    }
}
