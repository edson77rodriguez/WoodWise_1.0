<?php

namespace App\Jobs;

use App\Http\Controllers\MosaicController;
use App\Models\Mosaic;
use App\Services\AiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Ejecuta la inspección fuera del tiempo de espera HTTP de Hostinger. */
class InspectMosaicJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public bool $failOnTimeout = true;
    public int $timeout = 1200;

    public function __construct(public int $mosaicId) {}

    public function handle(MosaicController $controller, AiService $ai): void
    {
        $mosaic = Mosaic::find($this->mosaicId);
        if (!$mosaic) {
            return;
        }
        $controller->processInspectionJob($mosaic, $ai);
    }
    public function failed(?\Throwable $exception): void
    {
        $m=Mosaic::find($this->mosaicId);
        if ($m && $m->status==='inspecting') {
            $metadata=is_array($m->metadata)?$m->metadata:[];
            $metadata['inspection_queue']=['status'=>'failed','finished_at'=>now()->toIso8601String()];
            $metadata['inspection_failure']=['at'=>now()->toIso8601String(),'error'=>'Job interrupted or timed out'];
            $m->update(['status'=>'failed','metadata'=>$metadata]);
        }
        \Illuminate\Support\Facades\Log::error('Job de inspección falló', [
            'mosaic_id' => $this->mosaicId,
            'error' => $exception?->getMessage(),
        ]);
    }

}
