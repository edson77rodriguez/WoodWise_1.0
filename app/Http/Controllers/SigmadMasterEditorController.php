<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Sigmad\SplitPolygonCut;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/** SIGMAD V0.12.2. Editor maestro: 1 geometría versionada por operación.
 *  NO modifica el archivo candidato V67 ni sigmad_review_revisions.
 *  Una anotación editada NO se considera científicamente aprobada.
 */
final class SigmadMasterEditorController extends Controller
{
    private function admin(Request $request): void
    {
        abort_unless(
            $request->user()?->loadMissing('persona.rol')
                ->persona?->rol?->nom_rol === 'Administrador',
            403,
            'Solo personal Administrador puede editar el maestro UAV.'
        );
    }

    private function base(Request $request, string $analysisUuid): array
    {
        $this->admin($request);
        abort_unless(
            (bool) preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $analysisUuid),
            404
        );
        abort_unless(DB::table('analysis_jobs')->where('uuid', $analysisUuid)->where('status', 'completed')->exists(), 404);

        $root = storage_path('app/private/sigmad_master_v012/' . $analysisUuid);
        $manifestFile = $root . '/manifest_r67.json';
        $file = $root . '/master_candidate_r67.geojson';
        abort_unless(is_readable($manifestFile) && is_readable($file), 404, 'Falta la copia maestra privada V67.');

        $manifest = json_decode((string) file_get_contents($manifestFile), true);
        abort_unless(is_array($manifest)
            && ($manifest['schema'] ?? '') === 'sigmad-master-preparation-v012'
            && ($manifest['analysis_uuid'] ?? '') === $analysisUuid
            && (int) ($manifest['revision_no'] ?? 0) === 67
            && (int) ($manifest['total_count'] ?? 0) === 547,
            422, 'El manifiesto no corresponde a la capa maestra V67 verificada.');

        $sha = (string) ($manifest['candidate_sha256'] ?? '');
        abort_unless(strlen($sha) === 64 && hash_equals($sha, (string) hash_file('sha256', $file)),
            409, 'La capa base ha cambiado; se han bloqueado las ediciones.');

