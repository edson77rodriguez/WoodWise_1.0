<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\AiAnalysisController;
use App\Http\Controllers\MosaicController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\EspecieController;
use App\Http\Controllers\ParcelaController;
use App\Http\Controllers\FormulaController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\TrozaController;
use App\Http\Controllers\EstimacionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PersonaController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\TipoEstimacionController;
use App\Http\Controllers\ProductorController;
use App\Http\Controllers\TecnicoController;
use App\Http\Controllers\TurnoCortaController;
use App\Http\Controllers\AsignaParcelaController;
use App\Http\Controllers\TecnicoDashboardController;
use App\Http\Controllers\ProductorDashboardController;
use App\Http\Controllers\ArbolController;
use App\Http\Controllers\Estimacion1Controller;

use App\Http\Controllers\V09uAnalysisController;




// Ruta principal
Route::get('/', function () {
    return view('welcome');
})->name('welcome');

// Autenticación
Auth::routes();

// Rutas públicas
Route::get('/home', [App\Http\Controllers\HomeController::class, 'index'])->name('home');
Route::get('/acerca-de', fn() => view('acerca_nosotros'))->name('acerca');
Route::get('/contactos', fn() => view('contactos'))->name('contacto');

// Ruta de perfil

Route::middleware(['auth'])->group(function () {
    Route::get('/perfil', [PerfilController::class, 'index'])->name('perfil.index');
    Route::put('/perfil', [PerfilController::class, 'update'])->name('perfil.update');
    Route::put('/perfil/password', [PerfilController::class, 'updatePassword'])->name('perfil.updatePassword');

    // Catálogo de especies accesible para usuarios autenticados (técnicos incluidos)
    Route::get('/catalogo-especies', [EspecieController::class, 'catalogo'])->name('especies.catalogo');
});

Route::middleware(['auth'])->group(function() {
    // Dashboard general
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Dashboard específico para administradores
    Route::get('/dashboard1', [DashboardController::class, 'index'])->name('dashboard1');
});

// =====================================================================
// RUTAS PARA ADMINISTRADORES
// =====================================================================
Route::middleware(['auth', 'role:Administrador'])->group(function () {
    Route::resource('formulas', FormulaController::class);
    Route::post('/formulas/{id}/aprobar', [FormulaController::class, 'aprobar'])->name('formulas.aprobar');
    Route::post('/formulas/{id}/rechazar', [FormulaController::class, 'rechazar'])->name('formulas.rechazar');
    Route::post('/formulas/validar-expresion', [FormulaController::class, 'validarExpresion'])->name('formulas.validarExpresion');
        Route::resource('especies', EspecieController::class);

    Route::resource('usuarios', PersonaController::class);
    Route::resource('tipo_estimaciones', TipoEstimacionController::class);
    Route::resource('productores', ProductorController::class);
    Route::resource('tecnicos', TecnicoController::class);
    Route::resource('parcelas', ParcelaController::class);
    Route::resource('trozas', TrozaController::class);
    Route::resource('arboles', ArbolController::class);
    Route::get('/estimaciones1/formula-por-arbol/{arbolId}', [Estimacion1Controller::class, 'getFormulaByArbol'])->name('estimaciones1.formulaPorArbol');
    Route::resource('estimaciones1', Estimacion1Controller::class);
    Route::resource('turno_cortas', TurnoCortaController::class);
    Route::resource('asigna_parcelas', AsignaParcelaController::class);
    Route::resource('estimaciones', EstimacionController::class);
    Route::get('/estimaciones/formulas-por-tipo/{tipoId}', [EstimacionController::class, 'getFormulasByTipo']);
    // Catalogo de especies permanece aquí para administración CRUD.

    Route::get(
    '/analisis-uav',
    [
        AiAnalysisController::class,
        'index'
    ]
)->name(
    'analysis.index'
);


Route::post(
    '/analisis-uav',
    [
        AiAnalysisController::class,
        'analyze'
    ]
)->name(
    'analysis.analyze'
);

Route::get(
    '/ortomosaicos',
    [MosaicController::class, 'index']
)->name('mosaics.index');


Route::post(
    '/ortomosaicos/presign',
    [MosaicController::class, 'presign']
)->name('mosaics.presign');


Route::post(
    '/ortomosaicos/complete',
    [MosaicController::class, 'complete']
)->name('mosaics.complete');

Route::post(
    '/ortomosaicos/{mosaic:uuid}/inspect',
    [MosaicController::class, 'inspect']
)->name('mosaics.inspect');

Route::post(
    '/ortomosaicos/{mosaic:uuid}/preview',
    [MosaicController::class, 'generatePreview']
)->name('mosaics.preview.generate');


Route::get(
    '/ortomosaicos/{mosaic:uuid}/preview',
    [MosaicController::class, 'preview']
)->name('mosaics.preview');

Route::post(
    '/ortomosaicos/{mosaic:uuid}/tiling-preview',
    [MosaicController::class, 'generateTilingPreview']
)->name('mosaics.tiling.generate');


Route::get(
    '/ortomosaicos/{mosaic:uuid}/tiling-preview/{type?}',
    [MosaicController::class, 'tilingPreview']
)->name('mosaics.tiling.preview');

// ============================================================
// V0.7E.11C - VISUALIZACIÓN CARTOGRÁFICA WALL-TO-WALL
// Estas rutas deben quedar DENTRO del grupo existente:
// Route::middleware(['auth', 'role:Administrador'])->group(...)
// ============================================================

Route::get(
    '/analisis-uav/jobs/{analysisUuid}/mapa',
    [AiAnalysisController::class, 'mapJob']
)->name('analysis.map');

Route::get(
    '/analisis-uav/jobs/{analysisUuid}/mapa/geojson',
    [AiAnalysisController::class, 'mapGeoJson']
)->name('analysis.map.geojson');

Route::get(
    '/analisis-uav/jobs/{analysisUuid}/mapa/preview',
    [AiAnalysisController::class, 'mapPreview']
)->name('analysis.map.preview');

Route::get(
    '/analisis-uav/jobs/{analysisUuid}/mapa/cog-url',
    [AiAnalysisController::class, 'mapCogUrl']
)->name('analysis.map.cog-url');

Route::post(
    '/ortomosaicos/{mosaic:uuid}/cog',
    [MosaicController::class, 'generateCog']
)->name('mosaics.cog.generate');

Route::delete(
    '/ortomosaicos/{mosaic:uuid}',
    [MosaicController::class, 'destroy']
)->name('mosaics.destroy');

/*
|--------------------------------------------------------------------------
| Análisis UAV persistentes
|--------------------------------------------------------------------------
*/
Route::post(
    '/analisis-uav/mosaicos/{mosaic:uuid}/wall-to-wall',
    [
        AiAnalysisController::class,
        'runWallToWall'
    ]
)->name(
    'analysis.wall-to-wall.run'
);
Route::get(
    '/analisis-uav/jobs/{analysisUuid}',
    [
        AiAnalysisController::class,
        'showJob'
    ]
)->name(
    'analysis.jobs.show'
);


Route::get(
    '/analisis-uav/jobs/{analysisUuid}/artifacts/{artifactUuid}/download',
    [
        AiAnalysisController::class,
        'downloadArtifact'
    ]
)->name(
    'analysis.artifacts.download'
);


Route::get('/analisis-uav/v09u', [V09uAnalysisController::class, 'index'])
    ->name('analysis.v09u.index');
Route::post('/analisis-uav/mosaicos/{mosaic:uuid}/v09u',
    [V09uAnalysisController::class, 'start'])->name('analysis.v09u.start');
Route::get('/analisis-uav/jobs/{analysisUuid}/v09u/estado',
    [V09uAnalysisController::class, 'status'])->name('analysis.v09u.status');

    // SIGMAD SAM2-R1 — rutas dentro de auth + role:Administrador
    require __DIR__ . '/sigmad_b08.php';
    require __DIR__ . '/sam2.php';
    require __DIR__ . '/v08s.php';
    require __DIR__ . '/sigmad_review_ia.php';
    require __DIR__.'/sigmad_sam_interactive.php';
    require __DIR__.'/sigmad_review_sectors.php';

    // SIGMAD Campo V0.10.0 — Auditoría científica.
require __DIR__ . '/campo_auditoria.php';
require __DIR__.'/sigmad_review_field_priority.php';
});

