<?php

namespace App\Services;

use RuntimeException;

/** Exact contract of the currently deployed B08-ANALYSIS-R100 API. */
final class SigmadB08Contract
{
    public const VERSION = 'B08-ANALYSIS-R100';
    public const MODEL = 'f15738e89d70667a754b12d58c08a97ca120cd4c295856e874d48a551bc0a75d';
    public const MODEL_ID = 'SIGMAD-V1-EXP-20261218T031905720806Z_6cf8045e';
    public const AUTH = 'AUTORIZO ESCENARIO HIPOTETICO PINUS LAWSONII SIN VALIDACION DE CAMPO';
    public const STRICT = 'ESTRICTO';
    public const SCENARIO = 'ESCENARIO_HIPOTETICO';
    public const MIN_AREA = 12.723483408950589;
    public const MAX_AREA = 180.58686627201547;
    public const FILES = ['manifest'=>'manifest_V09U.json', 'predictors_csv'=>'predictors_provisional.csv', 'geojson'=>'primary_objects_hybrid_V09U.geojson', 'qa_csv'=>'qa_V09U.csv', 'audit_json'=>'audit_B07.json'];
    public const TOTALS = ['area_basal_m2','volumen_m3','biomasa_fuste_kg','biomasa_ramas_kg','biomasa_fuste_ramas_kg','carbono_kg','co2_equivalente_kg'];
    private const FLAGS = ['uso_operacional_certificado','incertidumbre_calibrada','validacion_externa_independiente'];

