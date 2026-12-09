<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Sigmad\GeometryReviewGate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * V0.12.7 — Revisión independiente de geometría. NUNCA aprueba entrenamiento.
 * Las decisiones son reversibles, registradas en eventos y vinculadas al SHA+revisión.
 */
final class SigmadMasterGeometryReviewController extends Controller
{
    private function access(Request $request, string $analysisUuid): string
    {
        abort_unless($request->user()?->loadMissing('persona.rol')->persona?->rol?->nom_rol === 'Administrador',403);
        abort_unless((bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',$analysisUuid),404);
        abort_unless(DB::table('analysis_jobs')->where('uuid',$analysisUuid)->where('status','completed')->exists(),404);
        $root=storage_path('app/private/sigmad_master_v012/'.$analysisUuid);
        $manifestFile=$root.'/manifest_r67.json';$sourceFile=$root.'/master_candidate_r67.geojson';
        abort_unless(is_readable($manifestFile)&&is_readable($sourceFile),404);
        $manifest=json_decode((string)file_get_contents($manifestFile),true);
        abort_unless(is_array($manifest) && ($manifest['schema']??'')==='sigmad-master-preparation-v012'
            && ($manifest['analysis_uuid']??'')===$analysisUuid
            && (int)($manifest['revision_no']??0)===67 && (int)($manifest['total_count']??0)===547,422);
        $sha=(string)($manifest['candidate_sha256']??'');
        abort_unless(strlen($sha)===64&&hash_equals($sha,(string)hash_file('sha256',$sourceFile)),409,
            'La capa base V67 no coincide con su manifiesto.');
        return $sha;
    }

    private function reviewStatus(?object $head, ?object $annotation, string $baseSha): array
    {
        $currentRevision=$annotation?(int)$annotation->revision_no:0;
        $currentHash=$annotation?hash('sha256',(string)$annotation->feature_json):null;
        $isCurrent=$head && $annotation && $head->base_sha256===$baseSha
            && (int)$head->annotation_revision===$currentRevision
            && hash_equals((string)$head->feature_sha256,(string)$currentHash);
        $approved=$isCurrent && $head->decision==='approved_geometry';
        return [
            'decision'=>$head?($isCurrent?$head->decision:'stale'):'not_reviewed',
            'approved_geometry'=>(bool)$approved,
            'stale'=>(bool)($head&&!$isCurrent),
            'annotation_revision'=>$currentRevision,
            'feature_sha256'=>$currentHash,
            'reviewed_revision'=>$head?(int)$head->annotation_revision:null,
            'evidence_type'=>$head?($head->evidence_type):null,
            'reason'=>$head?($head->reason):null,
            'reviewer_id'=>$head?($head->reviewer_id):null,
            'reviewed_at'=>$head?($head->updated_at):null,
            'training_approved'=>false,
            'field_identity_verified'=>false,
        ];
    }

    public function show(Request $request,string $analysisUuid)
    {
        $sha=$this->access($request,$analysisUuid);
        $input=$request->validate(['annotation_uuid'=>['required','string','max:128']]);
        $id=$input['annotation_uuid'];
        $head=DB::table('sigmad_master_annotation_heads')->where('analysis_uuid',$analysisUuid)
            ->where('annotation_uuid',$id)->first();
        $review=DB::table('sigmad_master_geometry_review_heads')->where('analysis_uuid',$analysisUuid)
            ->where('annotation_uuid',$id)->first();
        $events=DB::table('sigmad_master_geometry_review_events')->where('analysis_uuid',$analysisUuid)
            ->where('annotation_uuid',$id)->orderByDesc('id')->limit(12)
            ->get(['decision','annotation_revision','evidence_type','reason','reviewer_id','created_at']);
        return response()->json([
            'annotation_uuid'=>$id,'saved'=>!!$head,
            'status'=>$this->reviewStatus($review,$head,$sha),
            'blockers'=>$head?GeometryReviewGate::reasons(json_decode((string)$head->feature_json,true,512,JSON_THROW_ON_ERROR),(int)$head->revision_no):['Guarda primero una versión de esta máscara.'],
            'events'=>$events,
        ])->header('Cache-Control','private, no-store');
    }

    public function decide(Request $request,string $analysisUuid)
    {
        $sha=$this->access($request,$analysisUuid);
        abort_if((int)$request->server('CONTENT_LENGTH',0)>30000,413);
        $input=$request->validate([
            'annotation_uuid'=>['required','string','max:128'],
            'expected_revision'=>['required','integer','min:1'],
            'base_sha256'=>['required','string','size:64'],
            'decision'=>['required','in:approve,revoke'],
            'evidence_type'=>['required','in:ortomosaico_hd,fotografia_campo,cotejo_campo,otra'],
            'reason'=>['required','string','min:20','max:1000'],
        ]);
        abort_unless(hash_equals($sha,$input['base_sha256']),409,'La capa base cambió. Recarga.');
        $reason=trim($input['reason']);
        if(mb_strlen($reason)<20)throw ValidationException::withMessages(['reason'=>'Documenta evidencia y límite de incertidumbre (mínimo 20 caracteres).']);
        $id=$input['annotation_uuid'];
        $actor=$request->user()?->getKey();
        $decision=$input['decision']==='approve'?'approved_geometry':'revoked';
        $result=DB::transaction(function()use($id,$analysisUuid,$sha,$input,$actor,$reason,$decision) {
            // Operación serializada con revisiones concurrentes de la misma copa.
            $annotation=DB::table('sigmad_master_annotation_heads')->where('analysis_uuid',$analysisUuid)
                ->where('annotation_uuid',$id)->lockForUpdate()->first();
            abort_unless($annotation,409,'Primero guarda la copa. No se aprueba el maestro sin una versión local documentada.');
            abort_unless(hash_equals($sha,(string)$annotation->base_sha256),409,'Hash del maestro incompatible.');
            abort_unless((int)$annotation->revision_no===(int)$input['expected_revision'],409,
                'La copa cambió en otra sesión. Actualiza antes de decidir.');
            $feature=json_decode((string)$annotation->feature_json,true,512,JSON_THROW_ON_ERROR);
            abort_unless(is_array($feature) && ($feature['type']??'')==='Feature'
                && ($feature['properties']['annotation_uuid']??null)===$id,409,'Anotación persistida incompatible.');
            if($decision==='approved_geometry') {
                $problems=GeometryReviewGate::reasons($feature,(int)$annotation->revision_no);
                if($problems)throw ValidationException::withMessages(['geometry_review'=>$problems]);
            }
            $featureSha=hash('sha256',(string)$annotation->feature_json);
            $old=DB::table('sigmad_master_geometry_review_heads')->where('analysis_uuid',$analysisUuid)
                ->where('annotation_uuid',$id)->lockForUpdate()->first();
            if($decision==='revoked')abort_unless($old && $old->decision==='approved_geometry',422,
                'No hay un dictamen de geometría aprobado que revocar.');
            if($old && $old->decision===$decision && (int)$old->annotation_revision===(int)$annotation->revision_no
                && hash_equals((string)$old->feature_sha256,$featureSha)) {
                abort(409,'Esta decisión ya está guardada para la versión actual.');
            }
            $data=[
                'analysis_uuid'=>$analysisUuid,'annotation_uuid'=>$id,
                'base_sha256'=>$sha,'annotation_revision'=>(int)$annotation->revision_no,
                'feature_sha256'=>$featureSha,'decision'=>$decision,
                'evidence_type'=>$input['evidence_type'],'reason'=>$reason,'reviewer_id'=>$actor,
            ];
            if($old)DB::table('sigmad_master_geometry_review_heads')->where('id',$old->id)->update(array_merge($data,['updated_at'=>now()]));
            else DB::table('sigmad_master_geometry_review_heads')->insert(array_merge($data,['created_at'=>now(),'updated_at'=>now()]));
            DB::table('sigmad_master_geometry_review_events')->insert(array_merge($data,['created_at'=>now()]));
            return ['ok'=>true,'annotation_uuid'=>$id,'status'=>$this->reviewStatus((object)array_merge($data,['updated_at'=>now()]),$annotation,$sha)];
        },3);
        return response()->json($result)->header('Cache-Control','private, no-store');
    }

    private static function csvCell($value): string
    {
        $s=(string)($value??'');
        // Evitar inyección de fórmulas al abrir CSV en Excel/LibreOffice.
        if(preg_match('/^\s*[=+\-@\t\r]/u',$s))$s="'".$s;
        return '"'.str_replace('"','""',$s).'"';
    }

    public function exportCsv(Request $request,string $analysisUuid)
    {
        $sha=$this->access($request,$analysisUuid);
        $rows=DB::table('sigmad_master_geometry_review_heads')->where('analysis_uuid',$analysisUuid)
            ->orderBy('annotation_uuid')->get();
        $headers=['analysis_uuid','annotation_uuid','decision_actual','decision_registrada','annotation_revision','revision_revisada','base_sha256','feature_sha256','evidence_type','reviewer_id','fecha','motivo','identidad_campo_verificada','aprobada_para_entrenamiento'];
        $output="\xEF\xBB\xBF".implode(',',array_map([self::class,'csvCell'],$headers))."\r\n";
        foreach($rows as $r) {
            $feature=DB::table('sigmad_master_annotation_heads')->where('analysis_uuid',$analysisUuid)
                ->where('annotation_uuid',$r->annotation_uuid)->first();
            $status=$this->reviewStatus($r,$feature,$sha);
            $output.=implode(',',array_map([self::class,'csvCell'],[
                $analysisUuid,$r->annotation_uuid,$status['decision'],$r->decision,
                $status['annotation_revision'],$r->annotation_revision,$r->base_sha256,$r->feature_sha256,
                $r->evidence_type,$r->reviewer_id,$r->updated_at,$r->reason,'no','no',
            ]))."\r\n";
        }
        return response($output,200,[
            'Content-Type'=>'text/csv; charset=UTF-8',
            'Content-Disposition'=>'attachment; filename="SIGMAD_revision_geometrica_'.$analysisUuid.'.csv"',
            'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff',
        ]);
    }

    public function exportGeojson(Request $request,string $analysisUuid)
    {
        $sha=$this->access($request,$analysisUuid);
        $rows=DB::table('sigmad_master_geometry_review_heads')->where('analysis_uuid',$analysisUuid)
            ->where('decision','approved_geometry')->orderBy('annotation_uuid')->get();
        $features=[];
        foreach($rows as $r) {
            $annotation=DB::table('sigmad_master_annotation_heads')->where('analysis_uuid',$analysisUuid)
                ->where('annotation_uuid',$r->annotation_uuid)->first();
            $status=$this->reviewStatus($r,$annotation,$sha);
            if(!$status['approved_geometry'])continue; // Protege de cambios posteriores.
            $feature=json_decode((string)$annotation->feature_json,true,512,JSON_THROW_ON_ERROR);
            // El hash/revisión vigente demuestra que el registro es exactamente
            // el aprobado; la validación conservadora ya se ejecutó al decidir.
            // Evitamos aquí repetir O(n²) por copa en descargas grandes.
            if(($feature['geometry']['type']??null)!=='Polygon')continue;
            $feature['properties']['geometry_review_status']='approved_geometry';
            $feature['properties']['geometry_review_revision']=(int)$annotation->revision_no;
            $feature['properties']['geometry_review_feature_sha256']=$r->feature_sha256;
            $feature['properties']['field_identity_verified']=false;
            $feature['properties']['master_training_approved']=false;
            $features[]=$feature;
        }
        return response()->json([
            'type'=>'FeatureCollection','features'=>$features,
            'sigmad_export'=>[
                'schema'=>'sigmad-geometry-review-v0127','analysis_uuid'=>$analysisUuid,
                'base_sha256'=>$sha,'crs'=>'EPSG:4326',
                'only_current_geometry_reviews'=>true,
                'is_field_ground_truth'=>false,'training_approved'=>false,
                'warning'=>'Inventario de contornos revisados visualmente; NO conjunto de entrenamiento ni verdad de campo.',
            ],
        ],200,['Content-Disposition'=>'attachment; filename="SIGMAD_geometrias_revisadas_'.$analysisUuid.'.geojson"'])
            ->header('Cache-Control','private, no-store');
    }
}
