<?php
namespace App\Console\Commands;
use App\Services\SigmadB08Requests;
use App\Services\SigmadB08Monitor;
use Illuminate\Console\Command;
final class SigmadB08Tick extends Command
{
    protected $signature='sigmad:b08-tick';
    protected $description='Descubrir análisis B07 nuevos (si está habilitado) y procesar una solicitud B08 persistente.';
    public function handle(SigmadB08Requests $requests): int {
        SigmadB08Monitor::beat('started');
        $outcome='B08_TICK_ERROR';
        try {
            $this->line('B08_DISCOVERED '.$requests->discover());
            $outcome=$requests->tick();
            $this->line($outcome);
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('B08_TICK_ERROR: revise configuración y tabla de solicitudes; no se modifica B07.');
            return self::FAILURE;
        } finally {
            SigmadB08Monitor::beat('finished',$outcome);
        }
    }
}
