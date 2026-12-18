<?php

namespace App\Services;

use App\Models\AnalysisJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

final class SigmadB08Service
{
    private const TABLE = 'sigmad_b08_runs';
    private const MAX_RESPONSE = 32 * 1024 * 1024;

    /** Source identity comes from the already registered B07 artifacts, never from a browser. */
    public function source(AnalysisJob $job, string $mode): array
    {
        $job->loadMissing('mosaic.project', 'artifacts');
        SigmadB08Contract::need($job->status==='completed' && $job->analysis_type==='wall_to_wall_tree_crown' && data_get($job->parameters,'pipeline_version')==='V0.9U' && data_get($job->parameters,'implementation_version')==='V0.10.2-B07','se requiere un análisis B07 completado');
        SigmadB08Contract::need(in_array($mode,[SigmadB08Contract::STRICT,SigmadB08Contract::SCENARIO],true),'modo incompatible');
        $ids=['project_uuid'=>$job->mosaic?->project?->uuid,'mosaic_uuid'=>$job->mosaic?->uuid,'analysis_uuid'=>$job->uuid];
        foreach ($ids as $id) SigmadB08Contract::need(is_string($id) && Str::isUuid($id) && strtolower($id)===$id,'UUID incompatible');
        $prefix="projects/{$ids['project_uuid']}/mosaics/{$ids['mosaic_uuid']}/analyses/{$ids['analysis_uuid']}/V09U/";
        SigmadB08Contract::need($job->result_prefix===$prefix,'prefijo de análisis incompatible');
        $hashes=[];
        foreach (SigmadB08Contract::FILES as $type=>$name) {
            $matches=$job->artifacts->where('type',$type);
            SigmadB08Contract::need($matches->count()===1,'artefacto no registrado o duplicado: '.$type);
            $a=$matches->first();
            SigmadB08Contract::need($a->object_key===$prefix.$name && $a->filename===$name && data_get($a->metadata,'verified')===true && is_string($a->checksum_sha256) && preg_match('/^[a-f0-9]{64}$/D',$a->checksum_sha256)===1,'artefacto no verificado: '.$type);
            $hashes[$name]=$a->checksum_sha256;
        }
        $req=$ids+['manifest_sha256'=>$hashes['manifest_V09U.json'],'mode'=>$mode];
        if ($mode===SigmadB08Contract::SCENARIO) $req['authorization']=SigmadB08Contract::AUTH;
        return [$req,$hashes];
    }

