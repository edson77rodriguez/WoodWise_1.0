<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\FieldMission;
use App\Support\Sigmad\ReviewSectorContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Aprobaciones explícitas por geometría y versión. Eventos inmutables. */
final class SigmadApprovalController extends Controller
{
    private function geometryHash(array $geometry): string
    {
        return hash('sha256', json_encode($geometry,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private function feature(object $latest, string $id): ?array
    {
        $data = json_decode((string)$latest->geojson, true);
        if (!is_array($data) || ($data['type'] ?? '') !== 'FeatureCollection') return null;
        foreach (($data['features'] ?? []) as $f) {
            if (($f['properties']['annotation_uuid'] ?? null) === $id) return $f;
        }
        return null;
    }

    public function index(Request $request, FieldMission $mission, ReviewSectorContext $ctx)
    {
        $ctx->guard($request, $mission);
        $latest = $ctx->latest($mission);
        $revision = (int)($latest?->revision_no ?? 0);
        $events = DB::table('sigmad_annotation_approvals')
            ->where('mission_uuid', $mission->uuid)->where('review_revision', $revision)
            ->orderByDesc('id')->get();
        $byId = [];
        foreach ($events as $e) {
            if (!array_key_exists($e->annotation_uuid, $byId)) {
                $byId[$e->annotation_uuid] = [
                    'decision' => $e->decision, 'geometry_sha256' => $e->geometry_sha256,
                    'actor_id' => $e->actor_id, 'created_at' => $e->created_at,
                ];
            }
        }
        $current = [];
        if ($latest && hash_equals((string)$latest->source_sha256, $ctx->originalHash($mission))) {
            $data = json_decode((string)$latest->geojson, true);
            foreach (($data['features'] ?? []) as $f) {
                $id = $f['properties']['annotation_uuid'] ?? null;
                if (!is_string($id) || !isset($byId[$id])) continue;
                $event = $byId[$id];
                if ($event['decision'] !== 'approved') continue;
                if (!hash_equals($event['geometry_sha256'], $this->geometryHash($f['geometry']))) continue;
                $current[$id] = $event;
            }
        }
        return response()->json([
            'schema' => 'sigmad-annotation-approvals-v0112-v1',
            'mission_uuid' => $mission->uuid, 'current_revision' => $revision,
            'approved_current_revision' => count($current), 'approvals' => $current,
            'coverage_certified' => false, 'training_eligible' => false,
            'note' => 'Aprobar una máscara no certifica cobertura del sector ni habilita exportación a entrenamiento.',
        ])->header('Cache-Control', 'private, no-store');
    }

    public function decide(Request $request, FieldMission $mission, ReviewSectorContext $ctx)
    {
        $ctx->guard($request, $mission);
        $v = $request->validate([
            'action' => ['required', 'in:approve,revoke'],
            'annotation_uuid' => ['required', 'string', 'min:5', 'max:120'],
            'expected_revision' => ['required', 'integer', 'min:1'],
            'source_sha256' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'geometry_confirmed' => ['required_if:action,approve', 'boolean'],
            'species_confirmed' => ['required_if:action,approve', 'boolean'],
            'visibility_confirmed' => ['required_if:action,approve', 'boolean'],
            'boundary_confirmed' => ['required_if:action,approve', 'boolean'],
            'note' => ['required', 'string', 'min:12', 'max:1000'],
        ]);
        $actor = $ctx->actor($request);
        $result = DB::transaction(function () use ($mission, $v, $ctx, $actor) {
            $locked = FieldMission::query()->whereKey($mission->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'active', 409);
            $revision = (int)$v['expected_revision'];
            $snapshot = $ctx->ensureSnapshot($locked, $revision, $v['source_sha256']);
            $feature = $this->feature($snapshot, $v['annotation_uuid']);
            abort_unless($feature !== null && is_array($feature['geometry'] ?? null), 422,
                'La anotación no existe en la revisión guardada.');
            $properties = $feature['properties'] ?? [];
            $geometryHash = $this->geometryHash($feature['geometry']);
            $last = DB::table('sigmad_annotation_approvals')->where('mission_uuid', $locked->uuid)
                ->where('annotation_uuid', $v['annotation_uuid'])->where('review_revision', $revision)
                ->orderByDesc('id')->first();
            if ($v['action'] === 'approve') {
                foreach (['geometry_confirmed', 'species_confirmed', 'visibility_confirmed', 'boundary_confirmed'] as $flag) {
                    abort_unless(($v[$flag] ?? false) === true, 422, 'Confirmación obligatoria: '.$flag);
                }
                abort_unless(in_array(($properties['review_status'] ?? ''),
                    ['accepted', 'edited', 'added', 'split'], true), 422,
                    'Primero revisa y guarda el estado de la copa en el editor.');
                abort_unless(in_array(($properties['species'] ?? ''), ['PL', 'QR', 'O'], true), 422,
                    'Verifica la especie antes de aprobar (no se admite ND).');
                abort_unless(in_array(($properties['visibility'] ?? ''), ['F', 'M', 'D', 'MD'], true), 422,
                    'Clasifica la visibilidad antes de aprobar.');
                abort_unless(in_array(($properties['boundary_confidence'] ?? ''), ['alta', 'media', 'baja'], true), 422,
                    'Evalúa la confianza del contorno antes de aprobar.');
                abort_if($last && $last->decision === 'approved' &&
                    hash_equals((string)$last->geometry_sha256, $geometryHash), 409,
                    'Esta geometría ya tiene aprobación vigente.');
            } else {
                abort_unless($last && $last->decision === 'approved'
                    && hash_equals((string)$last->geometry_sha256, $geometryHash), 409,
                    'No hay una aprobación vigente que revocar.');
            }
            DB::table('sigmad_annotation_approvals')->insert([
                'mission_uuid' => $locked->uuid, 'analysis_uuid' => $ctx->analysisUuid($locked),
                'annotation_uuid' => $v['annotation_uuid'], 'review_revision' => $revision,
                'source_sha256' => $v['source_sha256'], 'geometry_sha256' => $geometryHash,
                'decision' => $v['action'] === 'approve' ? 'approved' : 'revoked',
                'species_label' => (string)($properties['species'] ?? 'ND'),
                'visibility' => (string)($properties['visibility'] ?? 'ND'),
                'boundary_confidence' => (string)($properties['boundary_confidence'] ?? 'ND'),
                'note' => trim($v['note']), 'actor_id' => $actor,
                'created_at' => now(),
            ]);
            return [
                'annotation_uuid' => $v['annotation_uuid'], 'review_revision' => $revision,
                'decision' => $v['action'] === 'approve' ? 'approved' : 'revoked',
                'geometry_sha256' => $geometryHash,
                'coverage_certified' => false, 'training_eligible' => false,
            ];
        });
        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }
}
