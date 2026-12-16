<?php

namespace App\Services;

use App\Models\AnalysisArtifact;
use App\Models\AnalysisJob;
use App\Models\Mosaic;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Adaptador V0.9U: una sola base URL (services.ai.url); SAM se ejecuta en FastAPI.
 * No invoca PyTorch desde PHP ni toca el flujo histórico V0.7E/V0.8S.
 */
class V09uAnalysisService
{
    private const IMPLEMENTATION = 'V0.10.2-B07';
    private const FILES = [
        'e2_geojson' => 'primary_objects_E2_V09U.geojson',
        'geojson' => 'primary_objects_hybrid_V09U.geojson',
        'sam2_geojson' => 'sam2_refinements_V09U.geojson',
        'qa_csv' => 'qa_V09U.csv',
        'predictors_csv' => 'predictors_provisional.csv',
        'sam_audit_geojson' => 'sam_proposals_audit.geojson',
        'audit_json' => 'audit_B07.json',
        'manifest' => 'manifest_V09U.json',
    ];

    private function b07Models(): array
    {
        return ['primary_geometry_model' => 'Mask R-CNN M3 / YOLO V2 (selección automática)',
            'secondary_model' => 'E2 / E1.1 (rescate clásico)', 'refiner' => 'SAM 2.1 + evidencia DINOv2',
            'pipeline_version' => 'V0.9U', 'implementation_version' => self::IMPLEMENTATION];
    }

    private function b07Parameters(Mosaic $mosaic): array
    {
        return ['pipeline_version' => 'V0.9U', 'implementation_version' => self::IMPLEMENTATION,
            'scientific_method_version' => 'B02–B06 automático (provisional)', 'not_validated' => true,
            'source_sha256' => strtolower((string) $mosaic->checksum_sha256),
            'source_size_bytes' => (int) $mosaic->size_bytes,
            'yolo_threshold' => 0.25, 'maskrcnn_threshold' => 0.65, 'mask_threshold' => 0.70,
            'source_size' => 2144, 'output_size' => 1024, 'output_overlap' => 256,
            'regression_approved' => false, 'inventory_approved' => false, 'benchmark_eligible' => false];
    }

    public function health(): array
    {
        $r = $this->client()->get($this->baseUrl().'/mosaic/analyze/v09u/health');
        $d = $r->json();
        if (!$r->successful() || !is_array($d) || ($d['implementation_version'] ?? null) !== self::IMPLEMENTATION
            || ($d['runtime_model_profile'] ?? null) !== 'V2_AP_WITH_CLASSIC_RECOVERY'
            || ($d['thresholds']['maskrcnn'] ?? null) !== 0.65 || ($d['thresholds']['mask'] ?? null) !== 0.70) {
            throw new RuntimeException('FastAPI B07 no está disponible o no corresponde al motor esperado. No se inicia trabajo.');
        }
        return $d;
    }

    private function baseUrl(): string
    {
        $url = rtrim(trim((string) config('services.ai.url')), '/');
        if (!str_starts_with($url, 'https://')) {
            throw new RuntimeException('services.ai.url debe contener la URL HTTPS del FastAPI UNIFICADO.');
        }
        return $url;
    }

    private function client()
    {
        $token = trim((string) config('services.ai_v09u.token'));
        if (strlen($token) < 32) {
            throw new RuntimeException('Configure AI_V09U_SHARED_TOKEN en Hostinger (min. 32 caracteres).');
        }
        return Http::acceptJson()->withHeaders(['X-SIGMAD-AI-Key' => $token, 'ngrok-skip-browser-warning' => 'true'])
            ->connectTimeout(12)->timeout(35);
    }

