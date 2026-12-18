<?php

namespace App\Services;

use RuntimeException;

/** Descriptive statistics only, derived from the validated B08 map projection. */
final class SigmadB09Inventory
{
    public const VERSION = 'B09-INVENTORY-R100';
    private const VARIABLES = ['dap_cm','altura_m','volumen_m3','area_basal_m2','biomasa_fuste_kg','biomasa_ramas_kg','biomasa_fuste_ramas_kg','carbono_kg','co2_equivalente_kg'];

    private static function need(bool $ok): void
    {
        if (!$ok) throw new RuntimeException('B09: resultados B08 incompatibles');
    }

    private static function positive(mixed $v): bool
    {
        return (is_int($v) || is_float($v)) && is_finite((float)$v) && $v>0;
    }

    private static function close(float $a, float $b): bool
    {
        return is_finite($a) && is_finite($b) && abs($a-$b)<=max(1e-8,abs($b)*1e-9);
    }

    /** Sample SD (n-1), CV descriptive, linear-interpolated quantiles (type 7). */
    public static function describe(array $v): ?array
    {
        if (!$v) return null;
        foreach ($v as $x) self::need(self::positive($x));
        sort($v,SORT_NUMERIC);
        $n=count($v); $sum=array_sum($v); $mean=$sum/$n;
        $ss=0.0; $sq=0.0;
        foreach ($v as $x) { $ss+=($x-$mean)**2; $sq+=$x**2; }
        $sd=$n>1?sqrt($ss/($n-1)):null;
        $quantile=static function(float $p) use ($v,$n): float {
            $i=($n-1)*$p; $lo=(int)floor($i); $hi=(int)ceil($i);
            return $v[$lo]+($v[$hi]-$v[$lo])*($i-$lo);
        };
        $out=['n'=>$n,'sum'=>$sum,'mean'=>$mean,'quadratic_mean'=>sqrt($sq/$n),'min'=>$v[0],'max'=>$v[$n-1],
            'median'=>$quantile(.5),'q1'=>$quantile(.25),'q3'=>$quantile(.75),'sd'=>$sd,'cv_pct'=>$sd===null?null:100*$sd/$mean];
        foreach ($out as $x) self::need($x===null || is_finite((float)$x));
        return $out;
    }

    /** Fixed, left-closed/right-open bins; show zero classes between occupied bins. */
    public static function histogram(array $v, int $width): array
    {
        self::need($width>0);
        if (!$v) return [];
        $counts=[];
        foreach ($v as $x) {
            self::need(self::positive($x) && $x<1e7);
            $index=(int)floor($x/$width);
            $counts[$index]=($counts[$index]??0)+1;
        }
        $min=min(array_keys($counts)); $max=max(array_keys($counts));
        // Never allocate an unbounded array if persisted data are implausible.
        self::need($max-$min<=200);
        $bins=[];
        for($i=$min;$i<=$max;$i++) $bins[]=['lo'=>$i*$width,'hi'=>($i+1)*$width,'n'=>$counts[$i]??0];
        return $bins;
    }

