<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AnalysisJob;
use App\Models\AnalysisArtifact;
use App\Services\ForestVision\ForestVisionAnalysisService;
use App\Services\ForestVision\ForestVisionGeoJsonReader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Throwable;

/** 09F.1: read-only, owner-scoped explorer for verified Forest Vision inventories. */
final class ForestVisionExplorerController extends Controller
{
    private const FILES = [
        'inventory.geojson' => ['geojson', 'application/geo+json', 134217728],
        'inventory.csv' => ['csv', 'text/csv', 268435456],
        'inventory_metric.json' => ['inventory_metric', 'application/json', 268435456],
        'regression_candidates.csv' => ['regression_candidates', 'text/csv', 268435456],
        'manifest.json' => ['manifest', 'application/json', 2097152],
    ];
    private const PROPS = ['operational_id','unit_type','species','species_visual_candidate','species_status','species_classification_eligible','species_score','species_logistic_score','species_logistic_max_score','species_score_logistic','species_confidence','area_m2','crown_area_m2','diameter_equivalent_m','eq_crown_d_m','perimeter_m','crown_perimeter_m','feret_max_m','feret_min_m','circularity','solidity','elongation','geometry_parts','geometry_holes','representative_count','possible_incomplete','unresolved_spatial_conflict','visual_warning','risk_reasons','individual_regression_precheck','regression_eligible','field_validated','tree_existence_verified','confidence_calibrated','dap_cm','height_m','basal_area_m2','volume_m3','biomass_kg','carbon_kg'];

    private function owned(Request $request, string $uuid): AnalysisJob
    {
        $job = AnalysisJob::query()->with('mosaic.project')
            ->where('uuid', $uuid)->where('analysis_type', ForestVisionAnalysisService::TYPE)
            ->where('parameters->pipeline_version', ForestVisionAnalysisService::VERSION)
            ->where('status', 'completed')->where('parameters->import_state', 'verified')
            ->whereHas('mosaic.project', fn ($q) => $q->where('user_id', (int) $request->user()->id))->firstOrFail();
        $remote = (string) $job->forest_vision_remote_job_id;
        abort_unless(preg_match('/\A[a-f0-9]{32}\z/i', $remote) === 1, 409, 'Identidad remota no compatible.');
        $prefix = "projects/{$job->mosaic->project->uuid}/mosaics/{$job->mosaic->uuid}/analyses/{$remote}/sigmad-v31/";
        abort_unless($job->result_prefix === $prefix, 409, 'Prefijo de inventario inconsistente.');
        return $job;
    }

    private function artifact(AnalysisJob $job, string $filename): AnalysisArtifact
    {
        abort_unless(isset(self::FILES[$filename]), 404);
        [$type, , $limit] = self::FILES[$filename];
        $rows = $job->artifacts()->where('type', $type)->where('filename', $filename)->limit(2)->get();
        abort_unless($rows->count() === 1, 409, 'Artefacto no disponible o duplicado.');
        $a = $rows->first();
        abort_unless($a->object_key === $job->result_prefix.$filename
            && data_get($a->metadata, 'verified') === true
            && data_get($a->metadata, 'remote_job_id') === $job->forest_vision_remote_job_id
            && data_get($a->metadata, 'pipeline_version') === ForestVisionAnalysisService::VERSION
            && preg_match('/\A[0-9a-f]{64}\z/i', (string) $a->checksum_sha256) === 1
            && (int) $a->size_bytes > 0 && (int) $a->size_bytes <= $limit, 409, 'Artefacto no verificable.');
        return $a;
    }

