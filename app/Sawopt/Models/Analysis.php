<?php

namespace App\Sawopt\Models;

use App\Sawopt\Enums\AnalysisStatus;
use App\Sawopt\Enums\RecommendedProduct;
use App\Sawopt\Enums\WoodSpecies;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class Analysis extends Model
{
    use HasFactory;
    protected $table = 'sawopt_analyses';

    protected $fillable = [
        'user_id',
        'id_parcela',
        'id_especie',
        'original_image_path',
        'face_a_image_path',
        'face_b_image_path',
        'species',
        'reference_species',
        'log_length_m',
        'reference_measurement',
        'reference_unit',
        'calibration_method',
        'analysis_mode',
        'reference_point_a_x',
        'reference_point_a_y',
        'reference_point_b_x',
        'reference_point_b_y',
        'reference_pixel_distance',
        'observations',
        'notes',
        'status',
        'estimated_diameter_cm',
        'estimated_volume_m3',
        'estimated_area_cm2',
        'estimated_perimeter_cm',
        'major_axis_cm',
        'minor_axis_cm',
        'circularity',
        'ovalness',
        'recommended_product',
        'recovery_percentage',
        'model_confidence',
        'predicted_species',
        'species_confidence',
        'is_demo',
        'processed_at',
        'error_message',
        'result_payload',
    ];

    protected function casts(): array
    {
        return [
            'species' => WoodSpecies::class,
            'reference_species' => 'string',
            'predicted_species' => 'string',
            'status' => AnalysisStatus::class,
            'recommended_product' => RecommendedProduct::class,

            'log_length_m' => 'decimal:2',
            'reference_measurement' => 'decimal:2',
            'analysis_mode' => 'string',
            'reference_point_a_x' => 'decimal:8',
            'reference_point_a_y' => 'decimal:8',
            'reference_point_b_x' => 'decimal:8',
            'reference_point_b_y' => 'decimal:8',
            'reference_pixel_distance' => 'decimal:4',

            'estimated_diameter_cm' => 'decimal:2',
            'estimated_area_cm2' => 'decimal:2',
            'estimated_perimeter_cm' => 'decimal:2',
            'major_axis_cm' => 'decimal:2',
            'minor_axis_cm' => 'decimal:2',
            'circularity' => 'decimal:3',
            'ovalness' => 'decimal:3',

            'estimated_volume_m3' => 'decimal:4',
            'recovery_percentage' => 'decimal:2',

            'model_confidence' => 'decimal:2',
            'species_confidence' => 'decimal:2',

            'is_demo' => 'boolean',
            'processed_at' => 'datetime',

            'result_payload' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class);
    }

    public function parcel(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Parcela::class, 'id_parcela', 'id_parcela');
    }

    public function imageUrl(): string
    {
        // Compatibilidad con analisis anteriores.
        // El flujo V2 utiliza face_a_image_path como cara menor.
        $path = $this->face_a_image_path ?? $this->original_image_path;

        if ($path && Storage::disk('local')->exists($path)) {
            return route('sawopt.image.image', [
                'analysis' => $this,
                'image' => 'original',
            ]);
        }

        return asset('sawopt/analysis-placeholder.svg');
    }

    public function faceAImageUrl(): string
    {
        if (
            $this->face_a_image_path &&
            Storage::disk('local')->exists($this->face_a_image_path)
        ) {
            return route('sawopt.image.image', [
                'analysis' => $this,
                'image' => 'face-a',
            ]);
        }

        return asset('sawopt/analysis-placeholder.svg');
    }

    public function faceBImageUrl(): string
    {
        // Se conserva solamente por compatibilidad con analisis antiguos.
        if (
            $this->face_b_image_path &&
            Storage::disk('local')->exists($this->face_b_image_path)
        ) {
            return route('sawopt.image.image', [
                'analysis' => $this,
                'image' => 'face-b',
            ]);
        }

        return asset('sawopt/analysis-placeholder.svg');
    }

    public function payloadValue(string $key, mixed $default = null): mixed
    {
        return data_get($this->result_payload ?? [], $key, $default);
    }

    public function payloadTrozas(): Collection
    {
        $trozas = $this->payloadValue('trozas', []);

        return collect(is_array($trozas) ? $trozas : [])->values();
    }

    /*
    |--------------------------------------------------------------------------
    | Calibracion fisica SAWOPT-AI V2
    |--------------------------------------------------------------------------
    |
    | El pipeline V2 informa:
    |
    | calibracion.fisica_valida = true/false
    |
    | IMPORTANTE:
    | Una calibracion fisica invalida NO impide utilizar el modo visual.
    | El modo visual puede mostrar patrones, piezas, estrategias y
    | aprovechamiento estimado.
    |
    | Las magnitudes fisicas que requieren una escala metrica confiable,
    | especialmente el volumen en m3, permanecen protegidas.
    |
    */

    public function hasExplicitPhysicalCalibrationStatus(): bool
    {
        return data_get(
            $this->result_payload ?? [],
            'calibracion.fisica_valida'
        ) !== null;
    }

    public function hasValidPhysicalCalibration(): bool
    {
        if ($this->status !== AnalysisStatus::Completed) {
            return false;
        }

        $explicitValue = data_get(
            $this->result_payload ?? [],
            'calibracion.fisica_valida'
        );

        if (is_bool($explicitValue)) {
            return $explicitValue;
        }

        /*
         * Compatibilidad con payloads anteriores a V2.
         */
        $mode = $this->payloadValue(
            'calibracion.modo',
            $this->payloadValue('metadatos.modo')
        );

        if (in_array(
            $mode,
            ['calibrado_aruco', 'calibrado_manual', 'calibrado'],
            true
        )) {
            return true;
        }

        if ($mode === 'visual_no_calibrado') {
            return false;
        }

        /*
         * Payload historico sin informacion de calibracion.
         * Conservamos el comportamiento anterior.
         */
        return true;
    }

    public function isPhysicalCalibrationExplicitlyInvalid(): bool
    {
        return $this->hasExplicitPhysicalCalibrationStatus()
            && ! $this->hasValidPhysicalCalibration();
    }

    public function displayNumber(): int
    {
        return (int) ($this->getAttribute('display_number') ??
            static::query()->where('id', '<=', $this->getKey())->count());
    }

    public function canUpdateTruckReference(): bool
    {
        return $this->analysis_mode === 'truck' && (
            $this->status === AnalysisStatus::Pending ||
            ($this->status === AnalysisStatus::Completed && !$this->hasValidPhysicalCalibration())
        );
    }

    public function calibrationMode(): ?string
    {
        $mode = $this->payloadValue(
            'calibracion.modo',
            $this->payloadValue(
                'calibracion.metodo',
                $this->payloadValue('metadatos.modo')
            )
        );

        return is_string($mode) && $mode !== ''
            ? $mode
            : null;
    }

    public function pixelsPerCm(): ?float
    {
        /*
         * px/cm solamente se presenta como escala fisica cuando
         * la calibracion ha sido validada.
         */
        if (! $this->hasValidPhysicalCalibration()) {
            return null;
        }

        $value = $this->payloadValue('calibracion.px_por_cm');

        return is_numeric($value)
            ? (float) $value
            : null;
    }

    public function arucoMarkerId(): ?int
    {
        if (! $this->hasValidPhysicalCalibration()) {
            return null;
        }

        $value = $this->payloadValue('calibracion.aruco.id');

        return is_numeric($value)
            ? (int) $value
            : null;
    }

    public function arucoSideCm(): ?float
    {
        if (! $this->hasValidPhysicalCalibration()) {
            return null;
        }

        $value = $this->payloadValue(
            'calibracion.aruco.lado_cm',
            $this->payloadValue('calibracion.aruco_lado_cm')
        );

        return is_numeric($value)
            ? (float) $value
            : null;
    }

    /*
    |--------------------------------------------------------------------------
    | Conteo del procesamiento
    |--------------------------------------------------------------------------
    */

    public function detectedLogsCount(): ?int
    {
        $value = $this->payloadValue(
            'trozas_detectadas',
            $this->payloadValue('conteo.trozas_detectadas')
        );

        return is_numeric($value)
            ? (int) $value
            : null;
    }

    public function processedLogsCount(): ?int
    {
        $value = $this->payloadValue(
            'trozas_procesadas',
            $this->payloadValue('conteo.trozas_procesadas')
        );

        return is_numeric($value)
            ? (int) $value
            : null;
    }

    public function errorsCount(): ?int
    {
        $value = $this->payloadValue(
            'errores',
            $this->payloadValue('conteo.errores')
        );

        if (is_array($value)) {
            return count($value);
        }

        return is_numeric($value)
            ? (int) $value
            : null;
    }

    /*
    |--------------------------------------------------------------------------
    | Resultados del optimizador
    |--------------------------------------------------------------------------
    |
    | El aprovechamiento, piezas, productos, estrategias y patrones pueden
    | mostrarse también en modo visual_no_calibrado.
    |
    | En ese caso la interfaz debe identificarlos como ESTIMACIONES VISUALES.
    |
    */

    public function globalRecoveryPercentage(): ?float
    {
        $value = $this->payloadValue('aprovechamiento.global_pct');

        if (is_numeric($value)) {
            return (float) $value;
        }

        $value = $this->recovery_percentage;

        return is_numeric($value)
            ? (float) $value
            : null;
    }

    /*
     * El estado del volumen determina si el motor calculo un resultado.
     * En modo visual se devuelve igualmente, pero la interfaz lo etiqueta
     * como estimacion y no como medicion fisica calibrada.
     */
    public function totalVolumeM3(): ?float
    {
        $volumeStatus = $this->payloadValue('volumen.estado');

        if ($volumeStatus !== null && $volumeStatus !== 'calculado') {
            return null;
        }

        $value = $this->payloadValue(
            'volumen.volumen_total_m3',
            $this->estimated_volume_m3
        );

        return is_numeric($value)
            ? (float) $value
            : null;
    }

    public function productTotals(): array
    {
        return [
            'tabla' => (int) (
                $this->payloadValue(
                    'productos.totales_piezas.tabla'
                ) ?? 0
            ),

            'tablon' => (int) (
                $this->payloadValue(
                    'productos.totales_piezas.tablon'
                ) ?? 0
            ),

            'barrote' => (int) (
                $this->payloadValue(
                    'productos.totales_piezas.barrote'
                ) ?? 0
            ),

            'polin' => (int) (
                $this->payloadValue(
                    'productos.totales_piezas.polin'
                ) ?? 0
            ),
        ];
    }

    public function totalPieces(): ?int
    {
        $value = $this->payloadValue('productos.total_piezas');

        if (is_numeric($value)) {
            return (int) $value;
        }

        $sum = array_sum($this->productTotals());

        return $sum > 0
            ? $sum
            : null;
    }

    public function winningStrategies(): array
    {
        $strategies = $this->payloadValue(
            'productos.recomendaciones_ganadoras',
            []
        );

        return is_array($strategies)
            ? $strategies
            : [];
    }

    /*
    |--------------------------------------------------------------------------
    | Etiqueta del modo de analisis
    |--------------------------------------------------------------------------
    */

    public function analysisModeLabel(): string
    {
        $mode = $this->calibrationMode();

        return match ($mode) {
            'calibrado_aruco' => 'Calibrado con ArUco',
            'calibrado_manual' => 'Calibrado manual',
            'calibrado' => 'Calibrado',

            'visual_no_calibrado' =>
                'Estimacion visual (sin calibracion fisica)',

            default => $this->reference_measurement
                ? 'Calibrado'
                : 'Visual (no calibrado)',
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Patron de aserrio
    |--------------------------------------------------------------------------
    |
    | Los patrones pueden visualizarse tanto en modo calibrado como en
    | modo visual. En modo visual son recomendaciones estimadas y no deben
    | presentarse como resultados dimensionales fisicamente validados.
    |
    */

    public function patternImageUrl(
        int|string|null $trozaNumber
    ): ?string {
        if ($trozaNumber === null) {
            return null;
        }

        return route('sawopt.image.pattern-image', [
            'analysis' => $this,
            'troza' => $trozaNumber,
        ]);
    }

    public function patternAlternativeUrl(int|string $trozaNumber, string $scenario): string
    {
        return route('sawopt.image.pattern-alternative', [
            'analysis' => $this,
            'troza' => $trozaNumber,
            'scenario' => $scenario,
        ]);
    }

    public function numberedImageUrl(): ?string
    {
        $path = $this->payloadValue('archivos.imagen_numerada');

        return is_string($path) && $path !== '' && is_file($path)
            ? route('sawopt.image.numbered-image', ['analysis' => $this])
            : null;
    }

    public function patternImageAvailable(
        int|string|null $trozaNumber
    ): bool {
        if ($trozaNumber === null) {
            return false;
        }

        $troza = $this->payloadTrozas()
            ->first(
                fn (array $item) =>
                    (int) data_get($item, 'numero')
                    === (int) $trozaNumber
            );

        $path = data_get($troza, 'archivos.patron_png');

        if (! is_string($path) || $path === '') {
            return false;
        }

        $realPath = realpath($path);

        if (! $realPath || ! is_file($realPath)) {
            return false;
        }

        return in_array(
            strtolower(pathinfo($realPath, PATHINFO_EXTENSION)),
            ['png', 'jpg', 'jpeg'],
            true
        );
    }
}
