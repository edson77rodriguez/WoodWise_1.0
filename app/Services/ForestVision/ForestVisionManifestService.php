<?php

declare(strict_types=1);

namespace App\Services\ForestVision;

use App\Models\AnalysisArtifact;
use App\Models\AnalysisJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** 09D: verify remote results before atomically publishing local metadata. */
final class ForestVisionManifestService
{
    private const TYPES = [
        'inventory.geojson' => 'geojson',
        'inventory.csv' => 'csv',
        'inventory_metric.json' => 'inventory_metric',
        'regression_candidates.csv' => 'regression_candidates',
    ];
    // MVP guardrails, not limits of the remote engine. Review for larger mosaics.
    private const MANIFEST_LIMIT = 2 * 1024 * 1024;
    private const JSON_LIMIT = 32 * 1024 * 1024;
    private const FILE_LIMIT = 256 * 1024 * 1024;

    public function __construct(private readonly ForestVisionClient $client) {}

    public function import(AnalysisJob $job, int $userId): AnalysisJob
    {
        $job->refresh()->load('mosaic.project');
        $identity = $this->identity($job, $userId);
        if ($job->status === 'completed' && ($job->parameters['import_state'] ?? null) === 'verified') {
            return $job->load('artifacts'); // Idempotent: no HTTP or storage reads.
        }
        if ($job->status !== 'processing' || ($job->parameters['import_state'] ?? null) !== 'pending_verification') {
            $this->fail('Estado local no elegible para importar.');
        }
        $response = $this->client->jobArtifacts($identity['job_id']);
        $prefix = "projects/{$identity['project_uuid']}/mosaics/{$identity['mosaic_uuid']}/analyses/{$identity['job_id']}/sigmad-v31/";
        if ($response['manifest_object_key'] !== $prefix.'manifest.json') {
            $this->fail('Ruta del manifiesto incompatible.');
        }
        $api = $this->descriptors($response['artifacts'], $prefix, true);
        $disk = Storage::disk('r2');
        $manifestFile = $this->read($disk, $prefix.'manifest.json', self::MANIFEST_LIMIT, true, $api['manifest.json'] ?? null);
        $manifest = $this->json($manifestFile['raw'], 'manifiesto');
        foreach ($identity as $field => $value) {
            if (($manifest[$field] ?? null) !== $value) $this->fail('Identidad del manifiesto incompatible: '.$field.'.');
        }
        if (($manifest['schema_version'] ?? null) !== '1.0' || ($manifest['state'] ?? null) !== 'SUCCEEDED'
            || !is_array($manifest['summary'] ?? null) || !is_array($manifest['artifacts'] ?? null)
            || !array_is_list($manifest['artifacts'])) {
            $this->fail('Esquema del manifiesto incompatible.');
        }
        $summary = $manifest['summary'];
        $count = $summary['forest_units'] ?? null;
        if (!is_int($count) || $count < 0) $this->fail('Conteo de unidades ausente o inválido.');
        $manifestEntries = $this->descriptors($manifest['artifacts'], $prefix, false);
        $records = [];
        foreach (self::TYPES as $name => $type) {
            if ($api[$name] !== $manifestEntries[$name]) $this->fail('API y manifiesto discrepan en '.$name.'.');
            $isMap = $name === 'inventory.geojson';
            $file = $this->read($disk, $api[$name]['object_key'], $isMap ? self::JSON_LIMIT : self::FILE_LIMIT, $isMap, $api[$name]);
            if ($isMap) $this->checkGeoJson($file['raw'], $count);
            $records[$type] = $api[$name];
            unset($file);
        }
        $records['manifest'] = ['name'=>'manifest.json','object_key'=>$prefix.'manifest.json',
            'size_bytes'=>$manifestFile['size_bytes'],'sha256'=>$manifestFile['sha256'],'content_type'=>'application/json'];
        // No network or storage calls under DB locks. Revalidate identity and state at commit.
        return DB::transaction(function () use ($job, $userId, $identity, $records, $summary, $prefix) {
            $locked = AnalysisJob::query()->lockForUpdate()->findOrFail($job->id);
            $locked->load('mosaic.project');
            if ($this->identity($locked, $userId) !== $identity) $this->fail('Identidad local cambió durante la verificación.');
            $p = $locked->parameters;
            if ($locked->status === 'completed' && ($p['import_state'] ?? null) === 'verified') return $locked->load('artifacts');
            if ($locked->status !== 'processing' || ($p['import_state'] ?? null) !== 'pending_verification') $this->fail('Estado local cambió durante la verificación.');
            // Any pre-existing artifacts for an uncommitted 09D import are unexpected. Do not overwrite.
            if ($locked->artifacts()->exists()) $this->fail('Existen artefactos previos; se requiere revisión manual.');
            foreach ($records as $type => $a) {
                AnalysisArtifact::create([
                    'uuid'=>(string) Str::uuid(), 'analysis_job_id'=>$locked->id, 'type'=>$type,
                    'object_key'=>$a['object_key'],'filename'=>$a['name'],'mime_type'=>$a['content_type'],
                    'size_bytes'=>$a['size_bytes'],'checksum_sha256'=>$a['sha256'],
                    'metadata'=>['pipeline_version'=>ForestVisionAnalysisService::VERSION,'remote_job_id'=>$identity['job_id'],
                        'verified'=>true,'verification'=>'sha256_size_identity','schema_version'=>'1.0'],
                ]);
            }
            $p['import_state'] = 'verified';
            $p['manifest_schema_version'] = '1.0';
            $p['manifest_sha256'] = $records['manifest']['sha256'];
            $p['imported_at'] = now()->toIso8601String();
            $locked->parameters = $p;
            $locked->summary = $summary; // Preserve nulls and scientific qualification; no computed confidence.
            $locked->result_prefix = $prefix;
            $locked->status = 'completed';
            $locked->progress = 100; // Completion only, not an invented runtime percentage.
            $locked->completed_at = now();
            $locked->heartbeat_at = now();
            $locked->error_message = null;
            $locked->save();
            return $locked->load('artifacts');
        });
    }

