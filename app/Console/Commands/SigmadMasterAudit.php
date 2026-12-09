<?php

declare(strict_types=1);
namespace App\Console\Commands;

use App\Models\FieldMission;
use App\Models\FieldMissionManualTarget;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class SigmadMasterAudit extends Command
{
    protected $signature = 'sigmad:master:audit
        {analysis_uuid : UUID del análisis UAV}
        {--mission=* : UUID de misiones específicas}';

    protected $description =
        'Respalda y audita revisiones SIGMAD antes de crear la capa maestra. No modifica la base de datos.';

    public function handle(): int
    {
        try {
            $analysisUuid = (string) $this->argument('analysis_uuid');

            if (!preg_match(
                '/^[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i',
                $analysisUuid
            )) {
                $this->error('UUID de análisis inválido.');
                return self::FAILURE;
            }

            $filter = array_map('strval', $this->option('mission'));

            $missions = FieldMission::query()
                ->with('analysisJob')
                ->get()
                ->filter(function ($mission) use ($analysisUuid, $filter) {
                    $uuid = (string) (
                        $mission->analysis_uuid
                        ?: $mission->analysisJob?->uuid
                        ?: ''
                    );

                    return strcasecmp($uuid, $analysisUuid) === 0
                        && (!$filter || in_array($mission->uuid, $filter, true));
                })
                ->values();

            if ($missions->isEmpty()) {
                $this->error('No se encontraron misiones del análisis.');
                return self::FAILURE;
            }

            $backup = [
                'schema' => 'sigmad-master-migration-backup-v1',
                'analysis_uuid' => $analysisUuid,
                'generated_at' => now()->toIso8601String(),
                'missions' => [],
            ];

            $audit = [
                'analysis_uuid' => $analysisUuid,
                'missions' => [],
                'touched_sources' => [],
                'new_annotations' => [],
                'warnings' => [],
            ];

            foreach ($missions as $mission) {
                $original = $mission->geojson;

                if (is_string($original)) {
                    $original = json_decode(
                        $original,
                        true,
                        512,
                        JSON_THROW_ON_ERROR
                    );
                }

                if (!is_array($original)
                    || ($original['type'] ?? null) !== 'FeatureCollection'
                    || !is_array($original['features'] ?? null)) {
                    throw new \RuntimeException(
                        "GeoJSON original inválido: {$mission->uuid}"
                    );
                }

                $sourceHash = hash('sha256', json_encode(
                    $original,
                    JSON_UNESCAPED_UNICODE |
                    JSON_UNESCAPED_SLASHES |
                    JSON_THROW_ON_ERROR
                ));

                $originalIds = [];

                foreach ($original['features'] as $feature) {
                    $id = $feature['properties']['operational_id']
                        ?? $feature['id']
                        ?? null;

                    if ($id !== null) {
                        $originalIds[(string) $id] = true;
                    }
                }

                $revisions = DB::table('sigmad_review_revisions')
                    ->where('field_mission_id', $mission->id)
                    ->orderBy('revision_no')
                    ->get();

                $last = $revisions->last();
                $features = [];

                if ($last !== null) {
                    if (!hash_equals(
                        $sourceHash,
                        (string) $last->source_sha256
                    )) {
                        $audit['warnings'][] =
                            "Origen modificado: {$mission->uuid}.";
                    }

                    $collection = json_decode(
                        (string) $last->geojson,
                        true,
                        512,
                        JSON_THROW_ON_ERROR
                    );

                    if (($collection['type'] ?? null) !== 'FeatureCollection'
                        || !is_array($collection['features'] ?? null)) {
                        throw new \RuntimeException(
                            "Revisión inválida: {$mission->uuid}"
                        );
                    }

                    $features = $collection['features'];
                }

                $counts = array_fill_keys([
                    'pending',
                    'accepted',
                    'edited',
                    'added',
                    'split',
                    'superseded',
                    'rejected',
                ], 0);

                foreach ($features as $feature) {
                    $properties = $feature['properties'] ?? [];
                    $status = (string) (
                        $properties['review_status'] ?? 'pending'
                    );

                    if (!array_key_exists($status, $counts)) {
                        $audit['warnings'][] =
                            "Estado desconocido en {$mission->uuid}.";
                        continue;
                    }

                    $counts[$status]++;

                    $sourceId = $properties['source_operational_id']
                        ?? null;

                    $annotationId = $properties['annotation_uuid']
                        ?? null;

                    if ($sourceId !== null
                        && !isset($originalIds[(string) $sourceId])) {
                        $audit['warnings'][] =
                            "Fuente ajena a misión: {$sourceId}.";
                    }

                    if ($status === 'pending') {
                        continue;
                    }

                    if ($sourceId !== null) {
                        $audit['touched_sources'][(string) $sourceId][] = [
                            'mission_uuid' => $mission->uuid,
                            'revision_no' => (int) $last->revision_no,
                            'status' => $status,
                            'annotation_uuid' => $annotationId,
                        ];
                    } elseif ($annotationId !== null) {
                        $audit['new_annotations'][(string) $annotationId][] = [
                            'mission_uuid' => $mission->uuid,
                            'status' => $status,
                        ];
                    }
                }

                $backup['missions'][] = [
                    'mission_uuid' => $mission->uuid,
                    'mission_id' => $mission->id,
                    'analysis_uuid' => $analysisUuid,
                    'crs' => $mission->crs,
                    'original_source_sha256' => $sourceHash,
                    'original' => $original,
                    'revisions' => $revisions->map(
                        fn ($r) => (array) $r
                    )->all(),
                    'field_links' => $this->relatedRows(
                        'field_crown_links',
                        $mission
                    ),
                    'approvals' => $this->relatedRows(
                        'sigmad_annotation_approvals',
                        $mission
                    ),
                    'sectors' => $this->relatedRows(
                        'sigmad_review_sectors',
                        $mission
                    ),
                    'manual_targets' =>
                        FieldMissionManualTarget::query()
                            ->where('field_mission_id', $mission->id)
                            ->get()
                            ->toArray(),
                ];

                $audit['missions'][] = [
                    'mission_uuid' => $mission->uuid,
                    'original_count' => count($original['features']),
                    'latest_revision' => $last?->revision_no,
                    'review_count' => count($features),
                    'statuses' => $counts,
                    'field_link_count' => count(
                        $backup['missions'][count($backup['missions']) - 1]['field_links']
                    ),
                ];
            }

            $overlaps = [];

            foreach ($audit['touched_sources'] as $id => $records) {
                $owners = array_unique(array_column(
                    $records,
                    'mission_uuid'
                ));

                if (count($owners) > 1) {
                    $overlaps[$id] = $records;
                }
            }

            $audit['cross_mission_overlaps'] = $overlaps;
            $audit['overlap_count'] = count($overlaps);

            $directory = storage_path(
                'app/private/sigmad_master_migration/' . $analysisUuid
            );

            if (!is_dir($directory)
                && !mkdir($directory, 0700, true)
                && !is_dir($directory)) {
                throw new \RuntimeException(
                    'No se pudo crear el directorio privado.'
                );
            }

            $timestamp = now()->format('Ymd_His_u');

            foreach ([
                'backup' => $backup,
                'audit' => $audit,
            ] as $type => $data) {
                $path = "{$directory}/{$type}_{$timestamp}.json";

                $bytes = file_put_contents(
                    $path,
                    json_encode(
                        $data,
                        JSON_UNESCAPED_UNICODE |
                        JSON_UNESCAPED_SLASHES |
                        JSON_PRETTY_PRINT |
                        JSON_THROW_ON_ERROR
                    ),
                    LOCK_EX
                );

                if ($bytes === false) {
                    throw new \RuntimeException(
                        "No se pudo escribir {$path}"
                    );
                }

                $this->line("Archivo {$type}: {$path}");
            }

            $this->info('Auditoría completada sin modificar registros.');
            $this->line('Misiones: ' . $missions->count());
            $this->line(
                'IDs originales compartidos entre revisiones: ' .
                count($overlaps)
            );

            return self::SUCCESS;

        } catch (Throwable $e) {
            $this->error('Auditoría cancelada: ' . $e->getMessage());
            return self::FAILURE;
        }
    }

    private function relatedRows(
        string $table,
        FieldMission $mission
    ): array {
        if (!Schema::hasTable($table)) {
            return [];
        }

        if (Schema::hasColumn($table, 'field_mission_id')) {
            $column = 'field_mission_id';
            $value = $mission->id;
        } elseif (Schema::hasColumn($table, 'mission_uuid')) {
            $column = 'mission_uuid';
            $value = $mission->uuid;
        } else {
            return [];
        }

        return DB::table($table)
            ->where($column, $value)
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }
}
