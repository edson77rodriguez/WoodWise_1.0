@extends('sawopt.layout')

@section('title', 'Análisis #'.$analysis->displayNumber().' | SAWOPT-AI')
@section('page-title', 'Resultados')

@php
    $trozas = $analysis->payloadTrozas();
    $firstTroza = $trozas->first();
    $analysisMode = $analysis->analysis_mode
        ?: data_get($analysis->result_payload, 'entrada.analysis_mode', 'truck');
    $numberedImageUrl = $analysisMode === 'truck' ? $analysis->numberedImageUrl() : null;
    $displayImageUrl = $numberedImageUrl ?: $analysis->faceAImageUrl();

    $detected = $analysis->detectedLogsCount();
    $processed = $analysis->processedLogsCount();
    $errors = $analysis->errorsCount();

    /*
     * SAWOPT-AI V2:
     * La calibracion fisica reportada por el backend es la fuente
     * de verdad para mostrar resultados dimensionales.
     */
    $physicalValid = $analysis->hasValidPhysicalCalibration();
    $physicalExplicitlyInvalid = $analysis->isPhysicalCalibrationExplicitlyInvalid();

    $recovery = $analysis->globalRecoveryPercentage();
    $volume = $analysis->totalVolumeM3();
    $partialVolume = $analysis->payloadValue('volumen.estado') === 'incompleto' && $physicalValid
        ? $analysis->payloadValue('volumen.volumen_parcial_procesado_m3')
        : null;
    $products = $analysis->productTotals();
    $totalPieces = $analysis->totalPieces();
    $strategies = $analysis->winningStrategies();

    $modeLabel = $analysis->analysisModeLabel();

    $pxPerCm = $analysis->pixelsPerCm();
    $arucoId = $analysis->arucoMarkerId();
    $arucoSideCm = $analysis->arucoSideCm();

    $firstNumber = (int) data_get($firstTroza, 'numero', 1);
    $firstRecommendation = (string) data_get(
        $firstTroza,
        'recomendacion.nombre',
        'patrón recomendado'
    );

    $firstPatternUrl = (
        $analysis->patternImageAvailable($firstNumber)
    )
        ? $analysis->patternImageUrl($firstNumber)
        : '';

    $strategyClass = function (?string $strategy): string {
        $value = mb_strtolower((string) $strategy);

        return match (true) {
            str_contains($value, 'mixto') => 'strategy-mixto',
            str_contains($value, 'tablon') || str_contains($value, 'tablón') => 'strategy-tablones',
            str_contains($value, 'barrote') => 'strategy-barrotes',
            str_contains($value, 'polin') || str_contains($value, 'polín') => 'strategy-polines',
            str_contains($value, 'tabla') => 'strategy-tablas',
            default => 'strategy-neutral',
        };
    };

    $pieceCount = function ($troza, string $key): int {
        return (int) (
            data_get($troza, "piezas.por_producto.$key") ?? 0
        );
    };
@endphp

@section('footer-status')
    {{ $modeLabel }} | {{ $analysis->created_at->format('d/m/Y H:i') }}
@endsection

@section('content')