    private function identity(AnalysisJob $job, int $userId): array
    {
        $p = $job->parameters ?? [];
        $m = $job->mosaic;
        $project = $m?->project;
        if ($job->analysis_type !== ForestVisionAnalysisService::TYPE || ($p['pipeline_version'] ?? null) !== ForestVisionAnalysisService::VERSION
            || !$m || !$project || (int) $project->user_id !== $userId || !Str::isUuid((string) $project->uuid) || !Str::isUuid((string) $m->uuid)
            || ($p['project_uuid'] ?? null) !== $project->uuid || ($p['mosaic_uuid'] ?? null) !== $m->uuid
            || ($p['input_object_key'] ?? null) !== $m->object_key
            || $m->object_key !== "projects/{$project->uuid}/mosaics/{$m->uuid}/original/orthomosaic.tif"
            || ($p['submission_state'] ?? null) !== 'accepted' || ($p['remote_state'] ?? null) !== 'SUCCEEDED'
            || ($p['mode'] ?? null) !== 'VISION_ONLY' || !ForestVisionClient::validRemoteId($job->forest_vision_remote_job_id)
            || !is_string($p['remote_runtime'] ?? null) || $p['remote_runtime'] === ''
            || !is_string($p['remote_release'] ?? null) || $p['remote_release'] === '') {
            $this->fail('Análisis no autorizado, no finalizado remotamente o identidad inválida.');
        }
        return ['job_id'=>$job->forest_vision_remote_job_id,'project_uuid'=>$project->uuid,'mosaic_uuid'=>$m->uuid,
            'runtime_version'=>$p['remote_runtime'],'release_id'=>$p['remote_release']];
    }

    private function descriptors(array $items, string $prefix, bool $allowManifest): array
    {
        $out = [];
        foreach ($items as $a) {
            $name = is_array($a) ? ($a['name'] ?? null) : null;
            if (!is_string($name) || (!isset(self::TYPES[$name]) && !($allowManifest && $name === 'manifest.json'))
                || isset($out[$name]) || ($a['object_key'] ?? null) !== $prefix.$name
                || !is_int($a['size_bytes'] ?? null) || $a['size_bytes'] < 1 || $a['size_bytes'] > self::FILE_LIMIT
                || !is_string($a['sha256'] ?? null) || !preg_match('/\A[0-9a-fA-F]{64}\z/', $a['sha256'])
                || !is_string($a['content_type'] ?? null) || !preg_match('~\A[a-zA-Z0-9.+_-]+/[a-zA-Z0-9.+_-]+(?:; charset=[a-zA-Z0-9_-]+)?\z~i', $a['content_type'])
                || strlen($a['content_type']) > 100) $this->fail('Descriptor de artefacto inválido o duplicado.');
            $out[$name] = ['name'=>$name,'object_key'=>$a['object_key'],'size_bytes'=>$a['size_bytes'],
                'sha256'=>strtolower($a['sha256']),'content_type'=>$a['content_type']];
        }
        foreach (self::TYPES as $name => $_) if (!isset($out[$name])) $this->fail('Falta artefacto obligatorio: '.$name.'.');
        return $out;
    }

