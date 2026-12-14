@extends('layouts.uav')
@section('title', 'SIGMAD · Explorador forestal')
@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/ol@10.10.0/ol.css">
<link rel="stylesheet" href="{{ asset('forest-vision-assets/explorer.css') }}?v=092">
@endpush
@section('content')
<div id="fv-explorer" class="fvx" data-theme="dark">
    <header class="fvx-head">
        <div class="fvx-heading"><div class="fvx-kicker"><span class="fvx-brand-mark" aria-hidden="true">S</span> SIGMAD <span class="fvx-separator">/</span> FOREST INTELLIGENCE</div><h1>Explorador forestal</h1><p><strong>{{ $mosaic->original_name }}</strong> <span>· {{ $mosaic->project->name }} · Análisis #{{ $job->id }}</span></p></div>
        <div class="fvx-actions"><span class="fvx-verified">Integridad verificada</span><a class="fvx-btn" href="{{ route('forest-vision.index') }}">← Centro de análisis</a><details class="fvx-download"><summary class="fvx-btn">Descargar archivos</summary><div>@foreach(['inventory.geojson'=>'GeoJSON original','inventory.csv'=>'Inventario CSV','inventory_metric.json'=>'Geometrías métricas','regression_candidates.csv'=>'Candidatos a regresión','manifest.json'=>'Manifiesto'] as $file=>$label)<a href="{{ route('forest-vision.download', [$job->uuid,$file]) }}">{{ $label }}</a>@endforeach</div></details></div>
    </header>
    <section class="fvx-metrics" aria-label="Resumen del inventario verificado">
        <div><span>Unidades forestales</span><strong>{{ data_get($job->summary,'forest_units') ?? 'ND' }}</strong></div>
        <div><span>Cobertura propuesta</span><strong>{{ is_numeric(data_get($job->summary,'coverage_pct')) ? number_format(data_get($job->summary,'coverage_pct'),2).' %' : 'ND' }}</strong></div>
        <div><span>Superficie RGB válida</span><strong>{{ is_numeric(data_get($job->summary,'valid_raster_area_m2')) ? number_format(data_get($job->summary,'valid_raster_area_m2')/10000,4).' ha' : 'ND' }}</strong></div>
        <div><span>Árboles confirmados</span><strong>{{ data_get($job->summary,'confirmed_tree_count') ?? 'ND' }}</strong></div>
    </section>
    <section id="fvx-workspace" class="fvx-workspace" aria-label="Área cartográfica">
        <div class="fvx-toolbar">
            <div class="fvx-actions fvx-tools"><button type="button" id="fvx-left" class="fvx-btn" aria-expanded="true" aria-controls="fvx-layers" title="Capas (L)"><span aria-hidden="true">▤</span> Capas</button><button type="button" id="fvx-fit" class="fvx-btn" title="Encuadrar mosaico (F)"><span aria-hidden="true">⌗</span> Encuadrar</button><button type="button" id="fvx-fit-filter" class="fvx-btn" disabled title="Encuadrar unidades filtradas">Ver filtradas</button><button type="button" id="fvx-cog-retry" class="fvx-btn" title="Reconectar COG">HD</button></div>
            <span id="fvx-raster-status" role="status">Preparando mapa…</span>
            <div class="fvx-actions"><button type="button" id="fvx-theme" class="fvx-btn" aria-pressed="true" title="Cambiar tema">Tema claro</button><button type="button" id="fvx-right" class="fvx-btn" aria-expanded="true" aria-controls="fvx-inspector" title="Inspector (I)">Inspector</button><button type="button" id="fvx-full" class="fvx-btn primary" aria-pressed="false">Pantalla completa</button></div>
        </div>
        <div class="fvx-body">
            <aside class="fvx-panel fvx-left" id="fvx-layers">
                <div class="fvx-kicker">01 / CARTOGRAFÍA</div><h2>Capas y filtros</h2><div class="fvx-mini-status" id="fvx-filter-state">Esperando inventario</div>
                <div class="fvx-group"><h3>Capas del mapa</h3><label class="fvx-toggle"><input type="checkbox" id="fvx-base-visible" checked><span>Ortomosaico RGB</span></label><label class="fvx-range-label" for="fvx-base-opacity">Opacidad <output id="fvx-base-value" for="fvx-base-opacity">100%</output></label><input id="fvx-base-opacity" type="range" min="0" max="100" value="100"><label class="fvx-toggle"><input type="checkbox" id="fvx-vector-visible" checked><span>Unidades forestales</span></label><label class="fvx-range-label" for="fvx-vector-opacity">Opacidad <output id="fvx-vector-value" for="fvx-vector-opacity">90%</output></label><input id="fvx-vector-opacity" type="range" min="0" max="100" value="90"><label class="fvx-toggle"><input type="checkbox" id="fvx-outline"><span>Solo contornos</span></label></div>
                <div class="fvx-group"><h3>Simbología</h3><label for="fvx-mode">Colorear por</label><select id="fvx-mode"><option value="type">Tipo de unidad</option><option value="species">Especie propuesta</option><option value="alerts">Alertas</option></select><div id="fvx-legend"></div></div>
                <div class="fvx-group"><h3>Filtrar inventario</h3><label for="fvx-type">Tipo de unidad</label><select id="fvx-type"><option value="all">Todas</option><option value="INDIVIDUAL_CROWN">Individual</option><option value="CROWN_CLUSTER">Conjunto forestal</option><option value="PARTIAL_CROWN">Parcial</option><option value="AMBIGUOUS_CROWN">Ambigua</option><option value="other">Otro / ND</option></select><label for="fvx-species">Especie propuesta</label><select id="fvx-species"><option value="all">Todas</option><option value="PL">Pinus lawsonii</option><option value="QR">Quercus rugosa</option><option value="ND">No determinada</option></select><label class="fvx-toggle"><input type="checkbox" id="fvx-alert"><span>Solo alertas registradas</span></label><button type="button" class="fvx-btn" id="fvx-reset">Restablecer filtros</button></div>
                <div class="fvx-group"><label for="fvx-search">Buscar ID operativo</label><input type="search" id="fvx-search" placeholder="ID completo o parcial" autocomplete="off"><div id="fvx-results" class="fvx-results"></div></div>
                <p class="fvx-note">Las capas de campo y edición se incorporarán después. No se modifica el inventario original.</p>
            </aside>
            <div class="fvx-map-wrap"><div id="fvx-map" tabindex="0" aria-label="Mapa de unidades forestales"></div><div class="fvx-map-meta"><span class="fvx-north" aria-label="Norte de cuadrícula">▲ N</span><span id="fvx-resolution">Resolución de vista: ND</span></div><div class="fvx-loading-box" id="fvx-loading-box"><div id="fvx-load" class="fvx-load" role="status">Verificando inventario…</div><progress id="fvx-transfer" max="{{ max(1,(int)data_get($job->summary,'forest_units',0)) }}" aria-label="Unidades recibidas"></progress><button id="fvx-reload" class="fvx-btn" type="button" hidden>Recargar inventario</button></div><div id="fvx-hover" class="fvx-hover" hidden></div><div class="fvx-map-hint">Clic en una unidad para inspeccionar · rueda para zoom</div></div>
            <aside id="fvx-inspector" class="fvx-panel fvx-right"><div class="fvx-kicker">02 / EVIDENCIA</div><h2>Inspector forestal</h2><div class="fvx-actions fvx-selection-actions"><button type="button" id="fvx-focus" class="fvx-btn" hidden>Centrar unidad</button><button type="button" id="fvx-clear" class="fvx-btn" hidden>Limpiar</button></div><div id="fvx-selected"><p class="fvx-note">Selecciona una unidad en el mapa o búscala por ID.</p></div></aside>
        </div>
        <footer class="fvx-footer"><span id="fvx-count" aria-live="polite">Inventario pendiente de cargar</span><span id="fvx-coordinates">{{ $mosaic->crs }} · GSD {{ $mosaic->gsd_cm ?? 'ND' }} cm</span><span>Solo lectura · IA provisional</span></footer>
    </section>
    <p class="fvx-note fvx-footnote">Integridad de archivos verificada al importar. La cobertura es la unión de copas del inventario, no la suma del filtro actual. Clasificación provisional; el diámetro equivalente no es DAP. Validación independiente: {{ data_get($job->summary,'independent_field_validation') === true ? 'informada por el motor' : 'no acreditada' }}. Fuente de registro: {{ data_get($job->parameters,'verification_source') ?? 'ND' }}.</p>
</div>
@endsection
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/proj4@2.15.0/dist/proj4.js"></script>
<script src="https://cdn.jsdelivr.net/npm/geotiff@3.1.0-beta.0/dist-browser/geotiff.js"></script>
<script src="https://cdn.jsdelivr.net/npm/ol@10.10.0/dist/ol.js"></script>
<script>window.SIGMAD_FOREST_EXPLORER = @json($mapConfig);</script>
<script src="{{ asset('forest-vision-assets/explorer.js') }}?v=092"></script>
@endpush
