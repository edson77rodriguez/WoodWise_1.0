<?php
namespace App\Services;

use App\Models\AnalysisJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Carbon;
use RuntimeException;

final class SigmadB08Requests
{
    private const TABLE = 'sigmad_b08_requests';
    public function __construct(private SigmadB08Service $service) {}

    public function enqueue(AnalysisJob $job, string $mode, ?string $auth, ?int $actor, string $origin, bool $retry=false): string
    {
        SigmadB08Contract::need(in_array($origin,['WEB_ADMIN_EXPLICIT','AUTO_STRICT'],true),'origen no permitido');
        SigmadB08Contract::need(($origin==='WEB_ADMIN_EXPLICIT' && $actor!==null && $actor>0) || ($origin==='AUTO_STRICT' && $actor===null && $mode===SigmadB08Contract::STRICT),'actor incompatible');
        SigmadB08Contract::need(($mode===SigmadB08Contract::SCENARIO && $auth===SigmadB08Contract::AUTH) || ($mode===SigmadB08Contract::STRICT && $auth===null),'autorización requerida');
        [$req]=$this->service->source($job,$mode);
        $key=SigmadB08Contract::key($req);
        if ($this->service->read($job,$mode)) return 'completed';
        return DB::transaction(function () use ($job,$mode,$auth,$actor,$origin,$retry,$req,$key) {
            AnalysisJob::query()->whereKey($job->id)->lockForUpdate()->firstOrFail();
            $old=DB::table(self::TABLE)->where('execution_key',$key)->lockForUpdate()->first();
            if ($old) {
                if ($retry && $old->status==='failed' && $origin==='WEB_ADMIN_EXPLICIT') {
                    // Retain original authorization, actor and source; retry does not change the scientific identity.
                    DB::table(self::TABLE)->where('id',$old->id)->update(['status'=>'pending','attempts'=>0,'available_at'=>now(),'last_error'=>null,'lease_until'=>null,'claim_token'=>null,'updated_at'=>now()]);
                    return 'pending';
                }
                return $old->status;
            }
            DB::table(self::TABLE)->insert(['analysis_job_id'=>$job->id,'execution_key'=>$key,'mode'=>$mode,'manifest_sha256'=>$req['manifest_sha256'],'authorization'=>$auth,'source'=>$origin,'actor_user_id'=>$actor,'status'=>'pending','attempts'=>0,'available_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
            return 'pending';
        },3);
    }

    public function states(AnalysisJob $job): array
    {
        $out=[];
        foreach (['strict'=>SigmadB08Contract::STRICT,'scenario'=>SigmadB08Contract::SCENARIO] as $label=>$mode) {
            [$req]=$this->service->source($job,$mode);
            $row=DB::table(self::TABLE)->where('execution_key',SigmadB08Contract::key($req))->first();
            $out[$label]=$row ? ['status'=>$row->status,'attempts'=>(int)$row->attempts,'updated_at'=>(string)$row->updated_at] : null;
        }
        return $out;
    }

    /** Opt-in only, and only for completions on or after the explicit activation timestamp. */
    public function discover(): int
    {
        $from=config('sigmad_b08.auto_strict_from');
        if (!$from) return 0;
        $cutoff=Carbon::parse($from)->setTimezone(config('app.timezone','UTC'));
        $count=0;
        // The current adapter/model are fixed by the contract; older runs remain immutable.
        $jobs=AnalysisJob::query()->where('status','completed')->where('analysis_type','wall_to_wall_tree_crown')
            ->where('parameters->pipeline_version','V0.9U')->where('parameters->implementation_version','V0.10.2-B07')
            ->where('completed_at','>=',$cutoff)
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from(self::TABLE)->whereColumn(self::TABLE.'.analysis_job_id','analysis_jobs.id')->where('mode',SigmadB08Contract::STRICT))
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('sigmad_b08_runs')->whereColumn('sigmad_b08_runs.analysis_job_id','analysis_jobs.id')->where('mode',SigmadB08Contract::STRICT)->where('model_sha256',SigmadB08Contract::MODEL)->where('adapter_version',SigmadB08Contract::VERSION))
            ->orderBy('id')->limit(10)->get();
        foreach ($jobs as $job) {
            try { $this->enqueue($job,SigmadB08Contract::STRICT,null,null,'AUTO_STRICT'); $count++; }
            catch (\Throwable) { \Illuminate\Support\Facades\Log::warning('SIGMAD B08: fuente no encolada', ['analysis_uuid'=>$job->uuid]); }
        }
        return $count;
    }

    /** One request per tick. Database lease prevents concurrent claims; stale leases recover. */
    public function tick(): string
    {
        $r=DB::transaction(function () {
            $now=now();
            DB::table(self::TABLE)->where('status','running')->where('lease_until','<=',$now)->where('attempts','>=',3)
                ->update(['status'=>'failed','last_error'=>'LEASE_EXPIRED','claim_token'=>null,'lease_until'=>null,'updated_at'=>$now]);
            $r=DB::table(self::TABLE)->where('attempts','<',3)->where(function($q) use ($now) {
                $q->where(fn($s)=>$s->where('status','pending')->where('available_at','<=',$now))
                  ->orWhere(fn($s)=>$s->where('status','running')->where('lease_until','<=',$now));
            })->orderBy('id')->lockForUpdate()->first();
            if (!$r) return null;
            $token=(string)Str::uuid();
            DB::table(self::TABLE)->where('id',$r->id)->update(['status'=>'running','attempts'=>$r->attempts+1,'claim_token'=>$token,'lease_until'=>$now->copy()->addMinutes(10),'updated_at'=>$now]);
            $r->claim_token=$token; $r->attempts++;
            return $r;
        },3);
        if (!$r) return 'B08_IDLE';
        $owned=DB::table(self::TABLE)->where('id',$r->id)->where('claim_token',$r->claim_token)->where('status','running');
        try {
            $job=AnalysisJob::query()->findOrFail($r->analysis_job_id);
            [$req]=$this->service->source($job,$r->mode);
            SigmadB08Contract::need(SigmadB08Contract::key($req)===$r->execution_key && $req['manifest_sha256']===$r->manifest_sha256,'fuente de solicitud cambió');
            SigmadB08Contract::need(($r->source==='WEB_ADMIN_EXPLICIT' && (int)$r->actor_user_id>0) || ($r->source==='AUTO_STRICT' && $r->actor_user_id===null && $r->mode===SigmadB08Contract::STRICT),'origen incompatible');
            $this->service->evaluate($job,$r->mode,$r->authorization,$r->source);
            $owned->update(['status'=>'completed','last_error'=>null,'claim_token'=>null,'lease_until'=>null,'updated_at'=>now()]);
            return 'B08_REQUEST_COMPLETED';
        } catch (\Throwable) {
            $failed=$r->attempts>=3;
            $owned->update(['status'=>$failed?'failed':'pending','last_error'=>'EVALUATION_NOT_COMPLETED','available_at'=>now()->addMinutes(5*$r->attempts),'claim_token'=>null,'lease_until'=>null,'updated_at'=>now()]);
            return $failed?'B08_REQUEST_FAILED':'B08_REQUEST_RETRY';
        }
    }
}