    private function read($disk, string $key, int $limit, bool $collect, ?array $expected): array
    {
        if ($expected !== null && $expected['size_bytes'] > $limit) $this->fail('Artefacto excede límite de verificación local.');
        $stream = null;
        try {
            $stream = $disk->readStream($key);
            if (!is_resource($stream)) $this->fail('No se pudo leer artefacto de R2.');
            $hash = hash_init('sha256'); $size = 0; $raw = '';
            while (!feof($stream)) {
                $chunk = fread($stream, 65536);
                if ($chunk === false || ($chunk === '' && !feof($stream))) $this->fail('Lectura incompleta de artefacto.');
                $size += strlen($chunk);
                if ($size > $limit || ($expected !== null && $size > $expected['size_bytes'])) $this->fail('Tamaño de artefacto incompatible.');
                hash_update($hash, $chunk);
                if ($collect) $raw .= $chunk;
            }
            $sha = hash_final($hash);
            if ($size < 1 || ($expected !== null && ($size !== $expected['size_bytes'] || !hash_equals($expected['sha256'], $sha))))
                $this->fail('Tamaño o SHA-256 de artefacto no coincide.');
            return ['size_bytes'=>$size,'sha256'=>$sha,'raw'=>$raw];
        } catch (ForestVisionException $e) { throw $e; }
        catch (\Throwable $e) { $this->fail('No se pudo verificar un artefacto en R2.'); }
        finally { if (is_resource($stream)) fclose($stream); }
    }

    private function json(string $raw, string $kind): array
    {
        try { $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { $this->fail('JSON inválido: '.$kind.'.'); }
        if (!is_array($data) || array_is_list($data)) $this->fail('Objeto JSON inválido: '.$kind.'.');
        return $data;
    }

    private function checkGeoJson(string $raw, int $count): void
    {
        $data = $this->json($raw, 'GeoJSON');
        if (($data['type'] ?? null) !== 'FeatureCollection' || !is_array($data['features'] ?? null)
            || !array_is_list($data['features']) || count($data['features']) !== $count || isset($data['crs']))
            $this->fail('GeoJSON no coincide con el resumen o contiene CRS explícito no previsto.');
        $ids = [];
        foreach ($data['features'] as $f) {
            $g = $f['geometry'] ?? null;
            $id = $f['properties']['operational_id'] ?? null;
            if (($f['type'] ?? null) !== 'Feature' || !is_array($g) || !in_array($g['type'] ?? null, ['Polygon','MultiPolygon'], true)
                || (!is_string($id) && !is_int($id)) || (string)$id === '' || isset($ids[(string)$id]))
                $this->fail('Geometría o identificador operativo inválido/duplicado.');
            $ids[(string)$id] = true;
            $polys = ($g['type'] === 'Polygon') ? [$g['coordinates'] ?? null] : ($g['coordinates'] ?? null);
            if (!is_array($polys) || !array_is_list($polys) || !$polys) $this->fail('Coordenadas de polígono inválidas.');
            foreach ($polys as $poly) {
                if (!is_array($poly) || !array_is_list($poly) || !$poly) $this->fail('Polígono vacío.');
                foreach ($poly as $ring) {
                    if (!is_array($ring) || !array_is_list($ring) || count($ring) < 4 || $ring[0] != $ring[count($ring)-1]) $this->fail('Anillo inválido.');
                    foreach ($ring as $xy) {
                        if (!is_array($xy) || !array_is_list($xy) || count($xy) !== 2 || !$this->number($xy[0]) || !$this->number($xy[1])
                            || abs($xy[0]) > 180 || abs($xy[1]) > 90) $this->fail('Coordenada WGS84 inválida.');
                    }
                }
            }
        }
        // Structural check only; not a GEOS topological validity test or geospatial accuracy assessment.
    }

    private function number(mixed $x): bool { return (is_int($x) || is_float($x)) && is_finite((float)$x); }
    private function fail(string $message): never { throw new ForestVisionException($message); }
}
