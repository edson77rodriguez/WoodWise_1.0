<?php

declare(strict_types=1);

namespace App\Support\Sigmad;

use App\Models\FieldMission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * SIGMAD V0.11.2. Contexto de lectura no destructivo.
 * La cuadrícula es de inspección, NO equivale a teselas train/val/test.
 */
final class ReviewSectorContext
{
    public const CELL_M = 25.0;

    public function guard(Request $request, FieldMission $mission): void
    {
        abort_unless(
            $request->user()?->loadMissing('persona.rol')->persona?->rol?->nom_rol === 'Administrador',
            403,
            'El gestor de sectores está restringido al Administrador.'
        );
        abort_unless($mission->status === 'active', 404);
    }

    public function analysisUuid(FieldMission $mission): string
    {
        $uuid = (string) ($mission->analysis_uuid ?: $mission->analysisJob?->uuid ?: '');
        abort_unless((bool) preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $uuid), 422,
            'La misión no tiene un UUID de análisis válido.');
        return $uuid;
    }

    public function originalHash(FieldMission $mission): string
    {
        $source = $mission->geojson;
        if (is_string($source)) $source = json_decode($source, true);
        abort_unless(is_array($source) && ($source['type'] ?? null) === 'FeatureCollection'
            && is_array($source['features'] ?? null), 422, 'GeoJSON IA original inválido.');
        // Debe coincidir con SigmadReviewController::sourceHash().
        return hash('sha256', json_encode($source,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    public function latest(FieldMission $mission): ?object
    {
        return DB::table('sigmad_review_revisions')
            ->where('field_mission_id', $mission->id)->orderByDesc('revision_no')->first();
    }

    public function ensureSnapshot(FieldMission $mission, int $revision, string $hash): object
    {
        $actual = $this->originalHash($mission);
        abort_unless(hash_equals($actual, $hash), 409, 'La predicción IA de origen cambió. Recarga SIGMAD.');
        $latest = $this->latest($mission);
        abort_unless($latest && (int)$latest->revision_no === $revision && $revision > 0,
            409, 'Guarda primero una revisión actualizada de máscaras en SIGMAD.');
        abort_unless(hash_equals((string)$latest->source_sha256, $actual), 409,
            'La revisión guardada corresponde a una predicción de origen diferente.');
        return $latest;
    }

    public function grid(FieldMission $mission): array
    {
        $uuid = $this->analysisUuid($mission);
        $file = storage_path('app/sigmad_master_hd/'.$uuid.'/manifest.json');
        abort_unless(is_file($file), 404, 'No existe el manifiesto HD de este análisis.');
        $raw = file_get_contents($file);
        $manifest = is_string($raw) ? json_decode($raw, true) : null;
        abort_unless(is_array($manifest) && ($manifest['schema'] ?? '') === 'sigmad-master-utm-v1'
            && ($manifest['analysis_uuid'] ?? '') === $uuid
            && ($manifest['crs'] ?? '') === (string)$mission->crs
            && is_array($manifest['extent'] ?? null) && count($manifest['extent']) === 4,
            422, 'El manifiesto HD no corresponde a la misión.');
        $extent = array_map('floatval', $manifest['extent']);
        abort_unless(count($extent) === 4 && !array_filter($extent, fn ($v) => !is_finite($v))
            && $extent[0] < $extent[2] && $extent[1] < $extent[3], 422,
            'Extensión HD inválida.');
        $columns = (int) ceil(($extent[2] - $extent[0]) / self::CELL_M);
        $rows = (int) ceil(($extent[3] - $extent[1]) / self::CELL_M);
        abort_unless($columns >= 1 && $rows >= 1 && $columns <= 999 && $rows <= 999
            && $columns * $rows <= 600, 422,
            'Extensión demasiado grande para el gestor piloto (máximo 600 sectores).');
        $identity = [
            'schema' => 'sigmad-utm-inspection-grid-v1', 'analysis_uuid' => $uuid,
            'crs' => $manifest['crs'], 'extent' => $extent, 'cell_m' => self::CELL_M,
        ];
        $hash = hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR));
        return array_merge($identity, ['grid_sha256' => $hash, 'rows' => $rows, 'columns' => $columns]);
    }

    /** @return array{id:string,row:int,col:int,bounds:array} */
    public static function sectorAt(array $grid, int $row, int $col): array
    {
        if ($row < 0 || $row >= $grid['rows'] || $col < 0 || $col >= $grid['columns']) {
            throw new \InvalidArgumentException('Sector fuera de cuadrícula.');
        }
        [$minX, $minY, $maxX, $maxY] = $grid['extent'];
        $x1 = $minX + $col * self::CELL_M;
        $x2 = min($maxX, $x1 + self::CELL_M);
        $y2 = $maxY - $row * self::CELL_M;
        $y1 = max($minY, $y2 - self::CELL_M);
        return ['id' => sprintf('S-R%03d-C%03d', $row, $col), 'row' => $row, 'col' => $col,
            'bounds' => [$x1, $y1, $x2, $y2]];
    }

    public static function parseSector(array $grid, string $id): array
    {
        if (!preg_match('/^S-R(\d{3})-C(\d{3})$/', $id, $parts)) {
            abort(404, 'Identificador de sector no válido.');
        }
        if ((int)$parts[1] >= $grid['rows'] || (int)$parts[2] >= $grid['columns']) {
            abort(404, 'Sector fuera del ortomosaico.');
        }
        return self::sectorAt($grid, (int)$parts[1], (int)$parts[2]);
    }

    public function assertGridUnchanged(FieldMission $mission, array $grid): void
    {
        $stale = DB::table('sigmad_review_sectors')->where('mission_uuid', $mission->uuid)
            ->where('grid_sha256', '<>', $grid['grid_sha256'])->exists();
        abort_if($stale, 409, 'La cuadrícula del análisis cambió: se requiere una reconciliación explícita.');
    }

    public function actor(Request $request): string
    {
        return substr((string) $request->user()->getAuthIdentifier(), 0, 64);
    }
}
