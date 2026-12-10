<?php

declare(strict_types=1);

namespace App\Support\Sigmad;

/**
 * V0.13.1: preselección EXPLORATORIA, nunca autorización de entrenamiento.
 * Consume la compuerta de V0.12.8: no infiere vínculos por GPS/ID.
 */
final class ScientificDatasetReport
{
    public const SCHEMA = 'sigmad-master-scientific-preselection-v0131';

    /** @return array<string,mixed> */
    public static function build(array $snapshot, string $analysisUuid): array
    {
        $audit=$snapshot['audit'] ?? [];
        $rawRows=$audit['rows'] ?? [];
        $geometryById=$snapshot['geometry_by_id'] ?? [];
        $rows=[];
        $preselected=0;
        $parcels=[];
        $visibility=['F'=>0,'M'=>0,'D'=>0,'MD'=>0,'ND'=>0];
        foreach ($rawRows as $r) {
            $id=(string)$r['annotation_uuid'];
            $geometry=$geometryById[$id]??null;
            $m=ScientificDatasetMetrics::crown(is_array($geometry)?$geometry:null);
            $f=ScientificDatasetMetrics::compareField($r,$m['area_m2']);
            $blockers=array_values(array_unique((array)($r['blockers']??[])));
            $warnings=array_values(array_unique((array)($r['warnings']??[])));
            $reasons=[];
            if (empty($r['candidate_ready'])) $reasons[]='candidate_documentation_incomplete';
            if ($m['issue']!==null) $reasons[]='uav_geometry_metrics_invalid';
            $evidence=(string)($r['link_evidence_type']??'');
            if ($evidence !== 'campo_independiente') $reasons[]='independent_field_link_evidence_unverified';
            $v=(string)($r['visibility']??'ND');
            if (!in_array($v,['F','M','D','MD'],true)) $reasons[]='visibility_unclassified';
            if (!in_array((string)($r['boundary_confidence']??'ND'),['alta','media'],true)) {
                $reasons[]='boundary_confidence_unverified';
            }
            if ($f['field_ellipse_area_m2']===null) {
                $reasons[]='field_crown_dimensions_unusable';
                $warnings[]='field_crown_ellipse_unavailable';
            } elseif ($f['area_ratio_uav_field']!==null &&
                ($f['area_ratio_uav_field'] < 0.5 || $f['area_ratio_uav_field'] > 2.0)) {
                // Diferencia exploratoria, NO evidencia de segmentación incorrecta.
                $warnings[]='large_uav_field_ellipse_difference_exploratory';
            }
            if (($r['field_review_status']??null)==='validado' &&
                (empty($r['field_record_sha256']) || empty($r['geometry_feature_sha256']))) {
                $reasons[]='missing_version_fingerprints';
            }
            $ready=count($reasons)===0;
            if ($ready) {
                $preselected++;
                $parcels[(string)($r['id_parcela']??'')]=true;
                $visibility[$v]++;
            }
            $row=[
                'analysis_uuid'=>$analysisUuid,
                'annotation_uuid'=>$id,
                'source_operational_id'=>$r['source_operational_id']??null,
                'annotation_revision'=>$r['annotation_revision']??null,
                'geometry_feature_sha256'=>$r['geometry_feature_sha256']??null,
                'field_record_sha256'=>$r['field_record_sha256']??null,
                'field_observation_uuid'=>$r['field_observation_uuid']??null,
                'field_observation_id'=>$r['field_observation_id']??null,
                'tree_id'=>$r['tree_id']??null,
                'id_parcela'=>$r['id_parcela']??null,
                'mission_uuid'=>$r['mission_uuid']??null,
                'mask_species'=>$r['mask_species']??null,
                'field_species'=>$r['field_species']??null,
                'visibility'=>$v,
                'boundary_confidence'=>$r['boundary_confidence']??null,
                'link_decision'=>$r['link_decision']??null,
                'link_evidence_type'=>$r['link_evidence_type']??null,
                'field_review_status'=>$r['field_review_status']??null,
                'field_group'=>$r['field_group']??null,
                'dap_cm'=>$r['dap_cm']??null,
                'altura_m'=>$r['altura_m']??null,
                'area_uav_m2'=>$m['area_m2'],
                'perimetro_uav_m'=>$m['perimeter_m'],
                'diametro_equivalente_uav_m'=>$m['diameter_eq_m'],
                'circularidad_uav'=>$m['circularity'],
                'area_method'=>$m['method'],
                'diameter_ns_field_m'=>$f['diameter_ns_m'],
                'diameter_eo_field_m'=>$f['diameter_eo_m'],
                'area_elipse_campo_m2'=>$f['field_ellipse_area_m2'],
                'area_uav_entre_elipse_campo'=>$f['area_ratio_uav_field'],
                'diferencia_area_pct_exploratoria'=>$f['area_rel_difference_pct'],
                'candidate_documental'=>(bool)($r['candidate_ready']??false),
                'preseleccion_exploratoria'=>$ready,
                'blockers_documentales'=>$blockers,
                'blockers_preseleccion'=>$reasons,
                'advertencias'=>$warnings,
                // Única unidad de partición espacial propuesta: parcela de campo.
                // Ninguna asignación train/val/test automática.
                'grupo_particion_propuesto'=>($r['id_parcela']!==null?'parcela:'.$r['id_parcela']:null),
                'split_asignado'=>null,
                'referencia_independiente_certificada'=>false,
                'training_approved'=>false,
            ];
            $rows[]=$row;
        }
        usort($rows,static fn($a,$b)=>strcmp((string)$a['annotation_uuid'],(string)$b['annotation_uuid']));
        $snapshotHash=hash('sha256',json_encode($rows,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
        return [
            'schema'=>self::SCHEMA,
            'analysis_uuid'=>$analysisUuid,
            'base_sha256'=>$snapshot['base_sha256']??null,
            'snapshot_sha256'=>$snapshotHash,
            'stats'=>[
                'versioned_annotations'=>count($rows),
                'documentary_candidates'=>(int)($audit['stats']['candidate_ready']??0),
                'exploratory_preselected'=>$preselected,
                'not_preselected'=>count($rows)-$preselected,
                'parcel_groups_preselected'=>count($parcels),
                'visibility_preselected'=>$visibility,
            ],
            'rules'=>[
                'candidate_gate'=>'sigmad-master-field-candidates-v0128',
                'additional_evidence_required'=>'campo_independiente',
                'geometry_metric_method'=>'wgs84_local_tangent_approx_v1',
                'field_crown_area_method'=>'pi*(r_n+r_s)*(r_e+r_o)/4',
                'geometry_qa_gate'=>'approved_geometry_current_version',
                'default_individual_measurement_uncertainty'=>'not_measured',
                'partition_unit'=>'id_parcela',
                'sample_split_assigned'=>false,
                'ground_truth_certified'=>false,
                'training_approved'=>false,
            ],
            'rows'=>$rows,
        ];
    }
}
