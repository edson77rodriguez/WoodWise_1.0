<?php

use App\Http\Controllers\ForestVisionController;
use App\Http\Controllers\ForestVisionExplorerController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:Administrador'])->prefix('analisis-uav/forest-vision')->name('forest-vision.')->group(function () {
    Route::get('/', [ForestVisionController::class, 'index'])->name('index');
    Route::get('/mosaics/{mosaicUuid}/preview', [ForestVisionController::class, 'preview'])->whereUuid('mosaicUuid')->middleware('throttle:60,1')->name('preview');
    Route::post('/connection', [ForestVisionController::class, 'connection'])->middleware('throttle:6,1')->name('connection');
    Route::post('/mosaics/{mosaicUuid}/start', [ForestVisionController::class, 'start'])->whereUuid('mosaicUuid')->middleware('throttle:3,1')->name('start');
    Route::post('/jobs/{analysisUuid}/refresh', [ForestVisionController::class, 'refresh'])->whereUuid('analysisUuid')->middleware('throttle:10,1')->name('refresh');
    Route::post('/jobs/{analysisUuid}/import', [ForestVisionController::class, 'import'])->whereUuid('analysisUuid')->middleware('throttle:3,1')->name('import');
    // Read-only explorer; independent of the real-job feature flag.
    Route::get('/jobs/{analysisUuid}/explorer', [ForestVisionExplorerController::class, 'show'])->whereUuid('analysisUuid')->name('explorer');
    Route::get('/jobs/{analysisUuid}/features', [ForestVisionExplorerController::class, 'features'])->whereUuid('analysisUuid')->middleware('throttle:6,1')->name('features');
    Route::get('/jobs/{analysisUuid}/cog', [ForestVisionExplorerController::class, 'cog'])->whereUuid('analysisUuid')->middleware('throttle:12,1')->name('cog');
    Route::get('/jobs/{analysisUuid}/download/{filename}', [ForestVisionExplorerController::class, 'download'])->whereUuid('analysisUuid')->middleware('throttle:6,1')->name('download');
});
