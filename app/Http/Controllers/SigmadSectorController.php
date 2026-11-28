<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\FieldMission;
use App\Support\Sigmad\ReviewSectorContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Estados de inspección humana; nunca certifica cobertura de entrenamiento. */
final class SigmadSectorController extends Controller
{
    public function index(Request $request, FieldMission $mission, ReviewSectorContext $ctx)
    {
        $ctx->guard($request, $mission);
        $grid = $ctx->grid($mission);
        $ctx->assertGridUnchanged($mission, $grid);
        $latest = $ctx->latest($mission);
        $version = $latest ? (int)$latest->revision_no : 0;
        $originalHash = $ctx->originalHash($mission);
        $rows = DB::table('sigmad_review_sectors')->where('mission_uuid', $mission->uuid)->get()->keyBy('sector_id');
        $items = [];
        for ($r = 0; $r < $grid['rows']; $r++) {
            for ($c = 0; $c < $grid['columns']; $c++) {
                $s = ReviewSectorContext::sectorAt($grid, $r, $c);
                $stored = $rows->get($s['id']);
                $status = $stored ? (string)$stored->status : 'pending';
                if ($stored && $status === 'inspected' && ((int)$stored->review_revision !== $version
                    || !hash_equals((string)$stored->source_sha256, $originalHash)
                    || ($latest && !hash_equals((string)$latest->source_sha256, $originalHash)))) {
                    $status = 'stale'; // Una revisión posterior invalida la declaración de cobertura.
                }
                $items[] = array_merge($s, [
                    'status' => $status,
                    'inspection_revision' => $stored?->review_revision,
                    'inspection_note' => $stored?->inspection_note,
                    'inspected_at' => $stored?->inspected_at,
                    'coverage_certified' => false,
                ]);
            }
        }
        return response()->json([
            'schema' => 'sigmad-sectors-v0112-v1', 'grid' => $grid,
            'mission_uuid' => $mission->uuid, 'current_revision' => $version,
            'source_sha256' => $originalHash,
            'sectors' => $items,
            'coverage_certified' => false, 'training_eligible' => false,
            'scope_note' => 'Cobertura declarada únicamente para esta misión; no se cuentan copas visibles omitidas.',
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request, FieldMission $mission, string $sectorId, ReviewSectorContext $ctx)
    {
        $ctx->guard($request, $mission);
        $v = $request->validate([
            'action' => ['required', 'in:start,inspect,reopen'],
            'expected_revision' => ['required', 'integer', 'min:0'],
            'source_sha256' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'grid_sha256' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/'],
            'note' => ['nullable', 'string', 'max:1000'],
            'checklist' => ['nullable', 'array'],
            'checklist.crowns_examined' => ['nullable', 'boolean'],
            'checklist.omissions_searched' => ['nullable', 'boolean'],
            'checklist.conflicts_reviewed' => ['nullable', 'boolean'],
            'checklist.uncertainty_documented' => ['nullable', 'boolean'],
        ]);
        $grid = $ctx->grid($mission);
        $sector = ReviewSectorContext::parseSector($grid, $sectorId);
        abort_unless(hash_equals($grid['grid_sha256'], $v['grid_sha256']), 409, 'Cuadrícula desactualizada.');
        $ctx->assertGridUnchanged($mission, $grid);
        if ($v['action'] === 'inspect') {
            abort_unless(mb_strlen(trim((string)($v['note'] ?? ''))) >= 12, 422,
                'Documenta brevemente cómo inspeccionaste el sector (mínimo 12 caracteres).');
            foreach (['crowns_examined', 'omissions_searched', 'conflicts_reviewed', 'uncertainty_documented'] as $key) {
                abort_unless(($v['checklist'][$key] ?? false) === true, 422,
                    'Para declarar inspección se deben confirmar todos los controles: '.$key);
            }
        }
        $actor = $ctx->actor($request);
        $result = DB::transaction(function () use ($ctx, $mission, $v, $grid, $sector, $sectorId, $actor) {
            $locked = FieldMission::query()->whereKey($mission->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'active', 409);
            if ($v['action'] === 'inspect') {
                $ctx->ensureSnapshot($locked, (int)$v['expected_revision'], $v['source_sha256']);
            } else {
                abort_unless(hash_equals($ctx->originalHash($locked), $v['source_sha256']), 409,
                    'El origen IA cambió. Recarga SIGMAD.');
                $current = $ctx->latest($locked);
                abort_unless((int)($current?->revision_no ?? 0) === (int)$v['expected_revision'],
                    409, 'La revisión cambió. Recarga SIGMAD.');
            }
            $ctx->assertGridUnchanged($locked, $grid);
            $existing = DB::table('sigmad_review_sectors')->where('mission_uuid', $locked->uuid)
                ->where('sector_id', $sectorId)->lockForUpdate()->first();
            if ($v['action'] === 'reopen') {
                abort_unless($existing !== null, 409, 'El sector todavía no tiene inspecciones registradas.');
            }
            $status = $v['action'] === 'inspect' ? 'inspected' : 'in_progress';
            $now = now();
            $record = [
                'analysis_uuid' => $ctx->analysisUuid($locked),
                'grid_sha256' => $grid['grid_sha256'], 'status' => $status,
                'review_revision' => (int)$v['expected_revision'], 'source_sha256' => $v['source_sha256'],
                'inspection_note' => $v['action'] === 'inspect' ? trim((string)$v['note']) : null,
                'checklist_json' => $v['action'] === 'inspect' ? json_encode($v['checklist'], JSON_THROW_ON_ERROR) : null,
                'inspected_at' => $v['action'] === 'inspect' ? $now : null,
                'updated_by' => $actor, 'updated_at' => $now,
            ];
            if ($existing) {
                DB::table('sigmad_review_sectors')->where('id', $existing->id)->update($record);
            } else {
                DB::table('sigmad_review_sectors')->insert(array_merge($record,
                    ['mission_uuid' => $locked->uuid, 'sector_id' => $sectorId,
                     'created_at' => $now, 'created_by' => $actor]));
            }
            DB::table('sigmad_sector_events')->insert([
                'mission_uuid' => $locked->uuid, 'analysis_uuid' => $ctx->analysisUuid($locked),
                'sector_id' => $sectorId, 'event_type' => $v['action'],
                'review_revision' => (int)$v['expected_revision'],
                'source_sha256' => $v['source_sha256'], 'grid_sha256' => $grid['grid_sha256'],
                'event_json' => json_encode([
                    'bounds_utm' => $sector['bounds'], 'note' => $v['note'] ?? null,
                    'checklist' => $v['action'] === 'inspect' ? $v['checklist'] : null,
                    'coverage_certified' => false,
                ], JSON_THROW_ON_ERROR),
                'actor_id' => $actor, 'created_at' => $now,
            ]);
            return ['sector_id' => $sectorId, 'status' => $status,
                'inspection_revision' => (int)$v['expected_revision'],
                'coverage_certified' => false, 'training_eligible' => false];
        });
        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }
}
