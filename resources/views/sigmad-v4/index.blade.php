@extends('layouts.uav')
@section('title','SIGMAD V4 · Studio')
@push('styles')
<link rel="stylesheet" href="{{ asset('sigmad-campo-assets/vendor/ol.css') }}">
<link rel="stylesheet" href="{{ asset('sigmad-v4-assets/studio.css') }}?v=13b-workspace-1">
@endpush
@section('content')
<div class="sv4" id="sv4" data-base="{{ route('sigmad.v4.index') }}">
    <header class="sv4-hero">
        <div class="sv4-brand"><span class="sv4-mark" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 2 4 13h5l-6 7h18l-6-7h5L12 2Z"/><path d="M12 20v3"/></svg></span><div><div class="sv4-eyebrow">WOODWISE / INTELIGENCIA GEOESPACIAL</div><h1>SIGMAD <span>V4</span> Studio</h1><p>Estación de revisión forestal</p></div></div>
        <div class="sv4-actions"><span id="sv4-online" class="sv4-pill" role="status">Sin comprobar</span><button id="sv4-health" type="button">Comprobar conexión</button><a href="{{ route('mosaics.index') }}">Ortomosaicos ↗</a></div>
    </header>
    <div class="sv4-notice"><strong>Revisión científica</strong><span>Las geometrías son hipótesis, no árboles confirmados. Inventario protegido.</span><span class="sv4-tag">SOLO REVISIÓN</span></div>
    <section class="sv4-panel sv4-explorer" aria-label="Estación de trabajo geoespacial">
        <div class="sv4-ex-head"><div><div class="sv4-eyebrow">ESPACIO DE TRABAJO</div><h2>Explorador de copas</h2></div><div class="sv4-actions"><button type="button" id="sv4-reference" class="sv4-primary">Abrir evidencia de referencia</button><button type="button" id="sv4-sidebar-toggle" aria-expanded="true" aria-controls="sv4-sidebar">Panel de trabajo</button><button id="sv4-full" type="button" aria-label="Ampliar espacio de trabajo">Pantalla completa ↗</button></div></div>
        <div class="sv4-workgrid" id="sv4-workgrid">
            <aside class="sv4-sidebar" id="sv4-sidebar" aria-label="Procesamiento e historial">
                <details open class="sv4-section"><summary><span class="sv4-eyebrow">01</span> Nuevo procesamiento</summary>
                    <form id="sv4-form"><label for="sv4-mosaic">Ortomosaico inspeccionado</label><select id="sv4-mosaic" required><option value="">Seleccionar…</option>@foreach($mosaics as $m)<option value="{{ $m['uuid'] }}" @disabled($m['reason'] !== null)>{{ $m['project'] }} · {{ $m['name'] }} @if($m['reason']) — {{ $m['reason'] }} @endif</option>@endforeach</select>
                        <p class="sv4-help">RGB 8 bits · EPSG:32614 · 1–4 cm · hasta 4 GiB. Validación espacial en servidor.</p>
                        <label for="sv4-mode">Modo de procesamiento</label><select id="sv4-mode" required><option value="">Selecciona el modo…</option><option value="NEW_MOSAIC">Científico protegido</option><option value="OPERATIONAL_FULL">Operativo completo (mosaico autorizado)</option></select>
                        <div id="sv4-op-consent" hidden><p style="font-size:.85rem;color:#80541b">La zona toca dominios reservados. Excluir del benchmark ciego las unidades expuestas. No modifica el inventario.</p><label class="sv4-check"><input type="checkbox" id="sv4-op-ack"> Acepto el uso operativo y la exclusión científica.</label></div>
                        <label for="sv4-sam">Contextos SAM (0–12)</label><input type="number" min="0" max="12" value="3" id="sv4-sam" required><label class="sv4-check"><input type="checkbox" id="sv4-dino" checked> Evidencia visual DINOv2</label>
                        <button class="sv4-primary" type="submit" id="sv4-start">Solicitar análisis</button>
                    </form>
                </details>
                <details open class="sv4-section"><summary><span class="sv4-eyebrow">02</span> Historial</summary><label for="sv4-history">Ejecuciones recientes</label><select id="sv4-history"><option value="">Seleccionar trabajo…</option>@foreach($runs as $r)<option value="{{ $r['id'] }}">{{ $r['name'] }} · {{ $r['state'] }} · {{ substr($r['id'],0,8) }}</option>@endforeach</select><button type="button" id="sv4-resume">Consultar trabajo</button></details>
                <details open class="sv4-section sv4-monitor"><summary><span class="sv4-eyebrow">03</span> Supervisión</summary><h3 id="sv4-state">Sin trabajo seleccionado</h3><p id="sv4-stage">Selecciona un trabajo o abre la referencia.</p><code id="sv4-id">—</code><div class="sv4-track" aria-hidden="true"><span id="sv4-track"></span></div><p class="sv4-help">Indicador de etapas, no porcentaje de inferencia.</p><div class="sv4-actions"><button id="sv4-refresh" type="button" disabled>Actualizar</button><button id="sv4-retry" type="button" hidden>Reenviar mismo ID</button></div><p id="sv4-message" role="status" aria-live="polite"></p></details>
            </aside>
            <div class="sv4-mapcol">
                <div class="sv4-kpis" aria-label="Recuento de hipótesis por capa"><div><span><i class="sv4-dot a"></i> Candidatos</span><strong id="sv4-count-a">—</strong></div><div><span><i class="sv4-dot b"></i> Propuestas</span><strong id="sv4-count-b">—</strong></div><div><span><i class="sv4-dot c"></i> Avanzadas</span><strong id="sv4-count-c">—</strong></div></div>
                <div class="sv4-layerbar"><label><input type="checkbox" data-layer="candidate_catalog.geojson" checked> <i class="sv4-dot a"></i> Candidatos</label><label><input type="checkbox" data-layer="default_review.geojson" checked> <i class="sv4-dot b"></i> Propuestas</label><label><input type="checkbox" data-layer="advanced_review.geojson" checked> <i class="sv4-dot c"></i> Avanzadas</label><label><input type="checkbox" id="sv4-background-visible" checked> Imagen</label></div>
                <div class="sv4-maptools"><label for="sv4-window">Enfoque</label><select id="sv4-window" disabled><option value="">Cobertura disponible</option></select><button id="sv4-fit" type="button">Ajustar mapa</button><button id="sv4-inspector-toggle" type="button" aria-expanded="true" aria-controls="sv4-inspector">Inspector</button></div>
                <div class="sv4-mapwrap"><div id="sv4-map" tabindex="0" aria-label="Mapa geoespacial; utiliza los controles para ampliar o reducir"></div><div class="sv4-map-float"><button type="button" id="sv4-zoom-in" aria-label="Acercar mapa" title="Acercar">+</button><button type="button" id="sv4-zoom-out" aria-label="Alejar mapa" title="Alejar">−</button><button type="button" id="sv4-north" aria-label="Restablecer orientación norte" title="Norte arriba">N ↑</button></div><div class="sv4-mapbadge" id="sv4-raster" role="status">Fondo no asociado</div><div class="sv4-mapempty" id="sv4-mapempty"><span>GIS / V4</span><strong>Abre una evidencia</strong><p>El mapa mostrará las imágenes y las hipótesis disponibles.</p></div></div>
                <div class="sv4-opacity"><label for="sv4-raster-opacity">Imagen <output id="sv4-raster-value">100%</output></label><input id="sv4-raster-opacity" type="range" min="0" max="100" value="100"><label for="sv4-mask-opacity">Máscaras <output id="sv4-mask-value">85%</output></label><input id="sv4-mask-opacity" type="range" min="0" max="100" value="85"></div>
                <p id="sv4-map-status" role="status">Selecciona una ejecución disponible. Los archivos se verifican por SHA-256 antes de mostrarlos.</p>
            </div>
            <aside class="sv4-inspect" id="sv4-inspector" aria-label="Inspector de geometría"><div class="sv4-eyebrow">04 / GEOMETRÍA</div><h3>Inspector de copa</h3><p id="sv4-selection">Selecciona una geometría en el mapa.</p><div class="sv4-actions"><button id="sv4-focus-selection" type="button" disabled>Acercar selección</button><button id="sv4-clear-selection" type="button" disabled>Limpiar</button></div><dl id="sv4-properties"></dl><div class="sv4-context"><strong>Interpretación científica</strong><p class="sv4-help">El diámetro es equivalente al área proyectada de copa, no DAP. El puntaje neuronal no es una probabilidad calibrada de acierto biológico.</p><p class="sv4-help" id="sv4-models">La validación de campo permanece pendiente.</p></div></aside>
        </div>
        <details class="sv4-evidence"><summary>Archivos de evidencia y diagnósticos</summary><div id="sv4-downloads" class="sv4-actions"></div><p class="sv4-help">Descarga los archivos verificados de la ejecución seleccionada.</p></details>
    </section>
</div>
@endsection
@push('scripts')
<script src="{{ asset('sigmad-campo-assets/vendor/ol.js') }}" defer></script>
<script src="{{ asset('sigmad-v4-assets/studio.js') }}?v=13c-operational-mode-fix-2" defer></script>
@endpush
