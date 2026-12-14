    <?php

    use App\Http\Controllers\SigmadFieldPriorityController;
    use Illuminate\Support\Facades\Route;

    // Incluir una sola vez desde routes/web.php, dentro del mismo contexto de la aplicación.
    // La autorización de Administrador también se comprueba dentro del controlador.
    Route::middleware(['auth'])->prefix('campo/revision-ia')->group(function () {
        Route::get('/{mission:uuid}/field-priority', [SigmadFieldPriorityController::class, 'index'])
            ->name('campo.review.field.priority');
    });
