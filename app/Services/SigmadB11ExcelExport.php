<?php

namespace App\Services;

use App\Models\AnalysisJob;
use Illuminate\Support\Str;
use RuntimeException;

/** Professional, auditable XLSX export. Reads persisted B08 data only; no inference or R2 calls. */
final class SigmadB11ExcelExport
{
    public const VERSION='B11-XLSX-R102';

    public function __construct(private readonly SigmadB08Service $b08) {}

    private static function s(mixed $v): string { return is_scalar($v)?trim((string)$v):''; }
    private static function boolText(mixed $v): string { return $v===true?'Sí':($v===false?'No':'—'); }
    private static function cell(mixed $v,int $s=SigmadB11XlsxWriter::STYLE_TEXT): array { return ['v'=>$v,'s'=>$s]; }
    private static function row(array $cells,?float $height=null): array { return ['cells'=>$cells]+($height!==null?['height'=>$height]:[]); }
    private static function labelValue(string $label,mixed $value,int $valueStyle=SigmadB11XlsxWriter::STYLE_TEXT): array
    { return self::row([self::cell($label,SigmadB11XlsxWriter::STYLE_LABEL),self::cell($value,$valueStyle)]); }

    private static function reason(array $reasons): string
    {
        $map=[
            'EXCLUSION_PRELIMINAR_B07'=>'Exclusión preliminar B07',
            'FUERA_RANGO_AREA_ENTRENAMIENTO'=>'Fuera del dominio de área del modelo',
            'ESPECIE_NO_CONFIRMADA'=>'Especie no confirmada',
            'COPA_INDIVIDUAL_NO_VALIDADA'=>'Copa individual no validada',
            'EQUIVALENCIA_METODOLOGICA_ENTRENAMIENTO_PENDIENTE'=>'Equivalencia metodológica de copa pendiente',
        ];
        $out=[]; foreach(array_unique($reasons) as $r) if(is_string($r)&&$r!=='')$out[]=$map[$r]??str_replace('_',' ',strtolower($r));
        return implode(' | ',$out);
    }

    private static function included(array $candidate): bool
    {
        return ($candidate['estado_escenario']??null)==='ESTIMACION_CONDICIONADA' && is_array($candidate['estimaciones_condicionadas']??null);
    }

