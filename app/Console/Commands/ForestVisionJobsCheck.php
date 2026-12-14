<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AnalysisJob;
use App\Models\Mosaic;
use App\Models\Project;
use App\Services\ForestVision\ForestVisionAnalysisService;
use App\Services\ForestVision\ForestVisionClient;
use App\Services\ForestVision\ForestVisionException;
use App\Services\ForestVision\ForestVisionSubmissionException;
use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

final class ForestVisionJobsCheck extends Command
{
    protected $signature = 'sigmad:vision-jobs-check {--mock : Ejecutar exclusivamente pruebas simuladas}';
    protected $description = 'Pruebas 09C de transporte y persistencia aislada; nunca envía trabajos reales';

    public function handle(ForestVisionClient $client, ForestVisionAnalysisService $service): int
    {
        if (!$this->option('mock')) {
            $this->error('Esta fase solo admite --mock. No hay envío real habilitado.');
            return self::FAILURE;
        }
        $this->info('SIGMAD FOREST VISION — 09C / SIMULACION AISLADA');
        $original = DB::getDefaultConnection();
        $connection = 'forest_vision_09c_mock';
        $isolated = false;
        $project = (string) Str::uuid();
        $mosaic = (string) Str::uuid();
        $key = "projects/{$project}/mosaics/{$mosaic}/original/orthomosaic.tif";
        $remote = str_repeat('a', 32);
        $postCount = 0;
        $getCount = 0;
        $postCode = 202;
        $getCode = 200;
        $state = 'RUNNING';
        $wrongIdentity = false;
        $contractOK = true;
        $base = 'https://sigmad-09c-test.invalid';
        config(['forest_vision.url' => $base, 'forest_vision.key' => 'mock-09c-only',
            'forest_vision.timeout' => 5, 'forest_vision.connect_timeout' => 2]);
        Http::preventStrayRequests();
        Http::fake(function (Request $r) use ($base, &$project, &$mosaic, &$key, &$remote, &$postCount,
            &$getCount, &$postCode, &$getCode, &$state, &$wrongIdentity, &$contractOK) {
            $url = $r->url();
            if (!$r->hasHeader('x-sigmad-ai-key', 'mock-09c-only')) $contractOK = false;
            if ($url === $base.'/forest/v31/capabilities' && $r->method() === 'GET') {
                return Http::response(['runtime_version'=>'SIGMAD_VISION_V314', 'release_id'=>'MOCK_RELEASE',
                    'available_modes'=>['VISION_ONLY'], 'features'=>['forest_units'=>true], 'external_jobs_enabled'=>true]);
            }
            if ($url === $base.'/forest/v31/jobs' && $r->method() === 'POST') {
                $postCount++;
                $payload = $r->data();
                if (($payload['project_uuid'] ?? null) !== $project || ($payload['mosaic_uuid'] ?? null) !== $mosaic
                    || ($payload['object_key'] ?? null) !== $key || ($payload['mode'] ?? null) !== 'VISION_ONLY') $contractOK = false;
                return Http::response($postCode === 202 ? ['job_id'=>$remote,'state'=>'QUEUED','mode'=>'VISION_ONLY'] : ['error'=>'mock'], $postCode);
            }
            if ($url === $base.'/forest/v31/jobs/'.$remote && $r->method() === 'GET') {
                $getCount++;
                return Http::response($getCode === 200 ? [
                    'job_id'=>$remote, 'project_uuid'=>$wrongIdentity ? (string) Str::uuid() : $project,
                    'mosaic_uuid'=>$mosaic, 'mode'=>'VISION_ONLY', 'state'=>$state,
                    'stage'=>match($state) {'SUCCEEDED'=>'COMPLETED','FAILED'=>'FAILED',default=>'DETECTION'},
                    'runtime_version'=>'SIGMAD_VISION_V314','release_id'=>'MOCK_RELEASE',
                    'updated_at'=>'2026-12-14T01:00:00+00:00',
                ] : ['error'=>'mock'], $getCode);
            }
            $contractOK = false;
            throw new \RuntimeException('Unexpected mocked request');
        });
        try {
            $this->check($client->startJob($project,$mosaic,$key)['job_id'] === $remote && $postCount === 1, 'POST 202 y job_id remoto');
            $this->check($client->jobStatus($remote,$project,$mosaic)['state'] === 'RUNNING', 'GET estado e identidad');
            $wrongIdentity = true;
            $this->expect(ForestVisionException::class, fn()=> $client->jobStatus($remote,$project,$mosaic));
            $wrongIdentity = false;
            $this->info('[OK] Rechazo de respuesta de otro proyecto');
            $postCode = 503;
            $before = $postCount;
            $e = $this->expect(ForestVisionSubmissionException::class, fn()=> $client->startJob($project,$mosaic,$key));
            $this->check(!$e->rejected && $postCount === $before+1, 'POST 503 incierto, sin reenvío');
            $postCode = 422;
            $e = $this->expect(ForestVisionSubmissionException::class, fn()=> $client->startJob($project,$mosaic,$key));
            $this->check($e->rejected, 'POST 422 rechazado');
            $this->check($contractOK, 'Cabeceras y payload correctos');

            if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
                $this->warn('PARCIAL: transporte aprobado; falta pdo_sqlite para probar persistencia sin tocar producción.');
                return 2;
            }
            // Dedicated ephemeral database; no production migrations or data accessed.
            config(['database.connections.'.$connection => ['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true]]);
            DB::purge($connection);
            DB::setDefaultConnection($connection);
            $isolated = true;
            if (DB::connection()->getName() !== $connection || DB::connection()->getDatabaseName() !== ':memory:') {
                throw new \RuntimeException('Isolation guard failed');
            }
            Schema::create('projects', function (Blueprint $t) {
                $t->id(); $t->uuid('uuid')->unique(); $t->unsignedBigInteger('user_id'); $t->string('name'); $t->timestamps();
            });
            foreach (['2026_09_19_220701_create_mosaics_table.php','2026_09_19_220702_create_analysis_jobs_table.php',
                '2026_12_14_010000_add_forest_vision_remote_id_to_analysis_jobs.php'] as $file) {
                $migration = require database_path('migrations/'.$file);
                $migration->up();
            }
            $this->info('[OK] Esquema aislado SQLite en memoria');
            $owner = 101;
            $p = Project::create(['uuid'=>$project,'user_id'=>$owner,'name'=>'MOCK']);
            $m = Mosaic::create(['uuid'=>$mosaic,'project_id'=>$p->id,'original_name'=>'mock.tif','object_key'=>$key,'status'=>'ready']);
            $postCode = 202;
            $before = $postCount;
            $this->expect(ForestVisionException::class, fn()=> $service->start($m, 999));
            $this->check($postCount === $before && AnalysisJob::count() === 0, 'Propietario incorrecto bloqueado');
            $j = $service->start($m,$owner);
            $this->check($j->uuid !== $remote && $j->forest_vision_remote_job_id === $remote && $j->status === 'queued', 'UUID local y job_id remoto persistidos');
            $before = $postCount;
            $this->expect(ForestVisionException::class, fn()=> $service->start($m,$owner));
            $this->check($postCount === $before && AnalysisJob::count() === 1, 'Duplicado bloqueado');
            $j = $service->refresh($j,$owner);
            $this->check($j->status === 'processing' && $j->parameters['remote_stage'] === 'DETECTION', 'RUNNING y etapa persistidos');
            $getCode = 503;
            $beforeGet = $getCount;
            $this->expect(ForestVisionException::class, fn()=> $service->refresh($j,$owner));
            $this->check($getCount === $beforeGet+2 && $j->fresh()->status === 'processing', 'GET transitorio reintentado sin marcar fallo');
            $getCode = 200;
            $state = 'SUCCEEDED';
            $j = $service->refresh($j,$owner);
            $this->check($j->status === 'processing' && $j->parameters['import_state'] === 'pending_verification', 'SUCCEEDED remoto pendiente de importación');
            $mosaic = (string) Str::uuid();
            $key = "projects/{$project}/mosaics/{$mosaic}/original/orthomosaic.tif";
            $m2 = Mosaic::create(['uuid'=>$mosaic,'project_id'=>$p->id,'original_name'=>'mock2.tif','object_key'=>$key,'status'=>'ready']);
            $postCode = 503;
            $j2 = $service->start($m2,$owner);
            $this->check($j2->status === 'processing' && $j2->parameters['submission_state'] === 'uncertain' && $j2->forest_vision_remote_job_id === null, 'Recepción incierta conservada');
            $before = $postCount;
            $this->expect(ForestVisionException::class, fn()=> $service->start($m2,$owner));
            $this->check($postCount === $before && AnalysisJob::count() === 2, 'No se reenvía POST incierto');
            $this->check($contractOK, 'Contrato de transporte y persistencia');
            $this->info('[OK] 09C MOCK COMPLETO. No se enviaron trabajos reales ni se modificaron registros de producción.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('[ERROR] Prueba interrumpida ('.class_basename($e).'). Revisar último control aprobado.');
            return self::FAILURE;
        } finally {
            if ($isolated) {
                DB::setDefaultConnection($original);
                DB::purge($connection);
            }
        }
    }

    private function check(bool $condition, string $label): void
    {
        if (!$condition) { $this->error('[FAIL] '.$label); throw new \RuntimeException('Assertion failed'); }
        $this->info('[OK] '.$label);
    }

    private function expect(string $class, callable $fn): \Throwable
    {
        try { $fn(); }
        catch (\Throwable $e) { if ($e instanceof $class) return $e; throw $e; }
        throw new \RuntimeException('Expected exception not thrown');
    }
}