        return [$file, $manifest];
    }

    private function baseFeature(string $path, string $annotationUuid): ?array
    {
        $data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (($data['type'] ?? '') !== 'FeatureCollection' || !is_array($data['features'] ?? null)) {
            throw new RuntimeException('GeoJSON base no válido.');
        }
        foreach ($data['features'] as $feature) {
            if (($feature['properties']['annotation_uuid'] ?? null) === $annotationUuid) {
                return $feature;
            }
        }
        return null;
    }

    private function json(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function metadata(array $current, array $incoming, bool $new, bool $geometryChanged): array
    {
        $props = $current['properties'] ?? [];
        $enums = [
            'species' => ['PL', 'QR', 'O', 'ND'],
            'visibility' => ['F', 'M', 'D', 'MD', 'ND'],
            'boundary_confidence' => ['alta', 'media', 'baja', 'ND'],
        ];
        foreach ($enums as $name => $allowed) {
            if (array_key_exists($name, $incoming)) {
                $v = (string) $incoming[$name];
                if (!in_array($v, $allowed, true)) {
                    throw ValidationException::withMessages([$name => 'Valor no permitido: ' . $name]);
                }
                $props[$name] = $v;
            }
        }
        foreach (['field_tree_id' => 80, 'note' => 1000] as $key => $max) {
            if (array_key_exists($key, $incoming)) {
                // Solo se comprueban campos recibidos de forma explícita.
                // Valores heredados de V67 pueden tener longitudes superiores,
                // pero no deben bloquear un cambio de estado ni ser truncados.
                if (!is_string($incoming[$key])) {
                    throw ValidationException::withMessages([$key => 'Debe ser texto; revisa ' . $key . '.']);
                }
                $length = mb_strlen($incoming[$key]);
                if ($length > $max) {
                    $label = $key === 'note' ? 'Observaciones e incertidumbre' : 'Identificador de campo';
                    throw ValidationException::withMessages([$key =>
                        $label . ' contiene ' . $length . ' caracteres y permite hasta ' . $max . '.']);
                }
                // No normalizar MAN/Eq: conservar exactamente el valor declarado.
                $props[$key] = $incoming[$key];
            }
        }
        $oldStatus = (string) ($props['review_status'] ?? ($new ? 'added' : 'pending'));
        $status = (string) ($incoming['review_status'] ?? $oldStatus);
        if ($new) {
            $status = 'added';
        } else {
            // Aceptación científica y división padre-hijo requieren otros flujos.
            if ($status === 'accepted' && $oldStatus !== 'accepted') {
                throw ValidationException::withMessages(['review_status' => 'La aprobación científica no se realiza desde este editor.']);
            }
            if ($status === 'split' && $oldStatus !== 'split') {
                throw ValidationException::withMessages(['review_status' => 'Las divisiones nuevas requieren una operación padre-hijo.']);
            }
            if (!in_array($status, ['pending', 'edited', 'added', 'split', 'rejected', 'accepted'], true)) {
                throw ValidationException::withMessages(['review_status' => 'Estado de revisión inválido.']);
            }
        }
        if ($geometryChanged && $status === 'pending') $status = 'edited';
        $props['review_status'] = $status;
        if ($geometryChanged) {
            // Proveniencia explícita: el pincel no debe registrarse como edición por vértices.
            $method = (string)($incoming['edit_method'] ?? 'vertices');
            if (!in_array($method, ['vertices', 'brush_hd', 'manual_mixed'], true)) {
                throw ValidationException::withMessages(['edit_method' => 'Método geométrico no permitido.']);
            }
            $props['edit_method'] = $method;
        }
        // Campo expresamente separado de la aprobación para entrenamiento.
        $props['master_training_approved'] = false;
        return $props;
    }

    private function validateGeometry(array $geometry): array
    {
        $type = $geometry['type'] ?? '';
        if (!in_array($type, ['Polygon', 'MultiPolygon'], true)) {
            throw ValidationException::withMessages(['geometry' => 'Solo Polygon/MultiPolygon.']);
        }
        $polygons = $type === 'Polygon' ? [$geometry['coordinates'] ?? null] : ($geometry['coordinates'] ?? null);
        if (!is_array($polygons) || count($polygons) < 1 || count($polygons) > 100) {
            throw ValidationException::withMessages(['geometry' => 'Número de polígonos inválido.']);
        }
        $clean = [];
        $all = 0;
        foreach ($polygons as $polygon) {
            if (!is_array($polygon) || count($polygon) < 1 || count($polygon) > 32) {
                throw ValidationException::withMessages(['geometry' => 'Número de anillos inválido.']);
            }
            $rings = [];
            foreach ($polygon as $ring) {
                if (!is_array($ring) || count($ring) < 4) {
                    throw ValidationException::withMessages(['geometry' => 'Anillo incompleto.']);
                }
                $all += count($ring);
                if ($all > 12000) {
                    throw ValidationException::withMessages(['geometry' => 'La máscara supera 12 000 vértices. Simplifica primero.']);
                }
                $points = [];
                foreach ($ring as $xy) {
                    if (!is_array($xy) || count($xy) < 2
                        || !is_numeric($xy[0]) || !is_numeric($xy[1])) {
                        throw ValidationException::withMessages(['geometry' => 'Vértice inválido.']);
                    }
                    $lon = (float) $xy[0]; $lat = (float) $xy[1];
                    if (!is_finite($lon) || !is_finite($lat)
                        || abs($lon) > 180 || abs($lat) > 90) {
                        throw ValidationException::withMessages(['geometry' => 'Coordenadas fuera de EPSG:4326.']);
                    }
                    $points[] = [$lon, $lat];
                }
                $last = count($points) - 1;
                if (abs($points[0][0] - $points[$last][0]) > 1e-8
                    || abs($points[0][1] - $points[$last][1]) > 1e-8) {
                    throw ValidationException::withMessages(['geometry' => 'El anillo debe estar cerrado.']);
                }
                $twiceArea = 0.0;
                for ($i = 0; $i < $last; $i++) {
                    $twiceArea += $points[$i][0] * $points[$i+1][1]
                        - $points[$i+1][0] * $points[$i][1];
                }
                if (abs($twiceArea) < 1e-14) {
                    throw ValidationException::withMessages(['geometry' => 'Anillo sin área significativa.']);
                }
                $rings[] = $points;
            }
            $clean[] = $rings;
        }
        return ['type' => $type, 'coordinates' => $type === 'Polygon' ? $clean[0] : $clean];
    }

    private function writeVersion(string $analysisUuid, string $annotationUuid, array $feature,
                                  int $version, string $sha, string $operation, string $reason, ?int $actor): void
    {
        DB::table('sigmad_master_annotation_versions')->insert([
            'analysis_uuid' => $analysisUuid,
            'annotation_uuid' => $annotationUuid,
            'revision_no' => $version,
            'base_sha256' => $sha,
            'feature_json' => $this->json($feature),
            'operation' => $operation,
            'reason' => $reason,
            'actor_id' => $actor,
            'created_at' => now(),
        ]);
    }

    public function index(Request $request, string $analysisUuid)
    {
        [, $manifest] = $this->base($request, $analysisUuid);
        $tileUrl = route('campo.review.master.tile', ['analysisUuid' => $analysisUuid, 'z' => 0, 'x' => 0, 'y' => 0]);
        $template = preg_replace('~/0/0/0$~', '/{z}/{x}/{y}', $tileUrl);
        abort_unless(is_string($template) && $template !== $tileUrl, 500);
        return view('campo.master-editor', ['config' => [
            'analysisUuid' => $analysisUuid,
            'expectedCount' => (int) $manifest['total_count'],
            'baseSha' => $manifest['candidate_sha256'],
            'baseRevision' => (int) $manifest['revision_no'],
            'annotationsUrl' => route('campo.review.master.annotations', ['analysisUuid' => $analysisUuid]),
            'hdManifestUrl' => route('campo.review.master.manifest', ['analysisUuid' => $analysisUuid]),
            'tileTemplate' => $template,
            'changesUrl' => route('campo.master.editor.changes', ['analysisUuid' => $analysisUuid]),
            'saveUrl' => route('campo.master.editor.save', ['analysisUuid' => $analysisUuid]),
            'rejectUrl' => route('campo.master.editor.reject', ['analysisUuid' => $analysisUuid]),
            'createUrl' => route('campo.master.editor.create', ['analysisUuid' => $analysisUuid]),
            'historyUrl' => route('campo.master.editor.history', ['analysisUuid' => $analysisUuid]),
            'restoreUrl' => route('campo.master.editor.restore', ['analysisUuid' => $analysisUuid]),
            'splitUrl' => route('campo.master.editor.split', ['analysisUuid' => $analysisUuid]),
            'geometryReviewStatusUrl' => route('campo.master.geometry.review.show', ['analysisUuid' => $analysisUuid]),
            'geometryReviewDecisionUrl' => route('campo.master.geometry.review.decide', ['analysisUuid' => $analysisUuid]),
            'geometryReviewCsvUrl' => route('campo.master.geometry.review.csv', ['analysisUuid' => $analysisUuid]),
            'geometryReviewGeojsonUrl' => route('campo.master.geometry.review.geojson', ['analysisUuid' => $analysisUuid]),
            'fieldDatasetAuditUrl' => route('campo.master.dataset.audit', ['analysisUuid' => $analysisUuid]),
            'fieldDatasetCsvUrl' => route('campo.master.dataset.audit.csv', ['analysisUuid' => $analysisUuid]),
            'fieldDatasetCandidatesUrl' => route('campo.master.dataset.candidates', ['analysisUuid' => $analysisUuid]),
            'scientificDatasetAuditUrl' => route('campo.master.scientific.audit', ['analysisUuid' => $analysisUuid]),
            'scientificDatasetCsvUrl' => route('campo.master.scientific.csv', ['analysisUuid' => $analysisUuid]),
            'scientificDatasetManifestUrl' => route('campo.master.scientific.manifest', ['analysisUuid' => $analysisUuid]),
            'fieldLinksIndexUrl' => \Illuminate\Support\Facades\Route::has('campo.links.index') ? route('campo.links.index') : null,
            'persistedStateUrl' => route('campo.master.editor.persisted-state', ['analysisUuid' => $analysisUuid]),
            'userId' => (string) $request->user()->getAuthIdentifier(),
            'csrf' => csrf_token(),
        ]]);
    }

    public function changes(Request $request, string $analysisUuid)
    {
        [, $manifest] = $this->base($request, $analysisUuid);
        abort_if(DB::table('sigmad_master_annotation_heads')
                ->where('analysis_uuid', $analysisUuid)
                ->where('base_sha256', '!=', $manifest['candidate_sha256'])->exists(),
            409, 'Se detectó una edición sobre una capa base diferente.');
        $heads = DB::table('sigmad_master_annotation_heads')
            ->where('analysis_uuid', $analysisUuid)->orderBy('id')->get(['annotation_uuid', 'revision_no', 'feature_json']);
        return response()->json([
            'base_sha256' => $manifest['candidate_sha256'],
            'changes' => $heads->map(fn ($h) => [
                'annotation_uuid' => $h->annotation_uuid,
                'revision_no' => (int) $h->revision_no,
                'feature' => json_decode($h->feature_json, true),
            ])->values()->all(),
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * V0.12.9: comprobación de lectura posterior a la escritura.
     * No devuelve datos originales ni muta el estado; compara revisión y SHA-256
     * de los bytes exactos persistidos en la tabla HEAD.
     */
    public function persistedState(Request $request, string $analysisUuid)
    {
        [, $manifest] = $this->base($request, $analysisUuid);
        $input = $request->validate([
            'annotation_uuid' => ['required', 'string', 'max:128'],
        ]);
        $id = $input['annotation_uuid'];
        $head = DB::table('sigmad_master_annotation_heads')
            ->where('analysis_uuid', $analysisUuid)
            ->where('annotation_uuid', $id)
            ->first(['revision_no', 'feature_json', 'base_sha256']);
        if ($head === null) {
            return response()->json([
                'annotation_uuid' => $id,
                'exists' => false,
                'revision_no' => 0,
                'base_sha256' => $manifest['candidate_sha256'],
                'feature_sha256' => null,
            ])->header('Cache-Control', 'private, no-store');
        }
        abort_unless(hash_equals((string) $manifest['candidate_sha256'],
            (string) $head->base_sha256), 409, 'La cabeza está vinculada a una capa base distinta.');
        return response()->json([
            'annotation_uuid' => $id,
            'exists' => true,
            'revision_no' => (int) $head->revision_no,
            'base_sha256' => $head->base_sha256,
            'feature_sha256' => hash('sha256', (string) $head->feature_json),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, string $analysisUuid)
    {
        [$baseFile, $manifest] = $this->base($request, $analysisUuid);
        abort_if((int) $request->server('CONTENT_LENGTH', 0) > 2000000, 413, 'Solicitud demasiado grande.');
        $input = $request->validate([
            'annotation_uuid' => ['required', 'string', 'max:128'],
            'expected_revision' => ['required', 'integer', 'min:0'],
            'base_sha256' => ['required', 'string', 'size:64'],
            'geometry' => ['sometimes', 'required', 'array'],
            'attributes' => ['required', 'array'],
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        abort_unless(hash_equals((string) $manifest['candidate_sha256'], $input['base_sha256']), 409, 'La versión de base cambió.');
        $id = $input['annotation_uuid'];
        $actor = $request->user()?->getKey();
        $geometryChanged = array_key_exists('geometry', $input);
        $geom = $geometryChanged ? $this->validateGeometry($input['geometry']) : null;
        $reason = trim($input['reason']);
        if (mb_strlen($reason) < 8) {
            throw ValidationException::withMessages(['reason' => 'Escribe un motivo de al menos ocho caracteres.']);
        }
        // Determinar identidad exclusivamente desde la capa inmutable o la cabeza persistida.
        $baseFeature = $this->baseFeature($baseFile, $id);
        // Las copas dibujadas después de V67 existen solo en la tabla HEAD.
        // Rechazar UUID desconocidos y no permitir suplantar una anotación ajena.
        if ($baseFeature === null) {
            abort_unless(str_starts_with($id, 'master:')
                && DB::table('sigmad_master_annotation_heads')
                    ->where('analysis_uuid', $analysisUuid)
                    ->where('annotation_uuid', $id)->exists(),
                404, 'Anotación desconocida. Para crear copas usa Nueva copa.');
        }

        try {
            $result = DB::transaction(function () use ($analysisUuid, $id, $input, $geom,
                    $geometryChanged, $baseFeature, $manifest, $actor, $reason) {
                $head = DB::table('sigmad_master_annotation_heads')
                    ->where('analysis_uuid', $analysisUuid)->where('annotation_uuid', $id)
                    ->lockForUpdate()->first();
                if ($head && !hash_equals((string) $manifest['candidate_sha256'], (string) $head->base_sha256)) {
                    abort(409, 'La revisión procede de otra capa base.');
                }
                $version = $head ? (int) $head->revision_no : 0;
                if ($version !== (int) $input['expected_revision']) {
                    abort(409, 'Esta copa fue editada en otra sesión. Actualiza antes de guardar.');
                }
                $current = $head ? json_decode($head->feature_json, true, 512, JSON_THROW_ON_ERROR) : $baseFeature;
                abort_if(($current['properties']['review_status'] ?? '') === 'superseded', 409,
                    'La máscara padre fue sustituida en una división. Edita las hijas.');
                if ($geom !== null) $current['geometry'] = $geom;
                $current['properties'] = $this->metadata($current, $input['attributes'], false, $geometryChanged);
                $current['properties']['annotation_uuid'] = $id;
                $current['properties']['master_revision'] = $version + 1;
                $current['type'] = 'Feature';
                $sha = $manifest['candidate_sha256'];
                if ($head) {
                    DB::table('sigmad_master_annotation_heads')->where('id', $head->id)->update([
                        'revision_no' => $version + 1, 'feature_json' => $this->json($current),
                        'updated_by' => $actor, 'updated_at' => now(),
                    ]);
                } else {
                    DB::table('sigmad_master_annotation_heads')->insert([
                        'analysis_uuid' => $analysisUuid, 'annotation_uuid' => $id,
                        'revision_no' => 1, 'base_sha256' => $sha,
                        'feature_json' => $this->json($current),
                        'created_by' => $actor, 'updated_by' => $actor,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                $this->writeVersion($analysisUuid, $id, $current, $version + 1, $sha,
                    $geometryChanged ? 'geometry_and_metadata' : 'metadata', $reason, $actor);
                return ['revision_no' => $version + 1, 'feature' => $current];
            }, 3);
        } catch (QueryException $e) {
            if (in_array((string) $e->getCode(), ['23000', '23505'], true)) abort(409, 'Otra sesión guardó antes. Actualiza.');
            throw $e;
        }
        $result['feature_sha256'] = hash('sha256', $this->json($result['feature']));
        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    /**
     * SIGMAD V0.12.8.1 · Retiro lógico auditable de una copa sin valor para el inventario.
     * La geometría original V67 y todas las versiones se conservan intactas.
     * No ejecutar DELETE sobre annotation_heads ni sobre el GeoJSON maestro.
     */
    public function reject(Request $request, string $analysisUuid)
    {
        [$baseFile, $manifest] = $this->base($request, $analysisUuid);
        abort_if((int) $request->server('CONTENT_LENGTH', 0) > 10000, 413,
            'La solicitud de retiro es demasiado grande.');
        $input = $request->validate([
            'annotation_uuid' => ['required', 'string', 'max:128'],
            'expected_revision' => ['required', 'integer', 'min:0'],
            'base_sha256' => ['required', 'string', 'size:64'],
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        abort_unless(hash_equals((string)$manifest['candidate_sha256'], $input['base_sha256']),
            409, 'El maestro V67 ya no coincide. Recarga antes de eliminar.');
        $reason = trim($input['reason']);
        if (mb_strlen($reason) < 8) {
            throw ValidationException::withMessages(['reason' =>
                'Explica por qué se descarta la copa (mínimo 8 caracteres).']);
        }
        $id = $input['annotation_uuid'];
        $baseFeature = $this->baseFeature($baseFile, $id);
        if ($baseFeature === null) {
            abort_unless(str_starts_with($id, 'master:'), 404, 'Copa desconocida.');
        }
        $actor = $request->user()?->getKey();
        try {
            $result = DB::transaction(function () use ($analysisUuid, $manifest, $baseFeature,
                                                        $input, $id, $reason, $actor) {
                // Serializar incluso la primera revisión sin HEAD.
                $job = DB::table('analysis_jobs')->where('uuid', $analysisUuid)
                    ->lockForUpdate()->first();
                abort_unless($job && $job->status === 'completed', 409,
                    'El análisis UAV ya no está disponible.');
                $head = DB::table('sigmad_master_annotation_heads')
                    ->where('analysis_uuid', $analysisUuid)
                    ->where('annotation_uuid', $id)->lockForUpdate()->first();
                if ($head) {
                    abort_unless(hash_equals((string)$manifest['candidate_sha256'],
                        (string)$head->base_sha256), 409, 'Edición de otra base V67.');
                } elseif ($baseFeature === null) {
                    abort(404, 'La anotación ya no existe en el editor.');
                }
                $revision = $head ? (int)$head->revision_no : 0;
                abort_unless($revision === (int)$input['expected_revision'], 409,
                    'La copa cambió en otra sesión. Actualiza el editor antes de eliminar.');
                $current = $head
                    ? json_decode($head->feature_json, true, 512, JSON_THROW_ON_ERROR)
                    : $baseFeature;
                $status = (string)($current['properties']['review_status'] ?? 'pending');
                abort_if($status === 'superseded', 409,
                    'El padre de una división ya está archivado. Revisa sus hijas.');
                if ($status === 'rejected') {
                    return ['revision_no' => $revision, 'feature' => $current,
                        'already_rejected' => true];
                }
                $props = $current['properties'] ?? [];
                $props['review_status'] = 'rejected';
                $props['master_training_approved'] = false;
                $props['master_rejection_method'] = 'direct_remove';
                $props['master_revision'] = $revision + 1;
                $props['annotation_uuid'] = $id;
                $current['type'] = 'Feature';
                $current['properties'] = $props;
                $sha = (string)$manifest['candidate_sha256'];
                $now = now();
                if ($head) {
                    DB::table('sigmad_master_annotation_heads')->where('id', $head->id)
                        ->update(['revision_no' => $revision + 1,
                            'feature_json' => $this->json($current),
                            'updated_by' => $actor, 'updated_at' => $now]);
                } else {
                    DB::table('sigmad_master_annotation_heads')->insert([
                        'analysis_uuid' => $analysisUuid,
                        'annotation_uuid' => $id,
                        'revision_no' => 1,
                        'base_sha256' => $sha,
                        'feature_json' => $this->json($current),
                        'created_by' => $actor, 'updated_by' => $actor,
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
                $this->writeVersion($analysisUuid, $id, $current, $revision + 1, $sha,
                    'reject_crown', $reason, $actor);
                return ['revision_no' => $revision + 1, 'feature' => $current,
                    'already_rejected' => false];
            }, 3);
        } catch (QueryException $e) {
            if (in_array((string)$e->getCode(), ['23000', '23505'], true)) {
                abort(409, 'Otra sesión cambió esta copa. Recarga y vuelve a intentarlo.');
            }
            throw $e;
        }
        $result['feature_sha256'] = hash('sha256', $this->json($result['feature']));
        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function create(Request $request, string $analysisUuid)
    {
        [, $manifest] = $this->base($request, $analysisUuid);
        abort_if((int) $request->server('CONTENT_LENGTH', 0) > 2000000, 413);
        $input = $request->validate([
            'base_sha256' => ['required', 'string', 'size:64'],
            'geometry' => ['required', 'array'],
            'attributes' => ['required', 'array'],
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
        ]);
        abort_unless(hash_equals((string) $manifest['candidate_sha256'], $input['base_sha256']), 409);
        $geom = $this->validateGeometry($input['geometry']);
        $id = 'master:' . (string) Str::uuid();
        $actor = $request->user()?->getKey();
        $feature = [
            'type' => 'Feature',
            'geometry' => $geom,
            'properties' => [
                'annotation_uuid' => $id,
                'source_operational_id' => null,
                'review_status' => 'added',
                'species' => 'ND',
                'visibility' => 'ND',
                'boundary_confidence' => 'ND',
                'field_tree_id' => '',
                'note' => '',
                'edit_method' => 'manual_draw',
                'origin' => 'master_workspace_v0122',
            ],
        ];
        $feature['properties'] = $this->metadata($feature, $input['attributes'], true, false);
        $feature['properties']['master_revision'] = 1;
        $sha = $manifest['candidate_sha256'];
        $reason = trim($input['reason']);
        if (mb_strlen($reason) < 8) throw ValidationException::withMessages(['reason' => 'Motivo insuficiente.']);
        DB::transaction(function () use ($feature, $analysisUuid, $id, $sha, $actor, $reason) {
            DB::table('sigmad_master_annotation_heads')->insert([
                'analysis_uuid' => $analysisUuid, 'annotation_uuid' => $id,
                'revision_no' => 1, 'base_sha256' => $sha,
                'feature_json' => $this->json($feature),
                'created_by' => $actor, 'updated_by' => $actor,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->writeVersion($analysisUuid, $id, $feature, 1, $sha, 'new_crown', $reason, $actor);
        }, 3);
        return response()->json(['revision_no' => 1, 'feature' => $feature,
            'feature_sha256' => hash('sha256', $this->json($feature))], 201)
            ->header('Cache-Control', 'private, no-store');
    }

    /**
     * Divide UNA máscara de modo atómico: 1 padre superseded, 2 hijas provisionales.
     * El servidor recalcula los polígonos con el corte (no confía en geometrías del cliente).
     */
    public function split(Request $request, string $analysisUuid)
    {
        [$baseFile, $manifest] = $this->base($request, $analysisUuid);
        abort_if((int)$request->server('CONTENT_LENGTH',0)>10000,413);
        $input=$request->validate([
            'annotation_uuid'=>['required','string','max:128'],
            'expected_revision'=>['required','integer','min:0'],
            'base_sha256'=>['required','string','size:64'],
            'cut_utm'=>['required','array','size:2'],
            'cut_utm.*'=>['required','array','size:2'],
            'cut_utm.*.*'=>['required','numeric'],
            'cut_wgs84'=>['required','array','size:2'],
            'cut_wgs84.*'=>['required','array','size:2'],
            'cut_wgs84.*.*'=>['required','numeric'],
            'reason'=>['required','string','min:12','max:1000'],
        ]);
        abort_unless(hash_equals($manifest['candidate_sha256'],$input['base_sha256']),409,
            'El maestro base cambió. Recarga el editor.');
        $id=$input['annotation_uuid'];
        $reason=trim($input['reason']);
        abort_unless(mb_strlen($reason)>=12,422,'Documenta la división (mínimo 12 caracteres).');
        $baseFeature=$this->baseFeature($baseFile,$id);
        if($baseFeature===null) {
            abort_unless(str_starts_with($id,'master:'),404);
        }
        $actor=$request->user()?->getKey();
        try {
            $result=DB::transaction(function()use($input,$id,$analysisUuid,$baseFeature,$manifest,$reason,$actor) {
                // Bloqueamos el análisis para serializar incluso la primera edición de un padre
                // que todavía no cuenta con fila HEAD; no se bloquea una tabla de misiones.
                $job=DB::table('analysis_jobs')->where('uuid',$analysisUuid)->lockForUpdate()->first();
                abort_unless($job && $job->status==='completed',409);
                $head=DB::table('sigmad_master_annotation_heads')
                    ->where('analysis_uuid',$analysisUuid)
                    ->where('annotation_uuid',$id)->lockForUpdate()->first();
                $revision=$head ? (int)$head->revision_no : 0;
                abort_unless($revision === (int)$input['expected_revision'],409,
                    'La máscara padre se modificó en otra sesión. Recarga antes de dividir.');
                abort_if(DB::table('sigmad_master_split_events')
                    ->where('analysis_uuid',$analysisUuid)
                    ->where('parent_annotation_uuid',$id)->exists(),409,
                    'Esta máscara ya fue dividida.');
                $parent=$head ? json_decode($head->feature_json,true,512,JSON_THROW_ON_ERROR) : $baseFeature;
                abort_unless(is_array($parent) && is_array($parent['geometry']??null),404,
                    'No se encontró la geometría padre.');
                $properties=$parent['properties']??[];
                abort_unless(($properties['annotation_uuid']??'')===$id,409,
                    'El identificador del padre no coincide.');
                $oldStatus=(string)($properties['review_status']??'pending');
                abort_unless(in_array($oldStatus,['pending','edited','added','split'],true),422,
                    'No se pueden dividir máscaras rechazadas, aprobadas o sustituidas.');
                abort_unless(($properties['master_training_approved']??false)!==true,409,
                    'Esta máscara tiene una aprobación de entrenamiento; revócala primero.');
                abort_unless(($parent['geometry']['type']??'')==='Polygon'
                    && is_array($parent['geometry']['coordinates']??null)
                    && count($parent['geometry']['coordinates'])===1,422,
                    'Este cortador solo acepta Polygon sencillo, sin huecos.');
                $ring=$parent['geometry']['coordinates'][0][0]??null;
                abort_unless(is_array($ring)&&count($ring)>=2 && is_numeric($ring[0]) && is_numeric($ring[1]),422,
                    'La geometría de origen no es un polígono simple.');
                $geographic=abs((float)$ring[0])<=180 && abs((float)$ring[1])<=90;
                $cut=$geographic ? $input['cut_wgs84'] : $input['cut_utm'];
                try {
                    $proposal=SplitPolygonCut::split($parent['geometry'],$cut,$geographic);
                } catch(\InvalidArgumentException $e) {
                    abort(422,$e->getMessage());
                }
                $splitUuid=(string)Str::uuid();
                $childIds=['master:'.(string)Str::uuid(),'master:'.(string)Str::uuid()];
                $sha=$manifest['candidate_sha256'];
                $now=now();
                $parent['properties']['review_status']='superseded';
                $parent['properties']['master_training_approved']=false;
                $parent['properties']['master_split_uuid']=$splitUuid;
                $parent['properties']['master_split_children']=$childIds;
                $parent['properties']['master_split_requires_validation']=true;
                $parent['properties']['master_revision']=$revision+1;
                $parent['properties']['master_previous_review_status']=$oldStatus;
                $parent['properties']['master_split_reason']=$reason;
                if($head) {
                    DB::table('sigmad_master_annotation_heads')->where('id',$head->id)->update([
                        'revision_no'=>$revision+1,'feature_json'=>$this->json($parent),
                        'updated_by'=>$actor,'updated_at'=>$now,
                    ]);
                } else {
                    DB::table('sigmad_master_annotation_heads')->insert([
                        'analysis_uuid'=>$analysisUuid,'annotation_uuid'=>$id,'revision_no'=>1,
                        'base_sha256'=>$sha,'feature_json'=>$this->json($parent),
                        'created_by'=>$actor,'updated_by'=>$actor,
                        'created_at'=>$now,'updated_at'=>$now,
                    ]);
                }
                $this->writeVersion($analysisUuid,$id,$parent,$revision+1,$sha,'split_parent',$reason,$actor);
                $children=[];
                for($i=0;$i<2;$i++) {
                    $cid=$childIds[$i];
                    $child=[
                        'type'=>'Feature','geometry'=>$proposal['geometries'][$i],
                        'properties'=>[
                            'annotation_uuid'=>$cid,'source_operational_id'=>null,
                            'review_status'=>'added','species'=>'ND','visibility'=>'ND',
                            'boundary_confidence'=>'ND','field_tree_id'=>'',
                            'note'=>'División provisional de '.$id.'; verificar identidad y especie en campo.',
                            'edit_method'=>'split_line','master_revision'=>1,
                            'master_training_approved'=>false,
                            'master_split_parent_uuid'=>$id,
                            'master_split_uuid'=>$splitUuid,
                            'master_split_requires_validation'=>true,
                            'master_parent_field_tree_id_unverified'=>(string)($properties['field_tree_id']??''),
                        ],
                    ];
                    DB::table('sigmad_master_annotation_heads')->insert([
                        'analysis_uuid'=>$analysisUuid,'annotation_uuid'=>$cid,'revision_no'=>1,
                        'base_sha256'=>$sha,'feature_json'=>$this->json($child),
                        'created_by'=>$actor,'updated_by'=>$actor,'created_at'=>$now,'updated_at'=>$now,
                    ]);
                    $this->writeVersion($analysisUuid,$cid,$child,1,$sha,'split_child',$reason,$actor);
                    $children[]=$child;
                }
                DB::table('sigmad_master_split_events')->insert([
                    'split_uuid'=>$splitUuid,'analysis_uuid'=>$analysisUuid,
                    'parent_annotation_uuid'=>$id,
                    'first_child_uuid'=>$childIds[0],'second_child_uuid'=>$childIds[1],
                    'parent_revision_before'=>$revision,'parent_revision_after'=>$revision+1,
                    'base_sha256'=>$sha,'cut_native'=>$this->json($cut),
                    'parent_area_m2'=>round($proposal['parent_area_m2'],4),
                    'first_child_area_m2'=>round($proposal['child_areas_m2'][0],4),
                    'second_child_area_m2'=>round($proposal['child_areas_m2'][1],4),
                    'reason'=>$reason,'actor_id'=>$actor,'created_at'=>$now,
                ]);
                return [
                    'ok'=>true,'split_uuid'=>$splitUuid,'parent'=>$parent,'children'=>$children,
                    'parent_area_m2'=>$proposal['parent_area_m2'],
                    'child_areas_m2'=>$proposal['child_areas_m2'],
                    'relative_area_error'=>$proposal['relative_area_error'],
                    'training_eligible'=>false,
                    'message'=>'División guardada como propuesta. Las hijas necesitan verificación independiente.',
                ];
            }, 3);
        } catch(QueryException $e) {
            if(in_array((string)$e->getCode(),['23000','23505'],true)) {
                abort(409,'Esta división ya fue registrada desde otra sesión. Recarga SIGMAD.');
            }
            throw $e;
        }
        return response()->json($result)->header('Cache-Control','private, no-store');
    }

    public function history(Request $request, string $analysisUuid)
    {
        [$file] = $this->base($request, $analysisUuid);
        $input = $request->validate(['annotation_uuid' => ['required', 'string', 'max:128']]);
        $id = $input['annotation_uuid'];
        $head = DB::table('sigmad_master_annotation_heads')
            ->where('analysis_uuid', $analysisUuid)->where('annotation_uuid', $id)->first();
        abort_unless($head || $this->baseFeature($file, $id), 404);
        $rows = DB::table('sigmad_master_annotation_versions')
            ->where('analysis_uuid', $analysisUuid)->where('annotation_uuid', $id)
            ->orderByDesc('revision_no')->limit(40)
            ->get(['revision_no', 'operation', 'reason', 'actor_id', 'created_at']);
        return response()->json(['annotation_uuid' => $id,
            'current_revision' => $head ? (int) $head->revision_no : 0,
            'versions' => $rows,
            'base_available' => (bool) $this->baseFeature($file, $id),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function restore(Request $request, string $analysisUuid)
    {
        [$file, $manifest] = $this->base($request, $analysisUuid);
        $input = $request->validate([
            'annotation_uuid' => ['required', 'string', 'max:128'],
            'expected_revision' => ['required', 'integer', 'min:1'],
            'target_revision' => ['required', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'min:8', 'max:1000'],
            'base_sha256' => ['required', 'string', 'size:64'],
        ]);
        abort_unless(hash_equals((string) $manifest['candidate_sha256'], $input['base_sha256']), 409);
        $id = $input['annotation_uuid'];
        $baseFeature = $this->baseFeature($file, $id);
        $reason = trim($input['reason']);
        if (mb_strlen($reason) < 8) throw ValidationException::withMessages(['reason' => 'Motivo insuficiente.']);
        $actor = $request->user()?->getKey();
        $result = DB::transaction(function () use ($analysisUuid, $id, $input, $baseFeature,
                $manifest, $reason, $actor) {
            $head = DB::table('sigmad_master_annotation_heads')
                ->where('analysis_uuid', $analysisUuid)->where('annotation_uuid', $id)
                ->lockForUpdate()->first();
            abort_unless($head, 404);
            abort_unless(hash_equals((string) $manifest['candidate_sha256'], (string) $head->base_sha256),
                409, 'Historial incompatible con esta capa base.');
            abort_if(DB::table('sigmad_master_split_events')
                ->where('analysis_uuid',$analysisUuid)
                ->where('parent_annotation_uuid',$id)->exists(),409,
                'La máscara padre fue dividida. No restaures el padre sin revertir primero la relación padre-hijas.');
            $now = (int) $head->revision_no;
            abort_unless($now === (int) $input['expected_revision'], 409, 'La copa cambió mientras restaurabas.');
            $target = (int) $input['target_revision'];
            abort_unless($target < $now, 422, 'Selecciona una versión anterior.');
            if ($target === 0) {
                abort_unless($baseFeature !== null, 422, 'Una copa nueva no tiene versión base V67.');
                $restored = $baseFeature;
            } else {
                $row = DB::table('sigmad_master_annotation_versions')
                    ->where('analysis_uuid', $analysisUuid)->where('annotation_uuid', $id)
                    ->where('revision_no', $target)->first();
                abort_unless($row, 404);
                $restored = json_decode($row->feature_json, true, 512, JSON_THROW_ON_ERROR);
            }
            $restored['properties']['annotation_uuid'] = $id;
            $restored['properties']['master_training_approved'] = false;
            $restored['properties']['master_revision'] = $now + 1;
            DB::table('sigmad_master_annotation_heads')->where('id', $head->id)->update([
                'revision_no' => $now + 1,
                'feature_json' => $this->json($restored),
                'updated_by' => $actor, 'updated_at' => now(),
            ]);
            $this->writeVersion($analysisUuid, $id, $restored, $now + 1,
                $manifest['candidate_sha256'], 'restore_v' . $target, $reason, $actor);
            return ['revision_no' => $now + 1, 'feature' => $restored];
        }, 3);
        $result['feature_sha256'] = hash('sha256', $this->json($result['feature']));
        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }
}
