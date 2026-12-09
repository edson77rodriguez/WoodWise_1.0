<?php

use App\Sawopt\Http\Controllers\AnalysisImageController;
use App\Sawopt\Http\Controllers\AnalysisNumberedImageController;
use App\Sawopt\Http\Controllers\AnalysisPatternImageController;
use App\Sawopt\Http\Controllers\User\AnalysisController;
use App\Sawopt\Http\Controllers\User\AnalysisReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('analisis-sawopt')->name('sawopt.')
    ->middleware(['auth', 'role:Administrador'])->group(function (): void {
        Route::get('/', [AnalysisController::class, 'create'])->name('create');
        Route::post('/', [AnalysisController::class, 'store'])->name('store');
        Route::get('/parcelas/nueva', function () {
            return view('sawopt.parcel-create', [
                'productores' => \App\Models\Productor::with('persona')->whereHas('persona')->get(),
            ]);
        })->name('parcels.create');
        Route::get('/historial', [AnalysisController::class, 'index'])->name('index');
        Route::get('/{analysis}', [AnalysisController::class, 'show'])->whereNumber('analysis')->name('show');
        Route::delete('/{analysis}', [AnalysisController::class, 'destroy'])->whereNumber('analysis')->name('destroy');
        Route::get('/{analysis}/referencia', [AnalysisController::class, 'editReference'])
            ->whereNumber('analysis')->name('reference.edit');
        Route::patch('/{analysis}/referencia', [AnalysisController::class, 'updateReference'])
            ->whereNumber('analysis')->name('reference.update');
        Route::get('/{analysis}/reporte', AnalysisReportController::class)->whereNumber('analysis')->name('report');
        Route::get('/{analysis}/imagen/{image}', AnalysisImageController::class)
            ->whereNumber('analysis')->whereIn('image', ['original', 'face-a', 'face-b'])->name('image.image');
        Route::get('/{analysis}/numerada', AnalysisNumberedImageController::class)
            ->whereNumber('analysis')->name('image.numbered-image');
        Route::get('/{analysis}/patron/{troza}', AnalysisPatternImageController::class)
            ->whereNumber(['analysis', 'troza'])->name('image.pattern-image');
        Route::get('/{analysis}/patron/{troza}/{scenario}', AnalysisPatternImageController::class)
            ->whereNumber(['analysis', 'troza'])
            ->whereIn('scenario', ['solo_tablas','solo_tablones','solo_barrotes','solo_polines','mixto'])
            ->name('image.pattern-alternative');
    });
