<?php

use App\Http\Controllers\SigmadReviewController;
use App\Http\Controllers\SigmadSamController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\SigmadMasterWorkspaceController;
use App\Http\Controllers\SigmadMasterEditorController;
use App\Http\Controllers\SigmadMasterGeometryReviewController;
use App\Http\Controllers\SigmadMasterFieldDatasetController;
use App\Http\Controllers\SigmadMasterScientificDatasetController;

// Módulo exclusivo para personal Administrador: comprueba rol en CADA operación.
Route::middleware(['auth'])->prefix('campo/revision-ia')->group(function () {
    Route::get('/', [SigmadReviewController::class, 'index'])->name('campo.review.index');
    Route::get('/master/{analysisUuid}/manifest', [SigmadReviewController::class, 'masterManifest'])->name('campo.review.master.manifest');
    Route::get('/master/{analysisUuid}/tiles/{z}/{x}/{y}', [SigmadReviewController::class, 'masterTile'])->whereNumber('z')->whereNumber('x')->whereNumber('y')->name('campo.review.master.tile');
    Route::get('/{mission:uuid}/sam/status', [SigmadSamController::class, 'status'])->name('campo.review.sam.status');
    Route::post('/{mission:uuid}/sam/propose', [SigmadSamController::class, 'propose'])->name('campo.review.sam.propose');
    Route::get('/{mission:uuid}/data', [SigmadReviewController::class, 'data'])->name('campo.review.data');
    Route::post('/{mission:uuid}/revisions', [SigmadReviewController::class, 'save'])->name('campo.review.save');
    Route::get('/{mission:uuid}/history', [SigmadReviewController::class, 'history'])->name('campo.review.history');
    Route::get('/{mission:uuid}/revisions/{version}', [SigmadReviewController::class, 'revision'])->whereNumber('version')->name('campo.review.revision');
    Route::get('/master/{analysisUuid}/workspace',[SigmadMasterWorkspaceController::class, 'index'])->name('campo.review.master.workspace');

Route::get('/master/{analysisUuid}/annotations',[SigmadMasterWorkspaceController::class, 'annotations']
)->name('campo.review.master.annotations');
    // SIGMAD V0.12.2: editor maestro independiente y versionado (no usa misiones).
    Route::get('/master/{analysisUuid}/editor', [SigmadMasterEditorController::class, 'index'])
        ->name('campo.master.editor.index');
    Route::get('/master/{analysisUuid}/edits', [SigmadMasterEditorController::class, 'changes'])
        ->name('campo.master.editor.changes');
    Route::get('/master/{analysisUuid}/annotation/persisted-state', [SigmadMasterEditorController::class, 'persistedState'])
        ->name('campo.master.editor.persisted-state');
    Route::post('/master/{analysisUuid}/annotation/save', [SigmadMasterEditorController::class, 'save'])
        ->name('campo.master.editor.save');
    Route::post('/master/{analysisUuid}/annotation/reject', [SigmadMasterEditorController::class, 'reject'])
        ->name('campo.master.editor.reject');
    Route::post('/master/{analysisUuid}/annotation/create', [SigmadMasterEditorController::class, 'create'])
        ->name('campo.master.editor.create');
    Route::get('/master/{analysisUuid}/annotation/history', [SigmadMasterEditorController::class, 'history'])
        ->name('campo.master.editor.history');
    Route::post('/master/{analysisUuid}/annotation/restore', [SigmadMasterEditorController::class, 'restore'])
        ->name('campo.master.editor.restore');
    Route::post('/master/{analysisUuid}/annotation/split', [SigmadMasterEditorController::class, 'split'])
        ->name('campo.master.editor.split');

    // SIGMAD V0.12.7 — la revisión de geometría es independiente del estado
    // histórico de la máscara y jamás autoriza entrenamiento automáticamente.
    Route::get('/master/{analysisUuid}/annotation/geometry-review', [SigmadMasterGeometryReviewController::class, 'show'])
        ->name('campo.master.geometry.review.show');
    Route::post('/master/{analysisUuid}/annotation/geometry-review', [SigmadMasterGeometryReviewController::class, 'decide'])
        ->name('campo.master.geometry.review.decide');
    Route::get('/master/{analysisUuid}/geometry-reviews.csv', [SigmadMasterGeometryReviewController::class, 'exportCsv'])
        ->name('campo.master.geometry.review.csv');
    Route::get('/master/{analysisUuid}/geometry-reviews.geojson', [SigmadMasterGeometryReviewController::class, 'exportGeojson'])
        ->name('campo.master.geometry.review.geojson');

    // SIGMAD V0.12.8 — matriz científica solo lectura:  NO autoriza entrenamiento.
    Route::get('/master/{analysisUuid}/field-dataset/audit', [SigmadMasterFieldDatasetController::class, 'index'])
        ->name('campo.master.dataset.audit');
    Route::get('/master/{analysisUuid}/field-dataset/audit.csv', [SigmadMasterFieldDatasetController::class, 'csv'])
        ->name('campo.master.dataset.audit.csv');
    Route::get('/master/{analysisUuid}/field-dataset/candidates.geojson', [SigmadMasterFieldDatasetController::class, 'candidates'])
        ->name('campo.master.dataset.candidates');


    // SIGMAD V0.13.1: métricas y manifest científico, SOLO CONSULTA.
    Route::get('/master/{analysisUuid}/scientific-dataset/audit', [SigmadMasterScientificDatasetController::class, 'audit'])
        ->name('campo.master.scientific.audit');
    Route::get('/master/{analysisUuid}/scientific-dataset/matrix.csv', [SigmadMasterScientificDatasetController::class, 'csv'])
        ->name('campo.master.scientific.csv');
    Route::get('/master/{analysisUuid}/scientific-dataset/manifest.json', [SigmadMasterScientificDatasetController::class, 'manifest'])
        ->name('campo.master.scientific.manifest');

});
