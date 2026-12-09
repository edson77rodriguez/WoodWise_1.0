<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('sawopt:process {analysis?} {--retry-incomplete}', function (\App\Sawopt\Services\ProcessAnalysis $processor) {
    $id = $this->argument('analysis');
    if ($id === null && !config('sawopt.defer_processing')) {
        return 0;
    }

    $analysis = $id === null
        ? \App\Sawopt\Models\Analysis::where('status', 'pending')->oldest('id')->first()
        : \App\Sawopt\Models\Analysis::find($id);

    if ($id === null && !$analysis) {
        return 0;
    }

    if ($this->option('retry-incomplete')) {
        if ($id === null || !$analysis || $analysis->analysis_mode !== 'truck' ||
            $analysis->status !== \App\Sawopt\Enums\AnalysisStatus::Completed ||
            !$analysis->hasValidPhysicalCalibration() ||
            $analysis->payloadValue('volumen.estado') !== 'incompleto') {
            $this->error('El reintento requiere un cargamento finalizado con calibración válida y volumen incompleto.');
            return 1;
        }
        $reserved = \App\Sawopt\Models\Analysis::query()->whereKey($analysis->getKey())
            ->where('status', \App\Sawopt\Enums\AnalysisStatus::Completed->value)
            ->update(['status' => \App\Sawopt\Enums\AnalysisStatus::Pending->value]);
        if ($reserved !== 1) {
            $this->error('El estado del análisis cambió. Revisa el historial.');
            return 1;
        }
        $analysis->refresh();
    }

    if (!$analysis || $analysis->status !== \App\Sawopt\Enums\AnalysisStatus::Pending) {
        $this->error('Selecciona un análisis pendiente de SAWOPT.');
        return 1;
    }

    $this->info('Procesando análisis #'.$analysis->getKey().'…');
    $ok = $processor->run($analysis);
    $analysis->refresh();
    $this->line('Estado final: '.$analysis->status->value);
    if (!$ok && $analysis->error_message) {
        $this->error($analysis->error_message);
    }

    return $ok ? 0 : 1;
})->purpose('Procesar un análisis de SAWOPT explícito fuera de la petición web');

Artisan::command('sawopt:discard-pending {analysis*}', function () {
    $ids = $this->argument('analysis');
    if (count(array_unique($ids)) !== count($ids) ||
        !collect($ids)->every(fn ($id) => ctype_digit($id) && (int) $id > 0)) {
        $this->error('Indica IDs positivos y distintos de análisis pendientes.');
        return 1;
    }

    $deleted = \Illuminate\Support\Facades\DB::transaction(function () use ($ids) {
        $query = \App\Sawopt\Models\Analysis::query()->whereKey($ids)
            ->where('status', \App\Sawopt\Enums\AnalysisStatus::Pending->value)
            ->whereNull('result_payload');
        $locked = (clone $query)->lockForUpdate()->pluck('id');
        return $locked->count() === count($ids) ? $query->delete() : 0;
    });

    if (!$deleted) {
        $this->error('La lista contiene un análisis inexistente o con resultados o en proceso. No se eliminó ninguno.');
        return 1;
    }

    $this->info("Duplicados pendientes retirados: $deleted. Se conservaron las fotos.");
    return 0;
})->purpose('Retirar del historial duplicados pendientes cuyo procesamiento ya terminó fuera de Sigma');
