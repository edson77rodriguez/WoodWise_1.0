<?php

declare(strict_types=1);

namespace App\Support\Sigmad;

/**
 * V0.12.8. Elegibilidad EXPLORATORIA de pares copa–fuste.
 * La validez de un enlace manual y una geometría revisada no autoriza entrenamiento.
 * No sustituye un protocolo independiente de verdad terreno ni el split espacial.
 */
final class MasterFieldDatasetGate
{
    /** @return list<string> Códigos estables para CSV y pruebas científicas. */
    public static function blockers(
        array $feature,
        bool $geometryApprovedCurrent,
        ?array $link,
        ?array $observation,
        bool $ambiguousCrown,
        bool $duplicatedObservation,
        bool $duplicatedSource,
        bool $duplicatedTreeIdentity = false
    ): array {
        $p = $feature['properties'] ?? [];
        $reasons = [];
        if (!is_array($p)) return ['properties_invalid'];
        $source = trim((string)($p['source_operational_id'] ?? ''));
        if (!$geometryApprovedCurrent) $reasons[] = 'geometry_review_missing_or_stale';
        if ($source === '') $reasons[] = 'no_original_operational_id';
        if ($duplicatedSource) $reasons[] = 'duplicated_master_source_id';
        if ($ambiguousCrown) $reasons[] = 'ambiguous_mission_links';
        if (in_array((string)($p['review_status'] ?? ''), ['rejected','superseded','split'], true)) $reasons[] = 'inactive_or_split_mask';
        if (!empty($p['master_split_parent_uuid']) || !empty($p['master_split_children']) || !empty($p['master_split_requires_validation'])) {
            $reasons[] = 'split_requires_independent_reconciliation';
        }
        if (($p['species'] ?? null) !== 'PL') $reasons[] = 'mask_not_pinus_lawsonii';
        if (empty($link)) {
            $reasons[] = 'field_link_not_confirmed';
        } else {
            if (($link['decision'] ?? null) !== 'confirmada') $reasons[] = 'field_link_not_confirmed';
            if (empty($link['field_observation_id'])) $reasons[] = 'field_link_without_observation';
            if (!in_array(($link['evidence_type'] ?? ''), ['campo_independiente','fotografia','croquis','revision_mapa','otra'],true)) {
                $reasons[] = 'field_link_evidence_unknown';
            }
            if (strlen(trim((string)($link['justification'] ?? ''))) < 15) $reasons[] = 'field_link_evidence_incomplete';
        }
        if ($duplicatedObservation) $reasons[] = 'observation_used_by_multiple_crowns';
        if ($duplicatedTreeIdentity) $reasons[] = 'field_tree_id_used_by_multiple_crowns';
        if (empty($observation)) {
            $reasons[] = 'field_observation_missing';
        } else {
            $payload = $observation['payload'] ?? [];
            if (!is_array($payload)) $payload = [];
            if (trim((string)($observation['tree_id'] ?? '')) === '') $reasons[] = 'field_tree_identity_missing';
            if (($observation['review_status'] ?? null) !== 'validado') $reasons[] = 'field_record_not_validated';
            if (!in_array(($observation['grupo'] ?? null), ['A','B','H'], true)) $reasons[] = 'field_group_not_independent';
            if (($payload['especie'] ?? null) !== 'PL') $reasons[] = 'field_species_not_pinus_lawsonii';
            if (($payload['localizado'] ?? null) !== 'si') $reasons[] = 'field_tree_not_confirmed_located';
            if (($payload['estado'] ?? null) !== 'vivo') $reasons[] = 'field_tree_not_confirmed_alive';
            if ($link && (int)($link['id_parcela'] ?? -1) !== (int)($observation['id_parcela'] ?? -2)) $reasons[] = 'parcel_mismatch';
            foreach (['dap_cm','altura_m'] as $metric) {
                if (!is_numeric($payload[$metric] ?? null) || !is_finite((float)$payload[$metric]) || (float)$payload[$metric] <= 0) {
                    $reasons[] = 'field_'.$metric.'_missing';
                }
            }
            foreach (['r_n_m','r_s_m','r_e_m','r_o_m'] as $metric) {
                if (!is_numeric($payload[$metric] ?? null) || !is_finite((float)$payload[$metric]) || (float)$payload[$metric] < 0) {
                    $reasons[] = 'field_'.$metric.'_missing';
                }
            }
            // Declaraciones en el editor no son prueba, pero una contradicción sí bloquea.
            $declared = trim((string)($p['field_tree_id'] ?? ''));
            $actual = trim((string)($observation['tree_id'] ?? ''));
            if ($declared !== '' && $actual !== '' && $declared !== $actual) $reasons[] = 'declared_tree_id_disagrees';
        }
        return array_values(array_unique($reasons));
    }

    /** @return list<string> Advertencias NO excluyentes. */
    public static function warnings(?array $link, ?array $observation): array
    {
        if (!$observation) return [];
        $p = $observation['payload'] ?? [];
        if (!is_array($p)) return [];
        $w=[];
        if (!is_numeric($p['latitud'] ?? null) || !is_numeric($p['longitud'] ?? null)) $w[]='field_gps_absent';
        if (is_numeric($p['gps_precision_m'] ?? null) && (float)$p['gps_precision_m'] > 15) $w[]='gps_precision_over_15m';
        if ($link && !in_array(($link['evidence_type'] ?? ''),['campo_independiente','fotografia','croquis'],true)) $w[]='link_only_non_independent_evidence';
        if (($p['conf_altura'] ?? 'ND') === 'baja') $w[]='low_height_confidence';
        return $w;
    }
}
