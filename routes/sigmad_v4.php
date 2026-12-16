<?php
use App\Http\Controllers\SigmadV4StudioController as Studio;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\SigmadV4ReferenceBackgroundController as Background;
Route::middleware(['auth','role:Administrador'])->prefix('analisis-uav/sigmad-v4')->name('sigmad.v4.')->group(function () {
    Route::get('/',[Studio::class,'index'])->name('index');
    Route::get('/reference-background',[Background::class,'manifest'])->middleware('throttle:30,1')->name('background');
    Route::get('/reference-background/image/{id}',[Background::class,'tileById'])->where('id','0[1-8]')->middleware('throttle:90,1')->name('background.image');
    Route::get('/reference-background/{name}',[Background::class,'tile'])->where('name','window-0[1-8]\\.png')->middleware('throttle:90,1')->name('background.tile');
    Route::get('/health',[Studio::class,'health'])->middleware('throttle:12,1')->name('health');
    Route::post('/runs',[Studio::class,'create'])->middleware('throttle:8,1')->name('create');
    Route::post('/runs/{rid}/submit',[Studio::class,'submit'])->where('rid','[a-f0-9]{32}')->middleware('throttle:8,1')->name('submit');
    Route::get('/runs/{rid}',[Studio::class,'status'])->where('rid','[a-f0-9]{32}')->middleware('throttle:60,1')->name('status');
    Route::get('/review/{rid}/cog',[Studio::class,'cog'])->where('rid','[a-f0-9]{32}')->middleware('throttle:12,1')->name('cog');
    Route::get('/review/{rid}/manifest',[Studio::class,'manifest'])->where('rid','reference|[a-f0-9]{32}')->middleware('throttle:30,1')->name('manifest');
    Route::get('/review/{rid}/artifact/{name}',[Studio::class,'artifact'])->where(['rid'=>'reference|[a-f0-9]{32}','name'=>'[a-z_]+\\.(geojson|json)'])->middleware('throttle:45,1')->name('artifact');
});
