<?php

namespace App\Http\Controllers;

use App\Models\AnalysisJob;
use App\Models\Mosaic;
use App\Services\V09uAnalysisService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/** B07: administración UAV compartida, coherente con las rutas auth + role:Administrador. */
class V09uAnalysisController extends Controller
{
    /** Revalidación explícita: no confundir propietario con administrador autorizado. */
    private function requireAdministrator(Request $request): void
    {
        $user = $request->user();
        abort_unless($user && data_get($user, 'persona.rol.nom_rol') === 'Administrador', 403,
            'El procesamiento UAV requiere el rol Administrador.');
    }

    public function index(Request $request)
    {
        $this->requireAdministrator($request);
        $mosaics = Mosaic::query()->with('project')
            ->where('status', 'ready')
            ->whereHas('project')
            ->orderByDesc('id')->get();
        $jobs = AnalysisJob::query()->with('mosaic.project')
            ->where('analysis_type', 'wall_to_wall_tree_crown')
            ->where('parameters->pipeline_version', 'V0.9U')
            ->whereHas('mosaic.project')
            ->orderByDesc('id')->limit(20)->get();
        return view('analysis.v09u', compact('mosaics', 'jobs'));
    }

    public function start(Request $request, Mosaic $mosaic, V09uAnalysisService $service)
    {
        $this->requireAdministrator($request);
        $mosaic->loadMissing('project');
        abort_unless($mosaic->project, 404, 'El mosaico no tiene un proyecto disponible.');
        Log::info('SIGMAD V0.9U: solicitud de inicio o reanudación', [
            'actor_user_id' => $request->user()->id,
            'project_owner_id' => $mosaic->project->user_id,
            'mosaic_uuid' => $mosaic->uuid,
        ]);
        try {
            $job = $service->start($mosaic);
            return response()->json([
                'status' => $job->status, 'analysis_uuid' => $job->uuid,
                'status_url' => route('analysis.v09u.status', ['analysisUuid' => $job->uuid]),
            ], 202);
        } catch (Throwable $e) {
            Log::warning('SIGMAD V0.9U: inicio fallido/no confirmado', [
                'mosaic_uuid' => $mosaic->uuid, 'message' => $e->getMessage(),
            ]);
            return response()->json(['message' => $e->getMessage()], 409);
        }
    }

    public function status(Request $request, string $analysisUuid, V09uAnalysisService $service)
    {
        $this->requireAdministrator($request);
        $job = AnalysisJob::with('mosaic.project', 'artifacts')
            ->where('uuid', $analysisUuid)->firstOrFail();
        abort_unless($job->mosaic && $job->mosaic->project, 404, 'El análisis no tiene un mosaico y proyecto disponibles.');
        abort_unless(data_get($job->parameters, 'pipeline_version') === 'V0.9U', 404);
        try {
            $job = $service->refresh($job);
        } catch (Throwable $e) {
            Log::warning('SIGMAD V0.9U: consulta temporalmente fallida', [
                'uuid' => $job->uuid, 'message' => $e->getMessage(),
            ]);
            return response()->json([
                'status' => 'unreachable', 'analysis_uuid' => $job->uuid,
                'message' => 'No se pudo actualizar el estado; consulte el servidor y reintente más tarde.',
            ], 503);
        }
        $interrupted = is_string($job->error_message)
            && str_starts_with($job->error_message, 'INTERRUPTED:');
        return response()->json([
            'status' => $interrupted ? 'interrupted' : $job->status,
            'analysis_uuid' => $job->uuid,
            'progress' => (int) $job->progress,
            'implementation_version' => data_get($job->parameters, 'implementation_version'),
            'stage' => data_get($job->parameters, 'last_stage'),
            'progress_kind' => data_get($job->parameters, 'implementation_version') === 'V0.10.2-B07' ? 'stage' : 'legacy',
            'total_tiles' => (int) $job->total_tiles,
            'processed_tiles' => (int) $job->processed_tiles,
            'summary' => $job->summary,
            'error_message' => $job->error_message,
            'map_url' => $job->status === 'completed'
                ? route('analysis.map', ['analysisUuid' => $job->uuid]) : null,
            'artifacts' => $job->status === 'completed' ? $job->artifacts->map(fn ($a) => [
                'type' => $a->type, 'filename' => $a->filename,
                'download_url' => route('analysis.artifacts.download', [
                    'analysisUuid' => $job->uuid, 'artifactUuid' => $a->uuid,
                ]),
            ])->all() : [],
        ]);
    }
}
