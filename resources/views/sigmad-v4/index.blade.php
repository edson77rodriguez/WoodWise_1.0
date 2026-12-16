@extends('layouts.uav')
@section('title','SIGMAD V4 · Estudio de inteligencia forestal')
@push('styles')
<link rel="stylesheet" href="{{ asset('sigmad-campo-assets/vendor/ol.css') }}">
<link rel="stylesheet" href="{{ asset('sigmad-v4-assets/studio.css') }}?v=1">
@endpush
@section('content')
<div class="sv4" id="sv4" data-base="{{ route('sigmad.v4.index') }}">
    <header class="sv4-hero"><div><div class="sv4-eyebrow">WOODWISE / SIGMAD V4 / ESTUDIO INDEPENDIENTE</div><h1>Inteligencia forestal</h1><p>Procesamiento geoespacial, evidencias neuronales y revisión de copas.</p></div><div class="sv4-actions"><a href="{{ route('mosaics.index') }}">Ortomosaicos ↗</a><button id="sv4-health" type="button">Comprobar conexión</button><span id="sv4-online" class="sv4-pill">Sin comprobar</span></div></header>
    <div class="sv4-notice"><strong>Modo revisión científica</strong> · Ninguna propuesta modifica el inventario. Los candidatos no equivalen a árboles confirmados. El ortomosaico histórico está protegido.</div>
    <section class="sv4-grid">
        <aside class="sv4-panel"><div class="sv4-eyebrow">01 / ENTRADA</div><h2>Nuevo procesamiento</h2>
            <form id="sv4-form"><label for="sv4-mosaic">Ortomosaico inspeccionado</label><select id="sv4-mosaic" required><option value="">Seleccionar…</option>@foreach($mosaics as $m)<option value="{{ $m['uuid'] }}" @disabled($m['reason'] !== null)>{{ $m['project'] }} · {{ $m['name'] }} @if($m['reason']) — {{ $m['reason'] }} @endif</option>@endforeach</select>
            <p class="sv4-help">GeoTIFF RGB de 8 bits, EPSG:32614, 1–4 cm, hasta 4 GiB. El servidor verifica el perfil y las regiones reservadas.</p>
            <label for="sv4-sam">Contextos SAM (0–12)</label><input type="number" min="0" max="12" value="3" id="sv4-sam" required><label class="sv4-check"><input type="checkbox" id="sv4-dino" checked> Evidencia visual DINOv2</label>
            <button class="sv4-primary" type="submit" id="sv4-start">Solicitar análisis</button></form>
            <hr><div class="sv4-eyebrow">02 / EJECUCIONES</div><h2>Historial reciente</h2><select id="sv4-history"><option value="">Seleccionar trabajo…</option>@foreach($runs as $r)<option value="{{ $r['id'] }}">{{ $r['name'] }} · {{ $r['state'] }} · {{ substr($r['id'],0,8) }}</option>@endforeach</select><button type="button" id="sv4-resume">Consultar trabajo</button><button type="button" id="sv4-reference">Abrir evidencia de referencia</button><p class="sv4-help">Referencia de desarrollo: imágenes de las ventanas procesadas, cuando estén publicadas. Sin nuevas inferencias.</p>
        </aside>
        <section class="sv4-panel sv4-monitor"><div class="sv4-eyebrow">03 / SUPERVISIÓN</div><h2 id="sv4-state">Sin trabajo seleccionado</h2><p id="sv4-stage">Selecciona un ortomosaico o recupera un resultado.</p><code id="sv4-id">—</code><div class="sv4-track" aria-hidden="true"><span id="sv4-track"></span></div><p class="sv4-help">Indicador de etapas, no porcentaje de inferencia.</p><div class="sv4-actions"><button id="sv4-refresh" type="button" disabled>Actualizar</button><button id="sv4-retry" type="button" hidden>Reenviar mismo ID</button></div><p id="sv4-message" role="status" aria-live="polite"></p><div class="sv4-kpis"><div><span>Candidatos</span><strong id="sv4-count-a">—</strong></div><div><span>Propuestas</span><strong id="sv4-count-b">—</strong></div><div><span>Avanzadas</span><strong id="sv4-count-c">—</strong></div></div><p class="sv4-help" id="sv4-models">La validación de campo permanece pendiente.</p></section>
    </section>
    <section class="sv4-panel sv4-explorer"><div class="sv4-ex-head"><div><div class="sv4-eyebrow">04 / EXPLORADOR</div><h2>Capas de evidencia</h2></div><div class="sv4-actions"><button id="sv4-fit" type="button">Ajustar mapa</button><button id="sv4-full" type="button">Ampliar</button></div></div><div class="sv4-layerbar"><label><input type="checkbox" data-layer="candidate_catalog.geojson"> <i class="sv4-dot a"></i> Candidatos</label><label><input type="checkbox" data-layer="default_review.geojson" checked> <i class="sv4-dot b"></i> Propuestas</label><label><input type="checkbox" data-layer="advanced_review.geojson" checked> <i class="sv4-dot c"></i> Avanzadas</label><span id="sv4-raster">Fondo no asociado</span></div>
        <div class="sv4-mapgrid"><div id="sv4-map" aria-label="Mapa geoespacial de segmentaciones"></div><aside class="sv4-inspect"><h3>Inspector de geometría</h3><p id="sv4-selection">Selecciona una geometría en el mapa.</p><dl id="sv4-properties"></dl><p class="sv4-help">El puntaje neuronal no es una probabilidad calibrada de acierto biológico.</p></aside></div>
        <p id="sv4-map-status" role="status">Selecciona una ejecución disponible. Los archivos se verifican por SHA-256 antes de mostrarlos.</p><div id="sv4-downloads" class="sv4-actions"></div>
    </section>
</div>
@endsection
@push('scripts')
<script src="{{ asset('sigmad-campo-assets/vendor/ol.js') }}" defer></script>
<script src="{{ asset('sigmad-v4-assets/studio.js') }}?v=5-bg-base64" defer></script>
@endpush
