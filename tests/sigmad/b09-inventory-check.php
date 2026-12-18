<?php
// CLI-only. No Laravel bootstrap, DB, network, or writes.
if (PHP_SAPI !== 'cli') exit(1);
$root=dirname(__DIR__,2);
require_once $root.'/app/Services/SigmadB08Contract.php';
require_once $root.'/app/Services/SigmadB09Inventory.php';
use App\Services\SigmadB08Contract as B08;
use App\Services\SigmadB09Inventory as B09;
$fixture=json_decode(file_get_contents(__DIR__.'/b08-historical-fixture.json'),true,512,JSON_THROW_ON_ERROR);
function mapPayload(array $fixture): array {
    $out=['strict'=>null,'scenario'=>null,'rows'=>[],'error'=>false];
    foreach ($fixture as $f) {
        $d=$f['response']; B08::validate($d,$f['request'],$f['hashes']);
        $kind=$d['mode']===B08::STRICT?'strict':'scenario';
        $out[$kind]=['execution_key'=>$d['execution_key'],'summary'=>$d['resumen'],'control'=>$d['control_estricto'],'scenario'=>$d['resumen_escenario']];
        foreach ($d['candidatos'] as $r) $out['rows']['id:'.$r['operational_id']]=['area'=>$r['crown_area_m2'],'strict'=>$r['estado_estricto'],'blockers'=>$r['bloqueos'],'scenario'=>$r['estado_escenario']??null,'exclusions'=>$r['motivos_exclusion_escenario']??[],'values'=>$r['estimaciones_condicionadas']??null];
    }
    return $out;
}
function ok(bool $b,string $label): void { global $passed; if(!$b) throw new RuntimeException($label); $passed++; echo "OK $label\n"; }
function closeTo(float $a,float $b):bool {return abs($a-$b)<1e-8;}
function rejected(array $m): bool { try {B09::fromMapData($m); return false;} catch (RuntimeException) {return true;} }
$passed=0;
$m=mapPayload($fixture); $b=B09::fromMapData($m);
ok($b['n']===18 && $b['included']===10 && $b['excluded']===8 && $b['strict_n']===0 && $b['strict_abstentions']===18,'conteos históricos');
ok(closeTo($b['coverage_pct'],100*10/18),'fracción incluida');
ok(closeTo($b['stats']['dap_cm']['mean'],28.9252547653958),'DAP medio');
ok(closeTo($b['stats']['dap_cm']['quadratic_mean'],29.168340169348475),'DAP cuadrático');
ok(closeTo($b['stats']['dap_cm']['sd'],3.9611593409246946) && closeTo($b['stats']['dap_cm']['cv_pct'],13.694466558903242),'SD muestral y CV');
ok(closeTo($b['stats']['altura_m']['mean'],12.718550558785074) && closeTo($b['stats']['altura_m']['median'],12.823761188154656),'altura media y mediana');
ok(closeTo($b['stats']['volumen_m3']['mean'],.41399452829733085),'volumen medio');
ok(closeTo($b['totals']['volumen_m3'],4.139945282973309) && closeTo($b['totals']['carbono_kg'],1580.556893309679) && closeTo($b['totals']['biomasa_fuste_ramas_kg'],3161.113786619358),'sumas históricas');
ok(array_column($b['dap_bins'],'lo')===[20,25,30,35] && array_column($b['dap_bins'],'n')===[1,5,3,1],'clases DAP');
ok(array_column($b['height_bins'],'lo')===[10,12,14] && array_column($b['height_bins'],'n')===[3,6,1],'clases altura');
ok($b['exclusions']===['EXCLUSION_PRELIMINAR_B07'=>6,'FUERA_RANGO_AREA_ENTRENAMIENTO'=>4],'motivos no aditivos');
$strict=B09::fromMapData(mapPayload([$fixture[0]]));
ok($strict['state']==='strict_only' && $strict['totals']===null && $strict['stats']===null && $strict['included']===null,'estricto sin ceros inventados');
ok(B09::fromMapData(mapPayload([$fixture[1]]))['included']===10,'escenario sin registro estricto separado');
ok(B09::fromMapData([])['state']==='not_evaluated','sin evaluación');
$x=$m; $x['error']=true; ok(B09::fromMapData($x)['state']==='unavailable','error de lectura bloquea resultados');
$one=B09::describe([25.0]); ok($one['sd']===null && $one['cv_pct']===null && $one['quadratic_mean']===25.0,'n=1');
ok(B09::describe([])===null && B09::histogram([],5)===[],'n=0');
ok(array_column(B09::histogram([20,25,35],5),'n')===[1,1,0,1],'límites de clase y clase vacía');
$q=B09::describe([1,2,3,4]); ok(closeTo($q['q1'],1.75) && closeTo($q['q3'],3.25),'cuartiles interpolados');
$x=$m; $x['scenario']['scenario']['sumas_condicionadas']['volumen_m3']+=1; ok(rejected($x),'rechazo suma alterada');
$x=$m; $key=array_key_first(array_filter($x['rows'],fn($r)=>$r['values']!==null)); unset($x['rows'][$key]['values']['dap_cm']); ok(rejected($x),'rechazo valor faltante');
$x=$m; $x['rows'][$key]['area']=1; ok(rejected($x),'rechazo extrapolación');
$x=$m; $x['rows'][$key]['values']['carbono_kg']*=2; ok(rejected($x),'rechazo carbono inconsistente');
$x=$m; $x['rows'][$key]['strict']='ESTIMACION_EXPERIMENTAL'; ok(rejected($x),'rechazo mezcla estricta');
$x=$m; $key2=array_key_first(array_filter($x['rows'],fn($r)=>$r['scenario']==='EXCLUIDO_ESCENARIO')); $x['rows'][$key2]['values']=$x['rows'][$key]['values']; ok(rejected($x),'rechazo valores en excluido');
$x=$m; unset($x['rows'][$key]); ok(rejected($x),'rechazo candidato faltante');
// Simulate an authorized scenario with zero included; no invented sums or statistics.
$x=$m; $x['rows']=[]; foreach (['strict','scenario'] as $kind) { $x[$kind]['summary']=array_fill_keys(array_keys($x[$kind]['summary']),0); $x[$kind]['control']=['n_recibidos'=>0,'n_estimados'=>0,'n_abstenciones'=>0,'totales'=>null,'motivos'=>[]]; }
$x['scenario']['scenario']=['n_candidatos'=>0,'n_estrictos'=>0,'n_condicionados'=>0,'n_excluidos_escenario'=>0,'sumas_condicionadas'=>null];
$z=B09::fromMapData($x); ok($z['included']===0 && $z['coverage_pct']===null && $z['totals']===null && $z['stats']===null,'escenario vacío');
echo "B09_INVENTORY_OK $passed/$passed\n";