    public function start(Mosaic $mosaic): AnalysisJob
    {
        $mosaic->loadMissing('project');
        if (!$mosaic->project || $mosaic->status !== 'ready') {
            throw new RuntimeException('El ortomosaico no está listo.');
        }
        $expected = "projects/{$mosaic->project->uuid}/mosaics/{$mosaic->uuid}/original/orthomosaic.tif";
        if (!in_array($mosaic->object_key, [$expected, $expected.'f'], true)) {
            throw new RuntimeException('Ruta R2 original incompatible con contrato V0.9U.');
        }

        // Reanudar el trabajo existente; no volver a enviar ni crear duplicados.
        $query = fn () => AnalysisJob::where('mosaic_id', $mosaic->id)
            ->where('analysis_type', 'wall_to_wall_tree_crown')
            ->whereIn('status', ['processing', 'queued']);
        $active = $query()->latest('id')->first();
        if ($active) {
            if (data_get($active->parameters, 'pipeline_version') === 'V0.9U') return $active;
            throw new RuntimeException('Existe un análisis activo de otro pipeline. Consulte su estado.');
        }
        if (!preg_match('/^[0-9a-f]{64}$/', strtolower((string) $mosaic->checksum_sha256))
            || (int) $mosaic->size_bytes <= 0 || (int) $mosaic->size_bytes > 4294967296) {
            throw new RuntimeException('El mosaico requiere inspección con SHA-256 y tamaño válido (máximo 4 GiB).');
        }
        $health = $this->health();
        if (($health['gpu_busy'] ?? true) !== false) throw new RuntimeException('GPU ocupada; no se creó otro análisis.');
        $created = false;
        $job = DB::transaction(function () use ($mosaic, $query, &$created) {
            $fresh = Mosaic::whereKey($mosaic->getKey())->lockForUpdate()->firstOrFail();
            if ($fresh->status !== 'ready' || $fresh->checksum_sha256 !== $mosaic->checksum_sha256
                || $fresh->object_key !== $mosaic->object_key || (int)$fresh->size_bytes !== (int)$mosaic->size_bytes) {
                throw new RuntimeException('El mosaico cambió; vuelva a cargar la página.');
            }
            $active = $query()->latest('id')->first();
            if ($active) {
                if (data_get($active->parameters, 'pipeline_version') === 'V0.9U') return $active;
                throw new RuntimeException('Existe otro análisis activo.');
            }
            $created = true;
            return AnalysisJob::create([
                'uuid' => (string) Str::uuid(), 'mosaic_id' => $mosaic->id,
                'analysis_type' => 'wall_to_wall_tree_crown', 'status' => 'processing',
                'progress' => 0, 'total_tiles' => 0, 'processed_tiles' => 0,
                'models' => $this->b07Models(), 'parameters' => $this->b07Parameters($mosaic),
                'summary' => null, 'result_prefix' => null, 'error_message' => null,
                'started_at' => now(), 'completed_at' => null, 'heartbeat_at' => now(),
            ]);
        });
        if (!$created) return $job;

        try {
            $res = $this->client()->post($this->baseUrl().'/mosaic/analyze/v09u/jobs', [
                'analysis_uuid' => $job->uuid,
                'project_uuid' => $mosaic->project->uuid,
                'mosaic_uuid' => $mosaic->uuid,
                'object_key' => $mosaic->object_key,
                'analysis_version' => 'V0.9U',
                'implementation_version' => self::IMPLEMENTATION,
                'source_sha256' => strtolower((string) $mosaic->checksum_sha256),
                'source_size_bytes' => (int) $mosaic->size_bytes,
                'maskrcnn_threshold' => 0.65, 'mask_threshold' => 0.70,
            ]);
        } catch (\Throwable $e) {
            // Una respuesta perdida no demuestra que el remoto no aceptó el UUID.
            $job->update(['error_message' => 'Confirmación remota incierta; consultar el mismo UUID.']);
            return $job;
        }
        $body = $res->json();
        if ($res->status() !== 202 || !is_array($body)
            || ($body['analysis_uuid'] ?? null) !== $job->uuid
            || ($body['implementation_version'] ?? null) !== self::IMPLEMENTATION
            || !in_array($body['status'] ?? null, ['queued','processing'], true)) {
            // Rechazos previos al registro: autenticación, validación, GPU ocupada.
            $definite = in_array($res->status(), [401,422], true)
                || ($res->status() === 409 && ($body['detail'] ?? null) === 'GPU ocupada con otro trabajo');
            $job->update($definite ? ['status'=>'failed','error_message'=>'Solicitud rechazada antes de inferencia (HTTP '.$res->status().').','completed_at'=>now()]
                : ['error_message'=>'Inicio no confirmado (HTTP '.$res->status().'); consultar el mismo UUID.']);
            return $job;
        }
        $job->update(['error_message' => null]);
        return $job;
    }