    /** Verify the exact bytes that will be served, using temporary disk and bounded PHP memory. */
    private function verifiedFile(AnalysisArtifact $a)
    {
        $temp = null; $source = null;
        try {
            $temp = tmpfile();
            if (!is_resource($temp)) throw new \RuntimeException('temporary file');
            $source = Storage::disk('r2')->readStream($a->object_key);
            if (!is_resource($source)) throw new \RuntimeException('source');
            $hash = hash_init('sha256'); $total = 0; $expected = (int) $a->size_bytes;
            while (!feof($source)) {
                $chunk = fread($source, 1048576);
                if ($chunk === false || ($chunk === '' && !feof($source))) throw new \RuntimeException('read');
                $n = strlen($chunk); $total += $n;
                if ($total > $expected || ($n && fwrite($temp, $chunk) !== $n)) throw new \RuntimeException('size/write');
                hash_update($hash, $chunk);
            }
            if ($total !== $expected || !hash_equals(strtolower((string) $a->checksum_sha256), hash_final($hash)) || !rewind($temp)) throw new \RuntimeException('integrity');
            return $temp;
        } catch (Throwable $e) {
            if (is_resource($temp)) fclose($temp);
            Log::warning('Forest Vision explorer: lectura no verificada', ['exception_class'=>get_class($e)]);
            abort(502, 'No fue posible verificar el archivo de inventario.');
        } finally {
            if (is_resource($source)) fclose($source);
        }
    }

    public function show(Request $request, string $analysisUuid)
    {
        $job = $this->owned($request, $analysisUuid); $mosaic = $job->mosaic;
        $this->artifact($job, 'inventory.geojson');
        $crs = (string) $mosaic->crs;
        abort_unless(preg_match('/\AEPSG:32[67](0[1-9]|[1-5][0-9]|60)\z/', $crs) === 1, 422, 'CRS UTM no compatible con esta versión del visor.');
        $bounds = $mosaic->bounds; $extent = [];
        foreach (['left','bottom','right','top'] as $k) {
            $value = $bounds[$k] ?? null;
            abort_unless(is_numeric($value) && is_finite((float) $value), 422, 'Extensión no válida.');
            $extent[] = (float) $value;
        }
        abort_unless($extent[0] < $extent[2] && $extent[1] < $extent[3], 422);
        $count = data_get($job->summary, 'forest_units');
        abort_unless(is_int($count) && $count >= 0, 409, 'Resumen no compatible.');
        $mapConfig = ['crs'=>$crs, 'extent'=>$extent, 'count'=>$count,
            'features'=>route('forest-vision.features', $job->uuid), 'cog'=>route('forest-vision.cog', $job->uuid),
            'preview'=>filled($mosaic->preview_object_key) && $mosaic->status === 'ready' ? route('forest-vision.preview', $mosaic->uuid) : null];
        return response()->view('forest-vision.explorer', compact('job','mosaic','mapConfig'), 200,
            ['Cache-Control'=>'private, no-store','Referrer-Policy'=>'no-referrer']);
    }

    public function features(Request $request, string $analysisUuid)
    {
        $job = $this->owned($request, $analysisUuid);
        $a = $this->artifact($job, 'inventory.geojson');
        $expected = data_get($job->summary, 'forest_units');
        abort_unless(is_int($expected) && $expected >= 0, 409);
        $temp = $this->verifiedFile($a);
        // Map-only transport. The original GeoJSON is preserved and available separately.
        // A final marker lets the browser detect interrupted/incomplete responses.
        return response()->stream(function () use ($temp, $expected) {
            try {
                $keys = array_fill_keys(self::PROPS, true); $ids = [];
                $seen = (new ForestVisionGeoJsonReader($temp))->eachFeature(function (array $f) use ($keys, &$ids, $expected) {
                    $p = $f['properties'] ?? null; $g = $f['geometry'] ?? null;
                    $id = is_array($p) ? ($p['operational_id'] ?? null) : null;
                    if ((!is_int($id) && !is_string($id)) || (string) $id === '' || isset($ids[(string)$id]) || count($ids) >= $expected
                        || !is_array($g) || !in_array($g['type'] ?? null, ['Polygon','MultiPolygon'], true)) throw new \RuntimeException('feature');
                    $ids[(string)$id] = true;
                    echo json_encode(['kind'=>'feature','feature'=>['type'=>'Feature','geometry'=>$g,'properties'=>array_intersect_key($p, $keys)]], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)."\n";
                    if (count($ids) % 12 === 0) flush();
                });
                if ($seen !== $expected) throw new \RuntimeException('count');
                echo json_encode(['kind'=>'complete','count'=>$seen], JSON_THROW_ON_ERROR)."\n";
                flush();
            } catch (Throwable $e) {
                Log::warning('Forest Vision explorer: flujo incompleto', ['exception_class'=>get_class($e)]);
                echo "{\"kind\":\"error\"}\n";
            } finally { fclose($temp); }
        }, 200, ['Content-Type'=>'application/x-ndjson; charset=UTF-8','Cache-Control'=>'private, no-store','X-Accel-Buffering'=>'no','X-Content-Type-Options'=>'nosniff']);
    }

