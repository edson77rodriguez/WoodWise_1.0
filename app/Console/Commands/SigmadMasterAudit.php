
<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\FieldMission;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class SigmadMasterAudit extends Command
{
    protected $signature = 'sigmad:master:audit
        {analysis_uuid : UUID del análisis UAV}
        {--mission=* : UUID de una o varias misiones}';

    protected $description =
        'Auditoría ligera de revisiones para integración maestra. Solo lectura.';

    public function handle(): int
    {
        try {
            $analysis = (string) $this->argument('analysis_uuid');

            if (!preg_match(
                '/^[a-f0-9-]{36}$/i',
                $analysis
            )) {
                $this->error('UUID de análisis inválido.');
                return self::FAILURE;
            }

            $filters = array_map(
                'strval',
                $this->option('mission')
            );

            // Nunca cargar aquí el GeoJSON de todas las misiones.
            $missions = FieldMission::query()
                ->with('analysisJob:id,uuid')
                ->get([
                    'id',
                    'uuid',
                    'title',
                    'analysis_uuid',
                    'analysis_job_id',
                ])
                ->filter(function ($m) use ($analysis, $filters) {
                    $linked = (string) (
                        $m->analysis_uuid
                        ?: $m->analysisJob?->uuid
                        ?: ''
                    );

                    return strcasecmp($linked, $analysis) === 0
                        && (!$filters || in_array(
                            $m->uuid,
                            $filters,
                            true
                        ));
                })
                ->values();

            if ($missions->isEmpty()) {
                $this->error('No se encontraron misiones.');
                return self::FAILURE;
            }

            $report = [
                'schema' => 'sigmad-master-audit-light-v2',
                'analysis_uuid' => $analysis,
                'generated_at' => now()->toIso8601String(),
                'note' => 'Informe de auditoría; NO es respaldo de base de datos.',
                'missions' => [],
                'cross_mission_overlaps' => [],
                'warnings' => [],
            ];

            $sources = [];

            foreach ($missions as $mission) {
                $query = DB::table('sigmad_review_revisions')
                    ->where('field_mission_id', $mission->id);

                // MySQL calcula estos valores sin entregar los GeoJSON a PHP.
                $stats = (clone $query)
                    ->selectRaw(
                        'COUNT(*) AS n,
                         COALESCE(SUM(OCTET_LENGTH(geojson)),0) AS bytes'
                    )->first();

                $latest = (clone $query)
                    ->selectRaw(
                        'revision_no, source_sha256,
                         OCTET_LENGTH(geojson) AS bytes'
                    )
                    ->orderByDesc('revision_no')
                    ->first();

                $counts = array_fill_keys([
                    'pending', 'accepted', 'edited',
                    'added', 'split', 'superseded', 'rejected',
                ], 0);

                $record = [
                    'mission_uuid' => $mission->uuid,
                    'title' => $mission->title,
                    'revision_count' => (int) $stats->n,
                    'history_bytes' => (int) $stats->bytes,
                    'latest_revision' => $latest
                        ? (int) $latest->revision_no : 0,
                    'latest_revision_bytes' => $latest
                        ? (int) $latest->bytes : 0,
                    'status_counts' => null,
                    'field_links' => Schema::hasTable('field_crown_links')
                        ? DB::table('field_crown_links')
                            ->where('field_mission_id', $mission->id)
                            ->count()
                        : null,
                ];

                // Solo interpretar una revisión si su tamaño es seguro.
                // Esto evita otra saturación de PHP.
                $limit = 12 * 1024 * 1024;

                if ($latest && (int) $latest->bytes <= $limit) {
                    $raw = (clone $query)
                        ->where('revision_no', $latest->revision_no)
                        ->value('geojson');

                    $json = json_decode(
                        (string) $raw,
                        true,
                        512,
                        JSON_THROW_ON_ERROR
                    );

                    if (($json['type'] ?? '') !== 'FeatureCollection'
                        || !is_array($json['features'] ?? null)) {
                        throw new \RuntimeException(
                            'GeoJSON inválido en ' . $mission->uuid
                        );
                    }

                    foreach ($json['features'] as $feature) {
                        $p = $feature['properties'] ?? [];

                        $status = (string) (
                            $p['review_status'] ?? 'pending'
                        );

                        if (isset($counts[$status])) {
                            $counts[$status]++;
                        } else {
                            $report['warnings'][] =
                                'Estado desconocido en ' . $mission->uuid;
                        }

                        $source = $p['source_operational_id'] ?? null;

                        if (
                            $source !== null &&
                            $status !== 'pending'
                        ) {
                            $sources[(string) $source][$mission->uuid] = true;
                        }
                    }

                    $record['status_counts'] = $counts;
                    $record['annotation_count'] =
                        count($json['features']);

                    unset($raw, $json);
                } elseif ($latest) {
                    $report['warnings'][] =
                        'Revisión grande; estados no examinados: ' .
                        $mission->uuid;
                }

                $report['missions'][] = $record;

                $this->line(
                    $mission->title .
                    ' | Revisiones: ' . $record['revision_count'] .
                    ' | Historial: ' .
                    round($record['history_bytes'] / 1048576, 2) .
                    ' MB'
                );
            }

            foreach ($sources as $source => $owners) {
                if (count($owners) > 1) {
                    $report['cross_mission_overlaps'][$source] =
                        array_keys($owners);
                }
            }

            $directory = storage_path(
                'app/private/sigmad_master_migration/' . $analysis
            );

            if (!is_dir($directory)
                && !mkdir($directory, 0700, true)
                && !is_dir($directory)) {
                throw new \RuntimeException(
                    'No se pudo crear el directorio.'
                );
            }

            $path = $directory . '/audit_light_' .
                now()->format('Ymd_His_u') . '.json';

            $encoded = json_encode(
                $report,
                JSON_PRETTY_PRINT |
                JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES |
                JSON_THROW_ON_ERROR
            );

            if (file_put_contents($path, $encoded, LOCK_EX) === false) {
                throw new \RuntimeException(
                    'No se pudo guardar el informe.'
                );
            }

            $this->info('Auditoría ligera finalizada.');
            $this->line('Misiones: ' . $missions->count());
            $this->line(
                'Fuentes compartidas: ' .
                count($report['cross_mission_overlaps'])
            );
            $this->line('Informe: ' . $path);
            $this->warn(
                'IMPORTANTE: Este informe no reemplaza un respaldo SQL.'
            );

            return self::SUCCESS;

        } catch (Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }
}
