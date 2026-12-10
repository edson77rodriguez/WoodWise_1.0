<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Sigmad\MasterFieldDatasetGate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * V0.12.8 — Matriz exploratoria, SOLO LECTURA, entre maestro y campo.
 * La correspondencia proviene de field_crown_links de las misiones del mismo
 * analysis_job_id y NO se deduce por GPS, nombre declarado ni proximidad.
 * No escribe ni cambia flags de entrenamiento; no es un exportador COCO/YOLO.
 */
final class SigmadMasterFieldDatasetController extends Controller
{
    private function context(Request $request, string $analysisUuid): array
    {
        abort_unless($request->user()?->loadMissing('persona.rol')->persona?->rol?->nom_rol==='Administrador',403);
        abort_unless((bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',$analysisUuid),404);
        $analysis=DB::table('analysis_jobs')->where('uuid',$analysisUuid)->where('status','completed')->first(['id']);
        abort_unless($analysis,404);
        $root=storage_path('app/private/sigmad_master_v012/'.$analysisUuid);
        $manifestFile=$root.'/manifest_r67.json';$sourceFile=$root.'/master_candidate_r67.geojson';
        abort_unless(is_readable($manifestFile)&&is_readable($sourceFile),404);
        $manifest=json_decode((string)file_get_contents($manifestFile),true);
        abort_unless(is_array($manifest)&&($manifest['schema']??null)==='sigmad-master-preparation-v012'
            &&($manifest['analysis_uuid']??null)===$analysisUuid
            &&(int)($manifest['revision_no']??0)===67&&(int)($manifest['total_count']??0)===547,422);
        $sha=(string)($manifest['candidate_sha256']??'');
        abort_unless(strlen($sha)===64&&hash_equals($sha,(string)hash_file('sha256',$sourceFile)),409,
            'La copia base V67 y el manifiesto no coinciden.');
        foreach(['sigmad_master_annotation_heads','sigmad_master_geometry_review_heads','field_missions','field_crown_links','field_observations'] as $table) {
            abort_unless(Schema::hasTable($table),503,'Falta la tabla '.$table.'; verifica migraciones existentes.');
        }
        return [(int)$analysis->id,$sha];
    }

    private static function asArray($value): array
    {
        if (is_array($value)) return $value;
        if (is_string($value)) {
            $decoded=json_decode($value,true);
            if(is_array($decoded))return $decoded;
        }
        return [];
    }

    /**
     * La evaluación se recalcula a partir del último estado de ambas fuentes.
     * No persiste "aprobado" ni congela un match inválido por cambios posteriores.
     */
    private function audit(int $analysisId,string $analysisUuid,string $baseSha): array
    {
        $annotations=DB::table('sigmad_master_annotation_heads')
            ->where('analysis_uuid',$analysisUuid)->orderBy('annotation_uuid')->get();
        $geometryReviews=DB::table('sigmad_master_geometry_review_heads')
            ->where('analysis_uuid',$analysisUuid)->get()->keyBy('annotation_uuid');
        $links=DB::table('field_crown_links as l')
            ->join('field_missions as m','m.id','=','l.field_mission_id')
            ->where('m.analysis_job_id',$analysisId)->where('m.status','active')
            ->get(['l.operational_id','l.field_observation_id','l.decision','l.evidence_type',
                'l.justification','l.reviewed_at','m.uuid as mission_uuid','m.id_parcela']);
        $linksBySource=[];$uses=[];
        foreach($links as $l) {
            $id=(string)$l->operational_id;
            $linksBySource[$id][]=(array)$l;
            if($l->decision==='confirmada' && $l->field_observation_id!==null) {
                $uses[(int)$l->field_observation_id][(string)$l->operational_id]=true;
            }
        }
        $obsIds=[];
        foreach($links as $l)if($l->field_observation_id!==null)$obsIds[]=(int)$l->field_observation_id;
        $observations=[];
        if($obsIds){
            foreach(array_chunk(array_values(array_unique($obsIds)),500) as $chunk) {
                $found=DB::table('field_observations')->whereIn('id',$chunk)->get([
                    'id','uuid','id_parcela','grupo','tree_id','review_status','payload'
                ]);
                foreach($found as $obs) {
                    $entry=(array)$obs;
                    $entry['payload']=self::asArray($entry['payload']);
                    $observations[(int)$obs->id]=$entry;
                }
            }
        }
        // Misma identidad física dentro de una parcela en enlaces a copas distintas:
        // no equivale a dos árboles independientes aunque tengan dos observation_id.
        $treeUses=[];
        foreach($links as $l) {
            if($l->decision!=='confirmada' || $l->field_observation_id===null)continue;
            $o=$observations[(int)$l->field_observation_id]??null;
            if(!$o)continue;
            $tree=strtoupper(trim((string)($o['tree_id']??'')));
            if($tree==='')continue;
            $treeKey=(string)$o['id_parcela'].'|'.$tree;
            $treeUses[$treeKey][(string)$l->operational_id]=true;
        }
        $features=[];$sourceUses=[];
        foreach($annotations as $head) {
            $ft=self::asArray((string)$head->feature_json);
            $p=$ft['properties']??[];
            $source=trim((string)($p['source_operational_id']??''));
            if($source!=='')$sourceUses[$source]=($sourceUses[$source]??0)+1;
            $features[]=['head'=>$head,'feature'=>$ft,'source'=>$source];
        }
        $rows=[];$candidates=[];
        foreach($features as $entry) {
            $head=$entry['head'];$ft=$entry['feature'];$source=$entry['source'];
            $id=(string)$head->annotation_uuid;
            $review=$geometryReviews->get($id);
            $featureSha=hash('sha256',(string)$head->feature_json);
            $geometryCurrent=$review && $review->decision==='approved_geometry'
                &&hash_equals((string)$review->base_sha256,$baseSha)
                &&hash_equals((string)$review->feature_sha256,$featureSha)
                &&(int)$review->annotation_revision===(int)$head->revision_no
                &&hash_equals((string)$head->base_sha256,$baseSha);
            $matched=$linksBySource[$source]??[];
            $link=count($matched)===1?$matched[0]:null;
            $observation=$link&&$link['field_observation_id']!==null
                ?($observations[(int)$link['field_observation_id']]??null):null;
            $duplicateObservation=$link&&$link['field_observation_id']!==null
                &&count($uses[(int)$link['field_observation_id']]??[])>1;
            $tree= $observation ? strtoupper(trim((string)($observation['tree_id']??''))) : '';
            $treeKey=$observation ? ((string)$observation['id_parcela'].'|'.$tree) : '';
            $duplicateTree=$tree!=='' && count($treeUses[$treeKey]??[])>1;
            $blockers=MasterFieldDatasetGate::blockers($ft,(bool)$geometryCurrent,$link,$observation,
                count($matched)>1,(bool)$duplicateObservation,($sourceUses[$source]??0)>1,$duplicateTree);
            $warnings=MasterFieldDatasetGate::warnings($link,$observation);
            $p=$ft['properties']??[];
            $obsp=$observation['payload']??[];
            $row=[
                'annotation_uuid'=>$id,
                'source_operational_id'=>$source,
                'annotation_revision'=>(int)$head->revision_no,
                'geometry_feature_sha256'=>$featureSha,
                'geometry_approved_current'=>(bool)$geometryCurrent,
                'mask_species'=>(string)($p['species']??'ND'),
                'visibility'=>(string)($p['visibility']??'ND'),
                'boundary_confidence'=>(string)($p['boundary_confidence']??'ND'),
                'link_decision'=>$link['decision']??(count($matched)>1?'ambigua':'sin_vincular'),
                'link_evidence_type'=>$link['evidence_type']??null,
                'mission_uuid'=>$link['mission_uuid']??null,
                'id_parcela'=>$link['id_parcela']??null,
                'field_observation_id'=>$link['field_observation_id']??null,
                'field_observation_uuid'=>$observation['uuid']??null,
                'tree_id'=>$observation['tree_id']??null,
                'field_review_status'=>$observation['review_status']??null,
                'field_group'=>$observation['grupo']??null,
                'field_species'=>$obsp['especie']??null,
                'dap_cm'=>isset($obsp['dap_cm'])&&is_numeric($obsp['dap_cm'])?(float)$obsp['dap_cm']:null,
                'altura_m'=>isset($obsp['altura_m'])&&is_numeric($obsp['altura_m'])?(float)$obsp['altura_m']:null,
                'r_n_m'=>isset($obsp['r_n_m'])&&is_numeric($obsp['r_n_m'])?(float)$obsp['r_n_m']:null,
                'r_s_m'=>isset($obsp['r_s_m'])&&is_numeric($obsp['r_s_m'])?(float)$obsp['r_s_m']:null,
                'r_e_m'=>isset($obsp['r_e_m'])&&is_numeric($obsp['r_e_m'])?(float)$obsp['r_e_m']:null,
                'r_o_m'=>isset($obsp['r_o_m'])&&is_numeric($obsp['r_o_m'])?(float)$obsp['r_o_m']:null,
                'field_record_sha256'=>$observation?hash('sha256',json_encode($observation,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)):null,
                'candidate_ready'=>count($blockers)===0,
                'blockers'=>$blockers,'warnings'=>$warnings,
                'training_approved'=>false,
            ];
            $rows[]=$row;
            if($row['candidate_ready']) {
                $candidate=$ft;
                if(!is_array($candidate['properties']??null))$candidate['properties']=[];
                $candidate['properties']['sigmad_dataset_candidate']=true;
                $candidate['properties']['sigmad_training_approved']=false;
                $candidate['properties']['master_training_approved']=false;
                $candidate['properties']['sigmad_analysis_uuid']=$analysisUuid;
                $candidate['properties']['sigmad_master_revision']=$row['annotation_revision'];
                $candidate['properties']['sigmad_master_feature_sha256']=$featureSha;
                $candidate['properties']['sigmad_field_record_sha256']=$row['field_record_sha256'];
                $candidate['properties']['sigmad_field_observation_uuid']=$row['field_observation_uuid'];
                $candidate['properties']['sigmad_field_observation_id']=$row['field_observation_id'];
                $candidate['properties']['sigmad_field_tree_id']=$row['tree_id'];
                $candidate['properties']['sigmad_mission_uuid']=$row['mission_uuid'];
                $candidate['properties']['sigmad_id_parcela']=$row['id_parcela'];
                $candidate['properties']['sigmad_field_dap_cm']=$row['dap_cm'];
                $candidate['properties']['sigmad_field_altura_m']=$row['altura_m'];
                foreach(['r_n_m','r_s_m','r_e_m','r_o_m'] as $metric)$candidate['properties']['sigmad_field_'.$metric]=$row[$metric];
                $candidate['properties']['sigmad_split_assignment']='not_assigned';
                $candidates[]=$candidate;
            }
        }
        $tally=['versioned_crowns'=>count($rows),'current_geometry_reviews'=>0,'confirmed_links'=>0,'candidate_ready'=>count($candidates),'blocked'=>0];
        foreach($rows as $r){
            if($r['geometry_approved_current'])$tally['current_geometry_reviews']++;
            if($r['link_decision']==='confirmada')$tally['confirmed_links']++;
            if(!$r['candidate_ready'])$tally['blocked']++;
        }
        return ['stats'=>$tally,'rows'=>$rows,'features'=>$candidates];
    }

    /**
     * V0.13.1: fotografía de lectura de candidatos y geometrías versionadas
     * dentro de una sola transacción. Sin mutar Field ni el maestro V67.
     * Solo lectura y sometido a los mismos controles de administrador.
     */
    public function scientificSnapshot(Request $request,string $analysisUuid): array
    {
        [$analysisId,$sha]=$this->context($request,$analysisUuid);
        return DB::transaction(function() use($analysisId,$analysisUuid,$sha) {
            $audit=$this->audit($analysisId,$analysisUuid,$sha);
            $geometries=[];
            $heads=DB::table('sigmad_master_annotation_heads')
                ->where('analysis_uuid',$analysisUuid)->get(['annotation_uuid','feature_json']);
            foreach($heads as $head) {
                $data=self::asArray((string)$head->feature_json);
                $geometries[(string)$head->annotation_uuid]=$data['geometry']??null;
            }
            return ['base_sha256'=>$sha,'audit'=>$audit,'geometry_by_id'=>$geometries];
        },1);
    }

    public function index(Request $request,string $analysisUuid)
    {
        [$analysisId,$sha]=$this->context($request,$analysisUuid);
        $audit=DB::transaction(fn()=> $this->audit($analysisId,$analysisUuid,$sha),1);
        $query=$request->validate(['annotation_uuid'=>['nullable','string','max:128']]);
        $id=(string)($query['annotation_uuid']??'');
        $selected=null;
        foreach($audit['rows'] as $r)if($r['annotation_uuid']===$id){$selected=$r;break;}
        return response()->json([
            'schema'=>'sigmad-master-field-candidates-v0128',
            'analysis_uuid'=>$analysisUuid,'base_sha256'=>$sha,
            'stats'=>$audit['stats'],
            'selected'=>$selected,
            'rows'=>array_map(static fn($r)=>[
                'annotation_uuid'=>$r['annotation_uuid'],'source_operational_id'=>$r['source_operational_id'],
                'geometry_approved_current'=>$r['geometry_approved_current'],
                'link_decision'=>$r['link_decision'],'candidate_ready'=>$r['candidate_ready'],
                'blockers'=>$r['blockers'],'warnings'=>$r['warnings'],
                'tree_id'=>$r['tree_id'],'id_parcela'=>$r['id_parcela'],
                'mission_uuid'=>$r['mission_uuid'],
            ],$audit['rows']),
            'training_approved'=>false,
            'note'=>'No hay aprobación automática para entrenamiento; requiere partición espacial y verificación de referencia independiente.',
        ])->header('Cache-Control','private, no-store');
    }

    private static function safeCsv($val): string
    {
        $s=is_array($val)?implode('|',$val):($val===true?'true':($val===false?'false':(string)($val??'')));
        if(preg_match('/^[\x00-\x20]*[=+@\-]/u',$s))$s="'".$s;
        return '"'.str_replace('"','""',$s).'"';
    }

    public function csv(Request $request,string $analysisUuid)
    {
        [$analysisId,$sha]=$this->context($request,$analysisUuid);
        $rows=DB::transaction(fn()=> $this->audit($analysisId,$analysisUuid,$sha),1)['rows'];
        $keys=['analysis_uuid','annotation_uuid','source_operational_id','annotation_revision',
            'geometry_approved_current','mask_species','visibility','boundary_confidence',
            'link_decision','link_evidence_type','mission_uuid','id_parcela','field_observation_id',
            'field_observation_uuid','tree_id','field_review_status','field_group','field_species',
            'dap_cm','altura_m','r_n_m','r_s_m','r_e_m','r_o_m',
            'geometry_feature_sha256','field_record_sha256','candidate_ready','blockers','warnings','training_approved'];
        $out="\xEF\xBB\xBF".implode(',',array_map([self::class,'safeCsv'],$keys))."\r\n";
        foreach($rows as $r){$r['analysis_uuid']=$analysisUuid;$out.=implode(',',array_map([self::class,'safeCsv'],array_map(fn($k)=>$r[$k]??null,$keys)))."\r\n";}
        return response($out,200,[
            'Content-Type'=>'text/csv; charset=UTF-8',
            'Content-Disposition'=>'attachment; filename="SIGMAD_matriz_campo_UAV_'.$analysisUuid.'.csv"',
            'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff',
        ]);
    }

    public function candidates(Request $request,string $analysisUuid)
    {
        [$analysisId,$sha]=$this->context($request,$analysisUuid);
        $audit=DB::transaction(fn()=> $this->audit($analysisId,$analysisUuid,$sha),1);
        return response()->json([
            'type'=>'FeatureCollection','features'=>$audit['features'],
            'sigmad_export'=>[
                'schema'=>'sigmad-field-geometry-candidates-v0128','analysis_uuid'=>$analysisUuid,
                'base_sha256'=>$sha,'geometry_crs'=>'EPSG:4326',
                'field_data_snapshot'=>'hashed_at_export',
                'candidate_count'=>count($audit['features']),
                'ground_truth_certified'=>false,'training_approved'=>false,
                'train_test_partition'=>'not_assigned',
                'warning'=>'Candidatos preliminares, NO archivo listo para entrenar. Requiere revisión de correspondencias, auditoría de error y partición espacial sin fuga.',
            ],
        ],200,['Content-Disposition'=>'attachment; filename="SIGMAD_candidatos_PL_'.$analysisUuid.'.geojson"'])
            ->header('Cache-Control','private, no-store');
    }
}
