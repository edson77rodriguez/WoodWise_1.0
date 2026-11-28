<?php

use App\Http\Controllers\SigmadApprovalController;
use App\Http\Controllers\SigmadSectorController;
use Illuminate\Support\Facades\Route;

// Incluir UNA vez desde routes/web.php: require __DIR__.'/sigmad_review_sectors.php';
// No se alteran las rutas existentes de revisión ni las de SAM.
Route::middleware(['auth'])->prefix('campo/revision-ia')->group(function () {
    Route::get('/{mission:uuid}/sectors', [SigmadSectorController::class, 'index'])
        ->name('campo.review.sectors.index');
    Route::post('/{mission:uuid}/sectors/{sectorId}', [SigmadSectorController::class, 'update'])
        ->where('sectorId', 'S-R[0-9]{3}-C[0-9]{3}')
        ->name('campo.review.sectors.update');
    Route::get('/{mission:uuid}/approvals', [SigmadApprovalController::class, 'index'])
        ->name('campo.review.approvals.index');
    Route::post('/{mission:uuid}/approvals', [SigmadApprovalController::class, 'decide'])
        ->name('campo.review.approvals.decide');
});