    private function connection(): array
    {
        $url=rtrim(trim((string) config('services.ai.url')), '/');
        $parts=parse_url($url);
        SigmadB08Contract::need(is_array($parts) && ($parts['scheme']??null)==='https' && !empty($parts['host']) && !isset($parts['user'],$parts['pass']) && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['query']) && !isset($parts['fragment']) && empty($parts['path']),'configure AI_API_URL como origen HTTPS de SIGMAD');
        $key=(string) config('sigmad_b08.key');
        SigmadB08Contract::need(strlen($key)>=32 && preg_match('/^[\x21-\x7e]+$/D',$key)===1,'configure SIGMAD_REGRESSION_API_KEY en el servidor');
        return [$url,Http::acceptJson()->asJson()->withHeaders(['X-SIGMAD-API-Key'=>$key,'ngrok-skip-browser-warning'=>'true'])->withOptions(['allow_redirects'=>false])->connectTimeout(12)->timeout((int)config('sigmad_b08.timeout',120))];
    }

    public function health(?int $monitorTimeout = null): array
    {
        [$url,$client]=$this->connection();
        if ($monitorTimeout !== null) $client->connectTimeout(min(3, max(1,$monitorTimeout)))->timeout(max(1,min(6,$monitorTimeout)));
        try { $r=$client->get($url.'/regression/b08/health'); }
        catch (\Throwable) { throw new RuntimeException('B08: conexión de salud no disponible'); }
        SigmadB08Contract::need($r->status()===200,'salud HTTP '.$r->status());
        $d=$r->json();
        SigmadB08Contract::need(is_array($d) && ($d['estado']??null)==='LISTO_EXPERIMENTAL' && ($d['version_adaptador']??null)===SigmadB08Contract::VERSION && ($d['modelo_sha256']??null)===SigmadB08Contract::MODEL && ($d['field_evidence_enabled']??null)===false,'contrato de salud incompatible');
        return ['estado'=>$d['estado'],'version_adaptador'=>$d['version_adaptador'],'modelo_sha256'=>$d['modelo_sha256'],'field_evidence_enabled'=>false];
    }

    private function decode(string $raw): array
    {
        SigmadB08Contract::need(strlen($raw)>0 && strlen($raw)<=self::MAX_RESPONSE,'tamaño de respuesta incompatible');
        $d=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        SigmadB08Contract::need(is_array($d),'respuesta JSON incompatible');
        return $d;
    }

    private function stored(AnalysisJob $job, array $req, array $hashes): ?array
    {
        $run=DB::table(self::TABLE)->where('execution_key',SigmadB08Contract::key($req))->first();
        if (!$run) return null;
        SigmadB08Contract::need((int)$run->analysis_job_id===(int)$job->id && $run->mode===$req['mode'] && $run->manifest_sha256===$req['manifest_sha256'] && $run->model_sha256===SigmadB08Contract::MODEL && $run->adapter_version===SigmadB08Contract::VERSION && $run->model_id===SigmadB08Contract::MODEL_ID && $run->authorization===($req['authorization']??null) && hash_equals($run->response_sha256,hash('sha256',$run->response_json)),'registro persistido incompatible');
        $data=$this->decode($run->response_json);
        $counts=SigmadB08Contract::validate($data,$req,$hashes);
        foreach ($counts as $k=>$v) SigmadB08Contract::need((int)$run->$k===$v,'conteos persistidos incompatibles');
        return ['data'=>$data,'created_at'=>$run->created_at,'cached'=>true];
    }

    public function read(AnalysisJob $job, string $mode): ?array
    {
        [$req,$hashes]=$this->source($job,$mode);
        return $this->stored($job,$req,$hashes);
    }

    /** Call outside segmentation transactions. Successful runs are immutable, with a unique identity. */
    public function evaluate(AnalysisJob $job, string $mode, ?string $authorization=null, string $authorizationSource='ARTISAN_EXPLICIT_OPERATOR'): array
    {
        SigmadB08Contract::need(($mode===SigmadB08Contract::SCENARIO && $authorization===SigmadB08Contract::AUTH) || ($mode===SigmadB08Contract::STRICT && $authorization===null),'autorización explícita requerida');
        SigmadB08Contract::need(in_array($authorizationSource,['ARTISAN_EXPLICIT_OPERATOR','WEB_ADMIN_EXPLICIT','AUTO_STRICT'],true) && ($mode!==SigmadB08Contract::SCENARIO || $authorizationSource!=='AUTO_STRICT'),'origen de autorización incompatible');
        [$req,$hashes]=$this->source($job,$mode);
        if ($saved=$this->stored($job,$req,$hashes)) return $saved;
        [$url,$client]=$this->connection();
        try { $r=$client->post($url.'/regression/b08/evaluate',$req); }
        catch (\Throwable) { throw new RuntimeException('B08: conexión fallida o tiempo agotado; reintente sin alterar B07'); }
        SigmadB08Contract::need($r->status()===200,'evaluación HTTP '.$r->status().'; no se guardó resultado');
        $raw=$r->body(); $data=$this->decode($raw);
        $counts=SigmadB08Contract::validate($data,$req,$hashes);
        return DB::transaction(function () use ($job,$req,$hashes,$raw,$data,$counts,$authorization,$authorizationSource) {
            $locked=AnalysisJob::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            [$current,$currentHashes]=$this->source($locked,$req['mode']);
            SigmadB08Contract::need($current===$req && $currentHashes===$hashes,'fuente cambió durante la evaluación');
            if ($saved=$this->stored($locked,$req,$hashes)) return $saved;
            $now=now();
            DB::table(self::TABLE)->insert($counts+[
                'analysis_job_id'=>$locked->id,'execution_key'=>$data['execution_key'],'mode'=>$req['mode'],
                'manifest_sha256'=>$req['manifest_sha256'],'model_sha256'=>SigmadB08Contract::MODEL,
                'adapter_version'=>SigmadB08Contract::VERSION,'model_id'=>SigmadB08Contract::MODEL_ID,
                'authorization'=>$authorization,'authorization_source'=>$authorization===null?null:$authorizationSource,
                'response_json'=>$raw,'response_sha256'=>hash('sha256',$raw),'created_at'=>$now,
            ]);
            return ['data'=>$data,'created_at'=>(string)$now,'cached'=>false];
        },3);
    }

    /** Sanitized view of both modes; no API calls or secrets during map rendering. */
    public function mapData(AnalysisJob $job): array
    {
        $out=['strict'=>null,'scenario'=>null,'rows'=>[],'error'=>false];
        foreach (['strict'=>SigmadB08Contract::STRICT,'scenario'=>SigmadB08Contract::SCENARIO] as $label=>$mode) {
            $run=$this->read($job,$mode);
            if (!$run) continue;
            $d=$run['data'];
            $out[$label]=['execution_key'=>$d['execution_key'],'created_at'=>$run['created_at'],'summary'=>$d['resumen'],'control'=>$d['control_estricto'],'scenario'=>$d['resumen_escenario']];
            foreach ($d['candidatos'] as $r) {
                $id=$r['operational_id'];
                $out['rows']['id:'.$id]=['area'=>$r['crown_area_m2'],'strict'=>$r['estado_estricto'],'blockers'=>$r['bloqueos'],'scenario'=>$r['estado_escenario']??null,'exclusions'=>$r['motivos_exclusion_escenario']??[],'values'=>$r['estimaciones_condicionadas']??null];
            }
        }
        return $out;
    }
}
