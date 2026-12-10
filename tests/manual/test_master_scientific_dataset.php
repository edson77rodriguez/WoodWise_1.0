<?php
/** SIGMAD V0.13.1 — Prueba PHP pura, sin base de datos. */
require __DIR__.'/../../app/Support/Sigmad/ScientificDatasetMetrics.php';
require __DIR__.'/../../app/Support/Sigmad/ScientificDatasetReport.php';
use App\Support\Sigmad\ScientificDatasetMetrics as M;
use App\Support\Sigmad\ScientificDatasetReport as R;

function check(bool $ok,string $m): void {if(!$ok)throw new RuntimeException('ERROR: '.$m);echo "OK: $m\n";}
$lon=-99.5;$lat=19.3;
$dx=10/105100;$dy=10/110700;
$square=[[$lon,$lat],[$lon+$dx,$lat],[$lon+$dx,$lat+$dy],[$lon,$lat+$dy],[$lon,$lat]];
$geo=['type'=>'Polygon','coordinates'=>[$square]];
$metric=M::crown($geo);
check($metric['issue']===null,'polígono WGS84 válido');
check($metric['area_m2']>95 && $metric['area_m2']<105,'cuadrado 10 x 10 m tiene ~100 m2');
check($metric['perimeter_m']>39 && $metric['perimeter_m']<41,'perímetro métrico ~40 m');
check(M::crown(['type'=>'LineString','coordinates'=>[]])['issue']!==null,'rechaza geometría no poligonal');
$bad=$square;array_pop($bad);
check(M::crown(['type'=>'Polygon','coordinates'=>[$bad]])['issue']!==null,'rechaza anillo abierto');
$hole=[[$lon+2*$dx/10,$lat+2*$dy/10],[$lon+4*$dx/10,$lat+2*$dy/10],[$lon+4*$dx/10,$lat+4*$dy/10],[$lon+2*$dx/10,$lat+4*$dy/10],[$lon+2*$dx/10,$lat+2*$dy/10]];
$metricHole=M::crown(['type'=>'Polygon','coordinates'=>[$square,$hole]]);
check($metricHole['area_m2'] < $metric['area_m2'],'resta área de huecos');
$cf=M::compareField(['r_n_m'=>4,'r_s_m'=>4,'r_e_m'=>5,'r_o_m'=>5],$metric['area_m2']);
check(abs($cf['field_ellipse_area_m2']-62.8319)<0.01,'elipse campo estimada sin confundir con polígono');
check($cf['area_ratio_uav_field']>1.5,'relación entre áreas calculada');
check(M::compareField(['r_n_m'=>null],100)['field_ellipse_area_m2']===null,'radios faltantes no fabrican áreas');

function exampleRow(string $id,string $evidence='campo_independiente'): array {
 return [
  'annotation_uuid'=>$id,'source_operational_id'=>'OBJ_'.$id,'annotation_revision'=>3,
  'geometry_feature_sha256'=>str_repeat('a',64),'field_record_sha256'=>str_repeat('b',64),
  'field_observation_uuid'=>'some-uuid','field_observation_id'=>100,'tree_id'=>'E0001',
  'id_parcela'=>27,'mission_uuid'=>'mission1','mask_species'=>'PL','field_species'=>'PL',
  'visibility'=>'F','boundary_confidence'=>'alta','link_decision'=>'confirmada',
  'link_evidence_type'=>$evidence,'field_review_status'=>'validado','field_group'=>'A',
  'dap_cm'=>24.3,'altura_m'=>12.5,'r_n_m'=>4,'r_s_m'=>4,'r_e_m'=>5,'r_o_m'=>5,
  'candidate_ready'=>true,'blockers'=>[],'warnings'=>[],
 ];
}
$snapshot=['base_sha256'=>str_repeat('0',64),
 'audit'=>['stats'=>['candidate_ready'=>2],
 'rows'=>[exampleRow('2','revision_mapa'),exampleRow('1')]],
 'geometry_by_id'=>['1'=>$geo,'2'=>$geo]];
$report=R::build($snapshot,'uuid-analysis');
check($report['stats']['exploratory_preselected']===1,'solo vínculo con evidencia independiente se preselecciona');
check($report['stats']['documentary_candidates']===2,'conserva cantidad documental distinta de preselección');
check($report['rows'][0]['annotation_uuid']==='1','filas ordenadas consistentemente');
check($report['rows'][0]['training_approved']===false,'preseleccion no autoriza entrenamiento');
check($report['rows'][0]['split_asignado']===null,'ningún split asignado');
check(in_array('independent_field_link_evidence_unverified',$report['rows'][1]['blockers_preseleccion'],true),'bloquea evidencia no independiente');
check($report['stats']['parcel_groups_preselected']===1,'conteo de grupos por parcela');
check($report['snapshot_sha256']===R::build($snapshot,'uuid-analysis')['snapshot_sha256'],'huella de reporte determinista');
$snapshot['audit']['rows'][1]['dap_cm']=24.4;
check($report['snapshot_sha256']!==R::build($snapshot,'uuid-analysis')['snapshot_sha256'],'hash cambia al modificar dato de campo');
// Incluso con vínculo y DAP, radios de copa cero bloquean preselección.
$zero=$snapshot;foreach(['r_n_m','r_s_m','r_e_m','r_o_m'] as $k)$zero['audit']['rows'][1][$k]=0;
check(in_array('field_crown_dimensions_unusable',R::build($zero,'uuid-analysis')['rows'][0]['blockers_preseleccion'],true),'bloquea elipse de campo con radios cero');
$snapshot['audit']['rows'][1]['candidate_ready']=false;
check(!R::build($snapshot,'uuid-analysis')['rows'][0]['preseleccion_exploratoria'],'bloquea candidato documental inválido');
echo "PASS SIGMAD V0.13.1\n";
