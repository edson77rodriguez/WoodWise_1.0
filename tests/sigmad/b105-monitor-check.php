<?php
// Isolated presentation tests: no DB, Laravel bootstrap, network or actual worker.
namespace Illuminate\Support {
    final class Carbon {
        public static function parse($value,$tz='UTC') { return new self(new \DateTimeImmutable($value,new \DateTimeZone($tz))); }
        private function __construct(private \DateTimeImmutable $d) {}
        public function toIso8601String() { return $this->d->format(DATE_ATOM); }
    }
}
namespace {
    function config($key,$fallback=null) { return $fallback; }
    require __DIR__.'/../../app/Services/SigmadB08Monitor.php';
    use App\Services\SigmadB08Monitor as Monitor;
    $n=0;
    function check($label,$condition){global $n;if(!$condition)throw new \RuntimeException($label);$n++;echo "OK $label\n";}
    $now=strtotime('2026-12-18T06:00:00+00:00');
    $base=['status'=>'pending','attempts'=>0,'created_at'=>'2026-12-18 05:50:55','updated_at'=>'2026-12-18 05:51:00','available_at'=>'2026-12-18 05:51:00','lease_until'=>null,'last_error'=>null];
    $make=fn($updates=[])=> (object)array_replace($base,$updates);
    $r=Monitor::present(null,null,$now); check('sin solicitud', $r['state']==='none' && !$r['record_present'] && $r['age_seconds']===null);
    $r=Monitor::present($make(),null,$now);check('espera prolongada real',$r['waiting_long'] && !$r['delayed'] && $r['age_seconds']===545);
    $r=Monitor::present($make(['available_at'=>'2026-12-18 06:05:00','attempts'=>1,'last_error'=>'EVALUATION_NOT_COMPLETED']),null,$now);check('reintento diferido',$r['delayed']&&!$r['waiting_long']&&$r['attempts']===1);
    $r=Monitor::present($make(['status'=>'running','lease_until'=>'2026-12-18 05:59:00']),null,$now);check('reserva vencida',$r['lease_expired']);
    $r=Monitor::present($make(['status'=>'running','lease_until'=>'2026-12-18 06:10:00']),null,$now);check('reserva vigente',!$r['lease_expired']);
    $r=Monitor::present($make(['status'=>'completed','updated_at'=>'2026-12-18 05:52:37','attempts'=>1]),(object)['created_at'=>'2026-12-18 05:52:36'],$now);check('duración registro cierre y presencia',$r['elapsed_seconds']===102&&$r['record_present']);
    $r=Monitor::present(null,(object)['created_at'=>'2026-12-18 05:52:36'],$now);check('registro sin solicitud',$r['record_present']&&$r['state']==='none');
    $r=Monitor::present($make(['status'=>'failed','last_error'=>'private secret']),null,$now);check('error desconocido saneado',$r['error_code']==='UNKNOWN'&&!str_contains(json_encode($r),'private secret'));
    $r=Monitor::present($make(['status'=>'weird']),null,$now);check('estado desconocido',$r['state']==='unknown');
    echo "B105_MONITOR_PHP_OK $n/9\n";
}