    /** @return array{path:string,filename:string,rows:int,mode:string,size:int,sha256:string} */
    public function make(AnalysisJob $job,?int $actorUserId=null): array
    {
        $job->loadMissing('mosaic.project','artifacts');
        $strict=$this->b08->read($job,SigmadB08Contract::STRICT);
        $scenario=$this->b08->read($job,SigmadB08Contract::SCENARIO);
        if (!$strict && !$scenario) throw new RuntimeException('B11: este análisis todavía no tiene evaluación B08 persistida');
        $primary=$scenario['data']??$strict['data'];
        $mode=$scenario?'ESCENARIO_HIPOTETICO':'ESTRICTO';
        $candidates=$primary['candidatos']??[];
        if (!is_array($candidates) || !array_is_list($candidates) || count($candidates)>5000) throw new RuntimeException('B11: catálogo de candidatos incompatible');
        $mapData=$this->b08->mapData($job);
        $inventory=SigmadB09Inventory::fromMapData($mapData);

        $book=new SigmadB11XlsxWriter();
        $title='SIGMAD Forest Intelligence · Exportación profesional';
        $exported=now()->toIso8601String();
        $analysisUuid=(string)$job->uuid;
        $mosaicUuid=(string)($job->mosaic?->uuid ?? ($primary['mosaic_uuid']??''));
        $projectUuid=(string)($job->mosaic?->project?->uuid ?? ($primary['project_uuid']??''));

        // RESUMEN
        $r=[];
        $r[]=self::row([self::cell($title,SigmadB11XlsxWriter::STYLE_TITLE)],30);
        $r[]=self::row([self::cell('Libro reproducible de resultados forestales experimentales',SigmadB11XlsxWriter::STYLE_NOTE)]);
        $r[]=self::row([self::cell($scenario?'ESCENARIO HIPOTÉTICO · Pinus lawsonii · NO ES INVENTARIO CONFIRMADO':'MODO ESTRICTO · SIN ESTIMACIONES ELEGIBLES',SigmadB11XlsxWriter::STYLE_WARNING)],28);
        $r[]=self::row([self::cell('Identidad del análisis',SigmadB11XlsxWriter::STYLE_SECTION)]);
        foreach ([
            ['Analysis UUID',$analysisUuid],['Mosaic UUID',$mosaicUuid],['Project UUID',$projectUuid],['Ortomosaico',(string)($job->mosaic?->original_name??'—')],
            ['Exportado UTC',$exported],['Usuario exportador',$actorUserId===null?'—':$actorUserId],['Modo exportado',$mode],['Versión exportador',self::VERSION],
        ] as [$a,$b]) $r[]=self::labelValue($a,$b);
        $r[]=self::row([self::cell('Cobertura del conjunto',SigmadB11XlsxWriter::STYLE_SECTION)]);
        $summary=$primary['resumen']??[]; $scenarioSummary=$primary['resumen_escenario']??null;
        foreach ([
            ['Candidatos detectados',$summary['candidatos']??count($candidates),SigmadB11XlsxWriter::STYLE_INT],
            ['Preliminares B07',$summary['preliminares']??null,SigmadB11XlsxWriter::STYLE_INT],
            ['Dentro del dominio',$summary['dentro_dominio']??null,SigmadB11XlsxWriter::STYLE_INT],
            ['Potenciales B07 + dominio',$summary['potenciales_preliminares']??null,SigmadB11XlsxWriter::STYLE_INT],
            ['Estimaciones estrictas',$summary['elegibles_estrictos']??0,SigmadB11XlsxWriter::STYLE_INT],
            ['Estimaciones condicionadas',$scenarioSummary['n_condicionados']??null,SigmadB11XlsxWriter::STYLE_INT],
            ['Excluidos del escenario',$scenarioSummary['n_excluidos_escenario']??null,SigmadB11XlsxWriter::STYLE_INT],
        ] as [$a,$b,$s]) $r[]=self::labelValue($a,$b,$s);
        if (is_array($scenarioSummary['sumas_condicionadas']??null)) {
            $r[]=self::row([self::cell('Balance condicionado',SigmadB11XlsxWriter::STYLE_SECTION)]);
            foreach ([
                'area_basal_m2'=>['Área basal acumulada (m²)',4], 'volumen_m3'=>['Volumen acumulado (m³)',4],
                'biomasa_fuste_kg'=>['Biomasa fuste (kg)',2], 'biomasa_ramas_kg'=>['Biomasa ramas (kg)',2],
                'biomasa_fuste_ramas_kg'=>['Biomasa fuste + ramas (kg)',2], 'carbono_kg'=>['Carbono almacenado (kg C)',2],
                'co2_equivalente_kg'=>['CO₂ equivalente almacenado (kg CO₂e)',2],
            ] as $k=>[$label,$dec]) $r[]=self::labelValue($label,$scenarioSummary['sumas_condicionadas'][$k]??null,$dec===4?SigmadB11XlsxWriter::STYLE_DEC4:SigmadB11XlsxWriter::STYLE_DEC2);
        }
        $r[]=self::row([self::cell('Interpretación',SigmadB11XlsxWriter::STYLE_SECTION)]);
        foreach ([
            'Los resultados condicionados suponen explícitamente Pinus lawsonii; no confirman la especie observada.',
            'Los candidatos excluidos permanecen en el libro y sus estimaciones se dejan vacías; vacío no significa cero.',
            'Biomasa corresponde a fuste + ramas, no a biomasa total del árbol.',
            'CO₂e corresponde a carbono almacenado expresado como equivalente, no a captura anual.',
            'No existe incertidumbre individual calibrada ni validación externa independiente para esta versión.',
        ] as $note) $r[]=self::row([self::cell($note,SigmadB11XlsxWriter::STYLE_NOTE)]);
        $book->addSheet('Resumen',$r,['widths'=>[42,72],'merges'=>['A1:B1'],'tab_color'=>'163D2D']);

        // INVENTARIO
        $headers=['Operational ID','Estado escenario','Estado estricto','Área copa (m²)','DAP (cm)','Altura (m)','Área basal (m²)','Volumen (m³)','Biomasa fuste (kg)','Biomasa ramas (kg)','Biomasa F+R (kg)','Carbono (kg C)','CO₂e almacenado (kg)','B07 status','Preliminar B07','Dentro dominio','Potencial preliminar','Especie observada','Estado especie','Hipótesis especie','Copa validada','Elegible regresión','Bloqueos estrictos','Motivos exclusión'];
        $inv=[self::row(array_map(fn($x)=>self::cell($x,SigmadB11XlsxWriter::STYLE_HEADER),$headers),32)];
        foreach ($candidates as $c) {
            $v=self::included($c)?$c['estimaciones_condicionadas']:null;
            $status=($c['estado_escenario']??null)==='ESTIMACION_CONDICIONADA'?'Condicionado':(($c['estado_escenario']??null)==='EXCLUIDO_ESCENARIO'?'Excluido':'Sin escenario');
            $inv[]=self::row([
                self::cell(self::s($c['operational_id']??'')),self::cell($status),self::cell(self::s($c['estado_estricto']??'')),
                self::cell($c['crown_area_m2']??null,SigmadB11XlsxWriter::STYLE_DEC4),self::cell($v['dap_cm']??null,SigmadB11XlsxWriter::STYLE_DEC2),self::cell($v['altura_m']??null,SigmadB11XlsxWriter::STYLE_DEC2),self::cell($v['area_basal_m2']??null,SigmadB11XlsxWriter::STYLE_DEC5),self::cell($v['volumen_m3']??null,SigmadB11XlsxWriter::STYLE_DEC4),
                self::cell($v['biomasa_fuste_kg']??null,SigmadB11XlsxWriter::STYLE_DEC2),self::cell($v['biomasa_ramas_kg']??null,SigmadB11XlsxWriter::STYLE_DEC2),self::cell($v['biomasa_fuste_ramas_kg']??null,SigmadB11XlsxWriter::STYLE_DEC2),self::cell($v['carbono_kg']??null,SigmadB11XlsxWriter::STYLE_DEC2),self::cell($v['co2_equivalente_kg']??null,SigmadB11XlsxWriter::STYLE_DEC2),
                self::cell(self::s($c['b05_status']??'')),self::cell(self::boolText($c['b05_preliminary_candidate']??null)),self::cell(self::boolText($c['dentro_dominio']??null)),self::cell(self::boolText($c['potencial_preliminar']??null)),
                self::cell(self::s($c['species_name']??'')?:'—'),self::cell(self::s($c['species_status']??'')),self::cell(self::s($c['species_hypothesis']??'')?:'—'),self::cell(self::boolText($c['crown_validated']??null)),self::cell(self::boolText($c['regression_eligible']??null)),
                self::cell(self::reason(is_array($c['bloqueos']??null)?$c['bloqueos']:[])),self::cell(self::reason(is_array($c['motivos_exclusion_escenario']??null)?$c['motivos_exclusion_escenario']:[])),
            ]);
        }
        $lastRow=count($inv); $book->addSheet('Inventario dasometrico',$inv,['widths'=>[22,19,18,15,12,12,16,14,17,17,18,16,20,24,14,14,18,20,16,18,14,16,40,40],'freeze_rows'=>1,'autofilter'=>'A1:X'.$lastRow,'landscape'=>true,'tab_color'=>'1B9870']);

        // ESTADISTICA
        $st=[]; $st[]=self::row([self::cell('Estadística forestal descriptiva',SigmadB11XlsxWriter::STYLE_TITLE)],30);
        $st[]=self::row([self::cell('La dispersión de predicciones no representa error predictivo.',SigmadB11XlsxWriter::STYLE_WARNING)]);
        if (($inventory['state']??null)==='scenario' && is_array($inventory['stats']??null)) {
            $st[]=self::row([self::cell('Variable',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('n',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('Media',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('Mediana',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('Mínimo',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('Q1',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('Q3',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('Máximo',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('SD muestral',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('CV (%)',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('Dq',SigmadB11XlsxWriter::STYLE_HEADER)]);
            foreach(['dap_cm'=>['DAP (cm)',2],'altura_m'=>['Altura (m)',2],'volumen_m3'=>['Volumen individual (m³)',4]] as $k=>[$label,$dec]) {
                $x=$inventory['stats'][$k]; $style=$dec===4?SigmadB11XlsxWriter::STYLE_DEC4:SigmadB11XlsxWriter::STYLE_DEC2;
                $st[]=self::row([self::cell($label),self::cell($x['n']??null,SigmadB11XlsxWriter::STYLE_INT),self::cell($x['mean']??null,$style),self::cell($x['median']??null,$style),self::cell($x['min']??null,$style),self::cell($x['q1']??null,$style),self::cell($x['q3']??null,$style),self::cell($x['max']??null,$style),self::cell($x['sd']??null,$style),self::cell($x['cv_pct']??null,SigmadB11XlsxWriter::STYLE_DEC2),self::cell($k==='dap_cm'?($x['quadratic_mean']??null):null,$style)]);
            }
            $st[]=self::row([self::cell('Distribución diamétrica · clases 5 cm',SigmadB11XlsxWriter::STYLE_SECTION)]);
            $st[]=self::row([self::cell('Clase inferior',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('Clase superior',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('Frecuencia',SigmadB11XlsxWriter::STYLE_HEADER)]);
            foreach($inventory['dap_bins']??[] as $b)$st[]=self::row([self::cell($b['lo'],SigmadB11XlsxWriter::STYLE_DEC2),self::cell($b['hi'],SigmadB11XlsxWriter::STYLE_DEC2),self::cell($b['n'],SigmadB11XlsxWriter::STYLE_INT)]);
            $st[]=self::row([self::cell('Distribución de altura · clases 2 m',SigmadB11XlsxWriter::STYLE_SECTION)]);
            $st[]=self::row([self::cell('Clase inferior',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('Clase superior',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('Frecuencia',SigmadB11XlsxWriter::STYLE_HEADER)]);
            foreach($inventory['height_bins']??[] as $b)$st[]=self::row([self::cell($b['lo'],SigmadB11XlsxWriter::STYLE_DEC2),self::cell($b['hi'],SigmadB11XlsxWriter::STYLE_DEC2),self::cell($b['n'],SigmadB11XlsxWriter::STYLE_INT)]);
        } else $st[]=self::row([self::cell('No hay escenario condicionado disponible; no se calculan estadísticos sobre ceros.',SigmadB11XlsxWriter::STYLE_NOTE)]);
        $book->addSheet('Estadistica',$st,['widths'=>[34,12,15,15,15,15,15,15,18,15,15],'freeze_rows'=>2,'landscape'=>true,'tab_color'=>'57966D']);

        // CONFIABILIDAD
        $cf=[]; $cf[]=self::row([self::cell('Centro de confiabilidad científica',SigmadB11XlsxWriter::STYLE_TITLE)],30);
        $cf[]=self::row([self::cell('Estas métricas describen el desempeño histórico del modelo; no son intervalos de confianza del árbol actual.',SigmadB11XlsxWriter::STYLE_WARNING)]);
        foreach ([
            ['Modelo ID',$primary['modelo_id']??SigmadB08Contract::MODEL_ID],['Modelo SHA-256',$primary['modelo_sha256']??SigmadB08Contract::MODEL],['Adaptador',$primary['version_adaptador']??SigmadB08Contract::VERSION],
            ['Especie objetivo','Pinus lawsonii'],['Predictor principal','Área de copa UAV (m²)'],['Dominio mínimo (m²)',SigmadB08Contract::MIN_AREA],['Dominio máximo (m²)',SigmadB08Contract::MAX_AREA],
            ['Validación externa independiente',self::boolText($primary['validacion_externa_independiente']??false)],['Incertidumbre individual calibrada',self::boolText($primary['incertidumbre_calibrada']??false)],['Uso operacional certificado',self::boolText($primary['uso_operacional_certificado']??false)],['Equivalencia metodológica entrenamiento',$primary['equivalencia_metodologica_entrenamiento']??'PENDIENTE'],
        ] as [$a,$b]) $cf[]=self::labelValue($a,$b,is_float($b)?SigmadB11XlsxWriter::STYLE_DEC4:SigmadB11XlsxWriter::STYLE_TEXT);
        $cf[]=self::row([self::cell('Métricas históricas OOF documentadas',SigmadB11XlsxWriter::STYLE_SECTION)]);
        $cf[]=self::row([self::cell('Variable',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('Métrica',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('Valor',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('Unidad / interpretación',SigmadB11XlsxWriter::STYLE_HEADER)]);
        foreach ([['Volumen','MAE',0.2552,'m³'],['Volumen','WAPE',53.67,'%'],['Biomasa fuste + ramas','WAPE',50.00,'%']] as $x)$cf[]=self::row([self::cell($x[0]),self::cell($x[1]),self::cell($x[2],SigmadB11XlsxWriter::STYLE_DEC2),self::cell($x[3])]);
        foreach ([
            'Error de segmentación, identificación de especie, regresión y alometría son fuentes distintas de incertidumbre.',
            'Las puntuaciones neuronales no se interpretan como probabilidades calibradas.',
            'La fracción de candidatos incluidos no es un porcentaje de precisión ni confianza.',
            'Los resultados condicionados no deben presentarse como censo forestal completo.',
        ] as $note)$cf[]=self::row([self::cell($note,SigmadB11XlsxWriter::STYLE_NOTE)]);
        $book->addSheet('Confiabilidad',$cf,['widths'=>[42,72,18,34],'tab_color'=>'D2A93B']);

        // TRAZABILIDAD
        $tr=[]; $tr[]=self::row([self::cell('Trazabilidad y reproducibilidad',SigmadB11XlsxWriter::STYLE_TITLE)],30);
        foreach ([
            ['Analysis UUID',$analysisUuid],['Mosaic UUID',$mosaicUuid],['Project UUID',$projectUuid],['Manifest SHA-256',$primary['manifest_sha256']??''],['Modelo SHA-256',$primary['modelo_sha256']??''],['Modelo ID',$primary['modelo_id']??''],['Implementación B07',$primary['manifest_implementation_version']??''],['Ejecución origen',$primary['manifest_execution']??''],['Runtime revisión origen',$primary['runtime_revision_origen']??'—'],['Execution key escenario',$scenario['data']['execution_key']??'—'],['Execution key estricto',$strict['data']['execution_key']??'—'],['Versión exportador',self::VERSION],
        ] as [$a,$b]) $tr[]=self::labelValue($a,$b,strlen((string)$b)>=40?SigmadB11XlsxWriter::STYLE_HASH:SigmadB11XlsxWriter::STYLE_TEXT);
        $tr[]=self::row([self::cell('Artefactos B07 verificados',SigmadB11XlsxWriter::STYLE_SECTION)]);
        $tr[]=self::row([self::cell('Archivo',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('SHA-256',SigmadB11XlsxWriter::STYLE_HEADER)]);
        foreach (($primary['artifact_sha256']??[]) as $file=>$sha)$tr[]=self::row([self::cell($file),self::cell($sha,SigmadB11XlsxWriter::STYLE_HASH)]);
        $book->addSheet('Trazabilidad',$tr,['widths'=>[38,78],'tab_color'=>'536B5E']);

        // DICCIONARIO
        $dict=[self::row([self::cell('Diccionario de datos',SigmadB11XlsxWriter::STYLE_TITLE)],30),self::row([self::cell('Campo',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('Unidad',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('Definición',SigmadB11XlsxWriter::STYLE_HEADER),self::cell('Origen',SigmadB11XlsxWriter::STYLE_HEADER)])];
        foreach ([
            ['Operational ID','—','Identificador operativo único del candidato','SIGMAD B07'],['Área copa','m²','Área planimétrica de la geometría de copa','Geometría B07'],['DAP','cm','Diámetro a la altura del pecho estimado','Forest Regression V1'],['Altura','m','Altura total estimada','Forest Regression V1'],['Área basal','m²','π·DAP²/40000','Derivación dasométrica'],['Volumen','m³','Volumen individual estimado con ecuación documentada','Motor alométrico'],['Biomasa fuste','kg','Biomasa seca estimada de fuste','Motor alométrico'],['Biomasa ramas','kg','Biomasa seca estimada de ramas','Motor alométrico'],['Biomasa F+R','kg','Suma de fuste y ramas; no biomasa total del árbol','Motor alométrico'],['Carbono','kg C','50 % de biomasa F+R en esta versión','Motor alométrico'],['CO₂e almacenado','kg CO₂e','Carbono almacenado × 44/12; no captura anual','Derivación'],['Estado escenario','categoría','Incluido o excluido del escenario hipotético','B08'],['Bloqueos','categoría','Restricciones que impiden elegibilidad estricta','B08'],
        ] as $x)$dict[]=self::row(array_map(fn($v)=>self::cell($v),$x));
        $book->addSheet('Diccionario',$dict,['widths'=>[28,16,72,30],'freeze_rows'=>2,'tab_color'=>'7D8C85']);

        $dir=storage_path('app/tmp/sigmad-b11');
        if (!is_dir($dir) && !@mkdir($dir,0700,true) && !is_dir($dir)) throw new RuntimeException('B11: no se pudo crear directorio temporal');
        $token=Str::lower(Str::random(12));
        $path=$dir.'/sigmad_'.$token.'.xlsx';
        $short=substr(str_replace('-','',$analysisUuid),0,12);
        $filename='SIGMAD_Forest_Intelligence_'.$short.'_'.now()->format('Ymd_His').'.xlsx';
        $book->save($path,['title'=>'SIGMAD Forest Intelligence · '.$analysisUuid]);
        $verified=SigmadB11XlsxWriter::validateFile($path,6);
        return ['path'=>$path,'filename'=>$filename,'rows'=>count($candidates),'mode'=>$mode,'size'=>$verified['size'],'sha256'=>$verified['sha256']];
    }
}