    public function refresh(AnalysisJob $job): AnalysisJob
    {
        $job->loadMissing('mosaic.project');
        $this->assertV09u($job);
        if (in_array($job->status, ['completed', 'failed'], true)) {
            return $job->loadMissing('artifacts');
        }
        $res = $this->client()->get($this->baseUrl().'/mosaic/analyze/v09u/jobs/'.$job->uuid, [
            'project_uuid' => $job->mosaic->project->uuid,
            'mosaic_uuid' => $job->mosaic->uuid,
        ]);
        if (!$res->successful()) {
            throw new RuntimeException('Consulta V0.9U HTTP '.$res->status().'. No se modifica el estado local.');
        }
        $data = $res->json();
        if (!is_array($data) || ($data['analysis_uuid'] ?? '') !== $job->uuid
            || ($data['project_uuid'] ?? '') !== $job->mosaic->project->uuid
            || ($data['mosaic_uuid'] ?? '') !== $job->mosaic->uuid
            || ($data['pipeline_version'] ?? '') !== 'V0.9U') {
            throw new RuntimeException('Respuesta remota V0.9U no coincide con el análisis solicitado.');
        }
        $isB07 = data_get($job->parameters, 'implementation_version') === self::IMPLEMENTATION;
        if ($isB07 && (($data['implementation_version'] ?? null) !== self::IMPLEMENTATION
            || ($data['input_sha256'] ?? null) !== data_get($job->parameters, 'source_sha256'))) {
            throw new RuntimeException('Estado remoto no corresponde a B07 o al SHA esperado.');
        }
        $status = $data['status'] ?? null;
        $params = $job->parameters ?? [];
        if ($isB07) $params['last_stage'] = substr((string) ($data['stage'] ?? ''), 0, 80);
        if ($status === 'completed') {
            $this->registerCompleted($job, $data['result'] ?? null);
            return $job->fresh('artifacts');
        }
        if ($status === 'failed') {
            $job->update([
                'status' => 'failed', 'parameters' => $params,
                'progress' => (int) ($data['progress'] ?? 0),
                'error_message' => mb_substr((string) ($data['message'] ?? 'Falló FastAPI V0.9U'), 0, 500),
                'completed_at' => now(), 'heartbeat_at' => now(),
            ]);
        } elseif ($status === 'interrupted') {
            // Mantener bloqueado hasta revisión: Colab pudo dejar resultados parciales.
            $job->update(['error_message' => 'INTERRUPTED: verificar archivos R2 y Colab antes de habilitar reintento.']);
        } elseif (in_array($status, ['queued', 'processing'], true)) {
            $job->update([
                'parameters' => $params, 'progress' => max(0, min(99, (int) ($data['progress'] ?? 0))),
                'processed_tiles' => (int) ($data['processed_tiles'] ?? 0),
                'total_tiles' => (int) ($data['total_tiles'] ?? 0),
                'heartbeat_at' => now(), 'error_message' => null,
            ]);
        } else {
            throw new RuntimeException('Estado remoto V0.9U no reconocido.');
        }
        return $job->fresh('artifacts');
    }

