<?php

namespace App\Services;

use App\Models\AnalysisJob;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

/** Read-only job diagnostics. Heartbeat is advisory, never a prerequisite for queue work. */
final class SigmadB08Monitor
{
    private const KEY = 'sigmad.b08.worker.signal.r105';
    private const OUTCOMES = ['B08_IDLE','B08_REQUEST_COMPLETED','B08_REQUEST_RETRY','B08_REQUEST_FAILED','B08_TICK_ERROR'];

    public function __construct(private SigmadB08Service $service) {}

    public static function beat(string $phase, ?string $outcome = null): void
    {
        try {
            $cache = Cache::store('file');
            $old = $cache->get(self::KEY, []);
            if (!is_array($old)) $old = [];
            $at = now()->toIso8601String();
            if ($phase === 'started') {
                $old['started_at'] = $at;
                $old['phase'] = 'started';
            } elseif ($phase === 'finished') {
                $old['finished_at'] = $at;
                $old['phase'] = 'finished';
                $old['outcome'] = in_array($outcome, self::OUTCOMES, true) ? $outcome : null;
            } else return;
            $old['seen_at'] = $at;
            $cache->put(self::KEY, $old, 86400);
        } catch (\Throwable) { /* Monitoring must never prevent regression. */ }
    }

    private static function iso(mixed $value): ?string
    {
        if ($value === null || $value === '') return null;
        return Carbon::parse($value, config('app.timezone','UTC'))->toIso8601String();
    }

    public static function present(?object $row, ?object $run, int $now): array
    {
        $status = $row?->status;
        $state = in_array($status,['pending','running','completed','failed'],true) ? $status : ($row ? 'unknown' : 'none');
        $error = $row?->last_error;
        $created = self::iso($row?->created_at);
        $updated = self::iso($row?->updated_at);
        $available = self::iso($row?->available_at);
        $lease = self::iso($row?->lease_until);
        $age = $created === null ? null : max(0, $now - strtotime($created));
        $elapsed = in_array($state,['completed','failed'],true) && $created && $updated ? max(0,strtotime($updated)-strtotime($created)) : null;
        return [
            'state'=>$state, 'attempts'=>$row ? (int)$row->attempts : 0,
            'created_at'=>$created, 'updated_at'=>$updated, 'available_at'=>$available, 'lease_until'=>$lease,
            'age_seconds'=>$age, 'elapsed_seconds'=>$elapsed,
            'delayed'=>$state==='pending' && $available !== null && strtotime($available)>$now,
            'waiting_long'=>$state==='pending' && $available !== null && $now-strtotime($available)>=180,
            'lease_expired'=>$state==='running' && $lease !== null && strtotime($lease)<=$now,
            'error_code'=>in_array($error,['LEASE_EXPIRED','EVALUATION_NOT_COMPLETED'],true) ? $error : ($error ? 'UNKNOWN' : null),
            // Presence of a matching record is not a scientific or integrity validation.
            'record_present'=>$run !== null,
            'record_created_at'=>self::iso($run?->created_at),
        ];
    }

    public function snapshot(AnalysisJob $job, bool $probe): array
    {
        $now = now();
        $out = ['available'=>true,'checked_at'=>$now->toIso8601String(),'modes'=>[],'worker'=>null,'api'=>null];
        foreach (['scenario'=>SigmadB08Contract::SCENARIO,'strict'=>SigmadB08Contract::STRICT] as $label=>$mode) {
            [$req]=$this->service->source($job,$mode);
            $key=SigmadB08Contract::key($req);
            $row=DB::table('sigmad_b08_requests')->where('analysis_job_id',$job->id)->where('execution_key',$key)->where('mode',$mode)->where('manifest_sha256',$req['manifest_sha256'])->first(['status','attempts','created_at','updated_at','available_at','lease_until','last_error']);
            $run=DB::table('sigmad_b08_runs')->where('analysis_job_id',$job->id)->where('execution_key',$key)->where('mode',$mode)->where('manifest_sha256',$req['manifest_sha256'])->where('model_sha256',SigmadB08Contract::MODEL)->where('adapter_version',SigmadB08Contract::VERSION)->first(['created_at']);
            $out['modes'][$label]=self::present($row,$run,$now->timestamp);
        }
        try {
            $signal=Cache::store('file')->get(self::KEY);
            if (is_array($signal) && !empty($signal['seen_at'])) {
                $out['worker']=[
                    'phase'=>in_array($signal['phase']??null,['started','finished'],true)?$signal['phase']:null,
                    'seen_at'=>self::iso($signal['seen_at']),
                    'started_at'=>self::iso($signal['started_at']??null),
                    'finished_at'=>self::iso($signal['finished_at']??null),
                    'age_seconds'=>max(0,$now->timestamp-strtotime($signal['seen_at'])),
                    'outcome'=>in_array($signal['outcome']??null,self::OUTCOMES,true)?$signal['outcome']:null,
                ];
            }
        } catch (\Throwable) { /* Unknown heartbeat, not proof of failure. */ }
        if ($probe) {
            $ok=false;
            try { $this->service->health(6); $ok=true; } catch (\Throwable) {}
            $out['api']=['available'=>$ok,'checked_at'=>now()->toIso8601String()];
        }
        return $out;
    }
}
