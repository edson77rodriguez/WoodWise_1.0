<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AnalysisJob;
use App\Models\Mosaic;
use App\Services\ForestVision\ForestVisionAnalysisService;
use App\Services\ForestVision\ForestVisionClient;
use App\Services\ForestVision\ForestVisionManifestService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class ForestVisionController extends Controller
{
    public function index(Request $request)
    {
        $owner = (int) $request->user()->id;
        $mosaics = Mosaic::query()->with('project')->where('status', 'ready')
            ->whereHas('project', fn ($q) => $q->where('user_id', $owner))
            ->orderByDesc('id')->get();
        $jobsQuery = AnalysisJob::query()->with('mosaic.project')->where('analysis_type', ForestVisionAnalysisService::TYPE)
            ->where('parameters->pipeline_version', ForestVisionAnalysisService::VERSION)
            ->whereHas('mosaic.project', fn ($q) => $q->where('user_id', $owner));
        $counts = (clone $jobsQuery)->reorder()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $jobs = $jobsQuery->orderByDesc('id')->paginate(12);
        // Keep the cross-version safety lock; distinguish its source for presentation only.
        $activeJobs = AnalysisJob::query()->whereIn('mosaic_id', $mosaics->pluck('id'))
            ->whereIn('status', ['queued', 'processing'])
            ->orderByDesc('id')->get(['id','mosaic_id','analysis_type','status','parameters']);
        $activeMosaicIds = $activeJobs->pluck('mosaic_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $activeByMosaic = $activeJobs->groupBy('mosaic_id')->map(fn ($rows) => $rows->map(fn ($job) => [
            'id' => $job->id,
            'version' => data_get($job->parameters, 'pipeline_version'),
            'current' => $job->analysis_type === ForestVisionAnalysisService::TYPE
                && data_get($job->parameters, 'pipeline_version') === ForestVisionAnalysisService::VERSION,
            'status' => $job->status,
        ])->values()->all());
        $probe = $request->session()->get('forest_vision_probe');
        // An old diagnostic is not proof of current availability. Never store the raw response or secrets.
        if (!is_array($probe) || ($probe['owner'] ?? null) !== $owner || ($probe['checked'] ?? 0) < time() - 120) $probe = null;
        $configured = filled(config('forest_vision.url')) && filled(config('forest_vision.key'));
        $enabled = config('forest_vision_web.allow_real_jobs') === true;
        return view('forest-vision.index', compact('mosaics','jobs','counts','activeMosaicIds','activeByMosaic','probe','configured','enabled'));
    }

    public function preview(Request $request, string $mosaicUuid)
    {
        $mosaic = Mosaic::query()->with('project')->where('uuid', $mosaicUuid)
            ->where('status', 'ready')
            ->whereHas('project', fn ($q) => $q->where('user_id', (int) $request->user()->id))
            ->firstOrFail();
        $key = (string) $mosaic->preview_object_key;
        $prefix = "projects/{$mosaic->project->uuid}/mosaics/{$mosaic->uuid}/";
        abort_unless(str_starts_with($key, $prefix)
            && !preg_match('~(?:^|/)\.{1,2}(?:/|$)|[\x00-\x1f]~', $key) && !str_contains($key, chr(92))
            && preg_match('~\.(?:png|jpe?g|webp)$~i', $key), 404);
        try {
            $url = Storage::disk('r2')->temporaryUrl($key, now()->addMinutes(5));
        } catch (Throwable $e) {
            $this->logFailure('preview', $e);
            abort(404);
        }
        return redirect()->away($url, 302, ['Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer']);
    }

    public function connection(Request $request, ForestVisionClient $client)
    {
        $probe = ['owner'=>(int) $request->user()->id, 'checked'=>time(), 'ok'=>false];
        try {
            $health = $client->health();
            $cap = $client->capabilities();
            $probe += ['runtime'=>Str::limit($cap['runtime_version'], 100), 'release'=>Str::limit($cap['release_id'], 150),
                'vision'=>in_array('VISION_ONLY', $cap['available_modes'], true),
                'external'=>($cap['external_jobs_enabled'] ?? null) === true,
                'field'=>($cap['independent_field_validation'] ?? null) === true,
                'production'=>($cap['production_ready'] ?? null) === true,
                'queued'=>is_int($cap['queued_jobs'] ?? null) ? $cap['queued_jobs'] : null,
                'parallel'=>is_int($cap['maximum_parallel_jobs'] ?? null) ? $cap['maximum_parallel_jobs'] : null];
            $probe['features'] = [];
            foreach (['maskrcnn_dominant','yolo_support','multiscale','dino_visual_audit','forest_units','species_intelligence','geospatial_export','sam','forest_regression'] as $name) {
                $probe['features'][$name] = is_bool($cap['features'][$name] ?? null) ? $cap['features'][$name] : null;
            }
            $probe['ok'] = true;
        } catch (Throwable $e) {
            $this->logFailure('connection', $e);
        }
        $request->session()->put('forest_vision_probe', $probe);
        return redirect()->route('forest-vision.index');
    }

    public function start(Request $request, string $mosaicUuid, ForestVisionAnalysisService $service)
    {
        $owner = (int) $request->user()->id;
        $mosaic = Mosaic::query()->where('uuid', $mosaicUuid)->whereHas('project', fn ($q) => $q->where('user_id', $owner))->firstOrFail();
        abort_unless(config('forest_vision_web.allow_real_jobs') === true, 403, 'Las solicitudes reales están deshabilitadas.');
        $request->validate(['confirm' => 'accepted']);
        try {
            $job = $service->start($mosaic, $owner);
            $message = match (data_get($job->parameters,'submission_state')) {
                'accepted' => 'Solicitud aceptada. Consulta su estado en el historial.',
                'rejected' => 'El motor rechazó la solicitud. Consulta el historial.',
                default => 'Recepción no confirmada. No vuelvas a enviar; se requiere reconciliación.',
            };
            return redirect()->route('forest-vision.index')->with('fv_message', $message);
        } catch (Throwable $e) {
            $this->logFailure('start', $e);
            return redirect()->route('forest-vision.index')->with('fv_error','No se pudo confirmar el inicio. Revisa el historial antes de volver a intentar.');
        }
    }

    public function refresh(Request $request, string $analysisUuid, ForestVisionAnalysisService $service)
    {
        $job = $this->ownedJob($request, $analysisUuid);
        abort_unless(config('forest_vision_web.allow_real_jobs') === true, 403);
        try {
            $service->refresh($job, (int) $request->user()->id);
            return redirect()->route('forest-vision.index')->with('fv_message','Estado consultado.');
        } catch (Throwable $e) {
            $this->logFailure('refresh', $e);
            return redirect()->route('forest-vision.index')->with('fv_error','No se pudo actualizar el estado. Una desconexión no significa que el análisis haya fallado.');
        }
    }

    public function import(Request $request, string $analysisUuid, ForestVisionManifestService $service)
    {
        $job = $this->ownedJob($request, $analysisUuid);
        abort_unless(config('forest_vision_web.allow_real_jobs') === true, 403);
        try {
            $service->import($job, (int) $request->user()->id);
            return redirect()->route('forest-vision.index')->with('fv_message','Inventario verificado y registrado.');
        } catch (Throwable $e) {
            $this->logFailure('import', $e);
            return redirect()->route('forest-vision.index')->with('fv_error','No se pudo verificar el inventario. No se publicaron resultados nuevos.');
        }
    }

    private function ownedJob(Request $request, string $uuid): AnalysisJob
    {
        return AnalysisJob::query()->where('uuid', $uuid)->where('analysis_type', ForestVisionAnalysisService::TYPE)
            ->where('parameters->pipeline_version', ForestVisionAnalysisService::VERSION)
            ->whereHas('mosaic.project', fn ($q) => $q->where('user_id', (int) $request->user()->id))->firstOrFail();
    }

    private function logFailure(string $action, Throwable $e): void
    {
        // No raw response, token, object_key, exception message or trace.
        Log::warning('Forest Vision web: operación no confirmada', ['action'=>$action,'exception_class'=>get_class($e)]);
    }
}
