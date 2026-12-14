@extends('layouts.uav')
@section('title', 'SIGMAD · Explorador forestal')
@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/ol@10.10.0/ol.css">
<link rel="stylesheet" href="{{ asset('forest-vision-assets/explorer.css') }}?v=091">
@endpush
@section('content')
<div id="fv-explorer" class="fvx">
    <header class="fvx-head">
        <div class="fvx-heading"><div class="fvx-kicker">SIGMAD / INTELIGENCIA FORESTAL</div><h1>Explorador forestal</h1><p>{{ $mosaic->original_name }} · {{ $mosaic->project->name }} · Análisis #{{ $job->id }}</p></div>
        <div class="fvx-actions"><a class="fvx-btn" href="{{ route('forest-vision.index') }}">← Centro de análisis</a><details class="fvx-download"><summary class="fvx-btn">Descargar archivos</summary><div>@foreach(['inventory.geojson'=>'GeoJSON original','inventory.csv'=>'Inventario CSV','inventory_metric.json'=>'Geometrías métricas','regression_candidates.csv'=>'Candidatos a regresión','manifest.json'=>'Manifiesto'] as $file=>$label)<a href="{{ route('forest-vision.download', [$job->uuid,$file]) }}">{{ $label }}</a>@endforeach</div></details></div>
    </header>
    <section class="fvx-metrics" aria-label="Resumen del inventario verificado">
        <div><span>Unidades forestales</span><strong>{{ data_get($job->summary,'forest_units') ?? 'ND' }}</strong></div>
        <div><span>Cobertura propuesta</span><strong>{{ is_numeric(data_get($job->summary,'coverage_pct')) ? number_format(data_get($job->summary,'coverage_pct'),2).' %' : 'ND' }}</strong></div>
        <div><span>Superficie RGB válida</span><strong>{{ is_numeric(data_get($job->summary,'valid_raster_area_m2')) ? number_format(data_get($job->summary,'valid_raster_area_m2')/10000,4).' ha' : 'ND' }}</strong></div>
        <div><span>Árboles confirmados</span><strong>{{ data_get($job->summary,'confirmed_tree_count') ?? 'ND' }}</strong></div>
    </section>
    <section id="fvx-workspace" class="fvx-workspace" aria-label="Área cartográfica">
        <div class="fvx-toolbar"><div class="fvx-actions"><button type="button" id="fvx-left" class="fvx-btn" aria-expanded="true">Capas</button><button type="button" id="fvx-fit" class="fvx-btn">Encuadrar</button><button type="button" id="fvx-cog-retry" class="fvx-btn">Alta resolución</button></div><span id="fvx-raster-status" role="status">Preparando mapa…</span><div class="fvx-actions"><button type="button" id="fvx-right" class="fvx-btn" aria-expanded="true">Inspector</button><button type="button" id="fvx-full" class="fvx-btn primary" aria-pressed="false">Pantalla completa</button></div></div>
        <div class="fvx-body">
            <aside class="fvx-panel fvx-left" id="fvx-layers">
                <div class="fvx-kicker">01 / VISUALIZACIÓN</div><h2>Capas y filtros</h2>
                <div class="fvx-group"><label><input type="checkbox" id="fvx-base-visible" checked> Ortomosaico</label><label for="fvx-base-opacity">Opacidad del ortomosaico</label><input id="fvx-base-opacity" type="range" min="0" max="100" value="100"><label><input type="checkbox" id="fvx-vector-visible" checked> Unidades forestales</label><label for="fvx-vector-opacity">Opacidad de unidades</label><input id="fvx-vector-opacity" type="range" min="0" max="100" value="90"></div>
                <div class="fvx-group"><label for="fvx-mode">Colorear por</label><select id="fvx-mode"><option value="type">Tipo de unidad</option><option value="species">Especie propuesta</option><option value="alerts">Alertas</option></select><div id="fvx-legend"></div></div>
                <div class="fvx-group"><label for="fvx-type">Tipo de unidad</label><select id="fvx-type"><option value="all">Todas</option><option value="INDIVIDUAL_CROWN">Individual</option><option value="CROWN_CLUSTER">Conjunto forestal</option><option value="PARTIAL_CROWN">Parcial</option><option value="AMBIGUOUS_CROWN">Ambigua</option><option value="other">Otro / ND</option></select><label for="fvx-species">Especie propuesta</label><select id="fvx-species"><option value="all">Todas</option><option value="PL">Pinus lawsonii</option><option value="QR">Quercus rugosa</option><option value="ND">No determinada</option></select><label><input type="checkbox" id="fvx-alert"> Solo alertas registradas</label><button type="button" class="fvx-btn" id="fvx-reset">Restablecer filtros</button></div>
                <div class="fvx-group"><label for="fvx-search">Buscar ID operativo</label><input type="search" id="fvx-search" placeholder="ID completo o parcial" autocomplete="off"><div id="fvx-results" class="fvx-results"></div></div>
                <p class="fvx-note">Las capas de campo y edición se incorporarán después. No se modifica el inventario original.</p>
            </aside>
            <div class="fvx-map-wrap"><div id="fvx-map" tabindex="0" aria-label="Mapa de unidades forestales"></div><div id="fvx-load" class="fvx-load" role="status">Verificando inventario…</div><button id="fvx-reload" class="fvx-btn fvx-reload" type="button" hidden>Recargar inventario</button></div>
            <aside id="fvx-inspector" class="fvx-panel fvx-right"><div class="fvx-kicker">02 / EVIDENCIA</div><h2>Inspector forestal</h2><div id="fvx-selected"><p class="fvx-note">Selecciona una unidad en el mapa o búscala por ID.</p></div><button type="button" id="fvx-clear" class="fvx-btn" hidden>Quitar selección</button></aside>
        </div>
        <footer class="fvx-footer"><span id="fvx-count" aria-live="polite">Inventario pendiente de cargar</span><span>{{ $mosaic->crs }} · GSD {{ $mosaic->gsd_cm ?? 'ND' }} cm</span><span>Solo lectura · propuestas de IA</span></footer>
    </section>
    <p class="fvx-note fvx-footnote">Integridad de archivos verificada al importar. La cobertura es la unión de copas del inventario, no la suma del filtro actual. Clasificación provisional; el diámetro equivalente no es DAP. Validación independiente: {{ data_get($job->summary,'independent_field_validation') === true ? 'informada por el motor' : 'no acreditada' }}. Fuente de registro: {{ data_get($job->parameters,'verification_source') ?? 'ND' }}.</p>
</div>
@endsection
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/proj4@2.15.0/dist/proj4.js"></script>
<script src="https://cdn.jsdelivr.net/npm/geotiff@3.1.0-beta.0/dist-browser/geotiff.js"></script>
<script src="https://cdn.jsdelivr.net/npm/ol@10.10.0/dist/ol.js"></script>
<script>window.SIGMAD_FOREST_EXPLORER = @json($mapConfig);</script>
<script src="{{ asset('forest-vision-assets/explorer.js') }}?v=091"></script>
@endpush
