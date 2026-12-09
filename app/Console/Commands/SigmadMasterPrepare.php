<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\FieldMission;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

final class SigmadMasterPrepare extends Command
{
    protected $signature = 'sigmad:master:prepare
        {analysis_uuid}
        {--mission=}
        {--write : Guardar una copia maestra provisional privada}';

    protected $description =
        'Prepara una capa maestra sin modificar misiones, revisiones ni R2.';

    public function handle(): int
    {
        try {
            $analysisUuid = (string) $this->argument('analysis_uuid');
            $missionUuid = (string) $this->option('mission');

            $mission = FieldMission::query()
                ->where('uuid', $missionUuid)
                ->firstOrFail();

            $job = $mission->analysisJob;

            if (!$job || $job->uuid !== $analysisUuid) {
                throw new RuntimeException(
                    'La misión no pertenece al análisis indicado.'
                );
            }

            $prefix = rtrim((string) $job->result_prefix, '/');
            $path = $prefix . '/primary_objects_hybrid_V09U.geojson';

            $raw = Storage::disk('r2')->get($path);

            if (!is_string($raw) || $raw === '') {
                throw new RuntimeException('No se pudo leer el híbrido R2.');
            }

            $hybridHash = hash('sha256', $raw);
            $hybrid = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            unset($raw);

            if (($hybrid['type'] ?? '') !== 'FeatureCollection'
                || !is_array($hybrid['features'] ?? null)) {
                throw new RuntimeException('GeoJSON híbrido inválido.');
            }

            $original = $mission->geojson;

            if (is_string($original)) {
                $original = json_decode(
                    $original, true, 512, JSON_THROW_ON_ERROR
                );
            }

            if (($original['type'] ?? '') !== 'FeatureCollection'
                || !is_array($original['features'] ?? null)) {
                throw new RuntimeException('GeoJSON de misión inválido.');
            }

            $sourceHash = hash('sha256', json_encode(
                $original,
                JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES |
                JSON_THROW_ON_ERROR
            ));

            $latest = DB::table('sigmad_review_revisions')
                ->where('field_mission_id', $mission->id)
                ->orderByDesc('revision_no')
                ->first();

            if (!$latest || !hash_equals(
                $sourceHash, (string) $latest->source_sha256
            )) {
                throw new RuntimeException(
                    'La revisión no coincide con su origen de misión.'
                );
            }

            $revision = json_decode(
                (string) $latest->geojson,
                true, 512, JSON_THROW_ON_ERROR
            );

            if (($revision['type'] ?? '') !== 'FeatureCollection'
                || !is_array($revision['features'] ?? null)) {
                throw new RuntimeException('Revisión inválida.');
            }

            $getId = static function (array $f): string {
                return (string) (
                    $f['properties']['operational_id']
                    ?? $f['id']
                    ?? ''
                );
            };

            $hybridIds = [];

            foreach ($hybrid['features'] as $f) {
                $id = $getId($f);

                if ($id === '' || isset($hybridIds[$id])) {
                    throw new RuntimeException(
                        'ID híbrido vacío o duplicado: ' . $id
                    );
                }

                $hybridIds[$id] = true;
            }

            $missionIds = [];

            foreach ($original['features'] as $f) {
                $id = $getId($f);

                if ($id === '' || isset($missionIds[$id])
                    || !isset($hybridIds[$id])) {
                    throw new RuntimeException(
                        'ID de misión incompatible: ' . $id
                    );
                }

                $missionIds[$id] = true;
            }

            $overlays = [];
            $newFeatures = [];
            $annotationIds = [];
            $splitWarnings = [];

            foreach ($revision['features'] as $f) {
                $p = $f['properties'] ?? [];
                $id = (string) ($p['annotation_uuid'] ?? '');
                $source = (string) ($p['source_operational_id'] ?? '');
                $status = (string) ($p['review_status'] ?? 'pending');

                if ($id === '' || isset($annotationIds[$id])
                    || !is_array($f['geometry'] ?? null)) {
                    throw new RuntimeException(
                        'Anotación inválida o duplicada: ' . $id
                    );
                }

                $annotationIds[$id] = true;

                if ($source !== '') {
                    if (!isset($missionIds[$source])
                        || isset($overlays[$source])) {
                        throw new RuntimeException(
                            'Origen repetido o ajeno: ' . $source
                        );
                    }

                    $overlays[$source] = $f;

                    if ($status === 'split') {
                        $splitWarnings[] = $source;
                    }
                } else {
                    if ($status !== 'added') {
                        throw new RuntimeException(
                            'Anotación sin origen que requiere revisión: ' . $id
                        );
                    }

                    $newFeatures[] = $f;
                }
            }

            // En esta primera versión exigimos correspondencia 1:1.
            if (count($overlays) !== count($missionIds)
                || count($revision['features'])
                    !== count($overlays) + count($newFeatures)) {
                throw new RuntimeException(
                    'La revisión no corresponde íntegramente a la misión.'
                );
            }

            $merged = [];

            foreach ($hybrid['features'] as $f) {
                $id = $getId($f);
                $p = $f['properties'] ?? [];

                $p = array_merge($p, [
                    'annotation_uuid' => 'original:' . $id,
                    'source_operational_id' => $id,
                    'review_status' => 'pending',
                    'species' => 'ND',
                    'visibility' => 'ND',
                    'boundary_confidence' => 'ND',
                    'field_tree_id' => '',
                    'edit_method' => 'original',
                ]);

                if (isset($overlays[$id])) {
                    $reviewed = $overlays[$id];
                    $f['geometry'] = $reviewed['geometry'];
                    $p = array_merge($p, $reviewed['properties']);
                }

                $f['properties'] = $p;
                $merged[] = $f;
            }

            foreach ($newFeatures as $f) {
                $merged[] = $f;
            }

            $manifest = [
                'schema' => 'sigmad-master-preparation-v012',
                'analysis_uuid' => $analysisUuid,
                'source_file' => $path,
                'source_sha256' => $hybridHash,
                'mission_uuid' => $mission->uuid,
                'mission_source_sha256' => $sourceHash,
                'revision_no' => (int) $latest->revision_no,
                'revision_sha256' => hash(
                    'sha256', (string) $latest->geojson
                ),
                'original_count' => count($hybrid['features']),
                'matched_count' => count($overlays),
                'new_count' => count($newFeatures),
                'total_count' => count($merged),
                'split_requires_verification' => $splitWarnings,
                'training_approved' => false,
                'generated_at' => now()->toIso8601String(),
            ];

            $this->info('Preparación verificada.');
            $this->table(
                ['Indicador', 'Resultado'],
                [
                    ['Predicciones originales', count($hybrid['features'])],
                    ['Correcciones recuperadas', count($overlays)],
                    ['Copas nuevas', count($newFeatures)],
                    ['Total provisional', count($merged)],
                    ['Revisión utilizada', $latest->revision_no],
                    ['Divisiones por revisar', count($splitWarnings)],
                ]
            );

            if (!$this->option('write')) {
                $this->warn(
                    'SIMULACIÓN: no se escribieron archivos ni registros.'
                );
                return self::SUCCESS;
            }

            $dir = storage_path(
                'app/private/sigmad_master_v012/' . $analysisUuid
            );

            if (!is_dir($dir)
                && !mkdir($dir, 0700, true)
                && !is_dir($dir)) {
                throw new RuntimeException(
                    'No fue posible crear el directorio privado.'
                );
            }

            $masterJson = json_encode(
                ['type' => 'FeatureCollection', 'features' => $merged],
                JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES |
                JSON_THROW_ON_ERROR
            );

            $file = $dir . '/master_candidate_r'
                . $latest->revision_no . '.geojson';

            $metadataFile = $dir . '/manifest_r'
                . $latest->revision_no . '.json';

            // Evitar sobrescribir un candidato de una ejecución anterior.
            if (is_file($file) || is_file($metadataFile)) {
                throw new RuntimeException(
                    'Ya existen archivos candidatos para esta revisión.'
                );
            }

            if (file_put_contents(
                $file, $masterJson, LOCK_EX
            ) !== strlen($masterJson)) {
                throw new RuntimeException(
                    'No se pudo escribir el candidato completo.'
                );
            }

            $manifest['candidate_sha256'] = hash('sha256', $masterJson);

            $metadataJson = json_encode(
                $manifest,
                JSON_PRETTY_PRINT |
                JSON_UNESCAPED_SLASHES |
                JSON_THROW_ON_ERROR
            );

            if (file_put_contents(
                $metadataFile, $metadataJson, LOCK_EX
            ) !== strlen($metadataJson)) {
                throw new RuntimeException(
                    'No se pudo guardar el manifiesto.'
                );
            }

            $this->info('Candidato maestro privado generado.');
            $this->line('GeoJSON: ' . $file);
            $this->line('Manifiesto: ' . $metadataFile);
            $this->warn('No se modificaron datos de producción.');

            return self::SUCCESS;

        } catch (Throwable $e) {
            $this->error('Preparación detenida: ' . $e->getMessage());
            return self::FAILURE;
        }
    }
}
