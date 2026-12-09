<?php
require_once __DIR__.'/../../app/Support/Sigmad/MasterFieldDatasetGate.php';
use App\Support\Sigmad\MasterFieldDatasetGate as G;
function assertGate(bool $ok,string $label):void{if(!$ok){fwrite(STDERR,"FAIL $label\n");exit(1);}echo "OK $label\n";}
$f=['type'=>'Feature','properties'=>['annotation_uuid'=>'original:OBJ_055','source_operational_id'=>'OBJ_055','review_status'=>'edited','species'=>'PL','visibility'=>'F','boundary_confidence'=>'alta','field_tree_id'=>'ARB-05']];
$l=['decision'=>'confirmada','field_observation_id'=>15,'id_parcela'=>4,'evidence_type'=>'fotografia','justification'=>'Identificado mediante fotografía y vecinos.'];
$o=['id'=>15,'id_parcela'=>4,'grupo'=>'A','review_status'=>'validado','tree_id'=>'ARB-05','payload'=>['especie'=>'PL','estado'=>'vivo','localizado'=>'si','dap_cm'=>32,'altura_m'=>17.5,'r_n_m'=>3,'r_s_m'=>3.2,'r_e_m'=>2.9,'r_o_m'=>3.1,'gps_precision_m'=>2.6]];
$gate=fn($f0,$current,$l0,$o0,$amb=false,$dup=false,$dsrc=false)=>G::blockers($f0,$current,$l0,$o0,$amb,$dup,$dsrc);
assertGate($gate($f,true,$l,$o)===[],'Pareja PL validada, geometría vigente, vínculo confirmado');
assertGate(in_array('geometry_review_missing_or_stale',$gate($f,false,$l,$o),true),'Aprobación geométrica obsoleta');
assertGate(in_array('ambiguous_mission_links',$gate($f,true,$l,$o,true),true),'Dos misiones conflictivas');
assertGate(in_array('observation_used_by_multiple_crowns',$gate($f,true,$l,$o,false,true),true),'Una ficha usada por dos copas');
assertGate(in_array('field_tree_id_used_by_multiple_crowns',G::blockers($f,true,$l,$o,false,false,false,true),true),'Mismo tree_id compartido por dos copas');
assertGate(in_array('duplicated_master_source_id',$gate($f,true,$l,$o,false,false,true),true),'Dos copas maestras del mismo original');
assertGate(in_array('field_link_not_confirmed',$gate($f,true,array_merge($l,['decision'=>'dudosa']),$o),true),'Enlace dudoso');
assertGate(in_array('field_tree_identity_missing',$gate($f,true,$l,array_merge($o,['tree_id'=>''])),true),'Ficha sin identidad de árbol');
assertGate(in_array('field_record_not_validated',$gate($f,true,$l,array_merge($o,['review_status'=>'pendiente'])),true),'Registro no validado');
assertGate(in_array('field_species_not_pinus_lawsonii',$gate($f,true,$l,array_merge($o,['payload'=>array_merge($o['payload'],['especie'=>'QR'])])),true),'Quercus excluida');
assertGate(in_array('field_group_not_independent',$gate($f,true,$l,array_merge($o,['grupo'=>'C'])),true),'Repetición C excluida');
assertGate(in_array('field_r_s_m_missing',$gate($f,true,$l,array_merge($o,['payload'=>array_merge($o['payload'],['r_s_m'=>null])])),true),'Radio de copa faltante');
assertGate(in_array('declared_tree_id_disagrees',$gate($f,true,$l,array_merge($o,['tree_id'=>'ARB-06'])),true),'Identidad declarada contradice Campo');
assertGate(in_array('parcel_mismatch',$gate($f,true,$l,array_merge($o,['id_parcela'=>5])),true),'Parcela incompatible');
assertGate(in_array('split_requires_independent_reconciliation',$gate(array_replace_recursive($f,['properties'=>['master_split_parent_uuid'=>'original:OBJ_055']]),true,$l,$o),true),'División pendiente');
assertGate(in_array('no_original_operational_id',$gate(array_replace_recursive($f,['properties'=>['source_operational_id'=>null]]),true,$l,$o),true),'Copa nueva no emparejada por texto');
assertGate(in_array('gps_precision_over_15m',G::warnings($l,array_merge($o,['payload'=>array_merge($o['payload'],['gps_precision_m'=>17.1])])),true),'Aviso de GNSS (no confundido con prueba definitiva)');
assertGate(in_array('link_only_non_independent_evidence',G::warnings(array_merge($l,['evidence_type'=>'revision_mapa']),$o),true),'Aviso por evidencia cartográfica no independiente');
echo "OK: todos los escenarios de puerta documental SIGMAD V0.12.8\n";
