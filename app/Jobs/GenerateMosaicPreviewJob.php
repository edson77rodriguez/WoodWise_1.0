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

class GenerateMosaicPreviewJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public int $tries=1;
    public bool $failOnTimeout=true;
    public int $timeout=360;
    public function __construct(public int $mosaicId) {}
    public function handle(MosaicController $controller,AiService $ai): void
    {
        if ($m=Mosaic::find($this->mosaicId)) $controller->processPreviewJob($m,$ai);
    }
    public function failed(?\Throwable $exception): void
    {
        app(MosaicController::class)->recordPreviewFailure($this->mosaicId);
        \Illuminate\Support\Facades\Log::warning('Job preview falló',['mosaic_id'=>$this->mosaicId,'error'=>$exception?->getMessage()]);
    }
}