    public static function need(bool $condition, string $message): void
    {
        if (!$condition) throw new RuntimeException('B08: '.$message);
    }
    public static function key(array $request): string
    {
        $identity = ['analysis_uuid'=>$request['analysis_uuid'], 'manifest_sha256'=>$request['manifest_sha256'], 'modelo_sha256'=>self::MODEL, 'version'=>self::VERSION, 'modo'=>$request['mode']];
        ksort($identity, SORT_STRING);
        return hash('sha256', json_encode($identity, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
    private static function number(mixed $n): bool
    {
        return (is_float($n) || is_int($n)) && is_finite((float) $n) && $n > 0;
    }
    private static function close(mixed $a, float $b): bool
    {
        return self::number($a) && abs((float)$a-$b) <= max(1e-8, abs($b)*1e-9);
    }
    private static function sameKeys(array $a, array $keys): bool
    {
        $actual = array_keys($a); sort($actual); sort($keys); return $actual === $keys;
    }
    public static function validate(array $d, array $req, array $hashes): array
    {
        $scenario = $req['mode'] === self::SCENARIO;
        self::need(in_array($req['mode'], [self::STRICT,self::SCENARIO], true), 'modo inválido');
        self::need(($scenario && ($req['authorization'] ?? null) === self::AUTH) || (!$scenario && !isset($req['authorization'])), 'autorización incompatible');
        foreach (['analysis_uuid','mosaic_uuid','project_uuid','manifest_sha256','mode'] as $k) self::need(($d[$k] ?? null) === $req[$k], 'identidad incompatible: '.$k);
        foreach (['modelo_sha256'=>self::MODEL,'modelo_id'=>self::MODEL_ID,'version_adaptador'=>self::VERSION,'execution_key'=>self::key($req),'manifest_implementation_version'=>'V0.10.2-B07','equivalencia_metodologica_entrenamiento'=>'PENDIENTE','estado'=>$scenario?'B08_SCENARIO_CALCULADO':'B08_ESTRICTO_CALCULADO','alcance'=>$scenario?'SUMA_CONDICIONADA_DE_CANDIDATOS_FILTRADOS_NO_INVENTARIO':'SIN_EVIDENCIA_INDIVIDUAL_NO_INVENTARIO'] as $k=>$v) self::need(($d[$k] ?? null) === $v, 'contrato incompatible: '.$k);
        foreach (self::FLAGS as $k) self::need(($d[$k] ?? null) === false, 'bandera científica incompatible');
        self::need(!$scenario || (($d['autorizacion'] ?? null) === self::AUTH && ($d['version_escenario'] ?? null) === self::VERSION), 'escenario incompatible');
        self::need(is_array($d['artifact_sha256'] ?? null) && self::sameKeys($d['artifact_sha256'], array_values(self::FILES)), 'catálogo de artefactos incompatible');
        foreach (self::FILES as $filename) self::need(isset($hashes[$filename]) && ($d['artifact_sha256'][$filename] ?? null) === $hashes[$filename], 'hash incompatible: '.$filename);
        self::need(($d['rango_m2'] ?? null) === [self::MIN_AREA,self::MAX_AREA], 'dominio incompatible');
        $rows = $d['candidatos'] ?? null;
        self::need(is_array($rows) && array_is_list($rows) && count($rows)<=5000, 'lista de candidatos incompatible');
        $ids=[]; $pre=0; $domain=0; $potential=0; $included=0; $totals=array_fill_keys(self::TOTALS,0.0);
        foreach ($rows as $r) {
            self::need(is_array($r), 'candidato inválido');
            $id=$r['operational_id'] ?? null;
            self::need(is_string($id) && trim($id)===$id && strlen($id)>0 && strlen($id)<=512 && !isset($ids['id:'.$id]), 'identificador inválido o repetido');
            $ids['id:'.$id]=true;
            $a=$r['crown_area_m2'] ?? null;
            self::need(self::number($a) && self::number($r['area_recalculada_m2'] ?? null) && abs($a-$r['area_recalculada_m2']) <= max(1e-6, $a*1e-8), 'área incompatible');
            $p=$r['b05_preliminary_candidate'] ?? null;
            $in=$a>=self::MIN_AREA && $a<=self::MAX_AREA;
            self::need(is_bool($p) && $p===in_array($r['b05_status'] ?? null,['corroborada_provisional','unilateral_provisional'],true) && ($r['dentro_dominio'] ?? null)===$in && ($r['potencial_preliminar'] ?? null)===($p&&$in), 'filtros incompatibles');
            $pre+=(int)$p; $domain+=(int)$in; $potential+=(int)($p&&$in);
            foreach (['species_name','species_source','crown_validation_source','estimaciones_estrictas'] as $k) self::need(array_key_exists($k,$r) && $r[$k]===null, 'evidencia/estimación estricta incompatible');
            self::need(($r['species_status'] ?? null)==='DESCONOCIDA' && ($r['crown_validated'] ?? null)===false && ($r['regression_eligible'] ?? null)===false && ($r['estado_estricto'] ?? null)==='ABSTENCION' && ($r['motivo_estricto'] ?? null)==='ESPECIE_NO_ELEGIBLE_O_NO_CONFIRMADA', 'restricción estricta incompatible');
            if (!$scenario) {
                self::need(!array_key_exists('estimaciones_condicionadas',$r), 'escenario mezclado con modo estricto');
                continue;
            }
            foreach (self::FLAGS as $k) self::need(($r[$k] ?? null)===false,'bandera individual incompatible');
            self::need(array_key_exists('incertidumbre_individual',$r) && $r['incertidumbre_individual']===null && ($r['modo'] ?? null)===self::SCENARIO, 'incertidumbre/modo incompatible');
            $eligible=$p&&$in;
            $values=$r['estimaciones_condicionadas'] ?? null;
            self::need(array_key_exists('estimaciones_condicionadas',$r) && ($r['estado_escenario'] ?? null)===($eligible?'ESTIMACION_CONDICIONADA':'EXCLUIDO_ESCENARIO'), 'estado escenario incompatible');
            if (!$eligible) {
                self::need($values===null && array_key_exists('species_hypothesis',$r) && $r['species_hypothesis']===null && array_key_exists('species_hypothesis_source',$r) && $r['species_hypothesis_source']===null,'exclusión con valores');
                continue;
            }
            self::need(($r['species_hypothesis'] ?? null)==='Pinus lawsonii' && ($r['species_hypothesis_source'] ?? null)==='SUPUESTO_EXPLICITO_AUTORIZADO', 'hipótesis incompatible');
            self::need(is_array($values) && self::sameKeys($values, array_merge(['dap_cm','altura_m'],self::TOTALS)), 'variables incompletas');
            foreach ($values as $v) self::need(self::number($v),'estimación no física');
            self::need(self::close($values['area_basal_m2'], M_PI*$values['dap_cm']**2/40000) && self::close($values['biomasa_fuste_ramas_kg'], $values['biomasa_fuste_kg']+$values['biomasa_ramas_kg']) && self::close($values['carbono_kg'],0.5*$values['biomasa_fuste_ramas_kg']) && self::close($values['co2_equivalente_kg'],$values['carbono_kg']*44/12),'relación dasométrica incompatible');
            foreach (self::TOTALS as $k) $totals[$k]+=$values[$k];
            $included++;
        }
        $n=count($rows); $s=$d['resumen'] ?? [];
        foreach (['candidatos'=>$n,'preliminares'=>$pre,'dentro_dominio'=>$domain,'potenciales_preliminares'=>$potential,'elegibles_estrictos'=>0] as $k=>$v) self::need(($s[$k] ?? null)===$v,'conteo incompatible: '.$k);
        $strict=$d['control_estricto'] ?? [];
        self::need(($strict['n_recibidos'] ?? null)===$n && ($strict['n_estimados'] ?? null)===0 && ($strict['n_abstenciones'] ?? null)===$n && array_key_exists('totales',$strict) && $strict['totales']===null && ($strict['motivos'] ?? null)===($n?['ESPECIE_NO_ELEGIBLE_O_NO_CONFIRMADA'=>$n]:[]), 'control estricto incompatible');
        if ($scenario) {
            $s=$d['resumen_escenario'] ?? [];
            foreach (['n_candidatos'=>$n,'n_estrictos'=>0,'n_condicionados'=>$included,'n_excluidos_escenario'=>$n-$included] as $k=>$v) self::need(($s[$k] ?? null)===$v,'conteo escenario incompatible');
            self::need($included===$potential && array_key_exists('sumas_condicionadas',$s),'escenario incompleto');
            if (!$included) self::need($s['sumas_condicionadas']===null,'sumas sin candidatos');
            else {
                self::need(is_array($s['sumas_condicionadas']) && self::sameKeys($s['sumas_condicionadas'],self::TOTALS),'sumas incompatibles');
                foreach ($totals as $k=>$v) self::need(self::close($s['sumas_condicionadas'][$k],$v),'suma inconsistente: '.$k);
            }
        } else self::need(array_key_exists('resumen_escenario',$d) && $d['resumen_escenario']===null,'escenario no solicitado');
        return ['n_candidates'=>$n,'n_strict'=>0,'n_conditional'=>$included];
    }
}
