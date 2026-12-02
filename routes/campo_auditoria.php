<?php
use App\Http\Controllers\FieldAuditController;
use Illuminate\Support\Facades\Route;
Route::middleware(['auth','role:Administrador'])->prefix('campo/auditoria')->name('campo.audit.')->group(function () {
    Route::get('/', [FieldAuditController::class,'index'])->name('index');
    Route::get('/exportar', [FieldAuditController::class,'export'])->name('export');
    Route::get('/{record}', [FieldAuditController::class,'edit'])->whereNumber('record')->name('edit');
    Route::post('/{record}', [FieldAuditController::class,'save'])->whereNumber('record')->name('save');
});
