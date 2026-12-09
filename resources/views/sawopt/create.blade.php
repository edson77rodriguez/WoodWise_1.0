@extends('sawopt.layout')

@section('title', 'Nuevo análisis | SAWOPT-AI')
@section('page-title', 'Nuevo análisis')

@section('content')
<main class="analysis-page">
    <header class="analysis-hero mb-4">
        <div class="analysis-hero-copy">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-3">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard1') }}">Panel</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('sawopt.index') }}">Historial</a></li>
                    <li class="breadcrumb-item active" aria-current="page">Nuevo análisis</li>
                </ol>
            </nav>
            <span class="analysis-eyebrow"><i class="bi bi-tree-fill"></i> Análisis forestal trazable</span>
            <h1>Nuevo análisis de cargamento</h1>
            <p>Carga una fotografía lateral, registra las medidas conocidas y permite que SAWOPT-AI identifique las caras visibles</p>
        </div>
        <div class="analysis-stepper" aria-label="Pasos del análisis">
            <div class="analysis-step is-active" data-step="photo">
                <span>01</span><strong>Fotografía</strong>
            </div>
            <i class="bi bi-arrow-right" aria-hidden="true"></i>
            <div class="analysis-step" data-step="reference">
                <span>02</span><strong>Referencia física</strong>
            </div>
            <i class="bi bi-arrow-right" aria-hidden="true"></i>
            <div class="analysis-step" data-step="processing">
                <span>03</span><strong>Procesamiento</strong>
            </div>
        </div>
    </header>

    @if($errors->any())
        <div class="alert alert-danger analysis-error-summary" role="alert">
            <strong><i class="bi bi-exclamation-circle me-1"></i> Revisa los datos antes de continuar.</strong>
            <ul class="mb-0 mt-2">
                @foreach($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form
        method="POST"
        action="{{ route('sawopt.store') }}"
        enctype="multipart/form-data"
        class="analysis-form"
        data-processing-form
        data-analysis-form
    >
        @csrf
        <section class="analysis-card mb-4">
            <div class="analysis-card-heading">
                <span class="analysis-icon"><i class="bi bi-geo-alt-fill"></i></span>
                <div><span class="analysis-kicker">Organización</span><h2>Parcela del análisis</h2><p>El resultado quedará guardado dentro de este predio.</p></div>
            </div>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <label for="parcel_id" class="form-label fw-semibold mb-0">Selecciona una parcela</label>
                <a class="btn btn-outline-forest btn-sm" href="{{ route('sawopt.parcels.create') }}">
                    <i class="bi bi-plus-circle me-1" aria-hidden="true"></i>Crear parcela
                </a>
            </div>
            <select id="parcel_id" name="parcel_id" class="form-select @error('parcel_id') is-invalid @enderror" required>
                <option value="">Seleccionar…</option>
                @foreach($parcels as $parcel)
                    <option value="{{ $parcel->id_parcela }}" @selected((int) old('parcel_id', $selectedParcelId) === $parcel->id_parcela)>{{ $parcel->nom_parcela }}{{ $parcel->ubicacion ? ' · '.$parcel->ubicacion : '' }}</option>
                @endforeach
            </select>
            @error('parcel_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
        </section>
        <div class="analysis-card mb-4">
            <label for="id_especie" class="form-label">Especie del catálogo de Sigma (opcional)</label>
            <select id="id_especie" name="id_especie" class="form-select">
                <option value="">Sin vincular</option>
                @foreach($catalogSpecies as $entry)
                    <option value="{{ $entry->id_especie }}" @selected((int) old('id_especie') === (int) $entry->id_especie)>{{ $entry->nom_comun }}</option>
                @endforeach
            </select>
        </div>
        <section class="analysis-mode-selector" aria-label="Tipo de análisis">
            <label class="analysis-mode-option">
                <input type="radio" name="analysis_mode" value="truck" @checked(old('analysis_mode', 'truck') === 'truck') data-analysis-mode>
                <span><i class="bi bi-truck"></i><strong>Cargamento</strong><small>Detecta y enumera todas las caras visibles.</small></span>
            </label>
            <label class="analysis-mode-option">
                <input type="radio" name="analysis_mode" value="individual" @checked(old('analysis_mode') === 'individual') data-analysis-mode>
                <span><i class="bi bi-bullseye"></i><strong>Troza individual</strong><small>Procesa una sola troza y compara cuatro productos.</small></span>
            </label>
        </section>

        <div class="row g-4 align-items-start">
            <section class="col-lg-7" aria-labelledby="photo-heading">
                <article class="analysis-card analysis-upload-card">
                    <div class="analysis-card-heading">
                        <span class="analysis-icon"><i class="bi bi-camera-fill"></i></span>
                        <div>
                            <span class="analysis-kicker">Paso 1</span>
                            <h2 id="photo-heading" data-photo-heading>Fotografía del cargamento</h2>
                            <p data-photo-copy>Incluye las caras visibles y la carrocería medida en una toma lateral clara.</p>
                        </div>
                    </div>

                    <input
                        id="face_a_image"
                        name="face_a_image"
                        type="file"
                        accept="image/jpeg,image/png"
                        class="visually-hidden @error('face_a_image') is-invalid @enderror"
                        data-analysis-image
                        required
                        aria-describedby="photo-formats photo-file-status"
                    >

                    <div class="analysis-dropzone" data-dropzone tabindex="0" aria-label="Zona para seleccionar o arrastrar una fotografía">
                        <span class="analysis-dropzone-icon"><i class="bi bi-cloud-arrow-up-fill"></i></span>
                        <strong data-dropzone-title>Arrastra la fotografía o selecciónala desde tu equipo</strong>
                        <span id="photo-formats">Formatos JPG, JPEG o PNG · Máximo 10 MB</span>
                        <button type="button" class="btn btn-forest" data-open-photo>Seleccionar fotografía</button>
                    </div>

                    <div class="analysis-file-status" id="photo-file-status" data-file-status aria-live="polite">
                        <i class="bi bi-info-circle"></i>
                        <span data-file-message>Ninguna fotografía seleccionada.</span>
                    </div>
                    @error('face_a_image')
                        <p class="analysis-field-error">{{ $message }}</p>
                    @enderror

                    <div class="analysis-preview-shell" data-preview-shell hidden>
                        <div class="analysis-preview-heading">
                            <div>
                                <span class="analysis-kicker">Vista previa completa</span>
                                <h3 data-preview-name>Fotografía seleccionada</h3>
                            </div>
                            <button type="button" class="btn btn-outline-forest btn-sm" data-change-photo>
                                <i class="bi bi-arrow-repeat me-1"></i>Cambiar fotografía
                            </button>
                        </div>
                        <div class="analysis-image-canvas" data-calibration-picker>
                            <div class="analysis-image-stage" data-calibration-stage>
                                <img
                                    id="previewFaceA"
                                    alt="Vista previa del cargamento para marcar la carrocería"
                                    data-preview-image
                                >
                                <svg viewBox="0 0 1000 1000" preserveAspectRatio="none" aria-hidden="true" data-reference-line>
                                    <line x1="0" y1="0" x2="0" y2="0"></line>
                                </svg>
                                <span class="analysis-point-marker is-a" data-reference-marker="a" hidden>A <small>Inicio</small></span>
                                <span class="analysis-point-marker is-b" data-reference-marker="b" hidden>B <small>Final</small></span>
                                <span class="analysis-distance-label" data-reference-distance hidden></span>
                            </div>
                            <p class="analysis-image-instruction" data-reference-status aria-live="polite">
                                Carga la fotografía para marcar el inicio de la medida.
                            </p>
                        </div>
                    </div>
                </article>

                <article class="analysis-card analysis-upload-card mt-4" data-individual-only hidden>
                    <div class="analysis-card-heading">
                        <span class="analysis-icon"><i class="bi bi-camera-fill"></i></span>
                        <div>
                            <span class="analysis-kicker">Cara B</span>
                            <h2>Fotografía del extremo contrario</h2>
                            <p>Debe corresponder a la misma troza, con la cara completa y su referencia física visible.</p>
                        </div>
                    </div>

                    <input
                        id="face_b_image"
                        name="face_b_image"
                        type="file"
                        accept="image/jpeg,image/png"
                        class="visually-hidden @error('face_b_image') is-invalid @enderror"
                        data-individual-image
                        aria-describedby="photo-b-formats photo-b-file-status"
                    >

                    <div class="analysis-dropzone" data-dropzone-b tabindex="0" aria-label="Zona para seleccionar o arrastrar la fotografía de la cara B">
                        <span class="analysis-dropzone-icon"><i class="bi bi-cloud-arrow-up-fill"></i></span>
                        <strong>Arrastra la fotografía de la cara B o selecciónala desde tu equipo</strong>
                        <span id="photo-b-formats">Formatos JPG, JPEG o PNG · Máximo 10 MB</span>
                        <button type="button" class="btn btn-forest" data-open-photo-b>Seleccionar fotografía</button>
                    </div>

                    <div class="analysis-file-status" id="photo-b-file-status" data-file-status-b aria-live="polite">
                        <i class="bi bi-info-circle"></i>
                        <span data-file-message-b>Ninguna fotografía seleccionada.</span>
                    </div>
                    @error('face_b_image')
                        <p class="analysis-field-error">{{ $message }}</p>
                    @enderror

                    <div class="analysis-preview-shell" data-preview-shell-b hidden>
                        <div class="analysis-preview-heading">
                            <div>
                                <span class="analysis-kicker">Vista previa completa</span>
                                <h3 data-preview-name-b>Fotografía de la cara B</h3>
                            </div>
                            <button type="button" class="btn btn-outline-forest btn-sm" data-change-photo-b>
                                <i class="bi bi-arrow-repeat me-1"></i>Cambiar fotografía
                            </button>
                        </div>
                        <div class="analysis-image-canvas">
                            <div class="analysis-image-stage">
                                <img id="previewFaceB" alt="Vista previa de la cara B de la troza">
                            </div>
                        </div>
                    </div>
                </article>
            </section>

            <section class="col-lg-5" aria-labelledby="cargo-heading">
                <article class="analysis-card mb-4" data-measurements-card>
                    <div class="analysis-card-heading">
                        <span class="analysis-icon"><i class="bi bi-rulers"></i></span>
                        <div>
                            <span class="analysis-kicker" data-measurements-kicker>Datos del cargamento</span>
                            <h2 id="cargo-heading" data-measurements-heading>Medidas conocidas</h2>
                            <p data-measurements-copy>La longitud de las trozas y la carrocería son medidas distintas.</p>
                        </div>
                    </div>

                    <div class="analysis-fields-grid">
                        <div class="analysis-field analysis-field-wide">
                            <label for="reference_species">Especie</label>
                            <select
                                id="reference_species"
                                name="reference_species"
                                class="form-select @error('reference_species') is-invalid @enderror"
                                required
                                data-summary-species
                            >
                                <option value="">Selecciona una especie</option>
                                @foreach($speciesOptions as $species)
                                    <option value="{{ $species->value }}" @selected(old('reference_species') === $species->value)>
                                        {{ $species->value }}
                                    </option>
                                @endforeach
                            </select>
                            @error('reference_species')<span class="analysis-field-error">{{ $message }}</span>@enderror
                        </div>

                        <div class="analysis-field">
                            <label for="log_length_m">Longitud de las trozas</label>
                            <input
                                id="log_length_m"
                                name="log_length_m"
                                type="number"
                                step="0.01"
                                min="0.01"
                                value="{{ old('log_length_m') }}"
                                class="form-control @error('log_length_m') is-invalid @enderror"
                                placeholder="Ej. 2.55"
                                required
                                data-summary-log-length
                            >
                            @error('log_length_m')<span class="analysis-field-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="analysis-field">
                            <label for="log_length_unit">Unidad</label>
                            <select id="log_length_unit" class="form-select" disabled aria-label="Unidad de la longitud de las trozas">
                                <option value="m">Metros (m)</option>
                            </select>
                            <span class="analysis-field-hint">Longitud de cada troza</span>
                        </div>

                        <div class="analysis-field analysis-field-wide">
                            <label for="observations">Observaciones <span>(opcional)</span></label>
                            <textarea
                                id="observations"
                                name="observations"
                                rows="3"
                                maxlength="1000"
                                class="form-control @error('observations') is-invalid @enderror"
                                placeholder="Añade contexto útil sobre el cargamento."
                            >{{ old('observations') }}</textarea>
                            @error('observations')<span class="analysis-field-error">{{ $message }}</span>@enderror
                        </div>
                    </div>
                </article>

                <article class="analysis-card analysis-reference-card" aria-labelledby="reference-heading" data-truck-only>
                    <div class="analysis-card-heading">
                        <span class="analysis-icon"><i class="bi bi-bounding-box"></i></span>
                        <div>
                            <span class="analysis-kicker">Paso 2</span>
                            <h2 id="reference-heading">Referencia física</h2>
                        </div>
                    </div>
                    <h3 >Referencia en la foto del cargamento</h3>
                    <p class="analysis-reference-copy" >
                        Para estimar el volumen en m³, marca una distancia conocida en la foto. Puedes usar el diámetro exterior de una llanta visible o el largo de la carrocería.
                    </p>

                    <div class="analysis-calibration-choice">
                        <label>
                            <input type="radio" name="calibration_method" value="visual" @checked(old('calibration_method', 'visual') === 'visual') data-calibration-method>
                            <span><strong>Procesar sin referencia</strong><small>Conteo y propuestas; volumen físico no disponible.</small></span>
                        </label>
                        <label>
                            <input type="radio" name="calibration_method" value="two_point" @checked(old('calibration_method') === 'two_point') data-calibration-method>
                            <span><strong>Usar llanta o carrocería</strong><small>Activa la medición entre dos puntos.</small></span>
                        </label>
                    </div>

                    <div data-physical-reference>
                    <div class="analysis-field mb-3">
                        <label for="reference_target">Referencia que vas a marcar</label>
                        <select id="reference_target" name="reference_target" class="form-select">
                            <option value="body" @selected(old('reference_target', 'body') === 'body')>Largo de la carrocería</option>
                            <option value="tire" @selected(old('reference_target') === 'tire')>Diámetro exterior de la llanta</option>
                        </select>
                        <small>Para la llanta, marca los dos bordes exteriores que atraviesan su centro. Usa 1.00 m solo si ese es el diámetro exterior conocido.</small>
                    </div>

                    <div class="analysis-fields-grid">
                        <div class="analysis-field">
                            <label for="reference_measurement" >Distancia real entre ambos puntos</label>
                            <input
                                id="reference_measurement"
                                name="reference_measurement"
                                type="number"
                                min="0.01"
                                step="0.01"
                                value="{{ old('reference_measurement') }}"
                                class="form-control @error('reference_measurement') is-invalid @enderror"
                                placeholder="Ej. 1.00 m para la llanta"
                                data-reference-measurement
                                data-summary-reference-length
                            >
                            @error('reference_measurement')<span class="analysis-field-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="analysis-field">
                            <label for="reference_unit">Unidad</label>
                            <select
                                id="reference_unit"
                                name="reference_unit"
                                class="form-select @error('reference_unit') is-invalid @enderror"
                                data-reference-unit
                                data-summary-reference-unit
                            >
                                <option value="m" @selected(old('reference_unit', 'm') === 'm')>Metros (m)</option>
                                <option value="cm" @selected(old('reference_unit') === 'cm')>Centímetros (cm)</option>
                                <option value="mm" @selected(old('reference_unit') === 'mm')>Milímetros (mm)</option>
                            </select>
                            @error('reference_unit')<span class="analysis-field-error">{{ $message }}</span>@enderror
                        </div>
                    </div>

                    <div class="analysis-calibration-guide">
                        <div class="analysis-calibration-instruction">
                            <span>A</span><p><strong>Punto inicial</strong><small>Primer clic: Inicio de la medida</small></p>
                        </div>
                        <div class="analysis-calibration-instruction">
                            <span>B</span><p><strong>Punto final</strong><small>Segundo clic: Final de la medida</small></p>
                        </div>
                    </div>
                    <p class="analysis-reference-warning">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        Si la llanta y las caras de las trozas están a distintas distancias de la cámara, el volumen calculado por llanta será aproximado.
                    </p>
                    <button type="button" class="btn btn-outline-forest btn-sm" data-reset-reference disabled>
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Reiniciar puntos
                    </button>

                    @foreach(['a_x', 'a_y', 'b_x', 'b_y'] as $coordinate)
                        <input
                            type="hidden"
                            name="reference_point_{{ $coordinate }}"
                            value="{{ old('reference_point_'.$coordinate) }}"
                            data-reference-coordinate="{{ $coordinate }}"
                        >
                    @endforeach
                    @error('reference_point_a_x')<span class="analysis-field-error d-block mt-2">{{ $message }}</span>@enderror
                    @error('reference_point_a_y')<span class="analysis-field-error d-block mt-2">{{ $message }}</span>@enderror
                    @error('reference_point_b_x')<span class="analysis-field-error d-block mt-2">{{ $message }}</span>@enderror
                    @error('reference_point_b_y')<span class="analysis-field-error d-block mt-2">{{ $message }}</span>@enderror
                    </div>
                </article>
            </section>

            <section class="col-12" aria-labelledby="summary-heading">
                <article class="analysis-summary-card">
                    <div class="analysis-summary-title">
                        <span class="analysis-icon"><i class="bi bi-clipboard2-check"></i></span>
                        <div>
                            <span class="analysis-kicker">Antes de procesar</span>
                            <h2 id="summary-heading" data-summary-heading>Resumen del cargamento</h2>
                        </div>
                    </div>
                    <div class="analysis-summary-grid">
                        <div><span>Fotografía</span><strong data-summary-photo>Sin seleccionar</strong></div>
                        <div data-individual-only hidden><span>Cara B</span><strong data-summary-photo-b>Sin seleccionar</strong></div>
                        <div><span>Especie</span><strong data-summary-species-label>Sin seleccionar</strong></div>
                        <div><span>Longitud de las trozas</span><strong data-summary-log-label>—</strong></div>
                        <div data-truck-only><span>Referencia física</span><strong data-summary-reference-label>Opcional · no utilizada</strong></div>
                        <div data-truck-only><span>Unidad</span><strong data-summary-unit-label>Metros (m)</strong></div>
                        <div data-truck-only><span>Puntos de referencia</span><strong data-summary-points>No requeridos</strong></div>
                    </div>
                    <div class="analysis-summary-footer">
                        <span class="analysis-readiness is-incomplete" data-analysis-readiness role="status">
                            <i class="bi bi-exclamation-circle-fill"></i><span>Faltan datos</span>
                        </span>
                        <div class="analysis-form-actions">
                            <a href="{{ route('sawopt.index') }}" class="btn btn-outline-forest">Cancelar</a>
                            <button class="btn btn-forest btn-lg" type="submit" data-analysis-submit disabled>
                                <i class="bi bi-stars me-2"></i>Analizar cargamento
                            </button>
                        </div>
                    </div>
                </article>
            </section>
        </div>
    </form>
</main>

<div class="processing-overlay" data-processing-overlay aria-hidden="true">
    <div class="processing-panel">
        <div class="d-flex align-items-center gap-3 mb-3">
            <div class="spinner-border text-forest" role="status" aria-label="Procesando"></div>
            <div>
                <h2 class="h5 mb-1" data-processing-title>Procesando imagen</h2>
                <p class="text-secondary mb-0" data-processing-message>SAWOPT-AI está analizando la fotografía.</p>
                <small class="text-secondary" data-processing-elapsed>Tiempo transcurrido: 00:00</small>
            </div>
        </div>
        <div class="skeleton-line mb-3"></div>
        <ul class="processing-steps">
            <li>Validando fotografía y referencia física</li>
            <li>Identificando las caras visibles</li>
            <li>Calculando geometría y volumen</li>
            <li>Optimizando patrón de aserrío</li>
            <li>Preparando resultados</li>
        </ul>
    </div>
</div>
@endsection