    /** Importa un piloto completado previamente en Colab, sin nueva inferencia. */
    public function importCompleted(Mosaic $mosaic, string $uuid): AnalysisJob
    {
        $mosaic->loadMissing('project');
        if (!$mosaic->project || !Str::isUuid($uuid)) {
            throw new RuntimeException('Mosaico o UUID inválido.');
        }
        $key = "projects/{$mosaic->project->uuid}/mosaics/{$mosaic->uuid}/analyses/{$uuid}/V09U/job_state.json";
        $disk = Storage::disk('r2');
        if (!$disk->exists($key)) {
            throw new RuntimeException('No se encontró estado persistente en R2.');
        }
        $data = json_decode($disk->get($key), true, 512, JSON_THROW_ON_ERROR);
        if (($data['status'] ?? '') !== 'completed'
            || ($data['analysis_uuid'] ?? '') !== $uuid
            || ($data['project_uuid'] ?? '') !== $mosaic->project->uuid
            || ($data['mosaic_uuid'] ?? '') !== $mosaic->uuid
            || ($data['pipeline_version'] ?? '') !== 'V0.9U'
            || ($data['input_object_key'] ?? '') !== $mosaic->object_key) {
            throw new RuntimeException('El estado R2 no es un V0.9U completado de este mosaico.');
        }
        $isB07 = ($data['implementation_version'] ?? null) === self::IMPLEMENTATION;
        if ($isB07 && (($data['input_sha256'] ?? null) !== strtolower((string) $mosaic->checksum_sha256)
            || ($data['result']['implementation_version'] ?? null) !== self::IMPLEMENTATION)) {
            throw new RuntimeException('SHA o versión del piloto B07 no coincide con Laravel.');
        }
        $job = DB::transaction(function () use ($mosaic, $uuid, $isB07) {
            Mosaic::whereKey($mosaic->getKey())->lockForUpdate()->firstOrFail();
            $existing = AnalysisJob::where('uuid', $uuid)->lockForUpdate()->first();
            if ($existing) {
                if ((int) $existing->mosaic_id !== (int) $mosaic->id
                    || data_get($existing->parameters, 'pipeline_version') !== 'V0.9U'
                    || ($isB07 && data_get($existing->parameters, 'implementation_version') !== self::IMPLEMENTATION)) {
                    throw new RuntimeException('UUID existente vinculado a otro análisis.');
                }
                return $existing;
            }
            if ($isB07 && AnalysisJob::where('mosaic_id', $mosaic->id)->whereIn('status',['processing','queued'])->exists()) {
                throw new RuntimeException('Otro análisis activo impide importar el piloto.');
            }
            return AnalysisJob::create([
                'uuid' => $uuid, 'mosaic_id' => $mosaic->id,
                'analysis_type' => 'wall_to_wall_tree_crown', 'status' => 'processing',
                'progress' => 0, 'total_tiles' => 0, 'processed_tiles' => 0,
                'models' => $isB07 ? $this->b07Models() : ['primary_geometry_model' => 'Mask R-CNN E2 PILOTO',
                    'secondary_model' => 'YOLO-Seg E1.1', 'refiner' => 'SAM 2.1 Small automático',
                    'pipeline_version' => 'V0.9U'],
                'parameters' => array_merge($isB07 ? $this->b07Parameters($mosaic) : ['pipeline_version'=>'V0.9U','not_validated'=>true], ['imported_from_r2'=>true]),
                'summary' => null, 'result_prefix' => null,
                'error_message' => null, 'started_at' => now(),
                'heartbeat_at' => now(), 'completed_at' => null,
            ]);
        });
        $this->registerCompleted($job, $data['result'] ?? null);
        return $job->fresh('artifacts');
    }

    private function assertV09u(AnalysisJob $job): void
    {
        if (data_get($job->parameters, 'pipeline_version') !== 'V0.9U'
            || !$job->mosaic || !$job->mosaic->project) {
            throw new RuntimeException('Trabajo no corresponde a V0.9U o no tiene proyecto.');
        }
    }