    public function cog(Request $request, string $analysisUuid)
    {
        $job = $this->owned($request, $analysisUuid); $m = $job->mosaic;
        $c = data_get($m->metadata, 'web_cog');
        $prefix = "projects/{$m->project->uuid}/mosaics/{$m->uuid}/web/";
        $key = is_array($c) ? ($c['object_key'] ?? '') : '';
        abort_unless(is_array($c) && ($c['status'] ?? null) === 'ready' && ($c['verified'] ?? null) === true
            && ($c['source_object_key'] ?? null) === $m->object_key
            && preg_match('/\A[0-9a-f]{64}\z/i', (string) ($c['source_sha256'] ?? '')) === 1
            && filled($m->checksum_sha256) && hash_equals(strtolower((string) $m->checksum_sha256), strtolower((string) $c['source_sha256']))
            && (int) ($c['source_size_bytes'] ?? 0) === (int) $m->size_bytes
            && ($c['crs'] ?? null) === $m->crs && (int) ($c['width'] ?? 0) === (int) $m->width && (int) ($c['height'] ?? 0) === (int) $m->height
            && is_string($key) && str_starts_with($key, $prefix) && preg_match('/\Aorthomosaic_web_[A-Za-z0-9_-]+\.cog\.tif\z/', substr($key, strlen($prefix))) === 1
            && (int) ($c['size_bytes'] ?? 0) > 0, 404, 'COG verificado no disponible.');
        foreach (['left','bottom','right','top'] as $k) {
            $v = $c['bounds'][$k] ?? null; $b = $m->bounds[$k] ?? null;
            abort_unless(is_numeric($v) && is_numeric($b) && abs((float)$v - (float)$b) <= 0.0001, 409, 'Extensión COG inconsistente.');
        }
        try {
            $disk = Storage::disk('r2');
            if ($disk->size($key) !== (int) $c['size_bytes']) throw new \RuntimeException('size');
            $expires = now()->addMinutes(30);
            $url = $disk->temporaryUrl($key, $expires);
            return response()->json(['url'=>$url,'expires_at'=>$expires->toIso8601String()], 200, ['Cache-Control'=>'private, no-store','Referrer-Policy'=>'no-referrer']);
        } catch (Throwable $e) {
            Log::warning('Forest Vision explorer: COG no disponible', ['exception_class'=>get_class($e)]);
            abort(502, 'No fue posible abrir el COG.');
        }
    }

    public function download(Request $request, string $analysisUuid, string $filename)
    {
        $job = $this->owned($request, $analysisUuid);
        $a = $this->artifact($job, $filename); $temp = $this->verifiedFile($a);
        return response()->streamDownload(function () use ($temp) {
            try { fpassthru($temp); } finally { fclose($temp); }
        }, $filename, ['Content-Type'=>self::FILES[$filename][1], 'Content-Length'=>(string) $a->size_bytes, 'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }
}
