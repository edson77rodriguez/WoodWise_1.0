<?php

namespace App\Sawopt\Http\Controllers\User;

use App\Sawopt\Services\AnalysisModel\ExternalAnalysisModelService;
use App\Models\Parcela;
use App\Models\Especie;
use App\Sawopt\Data\AnalysisRequestData;
use App\Sawopt\Enums\AnalysisStatus;
use App\Sawopt\Enums\WoodSpecies;
use Illuminate\Routing\Controller;
use App\Sawopt\Http\Requests\User\StoreAnalysisRequest;
use App\Sawopt\Models\Analysis;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class AnalysisController extends Controller
{
    public function index(Request $request): View
    {
        $baseQuery = Analysis::query();
        $historyStats = [
            'total' => (clone $baseQuery)->count(),
            'completed' => (clone $baseQuery)->where('status', AnalysisStatus::Completed->value)->count(),
            'individual' => (clone $baseQuery)->where('analysis_mode', 'individual')->count(),
            'truck' => (clone $baseQuery)->where('analysis_mode', 'truck')->count(),
        ];

        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $mode = (string) $request->query('mode', '');
        $parcelId = $request->integer('parcel_id');
        $perPage = (int) $request->query('per_page', 8);
        $perPage = in_array($perPage, [8, 12, 24], true) ? $perPage : 8;

        $analyses = Analysis::query()
            ->when($search !== '', fn ($query) => $query->whereHas(
                'parcel',
                fn ($parcel) => $parcel->where('nom_parcela', 'like', "%{$search}%")
            ))
            ->when(
                in_array($status, array_column(AnalysisStatus::cases(), 'value'), true),
                fn ($query) => $query->where('status', $status)
            )
            ->when(
                in_array($mode, ['truck', 'individual'], true),
                fn ($query) => $query->where('analysis_mode', $mode)
            )
            ->when($parcelId > 0, fn ($query) => $query->where('id_parcela', $parcelId))
            ->with('parcel')
            ->latest()
            ->paginate($perPage)
            ->withQueryString();

        return view('sawopt.index', [
            'analyses' => $analyses,
            'historyStats' => $historyStats,
            'statusOptions' => AnalysisStatus::cases(),
            'parcels' => Parcela::orderBy('nom_parcela')->get(),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $parcels = Parcela::orderBy('nom_parcela')->get();


        return view('sawopt.create', [
            'speciesOptions' => WoodSpecies::cases(),
            'catalogSpecies' => Especie::orderBy('nom_comun')->get(),
            'parcels' => $parcels,
            'selectedParcelId' => $request->integer('parcel') ?: null,
        ]);
    }

    public function store(
    StoreAnalysisRequest $request,
    ExternalAnalysisModelService $modelService,
): RedirectResponse {
    /* El módulo individual usa ambas caras para calcular Smalian. */
    $imagePath = $request->file('face_a_image')->store('sawopt/analyses', 'local');
    $imagePathB = $request->validated('analysis_mode') === 'individual'
        ? $request->file('face_b_image')->store('sawopt/analyses', 'local')
        : null;

    $calibrationMethod = (string) $request->validated(
        'calibration_method'
    );
    $pixelDistance = null;

    if ($calibrationMethod === 'two_point') {
        $storedImagePath = \Illuminate\Support\Facades\Storage::disk(
            'local'
        )->path($imagePath);
        $imageSize = getimagesize($storedImagePath);

        if ($imageSize === false) {
            return back()
                ->withErrors([
                    'face_a_image' =>
                        'No fue posible leer las dimensiones de la imagen.',
                ])
                ->withInput();
        }

        [$width, $height] = $imageSize;
        $ax = (float) $request->validated('reference_point_a_x') * $width;
        $ay = (float) $request->validated('reference_point_a_y') * $height;
        $bx = (float) $request->validated('reference_point_b_x') * $width;
        $by = (float) $request->validated('reference_point_b_y') * $height;
        $pixelDistance = hypot($bx - $ax, $by - $ay);

        if ($pixelDistance < 2.0) {
            return back()
                ->withErrors([
                    'reference_point_b_x' =>
                        'Los dos puntos de referencia deben ser diferentes.',
                ])
                ->withInput();
        }
    }

    $analysis = Analysis::query()->create([
        'user_id' => $request->user()->id,
        'id_especie' => $request->validated('id_especie'),
        'id_parcela' => $request->validated('parcel_id'),
        'face_a_image_path' => $imagePath,

        'face_b_image_path' => $imagePathB,

        'reference_species' =>
            $request->validated('reference_species'),

        'analysis_mode' =>
            $request->validated('analysis_mode'),

        'log_length_m' =>
            $request->validated('log_length_m'),

        'reference_measurement' => $calibrationMethod === 'two_point'
            ? $request->validated('reference_measurement')
            : null,
        'reference_unit' => $calibrationMethod === 'two_point'
            ? $request->validated('reference_unit')
            : null,
        'calibration_method' => $calibrationMethod,
        'reference_point_a_x' => $calibrationMethod === 'two_point'
            ? $request->validated('reference_point_a_x')
            : null,
        'reference_point_a_y' => $calibrationMethod === 'two_point'
            ? $request->validated('reference_point_a_y')
            : null,
        'reference_point_b_x' => $calibrationMethod === 'two_point'
            ? $request->validated('reference_point_b_x')
            : null,
        'reference_point_b_y' => $calibrationMethod === 'two_point'
            ? $request->validated('reference_point_b_y')
            : null,
        'reference_pixel_distance' => $pixelDistance,

        'observations' =>
            $request->validated('observations'),

        'notes' =>
            $request->validated('notes'),

        'status' => AnalysisStatus::Pending,
    ]);

    try {
        /*
         * El procesamiento de cargamentos puede superar el limite PHP
         * predeterminado de 60 segundos aunque FastAPI termine correctamente.
         * Alineamos el limite de esta peticion con el timeout documentado del
         * motor para evitar dejar el analisis permanentemente en "pending".
         */
        set_time_limit(
            (int) config('sawopt.timeout', 1800) + 30
        );

        $response = $modelService->analyze(
            AnalysisRequestData::fromAnalysis($analysis)
        );

        $analysis->update(array_merge(
            $response->toAnalysisAttributes(),
            [
                'status' => $response->successful
                    ? AnalysisStatus::Completed
                    : AnalysisStatus::Failed,

                'processed_at' => now(),
            ]
        ));
    } catch (Throwable $exception) {
        $analysis->update([
            'status' => AnalysisStatus::Failed,
            'error_message' =>
                'No fue posible consultar el motor SAWOPT-AI.',
        ]);
    }


    return redirect()
        ->route('sawopt.show', $analysis)
        ->with(
            'status',
            $analysis->status === AnalysisStatus::Completed
                ? 'Análisis procesado correctamente.'
                : 'El análisis se guardó. Consulta el error de procesamiento.'
        );
}
    public function destroy(Analysis $analysis): RedirectResponse
    {
        $deleted = Analysis::query()->whereKey($analysis->getKey())
            ->whereIn('status', [AnalysisStatus::Completed->value, AnalysisStatus::Failed->value])
            ->delete();

        abort_unless($deleted === 1, 409, 'Solo se pueden eliminar análisis finalizados.');

        return redirect()->route('sawopt.index')->with('status', 'Análisis eliminado.');
    }

    public function show(Analysis $analysis): View
    {

        return view('sawopt.show', [
            'analysis' => $analysis,
        ]);
    }

}
