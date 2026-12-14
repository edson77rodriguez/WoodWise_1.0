<?php

use App\Http\Controllers\ForestVisionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:Administrador'])->prefix('analisis-uav/forest-vision')->name('forest-vision.')->group(function () {
    Route::get('/', [ForestVisionController::class, 'index'])->name('index');
    Route::get('/mosaics/{mosaicUuid}/preview', [ForestVisionController::class, 'preview'])->whereUuid('mosaicUuid')->middleware('throttle:60,1')->name('preview');
    Route::post('/connection', [ForestVisionController::class, 'connection'])->middleware('throttle:6,1')->name('connection');
    Route::post('/mosaics/{mosaicUuid}/start', [ForestVisionController::class, 'start'])->whereUuid('mosaicUuid')->middleware('throttle:3,1')->name('start');
    Route::post('/jobs/{analysisUuid}/refresh', [ForestVisionController::class, 'refresh'])->whereUuid('analysisUuid')->middleware('throttle:10,1')->name('refresh');
    Route::post('/jobs/{analysisUuid}/import', [ForestVisionController::class, 'import'])->whereUuid('analysisUuid')->middleware('throttle:3,1')->name('import');
});
