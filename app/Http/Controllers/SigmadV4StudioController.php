<?php
namespace App\Http\Controllers;
use App\Models\Mosaic;
use App\Models\SigmadV4Run;
use App\Services\SigmadV4Client;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class SigmadV4StudioController extends Controller {
    private const DONE=['REVIEW_READY','REVIEW_READY_DEGRADED'];
    private const TERMINAL=['REVIEW_READY','REVIEW_READY_DEGRADED','FAILED','PUBLISH_FAILED','INTERRUPTED','SOURCE_MISMATCH','PREFLIGHT_REJECTED'];
    private const ACTIVE=['LOCAL_CREATED','SUBMISSION_UNCERTAIN','QUEUED','REGISTERING','SUBMITTING','PROCESSING','PUBLISHING'];
    private const SOURCE='03f9722f33d88a31c24cdec15aeb26e0b4dccbfbffb8e8273aba276f976ae8bb';
    private const FILES=['candidate_catalog.geojson','default_review.geojson','advanced_review.geojson','candidate_quality.json','review_groups.json','conflict_edges.json'];
    private function json(array $data,int $code=200) { return response()->json($data,$code)->header('Cache-Control','private, no-store')->header('X-Content-Type-Options','nosniff'); }
    private function find(string $rid): SigmadV4Run { return SigmadV4Run::where('request_id',$rid)->firstOrFail(); }
    private function reason(Mosaic $m): ?string {
        if ($m->status !== 'ready') return 'Debe estar inspeccionado y listo.';
        $p=$m->project?->uuid; $u=$m->uuid;
        if (!$p || !preg_match('/\A[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\z/',$p) || !preg_match('/\A[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}\z/',$u)) return 'UUID no compatible.';
        if ($m->object_key !== "projects/$p/mosaics/$u/original/orthomosaic.tif") return 'El gateway requiere original/orthomosaic.tif.';
        $sha=strtolower((string)$m->checksum_sha256);
        if (!preg_match('/\A[a-f0-9]{64}\z/',$sha)) return 'Falta SHA-256 de la inspección.';
        if ($sha===self::SOURCE) return 'Raster histórico protegido; solo revisión de referencia.';
        if ((int)$m->size_bytes <= 0 || (float)$m->size_bytes > 4294967296) return 'Límite de entrada: 4 GiB.';
        if (strtoupper(trim((string)$m->crs)) !== 'EPSG:32614') return 'Se requiere EPSG:32614.';
        if ((float)$m->gsd_cm < 1 || (float)$m->gsd_cm > 4) return 'GSD admitido: 1–4 cm.';
        return null;
    }
    public function index() {
        $mosaics=Mosaic::with('project')->where('status','ready')->latest()->get()->map(fn($m)=>['uuid'=>$m->uuid,'name'=>$m->original_name,'project'=>$m->project?->name,'gsd'=>$m->gsd_cm,'reason'=>$this->reason($m)]);
        $runs=SigmadV4Run::with('mosaic')->latest()->limit(30)->get()->map(fn($r)=>['id'=>$r->request_id,'name'=>$r->mosaic?->original_name,'state'=>$r->state]);
        return view('sigmad-v4.index',compact('mosaics','runs'));
    }
    public function health(SigmadV4Client $client) {
        try { return $this->json($client->health()); }
        catch(Throwable $e) { return $this->json(['message'=>'Gateway no disponible o identidad incorrecta.'],503); }
    }
    public function create(Request $request) {
        $v=$request->validate(['mosaic_uuid'=>'required|uuid','max_sam_contexts'=>'required|integer|min:0|max:12','enable_dino'=>'required|boolean','mode'=>'required|in:NEW_MOSAIC,OPERATIONAL_FULL','acknowledge_holdout_exposure'=>'required_if:mode,OPERATIONAL_FULL|boolean']);
        $r=DB::transaction(function() use($v,$request) {
            $m=Mosaic::where('uuid',$v['mosaic_uuid'])->lockForUpdate()->firstOrFail(); $m->load('project');
            $operational=($v['mode']??'NEW_MOSAIC')==='OPERATIONAL_FULL';
            abort_if(!$operational && $m->uuid===SigmadV4Client::OP_MOSAIC,422,'Este mosaico intersecta dominios reservados. Selecciona Operativo completo y confirma la exposición; de lo contrario no se enviará.');
            if($operational) abort_unless(($v['acknowledge_holdout_exposure']??false)===true && $m->uuid===SigmadV4Client::OP_MOSAIC && $m->project?->uuid===SigmadV4Client::OP_PROJECT && strtolower((string)$m->checksum_sha256)===SigmadV4Client::OP_SOURCE,422,'Modo operativo autorizado solo para el ortomosaico identificado y con aceptación expresa.');
            $reason=$this->reason($m);
            abort_if($reason !== null,422,$reason ?? '');
            $old=SigmadV4Run::where('mosaic_id',$m->id)->whereIn('state',self::ACTIVE)->latest()->first();
            if($old) { abort_if(($old->payload['mode']??'NEW_MOSAIC')!==($v['mode']??'NEW_MOSAIC'),409,'Hay una ejecución activa de otro modo.'); return $old; } // Reuse persisted ID, never generate a duplicate active submission.
            // Block unresolved remote terminal errors rather than blindly creating another job.
            abort_if(SigmadV4Run::where('mosaic_id',$m->id)->whereIn('state',['FAILED','INTERRUPTED','PUBLISH_FAILED','SOURCE_MISMATCH'])->exists(),409,'Existe una ejecución que requiere conciliación manual.');
            $id=bin2hex(random_bytes(16));
            $payload=['request_id'=>$id,'project_uuid'=>$m->project->uuid,'mosaic_uuid'=>$m->uuid,'max_base_tiles'=>500,'max_adaptive_tiles'=>100,'max_sam_contexts'=>(int)$v['max_sam_contexts'],'enable_dino'=>(bool)$v['enable_dino']];
            if($operational) $payload+=['mode'=>'OPERATIONAL_FULL','source_sha256'=>SigmadV4Client::OP_SOURCE,'acknowledge_holdout_exposure'=>true];
            return SigmadV4Run::create(['request_id'=>$id,'mosaic_id'=>$m->id,'actor_id'=>$request->user()->id,'source_sha256'=>strtolower($m->checksum_sha256),'payload'=>$payload,'state'=>'LOCAL_CREATED']);
        });
        return $this->json($this->present($r),201);
    }
    private function present(SigmadV4Run $r): array {
        $d=$r->snapshot ?? [];
        return ['request_id'=>$r->request_id,'state'=>$r->state,'stage'=>$d['stage']??$r->state,'mode'=>$r->payload['mode']??'NEW_MOSAIC','job_id'=>$d['job_id']??null,'statistics'=>$d['statistics']??null,'error_code'=>$d['error_code']??null,'publication'=>$d['publication']??null,'mosaic_name'=>$r->mosaic?->original_name,'scope'=>($r->payload['mode']??'NEW_MOSAIC')==='OPERATIONAL_FULL'?'OPERATIONAL_REVIEW_ONLY':'REVIEW_ONLY','tree_count'=>null,'inventory_mutation_allowed'=>false];
    }
    private function accept(SigmadV4Run $r,array $d): SigmadV4Run {
        $state=$d['state']??'';
        if (($d['request_id']??null)!==$r->request_id || ($d['request']??null)!=$r->payload || ($d['release_id']??null)!==config('sigmad_v4.release_id') || !in_array($state,array_merge(self::ACTIVE,self::TERMINAL),true)) throw new RuntimeException('Remote identity mismatch');
        foreach(['inventory_mutation_allowed','production_ready','benchmark_ready','confidence_calibrated'] as $f) if (($d[$f]??null)!==false) throw new RuntimeException('Remote policy mismatch');
        if (!array_key_exists('tree_count',$d) || $d['tree_count']!==null) throw new RuntimeException('Remote tree count mismatch');
        $reg=$d['registered_input']??null;
        if ($reg!==null && (($reg['source_sha256']??null)!==$r->source_sha256 || ($reg['mosaic_id']??null)!==$r->payload['mosaic_uuid'] || ($reg['object_key']??null)!=='projects/'.$r->payload['project_uuid'].'/mosaics/'.$r->payload['mosaic_uuid'].'/original/orthomosaic.tif')) { $state='SOURCE_MISMATCH'; $d['error_code']='SOURCE_CHECKSUM_MISMATCH'; }
        if(in_array($state,self::DONE,true)) {
            $jid=$d['job_id']??''; $pub=$d['publication']??[];
            $op=($r->payload['mode']??'NEW_MOSAIC')==='OPERATIONAL_FULL';
            if($op && (($d['mode']??null)!=='OPERATIONAL_FULL' || ($d['benchmark_eligible']??null)!==false || ($d['holdout_footprint_intersects']??null)!==true || ($d['operational_engine_sha256']??null)!==SigmadV4Client::OP_ENGINE || !preg_match('/\A[a-f0-9]{64}\z/',$d['exposure_sha256']??''))) throw new RuntimeException('Operational lineage mismatch');
            if (!$reg || ($d['stage']??null)!=='COMPLETE' || !preg_match('/\A[a-f0-9]{32}\z/',$jid) || ($pub['manifest_object_key']??null)!=='analyses/'.$jid.($op?'/sigmad-v4-operational/manifest.json':'/sigmad-v4-review/manifest.json') || !preg_match('/\A[a-f0-9]{64}\z/',$pub['manifest_sha256']??'') || ($pub['artifact_count']??null)!==6) throw new RuntimeException('Invalid publication identity');
            foreach($op?['automatic_inventory_mutations','accepted_geometries']:['reserved_geometry_exports','automatic_inventory_mutations','accepted_geometries'] as $k) if(($d['statistics'][$k]??null)!==0) throw new RuntimeException('Review safeguards failed');
        }
        return DB::transaction(function() use($r,$state,$d) {
            $fresh=SigmadV4Run::whereKey($r->id)->lockForUpdate()->firstOrFail();
            if(in_array($fresh->state,self::TERMINAL,true)) return $fresh;
            // Concurrent responses must not regress a stage.
            $order=['LOCAL_CREATED'=>0,'SUBMISSION_UNCERTAIN'=>0,'QUEUED'=>1,'REGISTERING'=>2,'SUBMITTING'=>3,'PROCESSING'=>4,'PUBLISHING'=>5];
            if(isset($order[$state],$order[$fresh->state]) && $order[$state]<$order[$fresh->state]) return $fresh;
            $fresh->update(['state'=>$state,'snapshot'=>$d]); return $fresh;
        });
    }
    public function submit(string $rid,SigmadV4Client $client) {
        $r=$this->find($rid);
        if(!in_array($r->state,['LOCAL_CREATED','SUBMISSION_UNCERTAIN'],true)) return $this->json($this->present($r));
        $m=$r->mosaic; $m->load('project');
        abort_if($this->reason($m)!==null || strtolower((string)$m->checksum_sha256)!==$r->source_sha256 || $m->project?->uuid!==$r->payload['project_uuid'],409,'La entrada cambió desde la creación de la solicitud.');
        if ($m->uuid===SigmadV4Client::OP_MOSAIC && ($r->payload['mode']??'NEW_MOSAIC')!=='OPERATIONAL_FULL') return $this->json($this->present($r)+['message'=>'Esta solicitud fue creada en modo científico. No se reenviará. Requiere conciliación.'],422);
        try { $h=$client->health(); if (($r->payload['mode']??'NEW_MOSAIC')==='OPERATIONAL_FULL' && (($h['operational_mode']??null)!=='OPERATIONAL_FULL' || ($h['operational_allowed_mosaic']??null)!==$m->uuid)) return $this->json($this->present($r)+['message'=>'El gateway no anuncia el modo operativo autorizado. Activa el gateway operativo en Colab.'],409); return $this->json($this->present($this->accept($r,$client->submitJob($r->payload))),202); }
        catch(Throwable $e) {
            // Do not invent success/failure after an ambiguous network response. Same ID on explicit retry.
            SigmadV4Run::whereKey($r->id)->whereIn('state',['LOCAL_CREATED','SUBMISSION_UNCERTAIN'])->update(['state'=>'SUBMISSION_UNCERTAIN']);
            Log::warning('SIGMAD V4 submit not confirmed',['request_id'=>$rid,'exception'=>get_class($e)]);
            return $this->json($this->present($r->fresh())+['message'=>'Envío no confirmado. Consulta estado o reenvía exactamente la misma solicitud.'],202);
        }
    }
    public function status(string $rid,SigmadV4Client $client) {
        $r=$this->find($rid);
        if(in_array($r->state,self::TERMINAL,true) || $r->state==='LOCAL_CREATED') return $this->json($this->present($r));
        try { return $this->json($this->present($this->accept($r,$client->job($rid)))); }
        catch(Throwable $e) { return $this->json($this->present($r)+['message'=>'No se pudo actualizar el estado remoto; se conserva el último estado.'],503); }
    }
    private function review(string $rid,SigmadV4Client $client): array {
        if($rid==='reference') return $client->reviewManifest(config('sigmad_v4.reference_job'),config('sigmad_v4.reference_sha256'));
        $r=$this->find($rid); abort_unless(in_array($r->state,self::DONE,true),409,'La publicación no está lista.');
        $d=$r->snapshot;
        return $client->reviewManifest($d['job_id'],$d['publication']['manifest_sha256'],$r->payload['mosaic_uuid'],$r->payload['mode']??'NEW_MOSAIC',$d['exposure_sha256']??null);
    }
    public function manifest(string $rid,SigmadV4Client $client) {
        try { return $this->json($this->review($rid,$client)); }
        catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){ throw $e; }
        catch(Throwable $e){return $this->json(['message'=>'No se pudo verificar el manifiesto R2.'],502);}
    }
    public function artifact(string $rid,string $name,SigmadV4Client $client) {
        abort_unless(in_array($name,self::FILES,true),404);
        try { $raw=$client->reviewArtifact($this->review($rid,$client),$name); return response($raw,200,['Content-Type'=>str_ends_with($name,'.geojson')?'application/geo+json':'application/json','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']); }
        catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){ throw $e; }
        catch(Throwable $e){return $this->json(['message'=>'Archivo no disponible, alterado o superior a 16 MiB.'],502);}
    }
    public function cog(string $rid,SigmadV4Client $client) {
        $r=$this->find($rid); abort_unless(in_array($r->state,self::DONE,true),409);
        $m=$r->mosaic; $m->load('project'); $c=data_get($m->metadata,'web_cog',[]);
        $prefix='projects/'.$r->payload['project_uuid'].'/mosaics/'.$r->payload['mosaic_uuid'].'/web/';
        $key=$c['object_key']??'';
        if (!filter_var($c['verified']??false,FILTER_VALIDATE_BOOLEAN) || ($c['source_object_key']??null)!==$m->object_key || strtolower((string)($c['source_sha256']??''))!==$r->source_sha256 || strtolower((string)$m->checksum_sha256)!==$r->source_sha256 || !is_string($key) || !str_starts_with($key,$prefix) || str_contains($key,'..')) return $this->json(['available'=>false]);
        try {
            $disk=\Illuminate\Support\Facades\Storage::disk(config('sigmad_v4.disk'));
            if (!$disk->exists($key)) return $this->json(['available'=>false]);
            return $this->json(['available'=>true,'url'=>$disk->temporaryUrl($key,now()->addMinutes(30))]);
        } catch(Throwable $e) { return $this->json(['available'=>false]); }
    }
}
