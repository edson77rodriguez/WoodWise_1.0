<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\FieldMission;
use App\Models\FieldObservation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * SIGMAD V0.11.5 · Inventario de campo sobre la revisión maestra.
 * SOLO LECTURA. No altera GeoJSON, mediciones, vinculación ni aprobaciones.
 * La coincidencia de candidate_id NUNCA significa aprobación humana.
 */
final class SigmadFieldPriorityController extends Controller
{
    private function sourceIds(FieldMission $mission): array
    {
        $found = [];
        foreach (($mission->geojson['features'] ?? []) as $feature) {
            $id = $feature['properties']['operational_id'] ?? $feature['id'] ?? null;
            if (is_scalar($id) && (string)$id !== '') $found[(string)$id] = true;
        }
        return $found;
    }

    private function effectiveAnnotations(FieldMission $mission): array
    {
        $latest = DB::table('sigmad_review_revisions')
            ->where('field_mission_id', $mission->id)->orderByDesc('revision_no')->first();
        $revision = (int) ($latest?->revision_no ?? 0);
        $sourceHash = hash('sha256', json_encode($mission->geojson,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $reviewSourceCurrent = !$latest || hash_equals((string)$latest->source_sha256, $sourceHash);
        $raw = $latest ? json_decode((string)$latest->geojson, true) : $mission->geojson;
        abort_unless(is_array($raw) && is_array($raw['features'] ?? null), 422,
            'No se encontró una revisión de copas válida.');
        $bySource = [];
        $geometries = [];
        foreach ($raw['features'] as $f) {
            $props = $f['properties'] ?? [];
            $source = (string)($props['source_operational_id'] ?? ($revision === 0 ? ($props['operational_id'] ?? '') : ''));
            $id = (string)($props['annotation_uuid'] ?? ($revision === 0 && $source !== '' ? 'original:'.$source : ''));
            if ($source === '' || $id === '') continue;
            $geom = $f['geometry'] ?? null;
            $status = (string)($props['review_status'] ?? 'pending');
            $bySource[$source][] = ['annotation_uuid'=>$id, 'review_status'=>$status];
            if (is_array($geom)) $geometries[$id] = $geom;
        }
        return [$revision, $bySource, $geometries, $reviewSourceCurrent];
    }

    public function index(Request $request, FieldMission $mission): JsonResponse
    {
        abort_unless($request->user()?->loadMissing('persona.rol')->persona?->rol?->nom_rol === 'Administrador', 403);
        abort_unless($mission->status === 'active', 404);
        $job = $mission->analysisJob;
        abort_unless($job !== null && is_string($job->uuid), 422, 'La misión no tiene análisis UAV válido.');
        $analysisUuid = $job->uuid;
        $masterIds = $this->sourceIds($mission);
        [$revision, $annotations, $geometries, $reviewSourceCurrent] = $this->effectiveAnnotations($mission);

        // Las brigadas pueden operar sobre distintas misiones del MISMO análisis y parcela.
        // Únicamente sus identificadores originales se utilizan para comparación; NO se mezclan revisiones.
        $missions = FieldMission::query()->where('analysis_job_id', $mission->analysis_job_id)
            ->where('id_parcela', $mission->id_parcela)->where('status', 'active')
            ->get(['id','uuid','geojson','selected_count','title']);
        $missionSources = [];
        foreach ($missions as $m) $missionSources[$m->uuid] = $this->sourceIds($m);
        $missionDbIds = $missions->pluck('id')->all();

        $links = DB::table('field_crown_links')
            ->whereIn('field_mission_id', $missionDbIds)
            ->whereNotNull('field_observation_id')
            ->get(['field_mission_id','field_observation_id','operational_id','decision','evidence_type','reviewed_at']);
        $linksByRecord = [];
        foreach ($links as $link) {
            // Una revisión hecha en otra misión es evidencia rastreable, no aprobación en la maestra.
            if (!isset($masterIds[(string)$link->operational_id])) continue;
            $linksByRecord[(int)$link->field_observation_id][] = $link;
        }

        $query = FieldObservation::query()->where('id_parcela', $mission->id_parcela)
            ->whereIn('grupo', ['A','B','H'])->orderBy('id')->limit(1501);
        $records = $query->get(['id','uuid','user_id','grupo','tree_id','candidate_id','payload','review_status']);
        abort_if($records->count() > 1500, 422, 'Hay más de 1500 registros: requiere paginación.');

        // Aprobaciones vigentes exclusivamente en la versión de revisión actual.
        $approvalById = [];
        if ($revision > 0 && $reviewSourceCurrent) {
            $events = DB::table('sigmad_annotation_approvals')
                ->where('mission_uuid', $mission->uuid)->where('review_revision', $revision)
                ->orderByDesc('id')->get(['annotation_uuid','decision','geometry_sha256']);
            foreach ($events as $event) {
                if (isset($approvalById[$event->annotation_uuid])) continue;
                if ($event->decision !== 'approved' || !isset($geometries[$event->annotation_uuid])) {
                    $approvalById[$event->annotation_uuid] = false;
                    continue;
                }
                $hash = hash('sha256', json_encode($geometries[$event->annotation_uuid],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
                $approvalById[$event->annotation_uuid] = hash_equals((string)$event->geometry_sha256, $hash);
            }
        }

        $rows = [];
        foreach ($records as $r) {
            $p = is_array($r->payload) ? $r->payload : [];
            $candidate = (string)($r->candidate_id ?? '');
            $originMissionUuid = (string)($p['mission_uuid'] ?? '');
            $detectionRef = (string)($p['detection_ref'] ?? '');
            $located = (string)($p['localizado'] ?? '');
            $confirmed = []; $doubtful = [];
            foreach (($linksByRecord[(int)$r->id] ?? []) as $link) {
                if ($link->decision === 'confirmada') $confirmed[(string)$link->operational_id] = $link;
                if ($link->decision === 'dudosa') $doubtful[(string)$link->operational_id] = $link;
            }
            $matchedId = null; $matchStatus = 'sin_vinculo'; $matchOrigin = null;
            if (count($confirmed) > 1) {
                $matchStatus = 'conflicto';
            } elseif (count($confirmed) === 1) {
                $matchedId = array_key_first($confirmed);
                $matchStatus = 'confirmada';
                $link = $confirmed[$matchedId];
                $matchOrigin = (int)$link->field_mission_id === (int)$mission->id
                    ? 'decision_en_mision_maestra' : 'decision_en_otra_mision_mismo_analisis';
            } elseif ($doubtful) {
                $matchStatus = 'dudosa';
                $matchedId = count($doubtful) === 1 ? array_key_first($doubtful) : null;
                $matchOrigin = 'revision_humana_dudosa';
            } elseif ($r->grupo === 'A' && $candidate !== '') {
                // La captura del grupo A crea una referencia estricta: analysis_uuid:candidate_id.
                // Se comprueba también que la misión original pertenezca al MISMO análisis.
                if (!isset($missionSources[$originMissionUuid]) ||
                    !isset($missionSources[$originMissionUuid][$candidate]) ||
                    $detectionRef !== $analysisUuid.':'.$candidate) {
                    $matchStatus = 'referencia_inconsistente';
                } elseif (!isset($masterIds[$candidate])) {
                    $matchStatus = 'fuera_de_capa_maestra';
                } else {
                    $matchedId = $candidate;
                    $matchStatus = 'candidata';
                    $matchOrigin = 'candidate_id_no_verificado';
                }
            }
            // Una decisión en otra misión no legitima mezclar análisis UAV distintos.
            // En grupo A la captura exige mission_uuid + analysis_uuid:candidate_id exactos.
            if ($r->grupo === 'A' && ($candidate === '' ||
                !isset($missionSources[$originMissionUuid]) ||
                !isset($missionSources[$originMissionUuid][$candidate]) ||
                $detectionRef !== $analysisUuid.':'.$candidate)) {
                $matchStatus = 'referencia_inconsistente';
                $matchedId = null;
                $matchOrigin = null;
            }
            // Un registro declarado no localizado jamás se presenta como evidencia confirmada.
            if ($located === 'no') {
                if ($matchStatus === 'confirmada') {
                    $matchStatus = 'conflicto';
                    $matchOrigin = 'registro_no_localizado_pero_vinculado';
                } else {
                    $matchStatus = 'no_localizado';
                    $matchedId = null;
                }
            }
            $lon = is_numeric($p['longitud'] ?? null) ? (float)$p['longitud'] : null;
            $lat = is_numeric($p['latitud'] ?? null) ? (float)$p['latitud'] : null;
            if ($lon !== null && ($lon < -180 || $lon > 180)) $lon = null;
            if ($lat !== null && ($lat < -90 || $lat > 90)) $lat = null;
            $maskList = $matchedId ? ($annotations[$matchedId] ?? []) : [];
            $approved = count($maskList) === 1 && ($approvalById[$maskList[0]['annotation_uuid']] ?? false);
            $rows[] = [
                'field_tree_uuid' => $r->uuid,
                'field_tree_id' => (string)($r->tree_id ?: ($p['tree_id'] ?? '')),
                'record_group' => $r->grupo,
                'field_review_status' => $r->review_status,
                'species' => in_array($p['especie'] ?? null, ['PL','QR','O','ND'], true) ? $p['especie'] : 'ND',
                'brigade_id' => (int)$r->user_id,
                'candidate_id' => $candidate !== '' ? $candidate : null,
                'source_operational_id' => $matchedId,
                'match_status' => $matchStatus,
                'match_origin' => $matchOrigin,
                'annotations' => $maskList,
                'scientific_approval_status' => $approved ? 'approved_current_revision' : 'not_approved_current_revision',
                'latitude' => $lat,
                'longitude' => $lon,
                'gps_accuracy_m' => is_numeric($p['gps_precision_m'] ?? null) ? (float)$p['gps_precision_m'] : null,
            ];
        }

        // Si varios registros reclaman la misma detección, no declararlos confirmados por acumulación.
        $claims = [];
        foreach ($rows as $i => $row) {
            $id = $row['source_operational_id'];
            if ($id !== null) $claims[$id][] = $i;
        }
        foreach ($claims as $id => $indices) {
            if (count($indices) < 2) continue;
            foreach ($indices as $i) {
                $rows[$i]['match_status'] = 'conflicto';
                $rows[$i]['match_origin'] = 'varios_registros_reclaman_misma_copa';
                $rows[$i]['scientific_approval_status'] = 'not_approved_current_revision';
            }
        }

        $brigades = [];
        $counts = ['total'=>count($rows),'candidata'=>0,'confirmada'=>0,'dudosa'=>0,
            'conflicto'=>0,'sin_vinculo'=>0,'otros'=>0,'aprobadas'=>0];
        foreach ($rows as $row) {
            $brigades[$row['brigade_id']] = ['id'=>$row['brigade_id'], 'label'=>'Brigada · usuario '.$row['brigade_id']];
            if (array_key_exists($row['match_status'], $counts)) $counts[$row['match_status']]++;
            else $counts['otros']++;
            if ($row['scientific_approval_status'] === 'approved_current_revision') $counts['aprobadas']++;
        }
        ksort($brigades);

        return response()->json([
            'schema'=>'sigmad-campo-uav-prioridad-v1',
            'mission_uuid'=>$mission->uuid,
            'analysis_uuid'=>$analysisUuid,
            'plot_id'=>(int)$mission->id_parcela,
            'review_revision'=>$revision,
            'review_source_current'=>$reviewSourceCurrent,
            'selected_crowns_in_master'=>count($masterIds),
            'other_missions_same_analysis'=>$missions->count()-1,
            'scope'=>'unica_capa_maestra_revisiones_por_mision',
            'totals'=>$counts,
            'brigades'=>array_values($brigades),
            'records'=>$rows,
            'note'=>'Coincidencia candidata NO es correspondencia confirmada. Aprobación de copa NO certifica correspondencia ni elegibilidad para entrenamiento. Sin DAP, altura, radios o volumen en esta respuesta.',
        ])->header('Cache-Control','private, no-store')->header('X-Content-Type-Options','nosniff');
    }
}
