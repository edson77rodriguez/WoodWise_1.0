<?php

namespace App\Console\Commands;

use App\Models\AnalysisJob;
use App\Services\SigmadB08Contract as Contract;
use App\Services\SigmadB08Service;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class SigmadB08Evaluate extends Command
{
    protected $signature = 'sigmad:b08-evaluate {analysis_uuid? : UUID de análisis B07} {--scenario : Escenario separado, requiere consentimiento explícito} {--health : Solo comprobar conexión}';
    protected $description = 'Persistir evaluación B08 experimental sin modificar segmentación ni registros históricos.';

    public function handle(SigmadB08Service $service): int
    {
        try {
            if ($this->option('health')) {
                $this->line(json_encode($service->health(),JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
                return self::SUCCESS;
            }
            $uuid=$this->argument('analysis_uuid');
            if (!is_string($uuid) || !Str::isUuid($uuid)) { $this->error('Proporcione UUID válido de un análisis B07.'); return self::FAILURE; }
            $job=AnalysisJob::query()->where('uuid',$uuid)->firstOrFail();
            $scenario=(bool)$this->option('scenario');
            $mode=$scenario?Contract::SCENARIO:Contract::STRICT;
            $service->source($job,$mode);
            $auth=null;
            if ($scenario) {
                $this->warn('Hipótesis de especie y copa-individuo no verificadas. No es inventario ni censo.');
                $this->line('Análisis: '.$uuid);
                $auth=$this->ask('Escriba exactamente: '.Contract::AUTH);
                if ($auth!==Contract::AUTH) { $this->error('No autorizado. No se evalúa ni persiste.'); return self::FAILURE; }
            }
            $run=$service->evaluate($job,$mode,$auth);
            $d=$run['data'];
            $this->line(json_encode(['estado'=>$run['cached']?'B08_PERSISTED_REUSED':'B08_PERSISTED','analysis_uuid'=>$d['analysis_uuid'],'execution_key'=>$d['execution_key'],'mode'=>$mode,'resumen'=>$d['resumen'],'control_estricto'=>$d['control_estricto'],'resumen_escenario'=>$d['resumen_escenario']],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (\RuntimeException $e) {
            // Display only messages we constructed; DB/HTTP exception details may contain secrets.
            $this->error(str_starts_with($e->getMessage(),'B08: ')?$e->getMessage():'B08: operación no completada; compruebe UUID, configuración y migración.');
            return self::FAILURE;
        } catch (\Throwable) {
            $this->error('B08: operación no completada; no exponga credenciales ni la respuesta privada.');
            return self::FAILURE;
        }
    }
}
