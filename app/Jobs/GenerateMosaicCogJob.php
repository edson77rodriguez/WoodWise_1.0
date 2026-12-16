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

/** Genera/reutiliza COG sin que el navegador espere y sin invalidar el original. */
class GenerateMosaicCogJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public bool $failOnTimeout = true;
    public int $timeout = 3500;

    public function __construct(public int $mosaicId, public bool $force = false) {}

    public function handle(MosaicController $controller, AiService $ai): void
    {
        $mosaic = Mosaic::find($this->mosaicId);
        if (!$mosaic) {
            return;
        }
        $controller->processCogJob($mosaic, $ai, $this->force);
    }
    public function failed(?\Throwable $exception): void
    {
        $mosaic = Mosaic::find($this->mosaicId);
        if (!$mosaic) return;
        $mosaic->getConnection()->transaction(function () {
            $current = Mosaic::whereKey($this->mosaicId)->lockForUpdate()->first();
            if (!$current) return;
            $metadata = is_array($current->metadata) ? $current->metadata : [];
            $stage = data_get($metadata,'web_cog_generation.status');
            if (!in_array($stage,['queued','generating'],true)) return;
            $metadata['web_cog_generation'] = [
                'status'=>'failed','error'=>'Job interrupted or timed out',
                'attempted_at'=>now()->toIso8601String(),
            ];
            $update=['metadata'=>$metadata];
            if ($stage==='generating' && $current->status==='processing') $update['status']='ready';
            $current->update($update);
        });
        \Illuminate\Support\Facades\Log::warning('Job de COG falló', [
            'mosaic_id' => $this->mosaicId,
            'error' => $exception?->getMessage(),
        ]);
    }

}