<div class="results-shell {{ $analysisMode === 'individual' ? 'is-individual' : 'is-truck' }}" data-log-browser>

    <div class="d-flex flex-wrap justify-content-end align-items-center gap-2 mb-3">
        <h1 class="h5 me-auto mb-0">Análisis #{{ $analysis->displayNumber() }}</h1>
        @if($analysis->canUpdateTruckReference())
            <a class="btn btn-outline-forest btn-sm" href="{{ route('sawopt.reference.edit', $analysis) }}">Marcar llanta</a>
        @endif
        @include('sawopt.delete-action')
        <a
            class="btn btn-forest btn-sm"
            href="{{ route('sawopt.report', $analysis) }}"
        >
            <i class="bi bi-file-earmark-pdf me-1"></i>
            Descargar reporte PDF
        </a>
    </div>

    {{-- ========================================================= --}}
    {{-- ADVERTENCIA DE CALIBRACION --}}
    {{-- ========================================================= --}}

    @if($physicalExplicitlyInvalid)

        <div class="alert alert-warning mb-4">

            <div class="d-flex gap-3 align-items-start">

                <i class="bi bi-exclamation-triangle-fill fs-4"></i>

                <div>

                    <strong>
                        Analisis sin calibracion fisica valida
                    </strong>

                    <p class="mb-0 mt-1">
                        SAWOPT-AI procesó la imagen sin una calibración métrica física válida.
                        Los valores de volumen, aprovechamiento, piezas y patrones mostrados
                        corresponden a estimaciones visuales y no deben interpretarse como
                        mediciones físicas calibradas.
                    </p>

                </div>

            </div>

        </div>

    @endif


    {{-- ========================================================= --}}
    {{-- IMAGEN + RESUMEN --}}
    {{-- ========================================================= --}}

    <div class="results-main-grid">

        <section class="result-image-card clean">

            <div class="image-caption">
                Imagen analizada
            </div>

            <img
                src="{{ $displayImageUrl }}"
                alt="Imagen analizada del analisis #{{ $analysis->displayNumber() }}"
            >

            <div class="image-file-label">
                {{ basename(
                    $analysis->face_a_image_path
                    ?? 'imagen_analizada'
                ) }}
            </div>

            @if($detected !== null)
    <div class="image-count-label">
        {{ $detected }} trozas detectadas
    </div>
