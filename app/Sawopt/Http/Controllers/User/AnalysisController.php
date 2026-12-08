<?php

namespace App\Sawopt\Http\Controllers\User;

use App\Sawopt\Services\ProcessAnalysis;
use App\Models\Parcela;
use App\Models\Especie;
use App\Sawopt\Enums\AnalysisStatus;
use App\Sawopt\Enums\WoodSpecies;
use Illuminate\Routing\Controller;
use App\Sawopt\Http\Requests\User\StoreAnalysisRequest;
use App\Sawopt\Models\Analysis;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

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
            ->select('sawopt_analyses.*')
            ->selectSub(
                Analysis::query()->from('sawopt_analyses as earlier')
                    ->whereColumn('earlier.id', '<=', 'sawopt_analyses.id')
                    ->selectRaw('count(*)'),
                'display_number'
            )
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
    ProcessAnalysis $processor,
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
        'calibration_method' => $calibrationMethod === 'two_point' && $request->validated('reference_target') === 'tire'
            ? 'tire'
            : $calibrationMethod,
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

    if (config('sawopt.defer_processing')) {
        return redirect()->route('sawopt.index')
            ->with('status', 'Análisis guardado. Consulta el historial para ver su estado.');
    }

    set_time_limit((int) config('sawopt.timeout', 1800) + 30);
    $processor->run($analysis);
    $analysis->refresh();

    return redirect()
        ->route('sawopt.show', $analysis)
        ->with(
            'status',
            $analysis->status === AnalysisStatus::Completed
                ? 'Análisis procesado correctamente.'
                : 'El análisis se guardó. Consulta el error de procesamiento.'
        );
}
    public function editReference(Analysis $analysis): View
    {
        abort_unless($analysis->canUpdateTruckReference(), 409);
        return view('sawopt.reference', compact('analysis'));
    }

    public function updateReference(Request $request, Analysis $analysis): RedirectResponse
    {
        abort_unless($analysis->canUpdateTruckReference(), 409);

        $data = $request->validate([
            'diameter_m' => ['required', 'numeric', 'between:0.1,5'],
            'point_a_x' => ['required', 'numeric', 'between:0,1'],
            'point_a_y' => ['required', 'numeric', 'between:0,1'],
            'point_b_x' => ['required', 'numeric', 'between:0,1'],
            'point_b_y' => ['required', 'numeric', 'between:0,1'],
        ]);

        $path = $analysis->face_a_image_path ?? $analysis->original_image_path;
        $disk = \Illuminate\Support\Facades\Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404, 'No se encontró la foto del cargamento.');

        $size = @getimagesize($disk->path($path));
        abort_if($size === false, 422, 'No se pudieron leer las dimensiones de la foto.');
        [$width, $height] = $size;
        $distance = hypot(
            ((float) $data['point_b_x'] - (float) $data['point_a_x']) * $width,
            ((float) $data['point_b_y'] - (float) $data['point_a_y']) * $height
        );

        if ($distance < 2) {
            return back()->withInput()->withErrors(['point_b_x' => 'Marca dos bordes distintos de la llanta.']);
        }

        $updated = Analysis::query()->whereKey($analysis->getKey())
            ->where('analysis_mode', 'truck')
            ->where('status', $analysis->status->value)
            ->update([
                'status' => AnalysisStatus::Pending->value,
                'calibration_method' => 'tire',
                'reference_measurement' => $data['diameter_m'],
                'reference_unit' => 'm',
                'reference_point_a_x' => $data['point_a_x'],
                'reference_point_a_y' => $data['point_a_y'],
                'reference_point_b_x' => $data['point_b_x'],
                'reference_point_b_y' => $data['point_b_y'],
                'reference_pixel_distance' => $distance,
            ]);
        abort_unless($updated === 1, 409, 'El análisis cambió de estado. Vuelve a abrirlo desde el historial.');

        return redirect()->route('sawopt.index')->with('status', 'Referencia de llanta guardada.');
    }

    public function destroy(Analysis $analysis): RedirectResponse
    {
        $deleted = Analysis::query()->whereKey($analysis->getKey())
            ->whereIn('status', [AnalysisStatus::Pending->value, AnalysisStatus::Completed->value, AnalysisStatus::Failed->value])
            ->delete();

        abort_unless($deleted === 1, 409, 'Este análisis ya no se puede eliminar. Actualiza el historial para ver su estado.');

        return redirect()->route('sawopt.index')->with('status', 'Análisis eliminado.');
    }

    public function show(Analysis $analysis): View
    {

        return view('sawopt.show', [
            'analysis' => $analysis,
        ]);
    }

}
