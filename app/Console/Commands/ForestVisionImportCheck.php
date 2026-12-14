<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\AnalysisArtifact;
use App\Models\AnalysisJob;
use App\Models\Mosaic;
use App\Models\Project;
use App\Services\ForestVision\ForestVisionManifestService;
use App\Services\ForestVision\ForestVisionException;
use App\Services\ForestVision\ForestVisionGeoJsonReader;
use Illuminate\Console\Command;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ForestVisionImportCheck extends Command
{
    protected $signature = 'sigmad:vision-import-check {--mock : Solo pruebas aisladas}';
    protected $description = '09D: verifica importación simulada sin acceder a R2 ni a la BD real';

    public function handle(ForestVisionManifestService $service): int
    {
        if (!$this->option('mock') || !in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            $this->error('Se requiere --mock y pdo_sqlite. No se ejecutaron pruebas.'); return self::FAILURE;
        }
        $this->info('SIGMAD FOREST VISION — 09D / SIMULACION AISLADA');
        $original = DB::getDefaultConnection();
        $connection = 'forest_vision_09d_mock';
        $isolated = false; $disk = null;
        $root = sys_get_temp_dir().'/sigmad-09d-'.Str::uuid();
        try {
            config(['database.connections.'.$connection=>['driver'=>'sqlite','database'=>':memory:','prefix'=>'','foreign_key_constraints'=>true]]);
            DB::purge($connection); DB::setDefaultConnection($connection); $isolated = true;
            if (DB::connection()->getName() !== $connection || DB::connection()->getDatabaseName() !== ':memory:') throw new \RuntimeException('Isolation failed');
            Schema::create('projects', function (Blueprint $t) { $t->id(); $t->uuid('uuid')->unique(); $t->unsignedBigInteger('user_id'); $t->string('name'); $t->timestamps(); });
            foreach (['2026_09_19_220701_create_mosaics_table.php','2026_09_19_220702_create_analysis_jobs_table.php',
                '2026_09_19_220703_create_analysis_artifacts_table.php','2026_12_14_010000_add_forest_vision_remote_id_to_analysis_jobs.php'] as $file) {
                (require database_path('migrations/'.$file))->up();
            }
            $disk = Storage::build(['driver'=>'local','root'=>$root,'throw'=>true]);
            Storage::set('r2', $disk);
            $this->check(true,'SQLite en memoria y disco local temporal (R2 sustituido)');
            $p = Project::create(['uuid'=>(string)Str::uuid(),'user_id'=>101,'name'=>'MOCK']);
            $mUuid = (string)Str::uuid(); $key = "projects/{$p->uuid}/mosaics/{$mUuid}/original/orthomosaic.tif";
            $m = Mosaic::create(['uuid'=>$mUuid,'project_id'=>$p->id,'original_name'=>'mock.tif','object_key'=>$key,'status'=>'ready']);
            $remote = str_repeat('a',32); $prefix = "projects/{$p->uuid}/mosaics/{$mUuid}/analyses/{$remote}/sigmad-v31/";
            $j = AnalysisJob::create(['uuid'=>(string)Str::uuid(),'mosaic_id'=>$m->id,'analysis_type'=>'forest_vision_v31','status'=>'processing',
                'parameters'=>['pipeline_version'=>'V3.1','mode'=>'VISION_ONLY','submission_state'=>'accepted','remote_state'=>'SUCCEEDED',
                    'import_state'=>'pending_verification','project_uuid'=>$p->uuid,'mosaic_uuid'=>$mUuid,'input_object_key'=>$key,
                    'remote_runtime'=>'SIGMAD_VISION_V314','remote_release'=>'MOCK_RELEASE']]);
            $j->forest_vision_remote_job_id = $remote; $j->save();
            $geo = ['type'=>'FeatureCollection','features'=>[['type'=>'Feature','properties'=>['operational_id'=>'MOCK-1','unit_type'=>'INDIVIDUAL_CROWN','dap_cm'=>null],
                'geometry'=>['type'=>'Polygon','coordinates'=>[[[-99.1,19.1],[-99.0,19.1],[-99.0,19.2],[-99.1,19.1]]]]]]];
            $files = ['inventory.geojson'=>json_encode($geo, JSON_THROW_ON_ERROR),'inventory.csv'=>"operational_id,dap_cm\nMOCK-1,\n",
                'inventory_metric.json'=>'{"mock":true}', 'regression_candidates.csv'=>"operational_id\n"];
            $types = ['inventory.geojson'=>'application/geo+json','inventory.csv'=>'text/csv','inventory_metric.json'=>'application/json','regression_candidates.csv'=>'text/csv'];
            $entries = [];
            foreach ($files as $name=>$raw) {
                $disk->put($prefix.$name,$raw);
                $entries[] = ['name'=>$name,'object_key'=>$prefix.$name,'size_bytes'=>strlen($raw),'sha256'=>hash('sha256',$raw),'content_type'=>$types[$name]];
            }
            $manifest = ['schema_version'=>'1.0','job_id'=>$remote,'project_uuid'=>$p->uuid,'mosaic_uuid'=>$mUuid,
                'runtime_version'=>'SIGMAD_VISION_V314','release_id'=>'MOCK_RELEASE','state'=>'SUCCEEDED',
                'summary'=>['forest_units'=>1,'confirmed_tree_count'=>null,'regression_enabled'=>false],'artifacts'=>$entries];
            $writeManifest = fn(array $data)=>$disk->put($prefix.'manifest.json',json_encode($data,JSON_THROW_ON_ERROR));
            $writeManifest($manifest);
            $base = 'https://sigmad-09d-test.invalid'; $calls = 0; $code = 200;
            $response = ['job_id'=>$remote,'state'=>'SUCCEEDED','storage'=>'R2','manifest_object_key'=>$prefix.'manifest.json','artifacts'=>$entries];
            config(['forest_vision.url'=>$base,'forest_vision.key'=>'mock-09d-only','forest_vision.timeout'=>5,'forest_vision.connect_timeout'=>2]);
            Http::preventStrayRequests();
            Http::fake(function(Request $r) use ($base,$remote,&$calls,&$code,&$response) {
                if ($r->method() !== 'GET' || $r->url() !== $base.'/forest/v31/jobs/'.$remote.'/artifacts' || !$r->hasHeader('x-sigmad-ai-key','mock-09d-only')) throw new \RuntimeException('Unexpected HTTP');
                $calls++; return Http::response($code === 200 ? $response : ['error'=>'mock'],$code);
            });
            $this->reject(fn()=> $service->import($j,999));
            $this->check($calls===0,'Propietario incorrecto rechazado antes de HTTP');
            $code=409; $this->reject(fn()=> $service->import($j,101)); $code=200;
            $this->check($j->fresh()->status==='processing' && AnalysisArtifact::count()===0,'HTTP 409 conserva estado pendiente');
            $response['manifest_object_key'] = 'projects/other/manifest.json';
            $this->reject(fn()=> $service->import($j,101)); $response['manifest_object_key']=$prefix.'manifest.json';
            $this->check(AnalysisArtifact::count()===0,'Ruta ajena rechazada');
            $bad=$manifest; $bad['project_uuid']=(string)Str::uuid(); $writeManifest($bad);
            $this->reject(fn()=> $service->import($j,101)); $writeManifest($manifest);
            $this->check(AnalysisArtifact::count()===0,'Identidad del manifiesto rechazada');
            $bad=$manifest; $bad['summary']['forest_units']=2; $writeManifest($bad);
            $this->reject(fn()=> $service->import($j,101)); $writeManifest($manifest);
            $this->check(AnalysisArtifact::count()===0,'Conteo GeoJSON incompatible rechazado');
            $bad=$manifest; $bad['artifacts'][0]['sha256']=str_repeat('0',64); $writeManifest($bad);
            $this->reject(fn()=> $service->import($j,101)); $writeManifest($manifest);
            $this->check(AnalysisArtifact::count()===0,'Discrepancia API/manifiesto rechazada');
            $disk->delete($prefix.'inventory_metric.json'); $this->reject(fn()=> $service->import($j,101));
            $disk->put($prefix.'inventory_metric.json',$files['inventory_metric.json']);
            $this->check(AnalysisArtifact::count()===0,'Archivo faltante rechazado');
            $disk->put($prefix.'inventory.csv',str_replace('MOCK','FAKE',$files['inventory.csv']));
            $this->reject(fn()=> $service->import($j,101)); $disk->put($prefix.'inventory.csv',$files['inventory.csv']);
            $this->check($j->fresh()->status==='processing' && AnalysisArtifact::count()===0,'SHA-256 incorrecto bloquea publicación');
            $done=$service->import($j,101);
            $this->check($done->status==='completed' && $done->parameters['import_state']==='verified' && $done->artifacts->count()===5 && $done->summary['confirmed_tree_count']===null && $done->result_prefix===$prefix,'Importación atómica de 5 artefactos y conservación de null');
            $before=$calls; $again=$service->import($j,101);
            $this->check($again->status==='completed' && AnalysisArtifact::count()===5 && $calls===$before,'Importación repetida idempotente sin nuevas consultas');
            $remote2 = str_repeat('b',32); $prefix2 = "projects/{$p->uuid}/mosaics/{$mUuid}/analyses/{$remote2}/sigmad-v31/";
            $recovery = $manifest; $recovery['job_id'] = $remote2;
            $recovery['summary'] += ['mode'=>'VISION_ONLY','runtime_version'=>'SIGMAD_VISION_V314','release_id'=>'MOCK_RELEASE'];
            foreach ($recovery['artifacts'] as &$a) { $a['object_key'] = $prefix2.$a['name']; $disk->put($a['object_key'],$files[$a['name']]); } unset($a);
            $disk->put($prefix2.'manifest.json',json_encode($recovery,JSON_THROW_ON_ERROR));
            $this->reject(fn()=> $service->recoverPublished($mUuid,$remote2,999,'SIGMAD_VISION_V314','MOCK_RELEASE'));
            $before = $calls;
            $audit = $service->recoverPublished($mUuid,$remote2,101,'SIGMAD_VISION_V314','MOCK_RELEASE');
            $this->check($audit['verified'] && !$audit['committed'] && AnalysisJob::count()===1 && $calls===$before,'09D.1 auditoría R2 sin escrituras ni HTTP');
            $this->reject(fn()=> $service->recoverPublished($mUuid,$remote2,101,'SIGMAD_VISION_V314','MOCK_RELEASE',true,str_repeat('0',64)));
            $this->check(AnalysisJob::count()===1,'09D.1 hash del diagnóstico obligatorio');
            $recovered = $service->recoverPublished($mUuid,$remote2,101,'SIGMAD_VISION_V314','MOCK_RELEASE',true,$audit['manifest_sha256']);
            $again2 = $service->recoverPublished($mUuid,$remote2,101,'SIGMAD_VISION_V314','MOCK_RELEASE',true,$audit['manifest_sha256']);
            $this->check($recovered['committed'] && $recovered['local_uuid']===$again2['local_uuid'] && AnalysisJob::count()===2 && AnalysisArtifact::count()===10 && $calls===$before,'09D.1 recuperación atómica idempotente sin POST');
            $large = tmpfile();
            if (!is_resource($large)) throw new \RuntimeException('Temporary file unavailable');
            try {
                fwrite($large,'{"type":"FeatureCollection","features":[');
                $ring = array_fill(0,4000,[-100.123456789,19.123456789]);
                for ($i=0;$i<550;$i++) {
                    if ($i>0) fwrite($large,',');
                    fwrite($large,json_encode(['type'=>'Feature','properties'=>['operational_id'=>'P'.$i], 'geometry'=>['type'=>'Polygon','coordinates'=>[$ring]]],JSON_THROW_ON_ERROR));
                }
                fwrite($large,']}'); $bytes = ftell($large); rewind($large);
                $n = (new ForestVisionGeoJsonReader($large))->eachFeature(function(array $f) { if (count($f['geometry']['coordinates'][0])!==4000) throw new \RuntimeException('Invalid fixture'); });
                $this->check($bytes>61814168 && $n===550,'09D.1 lector incremental de GeoJSON sintético mayor al real');
            } finally { fclose($large); }
            $this->info('[OK] 09D MOCK COMPLETO. Sin R2 real, sin trabajos GPU y sin cambios en la BD de producción.'); return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('[ERROR] Prueba interrumpida ('.class_basename($e).'). Revisar último control aprobado.'); return self::FAILURE;
        } finally {
            if ($isolated) { DB::setDefaultConnection($original); DB::purge($connection); }
            if ($disk !== null) { Storage::forgetDisk('r2'); try { $disk->deleteDirectory(''); @rmdir($root); } catch (\Throwable $e) {} }
        }
    }
    private function check(bool $ok,string $label): void { if(!$ok) throw new \RuntimeException('Assertion failed: '.$label); $this->info('[OK] '.$label); }
    private function reject(callable $fn): void { try { $fn(); } catch (ForestVisionException $e) { return; } throw new \RuntimeException('Expected rejection'); }
}