// =====================================================================
// RUTAS PARA TÉCNICOS FORESTALES
// =====================================================================
Route::prefix('T')->middleware(['auth', 'role:Tecnico'])->group(function () {
    // Dashboard principal del técnico
    Route::get('/index', [TecnicoDashboardController::class, 'index'])
        ->name('tecnico.dashboard');

    // Detalle de parcela
    Route::get('/parcelas/{id_parcela}/detalle', [TecnicoDashboardController::class, 'parcelaDetalle'])
        ->name('tecnico.parcela.detalle');

    // Crear nueva parcela
    Route::post('/parcelas', [TecnicoDashboardController::class, 'parcelaStore'])
        ->name('tecnico.parcela.store');

    // Crear troza
    Route::post('/trozas', [TecnicoDashboardController::class, 'trozaStore'])
        ->name('tecnico.troza.store');

    // Crear árbol
    Route::post('/arboles', [TecnicoDashboardController::class, 'arbolStore'])
        ->name('tecnico.arbol.store');

    // Crear estimación de troza
    Route::post('/estimaciones', [TecnicoDashboardController::class, 'estimacionStore'])
        ->name('tecnico.estimacion.store');

    // Crear estimación de árbol
    Route::post('/estimaciones-arbol', [TecnicoDashboardController::class, 'estimacionArbolStore'])
        ->name('tecnico.estimacion-arbol.store');

    // Exportar PDF de parcela
    Route::get('/parcelas/{id_parcela}/export-pdf', [TecnicoDashboardController::class, 'exportParcelaToPdf'])
        ->name('tecnico.parcela.pdf');

});

// =====================================================================
// RUTAS PARA PRODUCTORES
// =====================================================================
Route::prefix('P')->middleware(['auth', 'role:Productor'])->group(function () {
    // Dashboard principal
    Route::get('/index', [ProductorDashboardController::class, 'index'])
        ->name('productor.dashboard');

    // Crear nueva parcela
    Route::post('/parcelas', [ProductorDashboardController::class, 'parcelaStore'])
        ->name('productor.parcela.store');

    // Registrar turno de corta
    Route::post('/turnos', [ProductorDashboardController::class, 'turnoStore'])
        ->name('productor.turno.store');

    // Detalle de parcela
    Route::get('/parcelas/{id_parcela}/detalle', [ProductorDashboardController::class, 'parcelaDetalle'])
        ->name('productor.parcela.detalle');

    // Exportar PDF de parcela individual
    Route::get('/parcelas/{id_parcela}/pdf', [ProductorDashboardController::class, 'exportParcelaPdf'])
        ->name('productor.parcela.pdf');

    // Exportar reporte general
    Route::get('/reporte-general', [ProductorDashboardController::class, 'exportarGeneral'])
        ->name('productor.reporte.general');
});







///////////////////////////////////////////UAV



require __DIR__ . '/campo.php';

require __DIR__ . '/sawopt.php';
        require __DIR__ . '/forest_vision.php';
require __DIR__ . '/sigmad_v4.php';