    private function registerCompleted(AnalysisJob $job, $result): void
    {
        $this->assertV09u($job);
        $mosaic = $job->mosaic;
        $p = $mosaic->project->uuid;
        $m = $mosaic->uuid;
        $prefix = "projects/{$p}/mosaics/{$m}/analyses/{$job->uuid}/V09U/";
        if (!is_array($result) || ($result['status'] ?? '') !== 'ok'
            || ($result['analysis_uuid'] ?? '') !== $job->uuid
            || ($result['analysis_version'] ?? '') !== 'V0.9U'
            || ($result['project_uuid'] ?? '') !== $p
            || ($result['mosaic_uuid'] ?? '') !== $m
            || ($result['result_prefix'] ?? '') !== $prefix) {
            throw new RuntimeException('Identidad V0.9U o prefijo R2 inconsistente.');
        }
        $arr = $result['artifacts'] ?? null;
        $isB07 = ($result['implementation_version'] ?? null) === self::IMPLEMENTATION;
        if ($isB07 !== (data_get($job->parameters,'implementation_version') === self::IMPLEMENTATION)) {
            throw new RuntimeException('Versión de implementación incompatible.');
        }
        $expectedTypes = $isB07 ? array_keys(self::FILES) : ['e2_geojson', 'sam2_geojson', 'geojson', 'qa_csv', 'manifest'];
        if (!is_array($arr) || count($arr) !== count($expectedTypes)) {
            throw new RuntimeException('Cantidad de artefactos incompatible con la implementación.');
        }
        $seen = [];
        $disk = Storage::disk('r2');
        $manifest = null;
        foreach ($arr as $a) {
            if (!is_array($a)) {
                throw new RuntimeException('Artefacto inválido.');
            }
            $type = $a['type'] ?? null;
            $key = $a['object_key'] ?? '';
            $filename = $a['filename'] ?? '';
            if (!in_array($type, $expectedTypes, true) || isset($seen[$type])
                || ($a['verified'] ?? false) !== true
                || !is_string($key) || !str_starts_with($key, $prefix)
                || !is_string($filename) || $filename !== basename($key)
                || !preg_match('/^[0-9a-f]{64}$/', (string) ($a['checksum_sha256'] ?? ''))
                || (int) ($a['size_bytes'] ?? 0) < 20
                || ($isB07 && ($filename !== (self::FILES[$type] ?? '') || $key !== $prefix.$filename
                    || (int)$a['size_bytes'] > 32*1024*1024))) {
                throw new RuntimeException('Tipo, ruta o integridad declarada de artefacto inválidos.');
            }
            // Artifacts piloto son pequeños: se verifica hash/size efectivamente contra R2.
            $raw = $disk->get($key);
            if (strlen($raw) !== (int) $a['size_bytes']
                || !hash_equals($a['checksum_sha256'], hash('sha256', $raw))) {
                throw new RuntimeException('SHA256 o tamaño real R2 no coincide para '.$type);
            }
            if ($type === 'manifest') {
                $manifest = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            }
            $seen[$type] = $a;
        }
        if (count($seen) !== count($expectedTypes) || !is_array($manifest)
            || ($manifest['pipeline_version'] ?? '') !== 'V0.9U'
            || ($manifest['analysis_uuid'] ?? '') !== $job->uuid
            || ($manifest['project_uuid'] ?? '') !== $p
            || ($manifest['mosaic_uuid'] ?? '') !== $m
            || ($manifest['input_object_key'] ?? '') !== $mosaic->object_key) {
            throw new RuntimeException('Manifiesto V0.9U inconsistente.');
        }
        // Un CRS no coincidente impide mapear errores como si fueran datos georreferenciados correctos.
        if (filled($mosaic->crs) && ($manifest['source_crs'] ?? '') !== $mosaic->crs) {
            throw new RuntimeException('CRS del manifiesto no coincide con el mosaico en Laravel.');
        }
        $summary = $result['summary'] ?? null;
        if (!is_array($summary) || ($summary['not_validated'] ?? null) !== true) {
            throw new RuntimeException('Resumen provisional V0.9U inválido.');
        }
        if ($isB07) {
            if (($manifest['implementation_version'] ?? null) !== self::IMPLEMENTATION
                || ($manifest['input_sha256'] ?? null) !== strtolower((string)$mosaic->checksum_sha256)
                || (int)($manifest['source_size_bytes'] ?? 0) !== (int)$mosaic->size_bytes
                || ($manifest['summary'] ?? null) !== $summary
                || ($manifest['regression_approved'] ?? null) !== false
                || ($manifest['inventory_approved'] ?? null) !== false
                || ($manifest['benchmark_eligible'] ?? null) !== false
                || ($manifest['thresholds']['maskrcnn'] ?? null) !== 0.65
                || ($manifest['thresholds']['mask'] ?? null) !== 0.70
                || ($manifest['runtime_model_profile'] ?? null) !== 'V2_AP_WITH_CLASSIC_RECOVERY'
                || ($summary['regression_approved'] ?? null) !== false
                || ($summary['inventory_approved'] ?? null) !== false
                || ($summary['benchmark_eligible'] ?? null) !== false) {
                throw new RuntimeException('Manifiesto B07: identidad, alcance o parámetros incorrectos.');
            }
            $manifestArtifacts = $manifest['artifacts'] ?? [];
            if (!is_array($manifestArtifacts) || count($manifestArtifacts) !== count($expectedTypes)-1) throw new RuntimeException('Catálogo del manifiesto incompleto.');
            $manifestSeen = [];
            foreach ($manifestArtifacts as $ma) {
                $mt = $ma['type'] ?? '';
                if ($mt === 'manifest' || isset($manifestSeen[$mt]) || !isset($seen[$mt]) || $ma !== $seen[$mt]) {
                    throw new RuntimeException('El manifiesto no coincide con los artefactos remotos.');
                }
                $manifestSeen[$mt] = true;
            }
            if ((int)$summary['primary_objects'] !== (int)$summary['preliminary_candidates'] + (int)$summary['excluded_preliminary']) throw new RuntimeException('Conteos B07 inconsistentes.');
        }
        DB::transaction(function () use ($job, $arr, $summary, $prefix, $result, $isB07) {
            $locked = AnalysisJob::whereKey($job->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'completed') {
                $old = AnalysisArtifact::where('analysis_job_id',$locked->id)->where('type','manifest')->first();
                $new = collect($arr)->firstWhere('type','manifest');
                if (!$old || $old->checksum_sha256 !== ($new['checksum_sha256'] ?? null)) throw new RuntimeException('No se sobrescribe un análisis completado.');
                return;
            }
            foreach ($arr as $a) {
                $record = AnalysisArtifact::firstOrNew([
                    'analysis_job_id' => $locked->id, 'type' => $a['type'],
                ]);
                if (!$record->exists) {
                    $record->uuid = (string) Str::uuid();
                }
                $record->object_key = $a['object_key'];
                $record->filename = $a['filename'];
                $record->mime_type = $a['mime_type'];
                $record->size_bytes = (int) $a['size_bytes'];
                $record->checksum_sha256 = $a['checksum_sha256'];
                $record->metadata = [
                    'pipeline_version' => 'V0.9U', 'implementation_version' => $isB07 ? self::IMPLEMENTATION : null, 'verified' => true,
                    'not_validated' => true,
                    'purpose' => $a['type'] === 'geojson' ? 'web_visualization_hybrid' : 'research_artifact',
                ];
                $record->save();
            }
            $n = (int) ($result['total_tiles'] ?? 0);
            $params = $locked->parameters ?? [];
            if ($isB07) $params['last_stage'] = 'completed';
            $locked->update([
                'parameters' => $params, 'status' => 'completed', 'progress' => 100,
                'total_tiles' => $n, 'processed_tiles' => $n,
                'summary' => $summary, 'result_prefix' => $prefix,
                'error_message' => null, 'completed_at' => now(), 'heartbeat_at' => now(),
            ]);
        });
    }
}
