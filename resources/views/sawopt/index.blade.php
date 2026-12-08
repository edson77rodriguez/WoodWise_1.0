@extends('sawopt.layout')

@section('title', 'Historial de análisis | SAWOPT-AI')
@section('page-title', 'Historial de análisis')

@section('content')
<main class="analysis-history">
    <header class="history-hero">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-2">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard1') }}">Panel</a></li>
                    <li class="breadcrumb-item active" aria-current="page">Historial</li>
                </ol>
            </nav>
            <span class="analysis-eyebrow"><i class="bi bi-clock-history"></i> Seguimiento de resultados</span>
            <h1>Mis análisis</h1>
            <p>Consulta cada procesamiento, compara sus resultados y abre el detalle sin perder el contexto.</p>
        </div>
        <div class="history-hero-actions">
            <a href="{{ route('sawopt.create') }}" class="btn btn-forest"><i class="bi bi-plus-circle me-1"></i>Nuevo análisis</a>
        </div>
    </header>

    <section class="history-summary" aria-label="Resumen del historial">
        <article><i class="bi bi-collection"></i><span><strong>{{ $historyStats['total'] }}</strong>Total</span></article>
        <article><i class="bi bi-check-circle"></i><span><strong>{{ $historyStats['completed'] }}</strong>Procesados</span></article>
        <article><i class="bi bi-bullseye"></i><span><strong>{{ $historyStats['individual'] }}</strong>Troza individual</span></article>
        <article><i class="bi bi-truck"></i><span><strong>{{ $historyStats['truck'] }}</strong>Cargamentos</span></article>
    </section>

    <section class="history-filter-panel" aria-label="Filtros del historial">
        <form method="GET" action="{{ route('sawopt.index') }}" class="history-filters">
            <div class="history-search">
                <label for="history-search">Buscar por nombre de parcela</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input id="history-search" name="search" type="search" class="form-control" value="{{ request('search') }}" placeholder="Nombre de la parcela">
                </div>
            </div>
            <div>
                <label for="history-parcel">Parcela</label>
                <select id="history-parcel" name="parcel_id" class="form-select">
                    <option value="">Todas</option>
                    @foreach($parcels as $parcel)
                        <option value="{{ $parcel->id_parcela }}" @selected((int) request('parcel_id') === $parcel->id_parcela)>{{ $parcel->nom_parcela }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="history-status">Estado</label>
                <select id="history-status" name="status" class="form-select">
                    <option value="">Todos</option>
                    @foreach($statusOptions as $option)
                        <option value="{{ $option->value }}" @selected(request('status') === $option->value)>{{ $option->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="history-mode">Tipo</label>
                <select id="history-mode" name="mode" class="form-select">
                    <option value="">Todos</option>
                    <option value="individual" @selected(request('mode') === 'individual')>Troza individual</option>
                    <option value="truck" @selected(request('mode') === 'truck')>Cargamento</option>
                </select>
            </div>
            <div>
                <label for="history-per-page">Por página</label>
                <select id="history-per-page" name="per_page" class="form-select">
                    @foreach([8, 12, 24] as $amount)
                        <option value="{{ $amount }}" @selected((int) request('per_page', 8) === $amount)>{{ $amount }}</option>
                    @endforeach
                </select>
            </div>
            <div class="history-filter-actions">
                <button type="submit" class="btn btn-forest"><i class="bi bi-funnel me-1"></i>Aplicar</button>
                @if(request()->hasAny(['search', 'parcel_id', 'status', 'mode', 'per_page']))
                    <a href="{{ route('sawopt.index') }}" class="btn btn-outline-forest" title="Limpiar filtros"><i class="bi bi-x-lg"></i></a>
                @endif
            </div>
        </form>
    </section>

    @if($analyses->count())
        <div class="history-results-heading">
            <div><h2>Resultados encontrados</h2><p>Mostrando {{ $analyses->firstItem() }}–{{ $analyses->lastItem() }} de {{ $analyses->total() }} análisis.</p></div>
            <span>Página {{ $analyses->currentPage() }} de {{ $analyses->lastPage() }}</span>
        </div>

        <section class="history-card-grid" aria-label="Listado de análisis">
            @foreach($analyses as $analysis)
                @php
                    $recovery = $analysis->globalRecoveryPercentage();
                    $volume = $analysis->totalVolumeM3();
                    $pieces = $analysis->totalPieces();
                    $logs = $analysis->processedLogsCount();
                    $isIndividual = $analysis->analysis_mode === 'individual';
                @endphp
                <article class="history-analysis-card">
                    <a href="{{ route('sawopt.show', $analysis) }}" class="history-card-image" aria-label="Abrir análisis #{{ $analysis->id }}">
                        <img src="{{ $analysis->imageUrl() }}" alt="Fotografía del análisis #{{ $analysis->id }}" loading="lazy">
                        <span class="history-card-id">#{{ $analysis->id }}</span>
                        <span class="history-card-mode"><i class="bi {{ $isIndividual ? 'bi-bullseye' : 'bi-truck' }}"></i>{{ $isIndividual ? 'Troza individual' : 'Cargamento' }}</span>
                    </a>
                    <div class="history-card-body">
                        <div class="history-card-topline">
                            <div>
                                <h2>{{ $analysis->reference_species ?? $analysis->species?->value ?? 'Sin especie' }}</h2>
                                <time datetime="{{ $analysis->created_at->toIso8601String() }}"><i class="bi bi-calendar3"></i>{{ $analysis->created_at->format('d/m/Y · H:i') }}</time>
                            </div>
                            <span class="status-badge {{ $analysis->status->badgeClass() }}"><i class="bi bi-circle-fill"></i>{{ $analysis->status->label() }}</span>
                        </div>
                        <div class="history-card-metrics">
                            <div><span>Trozas</span><strong>{{ $logs ?? 'N/D' }}</strong></div>
                            <div><span>Aprovechamiento</span><strong>{{ $recovery !== null ? number_format($recovery, 1).'%' : 'N/D' }}</strong></div>
                            <div><span>Volumen</span><strong>{{ $volume !== null ? number_format($volume, 4).' m³' : 'N/D' }}</strong></div>
                            <div><span>Piezas</span><strong>{{ $pieces ?? 'N/D' }}</strong></div>
                        </div>
                        <p class="history-card-calibration"><i class="bi bi-rulers"></i>{{ $analysis->analysisModeLabel() }}</p>
                        <p class="history-card-calibration"><i class="bi bi-geo-alt-fill"></i>{{ $analysis->parcel?->nom_parcela ?? 'Sin parcela (histórico)' }}</p>
                        <div class="history-card-actions">
                            @if($analysis->analysis_mode === 'truck' && $analysis->status === \App\Sawopt\Enums\AnalysisStatus::Pending)
                                <a class="btn btn-outline-forest btn-sm" href="{{ route('sawopt.reference.edit', $analysis) }}">Marcar llanta</a>
                            @endif
                            @include('sawopt.delete-action')
                            <a class="btn btn-forest flex-grow-1" href="{{ route('sawopt.show', $analysis) }}"><i class="bi bi-eye me-1"></i>Ver resultados</a>
                        </div>
                    </div>
                </article>
            @endforeach
        </section>

        @if($analyses->hasPages())
            <nav class="history-pagination" aria-label="Páginas del historial">
                <div><span>{{ $analyses->total() }} análisis</span><small>Usa los números para cambiar de página</small></div>
                {{ $analyses->onEachSide(1)->links('pagination::bootstrap-5') }}
            </nav>
        @endif
    @else
        <section class="history-empty-state">
            <i class="bi bi-images"></i><h2>No encontramos análisis</h2>
            <p>{{ request()->hasAny(['search', 'status', 'mode']) ? 'Prueba con otros filtros o limpia la búsqueda.' : 'Realiza tu primer análisis para comenzar el historial.' }}</p>
            <a href="{{ request()->hasAny(['search', 'status', 'mode']) ? route('sawopt.index') : route('sawopt.create') }}" class="btn btn-forest">{{ request()->hasAny(['search', 'status', 'mode']) ? 'Limpiar filtros' : 'Crear análisis' }}</a>
        </section>
    @endif
</main>
@endsection
