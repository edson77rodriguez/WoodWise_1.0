<?php
// Loaded within the existing auth + role:Administrador group in web.php.
use App\Http\Controllers\SigmadB08RequestController;
use App\Http\Controllers\SigmadB11ExportController;
use Illuminate\Support\Facades\Route;

Route::post('/analisis-uav/jobs/{analysisUuid}/b08/solicitar',[SigmadB08RequestController::class,'store'])->middleware('throttle:6,1')->name('analysis.b08.request');
Route::get('/analisis-uav/jobs/{analysisUuid}/b08/estado',[SigmadB08RequestController::class,'status'])->middleware('throttle:12,1')->name('analysis.b08.status');

// B11: exportación XLSX autenticada. Solo lee resultados B08 persistidos.
Route::get('/analisis-uav/jobs/{analysisUuid}/exportar/excel',[SigmadB11ExportController::class,'xlsx'])->middleware('throttle:3,1')->name('analysis.b11.xlsx');
