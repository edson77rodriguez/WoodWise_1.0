<?php
// Loaded within the existing auth + role:Administrador group in web.php.
use App\Http\Controllers\SigmadB08RequestController;
use Illuminate\Support\Facades\Route;
Route::post('/analisis-uav/jobs/{analysisUuid}/b08/solicitar',[SigmadB08RequestController::class,'store'])->middleware('throttle:6,1')->name('analysis.b08.request');

Route::get('/analisis-uav/jobs/{analysisUuid}/b08/estado',[SigmadB08RequestController::class,'status'])->middleware('throttle:12,1')->name('analysis.b08.status');
