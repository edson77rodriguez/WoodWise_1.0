<?php

declare(strict_types=1);

namespace App\Services\ForestVision;

use App\Models\AnalysisJob;
use App\Models\Mosaic;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** No public route in 09C. Import and publication belong to 09D. */
final class ForestVisionAnalysisService
{
    public const TYPE = 'forest_vision_v31';
    public const VERSION = 'V3.1';

    public function __construct(private readonly ForestVisionClient $client) {}

    public function start(Mosaic $mosaic, int $userId): AnalysisJob
    {
        // Check ownership before even querying the external service.
        $mosaic->loadMissing('project');
        $this->assertMosaic($mosaic, $userId);
        $cap = $this->client->capabilities();
        if (!in_array('VISION_ONLY', $cap['available_modes'], true)
            || ($cap['external_jobs_enabled'] ?? null) !== true) {
            throw new ForestVisionException('El motor no admite solicitudes externas VISION_ONLY en este momento.');
        }
        [$job, $projectUuid, $mosaicUuid, $key] = DB::transaction(function () use ($mosaic, $userId, $cap) {
            $current = Mosaic::query()->lockForUpdate()->findOrFail($mosaic->getKey());
            $current->load('project');
            $this->assertMosaic($current, $userId);
            if (AnalysisJob::query()->where('mosaic_id', $current->id)
                ->whereIn('status', ['queued', 'processing'])->exists()) {
                throw new ForestVisionException('Ya existe un análisis activo o pendiente de reconciliación para este mosaico.');
            }
            $job = AnalysisJob::create([
                'uuid' => (string) Str::uuid(), 'mosaic_id' => $current->id,
                'analysis_type' => self::TYPE, 'status' => 'processing',
                'parameters' => [
                    'pipeline_version' => self::VERSION, 'mode' => 'VISION_ONLY',
                    'requested_by' => $userId, 'submission_state' => 'submitting',
                    'remote_state' => null, 'remote_stage' => null,
                    'project_uuid' => $current->project->uuid, 'mosaic_uuid' => $current->uuid,
                    'input_object_key' => $current->object_key,
                    'requested_runtime' => $cap['runtime_version'], 'requested_release' => $cap['release_id'],
                    'progress_known' => false,
                ],
                'started_at' => now(), 'heartbeat_at' => now(),
            ]);
            return [$job, $current->project->uuid, $current->uuid, $current->object_key];
        });
        // No database lock held while calling external HTTP. Exactly one POST per local job.
        try {
            $response = $this->client->startJob($projectUuid, $mosaicUuid, $key);
        } catch (ForestVisionSubmissionException $e) {
            return $this->markSubmission($job, $e->rejected ? 'rejected' : 'uncertain');
        } catch (\Throwable $e) {
            return $this->markSubmission($job, 'uncertain');
        }
        // If persistence fails after acceptance, the local reservation remains blocked.
        // Never resend or silently assign a different remote ID.
        return DB::transaction(function () use ($job, $response) {
            $locked = AnalysisJob::query()->lockForUpdate()->findOrFail($job->id);
            $params = $locked->parameters;
            if (($params['submission_state'] ?? null) !== 'submitting') {
                throw new ForestVisionException('La reserva local cambió; requiere reconciliación.');
            }
            $params['submission_state'] = 'accepted';
            $params['remote_state'] = 'QUEUED';
            $locked->forest_vision_remote_job_id = $response['job_id'];
            $locked->parameters = $params;
            $locked->status = 'queued';
            $locked->heartbeat_at = now();
            $locked->save();
            return $locked;
        });
    }