    public static function fromMapData(array $b08): array
    {
        if (!empty($b08['error'])) return ['state'=>'unavailable'];
        $strict=$b08['strict']??null; $scenario=$b08['scenario']??null;
        if (!$strict && !$scenario) return ['state'=>'not_evaluated'];
        $control=$strict['control']??$scenario['control']??null;
        $rows=$b08['rows']??null;
        self::need(is_array($control) && is_array($rows) && count($rows)<=5000);
        $n=count($rows);
        self::need(($control['n_recibidos']??null)===$n && ($control['n_estimados']??null)===0 && ($control['n_abstenciones']??null)===$n && array_key_exists('totales',$control) && $control['totales']===null);
        $sourceSummary=$strict['summary']??$scenario['summary']??[];
        self::need(($sourceSummary['candidatos']??null)===$n && ($sourceSummary['elegibles_estrictos']??null)===0);
        foreach (['preliminares','dentro_dominio','potenciales_preliminares'] as $k) self::need(is_int($sourceSummary[$k]??null) && $sourceSummary[$k]>=0 && $sourceSummary[$k]<=$n);
        if ($strict && $scenario) self::need($strict['control']===$scenario['control'] && $strict['summary']===$scenario['summary']);
        $series=array_fill_keys(self::VARIABLES,[]); $exclusions=[]; $included=0;
        foreach ($rows as $id=>$row) {
            self::need(is_string($id) && str_starts_with($id,'id:') && strlen($id)>3 && is_array($row) && ($row['strict']??null)==='ABSTENCION' && self::positive($row['area']??null));
            $values=$row['values']??null;
            if (!$scenario) { self::need($values===null && ($row['scenario']??null)===null); continue; }
            if (($row['scenario']??null)==='EXCLUIDO_ESCENARIO') {
                self::need($values===null && is_array($row['exclusions']??null) && count($row['exclusions'])>0);
                foreach (array_unique($row['exclusions']) as $reason) { self::need(is_string($reason) && $reason!==''); $exclusions[$reason]=($exclusions[$reason]??0)+1; }
                continue;
            }
            self::need(($row['scenario']??null)==='ESTIMACION_CONDICIONADA' && is_array($values) && count($values)===count(self::VARIABLES));
            self::need($row['area']>=SigmadB08Contract::MIN_AREA && $row['area']<=SigmadB08Contract::MAX_AREA);
            foreach (self::VARIABLES as $k) { self::need(self::positive($values[$k]??null)); $series[$k][]=$values[$k]; }
            self::need(self::close($values['area_basal_m2'],M_PI*$values['dap_cm']**2/40000) && self::close($values['biomasa_fuste_ramas_kg'],$values['biomasa_fuste_kg']+$values['biomasa_ramas_kg']) && self::close($values['carbono_kg'],$values['biomasa_fuste_ramas_kg']*.5) && self::close($values['co2_equivalente_kg'],$values['carbono_kg']*44/12));
            $included++;
        }
        $out=['state'=>$scenario?'scenario':'strict_only','n'=>$n,'strict_n'=>0,'strict_abstentions'=>$n,
            'preliminary'=>$sourceSummary['preliminares'],'in_domain'=>$sourceSummary['dentro_dominio'],'potential'=>$sourceSummary['potenciales_preliminares'],
            'included'=>null,'excluded'=>null,'coverage_pct'=>null,'totals'=>null,'stats'=>null,'dap_bins'=>[],'height_bins'=>[],'exclusions'=>[],
            'execution_key'=>null,'strict_key'=>$strict['execution_key']??null];
        if (!$scenario) return $out;
        $s=$scenario['scenario']??null;
        self::need(is_array($s) && ($s['n_candidatos']??null)===$n && ($s['n_estrictos']??null)===0 && ($s['n_condicionados']??null)===$included && ($s['n_excluidos_escenario']??null)===$n-$included && $included===$out['potential'] && array_key_exists('sumas_condicionadas',$s));
        $out['included']=$included; $out['excluded']=$n-$included; $out['coverage_pct']=$n?100*$included/$n:null;
        $out['execution_key']=$scenario['execution_key']??null;
        self::need(is_string($out['execution_key']) && preg_match('/^[a-f0-9]{64}$/D',$out['execution_key'])===1);
        ksort($exclusions); $out['exclusions']=$exclusions;
        if (!$included) { self::need($s['sumas_condicionadas']===null); return $out; }
        $out['stats']=[];
        foreach (['dap_cm','altura_m','volumen_m3'] as $k) $out['stats'][$k]=self::describe($series[$k]);
        $out['totals']=[];
        foreach (SigmadB08Contract::TOTALS as $k) {
            $sum=array_sum($series[$k]);
            self::need(self::positive($s['sumas_condicionadas'][$k]??null) && self::close($sum,$s['sumas_condicionadas'][$k]));
            $out['totals'][$k]=$sum;
        }
        $out['dap_bins']=self::histogram($series['dap_cm'],5);
        $out['height_bins']=self::histogram($series['altura_m'],2);
        return $out;
    }
}
