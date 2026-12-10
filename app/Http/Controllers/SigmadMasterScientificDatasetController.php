<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Sigmad\ScientificDatasetReport;
use Illuminate\Http\Request;

/**
 * V0.13.1 — Auditoría del dataset científico. SOLO LECTURA.
 * No exporta etiquetas de entrenamiento; no adjudica split ni publica verdades.
 * Contexto de autenticación/V67 heredado del validador de V0.12.8.
 */
final class SigmadMasterScientificDatasetController extends Controller
{
    public function __construct(private SigmadMasterFieldDatasetController $fieldDataset) {}

    private function report(Request $request, string $analysisUuid): array
    {
        $snapshot=$this->fieldDataset->scientificSnapshot($request,$analysisUuid);
        return ScientificDatasetReport::build($snapshot,$analysisUuid);
    }

    public function audit(Request $request,string $analysisUuid)
    {
        $report=$this->report($request,$analysisUuid);
        $q=$request->validate(['annotation_uuid'=>['nullable','string','max:128']]);
        $selected=null;
        foreach($report['rows'] as $r){
            if($r['annotation_uuid']===($q['annotation_uuid']??null)){$selected=$r;break;}
        }
        $report['selected']=$selected;
        // Lista compacta; no exponer todas las medidas de todos los árboles en cada repintado.
        $report['rows']=array_map(static fn(array $r)=>[
            'annotation_uuid'=>$r['annotation_uuid'],
            'preseleccion_exploratoria'=>$r['preseleccion_exploratoria'],
            'candidate_documental'=>$r['candidate_documental'],
            'area_uav_m2'=>$r['area_uav_m2'],
            'diametro_equivalente_uav_m'=>$r['diametro_equivalente_uav_m'],
            'area_elipse_campo_m2'=>$r['area_elipse_campo_m2'],
            'diferencia_area_pct_exploratoria'=>$r['diferencia_area_pct_exploratoria'],
            'visibility'=>$r['visibility'],
            'id_parcela'=>$r['id_parcela'],
            'blockers_documentales'=>$r['blockers_documentales'],
            'blockers_preseleccion'=>$r['blockers_preseleccion'],
            'advertencias'=>$r['advertencias'],
        ],$report['rows']);
        return response()->json($report)->header('Cache-Control','private, no-store');
    }

    private static function csvSafe($val): string
    {
        if (is_array($val)) $s=implode('|',array_map('strval',$val));
        elseif ($val===true) $s='true';
        elseif ($val===false) $s='false';
        else $s=(string)($val??'');
        // Evita fórmulas CSV en aplicaciones ofimáticas.
        if(preg_match('/^[\x00-\x20]*[=+@\-]/u',$s))$s="'".$s;
        return '"'.str_replace('"','""',$s).'"';
    }

    public function csv(Request $request,string $analysisUuid)
    {
        $report=$this->report($request,$analysisUuid);
        $keys=array_keys($report['rows'][0]??[
            'analysis_uuid'=>'','annotation_uuid'=>'','preseleccion_exploratoria'=>false,'training_approved'=>false]);
        return response()->streamDownload(static function() use($report,$keys) {
            $out=fopen('php://output','w');fwrite($out,"\xEF\xBB\xBF");
            fwrite($out,implode(',',array_map([self::class,'csvSafe'],$keys))."\r\n");
            foreach($report['rows'] as $r) {
                fwrite($out,implode(',',array_map([self::class,'csvSafe'],array_map(static fn($key)=>$r[$key]??null,$keys)))."\r\n");
            }
            fclose($out);
        },'SIGMAD_V0131_MATRIZ_CIENTIFICA_'.substr($analysisUuid,0,8).'.csv',[
            'Content-Type'=>'text/csv; charset=UTF-8',
            'Cache-Control'=>'private, no-store',
            'X-Content-Type-Options'=>'nosniff',
        ]);
    }

    public function manifest(Request $request,string $analysisUuid)
    {
        $report=$this->report($request,$analysisUuid);
        unset($report['rows']);
        $report['generated_at_utc']=gmdate('c');
        $report['interpretation']='Preselección exploratoria de copas versionadas. Sin autorización para entrenamiento, sin partición train/val/test y sin certificación de referencia independiente.';
        return response()->json($report,200,[
            'Content-Disposition'=>'attachment; filename="SIGMAD_V0131_MANIFIESTO_'.substr($analysisUuid,0,8).'.json"',
            'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff',
        ]);
    }
}
