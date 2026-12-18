<?php
// Offline, standalone; no Laravel, credentials, R2 or database needed.
require __DIR__.'/../../app/Services/SigmadB08Contract.php';
use App\Services\SigmadB08Contract as C;
$cases=json_decode(file_get_contents(__DIR__.'/b08-historical-fixture.json'),true,512,JSON_THROW_ON_ERROR);
$count=0;
foreach ($cases as $case) {
    $v=C::validate($case['response'],$case['request'],$case['hashes']);
    $expected=$case['request']['mode']===C::SCENARIO?10:0;
    if ($v!==['n_candidates'=>18,'n_strict'=>0,'n_conditional'=>$expected]) throw new RuntimeException('Conteo distinto');
    echo 'OK '.$case['request']['mode'].PHP_EOL; $count++;
}
$case=$cases[1];
if ($case['response']['execution_key']!=='a2834190fb9f69c7a0454e99df1bfb43fe7c392ba52db4f26f0f1e1303ead4e6' || C::key($case['request'])!==$case['response']['execution_key']) throw new RuntimeException('execution_key distinto');
echo "OK execution_key histórico\n"; $count++;
$mutations=[
    'modelo'=>function(&$d,&$r,&$h){$d['modelo_sha256']=str_repeat('0',64);},
    'modo'=>function(&$d,&$r,&$h){$d['mode']=C::STRICT;},
    'autorizacion'=>function(&$d,&$r,&$h){unset($r['authorization']);},
    'artefacto'=>function(&$d,&$r,&$h){$h['predictors_provisional.csv']=str_repeat('0',64);},
    'id duplicado'=>function(&$d,&$r,&$h){$d['candidatos'][1]['operational_id']=$d['candidatos'][0]['operational_id'];},
    'especie inventada'=>function(&$d,&$r,&$h){$d['candidatos'][0]['species_name']='Pinus lawsonii';},
    'copa validada inventada'=>function(&$d,&$r,&$h){$d['candidatos'][0]['crown_validated']=true;},
    'estricto falso'=>function(&$d,&$r,&$h){$d['control_estricto']['n_estimados']=1;},
    'total alterado'=>function(&$d,&$r,&$h){$d['resumen_escenario']['sumas_condicionadas']['volumen_m3']+=1;},
    'incertidumbre inventada'=>function(&$d,&$r,&$h){$d['incertidumbre_calibrada']=true;},
    'estimacion excluida'=>function(&$d,&$r,&$h){foreach($d['candidatos'] as &$row) if($row['estimaciones_condicionadas']===null){$row['estimaciones_condicionadas']=['volumen_m3'=>1];break;}},
    'extrapolacion'=>function(&$d,&$r,&$h){$d['candidatos'][0]['crown_area_m2']=999; $d['candidatos'][0]['area_recalculada_m2']=999;},
    'carbono inconsistente'=>function(&$d,&$r,&$h){foreach($d['candidatos'] as &$row) if($row['estimaciones_condicionadas']!==null){$row['estimaciones_condicionadas']['carbono_kg']+=1;break;}},
];
foreach ($mutations as $name=>$mutate) {
    $d=$case['response'];$r=$case['request'];$h=$case['hashes'];$mutate($d,$r,$h);
    try { C::validate($d,$r,$h); } catch (RuntimeException $e) { echo 'OK rechazo: '.$name.PHP_EOL; $count++; continue; }
    throw new RuntimeException('Mutación aceptada: '.$name);
}
echo "B08_CONTRACT_OK $count/$count\n";