    public function refresh(AnalysisJob $job, int $userId): AnalysisJob
    {
        $job->refresh()->loadMissing('mosaic.project');
        $this->assertJob($job, $userId);
        $params = $job->parameters;
        if (($params['submission_state'] ?? null) !== 'accepted'
            || in_array($params['remote_state'] ?? null, ['SUCCEEDED','FAILED'], true)
            || in_array($job->status, ['completed','failed'], true)) {
            return $job;
        }
        // A failed GET does not modify local job state.
        $data = $this->client->jobStatus((string) $job->forest_vision_remote_job_id, $params['project_uuid'], $params['mosaic_uuid']);
        return DB::transaction(function () use ($job, $data, $userId) {
            $locked = AnalysisJob::query()->lockForUpdate()->findOrFail($job->id);
            $locked->load('mosaic.project');
            $this->assertJob($locked, $userId);
            $p = $locked->parameters;
            if ($locked->forest_vision_remote_job_id !== $data['job_id']
                || ($p['submission_state'] ?? null) !== 'accepted') {
                throw new ForestVisionException('La identidad local cambió durante la consulta.');
            }
            if (in_array($p['remote_state'] ?? null, ['SUCCEEDED','FAILED'], true)
                || in_array($locked->status, ['completed','failed'], true)
                || (($p['remote_state'] ?? null) === 'RUNNING' && $data['state'] === 'QUEUED')) {
                return $locked;
            }
            // Use upstream timestamps only to reject clearly older observations, never to detect a stalled GPU.
            $old = $this->timestamp($p['remote_updated_at'] ?? null);
            $new = $this->timestamp($data['updated_at'] ?? null);
            if ($old !== null && $new !== null && $new < $old) {
                return $locked;
            }
            $p['remote_state'] = $data['state'];
            $p['remote_stage'] = $data['stage'];
            $p['remote_runtime'] = $data['runtime_version'];
            $p['remote_release'] = $data['release_id'];
            $p['remote_updated_at'] = $new === null ? null : $data['updated_at'];
            $p['import_state'] = $data['state'] === 'SUCCEEDED' ? 'pending_verification' : null;
            $locked->parameters = $p;
            // SUCCEEDED is not completed locally until verified import in 09D.
            $locked->status = match ($data['state']) {
                'QUEUED' => 'queued', 'FAILED' => 'failed', default => 'processing',
            };
            $locked->heartbeat_at = now();
            if ($data['state'] === 'FAILED') {
                $locked->completed_at = now();
                $locked->error_message = 'El motor remoto reportó un fallo.';
            }
            $locked->save();
            return $locked;
        });
    }

    private function markSubmission(AnalysisJob $job, string $state): AnalysisJob
    {
        return DB::transaction(function () use ($job, $state) {
            $locked = AnalysisJob::query()->lockForUpdate()->findOrFail($job->id);
            $p = $locked->parameters;
            if (($p['submission_state'] ?? null) !== 'submitting') {
                return $locked;
            }
            $p['submission_state'] = $state;
            $locked->parameters = $p;
            $locked->error_message = $state === 'rejected' ? 'El motor rechazó la solicitud.' : 'Recepción remota no confirmada. No reenviar.';
            if ($state === 'rejected') {
                $locked->status = 'failed';
                $locked->completed_at = now();
            }
            $locked->save();
            return $locked;
        });
    }

    private function assertMosaic(Mosaic $mosaic, int $userId): void
    {
        $p = $mosaic->project;
        if (!$p || (int) $p->user_id !== $userId || $mosaic->status !== 'ready'
            || !Str::isUuid((string) $p->uuid) || !Str::isUuid((string) $mosaic->uuid)
            || $mosaic->object_key !== "projects/{$p->uuid}/mosaics/{$mosaic->uuid}/original/orthomosaic.tif") {
            throw new ForestVisionException('Ortomosaico no autorizado o no elegible para análisis.');
        }
    }

    private function assertJob(AnalysisJob $job, int $userId): void
    {
        $p = $job->parameters;
        if ($job->analysis_type !== self::TYPE || ($p['pipeline_version'] ?? null) !== self::VERSION
            || !$job->mosaic?->project || (int) $job->mosaic->project->user_id !== $userId
            || ($p['project_uuid'] ?? null) !== $job->mosaic->project->uuid
            || ($p['mosaic_uuid'] ?? null) !== $job->mosaic->uuid
            || ($p['input_object_key'] ?? null) !== $job->mosaic->object_key) {
            throw new ForestVisionException('Análisis no autorizado o identidad incompatible.');
        }
    }

    private function timestamp(mixed $value): ?float
    {
        if (!is_string($value) || strlen($value) > 64) return null;
        try { return (float) (new \DateTimeImmutable($value))->format('U.u'); }
        catch (\Throwable $e) { return null; }
    }
}