@endif

            @if($numberedImageUrl)
                <p class="numbered-image-help"><i class="bi bi-123"></i> Los números corresponden a las tarjetas de resultados.</p>
            @endif

        </section>


        <aside class="result-summary-card">

            <div class="d-flex justify-content-between align-items-start gap-3 mb-3">

                <h1 class="h4 fw-bold mb-0">
                    Resumen del analisis
                </h1>

                <span class="status-badge {{ $analysis->status->badgeClass() }}">

                    <i class="bi bi-check-lg"></i>

                    {{ $analysis->status->label() }}

                </span>

            </div>


            {{-- Conteos del procesamiento --}}

            <div class="summary-stats">

                <div class="summary-stat">

                    <i class="bi bi-bounding-box-circles"></i>

                    <span>
                        Trozas detectadas
                    </span>

                    <strong>
                        {{ $detected ?? 'N/D' }}
                    </strong>

                </div>


                <div class="summary-stat success">

                    <i class="bi bi-check-lg"></i>

                    <span>
                        Trozas procesadas
                    </span>

                    <strong>
                        {{ $processed ?? 'N/D' }}
                    </strong>

                </div>


                <div class="summary-stat danger">

                    <i class="bi bi-x-lg"></i>

                    <span>
                        Errores
                    </span>

                    <strong>
                        {{ $errors ?? 'N/D' }}
                    </strong>

                </div>

            </div>


            {{-- Aprovechamiento + volumen --}}

            <div class="summary-duo">

                <div class="global-recovery">

                    <span>
                        Aprovechamiento global
                    </span>

                    <strong>

                        {{ $recovery !== null
                            ? number_format($recovery, 2).'%'
                            : 'N/D'
                        }}

                    </strong>

                    <div class="progress pro-progress">

                        <div
                            class="progress-bar"
                            style="width: {{
                                $recovery !== null
                                    ? min(
                                        100,
                                        max(0, $recovery)
                                    )
                                    : 0
                            }}%"
                        ></div>

                    </div>

                </div>


                <div class="global-recovery volume-card">

                    <span>
                        {{ ($physicalExplicitlyInvalid || $analysis->calibration_method === 'tire') ? 'Volumen estimado' : 'Volumen maderable' }}
                    </span>

                    <strong>

                        {{ $volume !== null
                            ? number_format($volume, 6).' m3'
                            : 'N/D'
                        }}

                    </strong>

                    @if(is_numeric($partialVolume))
                        <small>Volumen parcial de {{ $processed }} de {{ $detected }} trozas: {{ number_format((float) $partialVolume, 4) }} m³</small>
                    @endif

                    <div class="progress pro-progress">

                        <div
                            class="progress-bar"
                            style="width: {{
                                $volume !== null
                                    ? 76
                                    : 0
                            }}%"
                        ></div>

                    </div>

                </div>

            </div>


            {{-- Productos --}}

            <div class="products-summary">

                    <h2 class="h6 fw-bold mb-1">
                        {{ $analysisMode === 'individual'
                            ? 'Piezas del patrón recomendado'
                            : 'Productos totales (piezas)'
                        }}
                    </h2>

                    @if($analysisMode === 'individual')
                        <p class="small text-secondary mb-3">
                            Resultado seleccionado: <strong>{{ $firstRecommendation }}</strong>.
                            Estas cantidades pertenecen únicamente a ese patrón.
                        </p>
                    @endif

                    <div class="product-total-row">

                        <div class="product-total product-tablas">

                            <i class="bi bi-layout-three-columns"></i>

                            <span>
                                Tablas
                            </span>

                            <strong>
                                {{ $products['tabla'] }}
                            </strong>

                        </div>


                        <div class="product-total product-tablones">

                            <i class="bi bi-menu-button-wide"></i>

                            <span>
                                Tablones
                            </span>

                            <strong>
                                {{ $products['tablon'] }}
                            </strong>

                        </div>


                        <div class="product-total product-barrotes">

                            <i class="bi bi-bricks"></i>

                            <span>
                                Barrotes
                            </span>

                            <strong>
                                {{ $products['barrote'] }}
                            </strong>

                        </div>


                        <div class="product-total product-polines">

                            <i class="bi bi-gem"></i>

                            <span>
                                Polines
                            </span>

                            <strong>
                                {{ $products['polin'] }}
                            </strong>

                        </div>

                    </div>

                </div>


        </aside>

    </div>

    @if($analysisMode === 'individual' && $firstTroza)
        @php
            $individualAlternatives = collect(data_get($firstTroza, 'alternativas', []))
                ->whereIn('escenario', ['mixto', 'solo_tablas', 'solo_tablones', 'solo_barrotes', 'solo_polines'])
                ->keyBy('escenario');
            $alternativeLabels = [
                'mixto' => ['Mixto', 'bi-stars', 'strategy-mixto'],
                'solo_tablas' => ['Tablas', 'bi-layout-three-columns', 'strategy-tablas'],
                'solo_tablones' => ['Tablones', 'bi-menu-button-wide', 'strategy-tablones'],
                'solo_barrotes' => ['Barrotes', 'bi-bricks', 'strategy-barrotes'],
                'solo_polines' => ['Polines', 'bi-gem', 'strategy-polines'],
            ];
        @endphp
        <section class="individual-alternatives" aria-labelledby="individual-alternatives-title">
            <div class="individual-alternatives-heading">
                <span class="analysis-icon"><i class="bi bi-grid-1x2-fill"></i></span>
                <div>
                    <span class="analysis-kicker">Módulo individual · búsqueda precisa</span>
                    <h2 id="individual-alternatives-title">Resultado mixto y cuatro opciones por producto</h2>
                    <p>Compara el patrón mixto con cada producto por separado. Los esquemas representan la sección transversal y pueden girar piezas 90° para aprovechar mejor la cara.</p>
                </div>
            </div>
            <div class="individual-alternatives-grid">
                @foreach($alternativeLabels as $scenario => [$label, $icon, $class])
                    @php
                        $alternative = $individualAlternatives->get($scenario);
                        $isRecommended = mb_strtolower((string) data_get($alternative, 'escenario_nombre'))
                            === mb_strtolower($firstRecommendation);
                    @endphp
                    <article class="individual-alternative-card {{ $class }}">
                        <header>
                            <i class="bi {{ $icon }}"></i>
                            <h3>{{ $label }}{{ $isRecommended ? ' · recomendado' : '' }}</h3>
                        </header>
                        @if($alternative)
                            <img src="{{ $analysis->patternAlternativeUrl($firstNumber, $scenario) }}" alt="Patrón individual para {{ strtolower($label) }}">
                            <div class="individual-alternative-metrics">
                                <span>Aprovechamiento <strong>{{ number_format((float) data_get($alternative, 'aprovechamiento_pct', 0), 2) }}%</strong></span>
                                <span>Piezas si se elige esta opción <strong>{{ (int) data_get($alternative, 'total_piezas', 0) }}</strong></span>
                            </div>
                        @else
                            <div class="pattern-placeholder"><i class="bi bi-image"></i> Opción no disponible</div>
                        @endif
                    </article>
                @endforeach
            </div>
            <p class="small text-secondary mt-3 mb-0">
                Cada tarjeta inferior es una simulación independiente. Por eso sus piezas no se suman
                ni tienen que coincidir con las cantidades del patrón recomendado mostrado arriba.
            </p>
            <div class="individual-volume-note {{ $physicalValid ? 'is-valid' : 'is-pending' }}">
                <i class="bi {{ $physicalValid ? 'bi-rulers' : 'bi-info-circle' }}"></i>
                @if($physicalValid)
                    Volumen maderable calculado con la referencia física proporcionada: <strong>{{ $volume !== null ? number_format($volume, 6).' m3' : 'N/D' }}</strong>.
                @else
                    El patrón de corte sí puede compararse, pero el volumen queda <strong>N/D</strong> porque esta fotografía se procesó sin una referencia física utilizable.
                @endif
            </div>
        </section>
    @endif


    {{-- ========================================================= --}}
    {{-- NAVEGACION --}}
    {{-- ========================================================= --}}

    <nav
        class="result-tabs"
        aria-label="Secciones de resultados"
    >

        <a
            class="active"
            href="#vista-general"
        >

            <i class="bi bi-image"></i>

            Vista general

        </a>


        <a href="#detalle-troza">

            <i class="bi bi-list-ul"></i>

            Detalle por troza

        </a>


        <a href="#estadisticas">

            <i class="bi bi-bar-chart-line"></i>

            Estadisticas

        </a>


        <a href="{{ route('sawopt.index') }}">

            <i class="bi bi-clock-history"></i>

            Historial

        </a>

    </nav>


    {{-- ========================================================= --}}
    {{-- LEYENDA DE RECOMENDACIONES --}}
    {{-- ========================================================= --}}

    <div class="recommendation-legend">

            <span>
                Tipo de recomendacion:
            </span>

            <b class="dot product-tablas"></b>
            Solo Tablas

            <b class="dot product-tablones"></b>
            Solo Tablones

            <b class="dot product-barrotes"></b>
            Solo Barrotes

            <b class="dot product-polines"></b>
            Solo Polines

            <b class="dot mixed"></b>
            Mixto

    </div>


    {{-- ========================================================= --}}
    {{-- RESULTADOS POR TROZA --}}
    {{-- ========================================================= --}}

    <div
        class="result-detail-grid"
        id="vista-general"
    >

        <section class="log-results-panel">

            {{--
                IMPORTANTE:
                Este encabezado se conserva por compatibilidad
                con las pruebas existentes.
            --}}

            <h2 class="h5 fw-bold mb-3">
                Resultados por troza ({{ $trozas->count() ?: 'N/D' }})
            </h2>


            @if($trozas->isNotEmpty())

                <div class="log-card-grid real">

                    @foreach($trozas as $index => $troza)

                        @php

                            $number = (int) data_get(
                                $troza,
                                'numero',
                                $index + 1
                            );

                            $trozaRecovery = data_get(
                                $troza,
                                'aprovechamiento.porcentaje'
                            );

                            $trozaVolume = data_get(
                                $troza,
                                'volumen.m3'
                            );

                            $trozaPieces = data_get(
                                $troza,
                                'piezas.total'
                            );

                            $strategy = data_get(
                                $troza,
                                'recomendacion.nombre',
                                'N/D'
                            );

                            $patternUrl =
                                $analysis->patternImageAvailable($number)
                                    ? $analysis->patternImageUrl($number)
                                    : '';

                            $variants = collect(
                                data_get(
                                    $troza,
                                    'piezas.variantes',
                                    []
                                )
                            )
                                ->map(
                                    fn ($qty, $name) => [

                                        'name' => is_string($name)
                                            ? $name
                                            : (string) data_get(
                                                $qty,
                                                'nombre',
                                                'Variante'
                                            ),

                                        'qty' => is_array($qty)
                                            ? data_get(
                                                $qty,
                                                'cantidad',
                                                0
                                            )
                                            : $qty,

                                    ]
                                )
                                ->values()
                                ->all();

                        @endphp


                        <button
                            type="button"
                            class="log-result-card {{ $index === 0 ? 'selected' : '' }}"
                            data-log-card
                            data-index="{{ $index }}"
                            data-number="{{ str_pad(
                                (string) $number,
                                2,
                                '0',
                                STR_PAD_LEFT
                            ) }}"
                            data-strategy="{{ $strategy }}"
                            data-strategy-class="{{ $strategyClass($strategy) }}"
                            data-recovery="{{
                                is_numeric($trozaRecovery)
                                    ? number_format(
                                        (float) $trozaRecovery,
                                        2
                                    ).'%'
                                    : 'N/D'
                            }}"
                            data-volume="{{
                                is_numeric($trozaVolume)
                                    ? number_format(
                                        (float) $trozaVolume,
                                        6
                                    ).' m3'
                                    : 'N/D'
                            }}"
                            data-pieces="{{
                                is_numeric($trozaPieces)
                                    ? (int) $trozaPieces
                                    : 'N/D'
                            }}"
                            data-tablas="{{ $pieceCount(
                                $troza,
                                'tabla'
                            ) }}"
                            data-tablones="{{ $pieceCount(
                                $troza,
                                'tablon'
                            ) }}"
                            data-barrotes="{{ $pieceCount(
                                $troza,
                                'barrote'
                            ) }}"
                            data-polines="{{ $pieceCount(
                                $troza,
                                'polin'
                            ) }}"
                            data-image="{{ $patternUrl }}"
                            data-variants='@json($variants)'
                            aria-pressed="{{ $index === 0 ? 'true' : 'false' }}"
                        >


                            <span class="log-result-number">

                                {{ str_pad(
                                    (string) $number,
                                    2,
                                    '0',
                                    STR_PAD_LEFT
                                ) }}

                            </span>


                            <span
                                class="strategy-dot {{ $strategyClass($strategy) }}"
                            ></span>


                            <span class="pattern-frame">

                                @if($patternUrl)

                                    <img
                                        src="{{ $patternUrl }}"
                                        alt="Patron de corte de troza {{ $number }}"
                                    >

                                @else

                                    <span class="pattern-placeholder">

                                        <i class="bi bi-image"></i>

                                        {{ data_get($troza, 'estado') === 'medida_sin_patron' ? 'Sin patrón comercial' : 'Sin patrón' }}

                                    </span>

                                @endif

                            </span>


                            <span class="log-result-metrics">

                                <strong>
                                    Aprov.
                                    {{
                                        is_numeric($trozaRecovery)
                                            ? number_format((float) $trozaRecovery, 1).'%'
                                            : 'N/D'
                                    }}
                                </strong>

                                <span>
                                    Vol.
                                    {{
                                        is_numeric($trozaVolume)
                                            ? number_format((float) $trozaVolume, 3).' m3'
                                            : 'N/D'
                                    }}
                                </span>

                                <span>
                                    {{
                                        is_numeric($trozaPieces)
                                            ? (int) $trozaPieces.' pzas'
                                            : 'N/D piezas'
                                    }}
                                </span>

                            </span>

                        </button>

                    @endforeach

                </div>

            @else

                <div class="empty-state compact">

                    No se encontraron resultados de procesamiento
                    para la imagen analizada.

                </div>

            @endif

        </section>


        {{-- ===================================================== --}}
        {{-- DETALLE DE TROZA --}}
        {{-- ===================================================== --}}

        <aside
            class="selected-log-panel"
            id="detalle-troza"
        >

            <div class="d-flex justify-content-between align-items-start gap-2">

                <div>

                    <span class="small text-secondary">
                        Troza seleccionada
                    </span>

                    <h2 class="h3 fw-black mb-0">

                        #<span data-selected-number>

                            {{ str_pad(
                                (string) $firstNumber,
                                2,
                                '0',
                                STR_PAD_LEFT
                            ) }}

                        </span>

                    </h2>

                </div>


                <div class="d-flex gap-1">

                    <button
                        class="btn btn-outline-secondary btn-sm"
                        type="button"
                        data-log-prev
                        aria-label="Troza anterior"
                    >

                        <i class="bi bi-chevron-left"></i>

                    </button>


                    <button
                        class="btn btn-outline-secondary btn-sm"
                        type="button"
                        data-log-next
                        aria-label="Troza siguiente"
                    >

                        <i class="bi bi-chevron-right"></i>

                    </button>

                </div>

            </div>


            {{-- Estrategia --}}

            <span
                class="product-pill {{
                    $strategyClass(
                        data_get(
                            $firstTroza,
                            'recomendacion.nombre'
                        )
                    )
                }} mt-2"
                data-selected-strategy
            >
                {{
                    data_get(
                        $firstTroza,
                        'recomendacion.nombre',
                        'N/D'
                    )
                }}
            </span>


            {{-- Patron --}}

            <div class="selected-log-preview">

                @if($firstPatternUrl)

                    <img
                        src="{{ $firstPatternUrl }}"
                        alt="Patron de corte seleccionado"
                        data-selected-image
                    >

                    <div
                        class="pattern-placeholder d-none"
                        data-selected-placeholder
                    >

                        <i class="bi bi-image"></i>

                        Sin patron disponible

                    </div>

                @else

                    <img
                        src=""
                        alt="Patron de corte seleccionado"
                        class="d-none"
                        data-selected-image
                    >

                    <div
                        class="pattern-placeholder"
                        data-selected-placeholder
                    >

                        <i class="bi bi-image"></i>

                        Sin patron disponible

                    </div>

                @endif

            </div>


            {{-- Metricas --}}

            <dl class="selected-metrics">

                <div>

                    <dt>
                        Aprovechamiento
                    </dt>

                    <dd data-selected-recovery>

                        {{
                            is_numeric(
                                data_get(
                                    $firstTroza,
                                    'aprovechamiento.porcentaje'
                                )
                            )
                                ? number_format(
                                    (float) data_get(
                                        $firstTroza,
                                        'aprovechamiento.porcentaje'
                                    ),
                                    2
                                ).'%'
                                : 'N/D'
                        }}

                    </dd>

                </div>


                <div>

                    <dt>
                        {{ $physicalExplicitlyInvalid ? 'Volumen estimado' : 'Volumen' }}
                    </dt>

                    <dd data-selected-volume>

                        {{
                            is_numeric(
                                data_get(
                                    $firstTroza,
                                    'volumen.m3'
                                )
                            )
                                ? number_format(
                                    (float) data_get(
                                        $firstTroza,
                                        'volumen.m3'
                                    ),
                                    6
                                ).' m3'
                                : 'N/D'
                        }}

                    </dd>

                </div>


                <div>

                    <dt>
                        Piezas totales
                    </dt>

                    <dd data-selected-pieces>

                        {{
                            data_get(
                                $firstTroza,
                                'piezas.total',
                                'N/D'
                            )
                        }}

                    </dd>

                </div>

            </dl>


            {{-- Piezas y variantes --}}

            <div class="piece-breakdown">

                    <h3 class="h6 fw-bold mb-2">
                        Desglose de piezas
                    </h3>

                    <div class="piece-grid">


                        <div class="piece-row product-tablas">

                            <i class="bi bi-layout-three-columns"></i>

                            <strong>
                                Tablas
                            </strong>

                            <span data-selected-tablas>

                                {{ $pieceCount(
                                    $firstTroza,
                                    'tabla'
                                ) }}

                            </span>

                        </div>


                        <div class="piece-row product-barrotes">

                            <i class="bi bi-bricks"></i>

                            <strong>
                                Barrotes
                            </strong>

                            <span data-selected-barrotes>

                                {{ $pieceCount(
                                    $firstTroza,
                                    'barrote'
                                ) }}

                            </span>

                        </div>


                        <div class="piece-row product-tablones">

                            <i class="bi bi-menu-button-wide"></i>

                            <strong>
                                Tablones
                            </strong>

                            <span data-selected-tablones>

                                {{ $pieceCount(
                                    $firstTroza,
                                    'tablon'
                                ) }}

                            </span>

                        </div>


                        <div class="piece-row product-polines">

                            <i class="bi bi-gem"></i>

                            <strong>
                                Polines
                            </strong>

                            <span data-selected-polines>

                                {{ $pieceCount(
                                    $firstTroza,
                                    'polin'
                                ) }}

                            </span>

                        </div>

                    </div>

                </div>


                <div class="variants-panel">

                    <h3 class="h6 fw-bold mb-2">
                        Dimensiones / variantes
                    </h3>

                    <div data-selected-variants>

                        <span class="text-secondary small">
                            Sin variantes disponibles.
                        </span>

                    </div>

                </div>


        </aside>

    </div>


    {{-- ========================================================= --}}
    {{-- INFORMACION TECNICA --}}
    {{-- ========================================================= --}}

    <section
        class="results-stats-grid mt-3"
        id="estadisticas"
    >

        <div class="panel-pro">

            <h2 class="h5 fw-bold mb-3">
                Informacion tecnica
            </h2>


            <div class="technical-strip">

                <div>

                    <i class="bi bi-tree"></i>

                    <span>
                        Especie
                    </span>

                    <strong>
                        {{ $analysis->reference_species ?? 'N/D' }}
                    </strong>

                </div>


                <div>

                    <i class="bi bi-rulers"></i>

                    <span>
                        Longitud
                    </span>

                    <strong>
                        {{ $analysis->log_length_m }} m
                    </strong>

                </div>


                <div>

                    <i class="bi bi-boxes"></i>

                    <span>
                        Total de piezas
                    </span>

                    <strong>
                        {{ $totalPieces ?? 'N/D' }}
                    </strong>

                </div>


                <div>

                    <i class="bi bi-bounding-box"></i>

                    <span>
                        Calibracion
                    </span>

                    <strong>
                        {{ $modeLabel }}
                    </strong>

                </div>

            </div>


            {{-- Estado de calibracion --}}

            @if($physicalValid && ! $physicalExplicitlyInvalid)

                <div class="alert alert-success mt-3 mb-0">

                    <strong>

                        <i class="bi bi-check-circle me-1"></i>

                        {{ $analysis->calibration_method === 'tire' ? 'Escala aproximada por llanta' : 'Calibración física válida' }}

                    </strong>


                    <div class="small mt-2">

                        @if($pxPerCm !== null)

                            <span class="me-3">

                                Escala:

                                <strong>
                                    {{ number_format(
                                        $pxPerCm,
                                        3
                                    ) }} px/cm
                                </strong>

                            </span>

                        @endif


                        @if($arucoId !== null)

                            <span class="me-3">

                                ArUco ID:

                                <strong>
                                    {{ $arucoId }}
                                </strong>

                            </span>

                        @endif


                        @if($arucoSideCm !== null)

                            <span>

                                Marcador:

                                <strong>
                                    {{ number_format(
                                        $arucoSideCm,
                                        2
                                    ) }} cm
                                </strong>

                            </span>

                        @endif

                    </div>

                </div>


            @elseif($physicalExplicitlyInvalid)

                <div class="alert alert-warning mt-3 mb-0">

                    <strong>

                        <i class="bi bi-exclamation-triangle me-1"></i>

                        Sin calibracion fisica valida

                    </strong>

                    <p class="mb-0 mt-1">

                        El volumen (cuando el motor lo calculó), el aprovechamiento,
                        las piezas y los patrones mostrados son estimaciones visuales,
                        no mediciones físicas calibradas.

                    </p>

                </div>


            @elseif(in_array($analysis->status, [\App\Sawopt\Enums\AnalysisStatus::Pending, \App\Sawopt\Enums\AnalysisStatus::Processing], true))
                <div class="alert alert-info mt-3 mb-0">
                    <strong>Resultados pendientes</strong>
                    <p class="mb-0 mt-1">El motor aún no ha entregado los resultados de este análisis.</p>
                </div>
            @elseif($analysis->status === \App\Sawopt\Enums\AnalysisStatus::Failed)
                <div class="alert alert-warning mt-3 mb-0">
                    <strong>Procesamiento fallido</strong>
                    <p class="mb-0 mt-1">{{ $analysis->error_message ?: 'El motor no devolvió resultados.' }}</p>
                </div>
            @else
                <div class="alert alert-secondary mt-3 mb-0">
                    <strong>
                        Análisis histórico
                    </strong>

                    <p class="mb-0 mt-1">

                        Este registro pertenece a una version
                        anterior del sistema y no contiene el
                        indicador explicito de calibracion fisica
                        utilizado por SAWOPT-AI V2.

                    </p>

                </div>

            @endif

        </div>


        {{-- ===================================================== --}}
        {{-- ESTRATEGIAS --}}
        {{-- ===================================================== --}}

        <div class="panel-pro">

            <h2 class="h5 fw-bold mb-3">
                Estrategias ganadoras
            </h2>


            @php
                $strategyCounts = [
                    'mixto' => (int) (data_get($strategies, 'MIXTO') ?? data_get($strategies, 'mixto', 0)),
                    'solo_tablas' => (int) (data_get($strategies, 'SOLO TABLAS') ?? data_get($strategies, 'solo_tablas', 0)),
                    'solo_tablones' => (int) (data_get($strategies, 'SOLO TABLONES') ?? data_get($strategies, 'solo_tablones', 0)),
                    'solo_barrotes' => (int) (data_get($strategies, 'SOLO BARROTES') ?? data_get($strategies, 'solo_barrotes', 0)),
                    'solo_polines' => (int) (data_get($strategies, 'SOLO POLINES') ?? data_get($strategies, 'solo_polines', 0)),
                ];
            @endphp

            <div class="strategy-grid">

                    @foreach([
                        'mixto' => [
                            'Mixto',
                            'strategy-mixto'
                        ],

                        'solo_tablas' => [
                            'Solo Tablas',
                            'strategy-tablas'
                        ],

                        'solo_tablones' => [
                            'Solo Tablones',
                            'strategy-tablones'
                        ],

                        'solo_barrotes' => [
                            'Solo Barrotes',
                            'strategy-barrotes'
                        ],

                        'solo_polines' => [
                            'Solo Polines',
                            'strategy-polines'
                        ],
                    ] as $key => [$label, $class])

                        <div class="strategy-counter {{ $class }}">

                            <span>
                                {{ $label }}
                            </span>

                            <strong>
                                {{ (int) data_get(
                                    $strategyCounts,
                                    $key,
                                    0
                                ) }}
                            </strong>

                        </div>

                    @endforeach

                </div>


        </div>

    </section>

</div>

@endsection
