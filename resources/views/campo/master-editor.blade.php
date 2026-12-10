@extends('layouts.uav')

@section('title', 'SIGMAD · Laboratorio Maestro de Anotación V0.13.7')

@push('styles')
<link rel="stylesheet" href="{{ asset('sigmad-campo-assets/vendor/ol.css') }}">
<link rel="stylesheet" href="{{ asset('sigmad-master-editor-assets/master-editor.css') }}?v=0122">
<link rel="stylesheet" href="{{ asset('sigmad-master-editor-assets/master-editor-studio.css') }}?v=0123">
<link rel="stylesheet" href="{{ asset('sigmad-master-editor-assets/master-brush.css') }}?v=0124real1">
<link rel="stylesheet" href="{{ asset('sigmad-master-editor-assets/master-editor-zoom.css') }}?v=0124zoom1">
<link rel="stylesheet" href="{{ asset('sigmad-master-editor-assets/master-split.css') }}?v=0125a">
<link rel="stylesheet" href="{{ asset('sigmad-master-editor-assets/master-quality.css') }}?v=0126qa1">
<link rel="stylesheet" href="{{ asset('sigmad-master-editor-assets/master-geometry-review.css') }}?v=0127a">
<link rel="stylesheet" href="{{ asset('sigmad-master-editor-assets/master-field-dataset.css') }}?v=0128a">
<link rel="stylesheet" href="{{ asset('sigmad-master-editor-assets/master-delete.css') }}?v=0128fix1">
<link rel="stylesheet" href="{{ asset('sigmad-master-editor-assets/master-workspace-ux.css') }}?v=0128ux3">
<link rel="stylesheet" href="{{ asset('sigmad-master-editor-assets/master-safety.css') }}?v=0129">
<link rel="stylesheet" href="{{ asset('sigmad-master-editor-assets/master-sectors.css') }}?v=0130">
<link rel="stylesheet" href="{{ asset('sigmad-master-editor-assets/master-scientific-dataset.css') }}?v=0131">
<link rel="stylesheet" href="{{ asset('sigmad-master-editor-assets/master-premium.css') }}?v=0133manual1">
<link rel="stylesheet" href="{{ asset('sigmad-master-editor-assets/master-export.css') }}?v=0135">
<link rel="stylesheet" href="{{ asset('sigmad-master-editor-assets/master-dataset-quality.css') }}?v=0136">
<link rel="stylesheet" href="{{ asset('sigmad-master-editor-assets/master-coverage.css') }}?v=0137">
@endpush

@section('content')
<div class="me-app" id="me-app">
  <header class="me-topbar">
    <div class="me-brand">
      <div class="me-mark">S<span>•</span></div>
      <div><div class="me-kicker">SIGMAD / Inteligencia geoespacial</div><h1>Laboratorio maestro <small>V0.13.7</small></h1></div>
    </div>
    <div class="me-topmeta">
      <div class="me-workspace-actions" aria-label="Opciones del espacio de trabajo">
        <button type="button" id="me-layout-studio" class="me-btn me-btn-studio" aria-pressed="false" title="Ampliar el área de trabajo (Alt + M)">⤢ <span>Mapa grande</span></button>
        <button type="button" id="me-layout-fullscreen" class="me-btn me-btn-screen" aria-pressed="false" title="Pantalla completa (Alt + F)">⛶ <span>Pantalla completa</span></button>
        <button type="button" id="me-layout-help" class="me-btn me-btn-help" aria-label="Ver atajos del laboratorio" title="Atajos de teclado">?</button>
      </div>
      <span class="me-live"><i></i> Análisis UAV 26</span>
      <span class="me-serial">BASE V{{ $config['baseRevision'] }} · {{ $config['expectedCount'] }} ANOTACIONES</span>
      <a href="{{ route('campo.review.master.workspace',['analysisUuid'=>$config['analysisUuid']]) }}" class="me-btn me-btn-ghost">Vista de consulta</a>
      <a href="{{ route('campo.review.index') }}" class="me-btn me-btn-ghost">Volver a misiones</a>
    </div>
  </header>

  <section class="me-overview" aria-label="Indicadores del análisis">
    <div class="me-stat"><div>REGISTROS EN EL MAESTRO</div><strong id="me-total">547</strong><small>Base y nuevas revisiones</small></div>
    <div class="me-stat"><div>PENDIENTES</div><strong id="me-pending">470</strong><small>Por inspeccionar</small></div>
    <div class="me-stat"><div>CONTORNOS CORREGIDOS</div><strong id="me-edited">66</strong><small>Estado de revisión</small></div>
    <div class="me-stat"><div>ANOTACIONES VERSIONADAS</div><strong id="me-versioned">0</strong><small>Cambios desde V67</small></div>
    <div class="me-stat me-stat-critical"><div>DIVISIONES EN VERIFICACIÓN</div><strong id="me-split">4</strong><small>Sin aprobar para entrenamiento</small></div>
  </section>

  <div class="me-shell">
    <aside class="me-sidebar" aria-label="Explorador de anotaciones">
      <div class="me-section-head"><div><span class="me-kicker">EXPLORAR</span><h2>Copas del análisis</h2></div><span class="me-bubble" id="me-list-count">—</span></div>
      <!-- SIGMAD V0.13.5 · Exportación de segmentación, independiente de Campo -->
      <details id="me-export-panel" class="me-export-panel">
        <summary>↓ Dataset · Exportar copas <span>V0.13.5</span></summary>
        <div class="me-export-body">
          <p>Consolida la base V67 y los cambios guardados. No incluye borradores.</p>
          <button id="me-export-audit" type="button">Consultar avance y calidad</button>
          <p id="me-export-audit-summary" class="me-export-audit-summary" hidden></p>
          <button id="me-export-full" type="button">Descargar capa completa · GeoJSON</button>
          <button id="me-export-reviewed" type="button">Descargar copas corregidas · GeoJSON</button>
          <small>Incluye corregidas, nuevas y aceptadas. No exige dictamen geométrico. No autoriza entrenamiento. El exportador de dictámenes vigentes sigue separado en Campo y QA.</small>
          <p id="me-export-status" role="status" aria-live="polite">Sin exportación.</p>
        </div>
      </details>
      <!-- V0.13.6: asistente operativo de segmentación, sin sustituir QA científico -->
      <details id="me-dq-panel" class="me-dq-panel">
        <summary>Revisión rápida <span>Dataset · V0.13.6</span></summary>
        <div class="me-dq-body">
          <p id="me-dq-summary" class="me-dq-summary" aria-live="polite">Cargando inventario…</p>
          <label for="me-dq-mode">Cola de inspección</label>
          <select id="me-dq-mode"><option value="pending">Pendientes</option><option value="candidate">Corregidas, nuevas y aceptadas</option><option value="split">Fusiones y alertas de división</option><option value="overlap">Posibles solapamientos BBOX</option><option value="unknown">Visibilidad sin clasificar</option><option value="difficult">Difíciles y muy difíciles</option><option value="all">Todas las activas</option></select>
          <div class="me-dq-actions"><button id="me-dq-prev" type="button" disabled>← Anterior</button><button id="me-dq-next" type="button" disabled>Siguiente →</button></div>
          <small>Respeta los filtros del explorador y de sectores existentes. No descarta borradores del editor.</small>
          <button id="me-dq-legacy" type="button" disabled>Consultar linaje histórico V67</button><small id="me-dq-legacy-state">Linaje histórico no consultado.</small>
          <p id="me-dq-selected" class="me-dq-selected">Sin selección.</p>
          <details class="me-dq-sub"><summary>Documentar inspección sin redibujar</summary>
            <label for="me-dq-note">Observación visual (mín. 20 caracteres)</label>
            <textarea id="me-dq-note" rows="3" maxlength="850" placeholder="Contorno observado, sombras, separación de copas y limitaciones…"></textarea>
            <button id="me-dq-note-save" type="button" disabled>Guardar nota de inspección</button>
            <button id="me-dq-dictamen" type="button" disabled>Ir a dictamen existente</button>
            <small>Conserva el contorno y el estado. Añade una nota versionada; no acepta ni aprueba automáticamente. La nota antes de enviarla solo se conserva durante esta sesión.</small>
          </details>
          <details class="me-dq-sub"><summary>Diagnóstico por celda UTM</summary>
            <label for="me-dq-size">Tamaño de celda (m)</label><select id="me-dq-size"><option value="25">25</option><option value="50" selected>50</option><option value="100">100</option></select>
            <label for="me-dq-sector">Celda (coordenadas UTM inferiores)</label><select id="me-dq-sector"><option value="">Todos los sectores</option></select>
            <p id="me-dq-detail">Sin diagnóstico.</p>
            <div class="me-dq-actions"><button id="me-dq-fit" type="button" disabled>Enfocar celda</button><button id="me-dq-csv" type="button" disabled>CSV diagnóstico</button></div>
            <small>Cuadrícula operativa propia, anclada a múltiplos UTM. Cuenta por centro de envolvente. BBOX ≥25% de la menor envolvente no equivale a IoU. No detecta árboles omitidos ni certifica cobertura.</small>
          </details>
          <button id="me-dq-refresh" type="button">Actualizar diagnóstico local</button>
          <p id="me-dq-message" role="status" aria-live="polite">No modifica las geometrías.</p>
        </div>
      </details>
      <!-- V0.13.7: cobertura visual declarativa, sin aprobación ni escritura remota -->
      <details id="me-cov-panel" class="me-dq-panel me-cov-panel">
        <summary>Cobertura de regiones <span>Dataset · V0.13.7</span></summary>
        <div class="me-dq-body me-cov-body">
          <p id="me-cov-total" class="me-cov-info">Actas locales.</p>
          <label for="me-cov-size">Tamaño de celda UTM (m)</label>
          <select id="me-cov-size"><option value="25">25 × 25</option><option value="50" selected>50 × 50</option><option value="100">100 × 100</option></select>
          <button id="me-cov-center" type="button" disabled>Seleccionar celda del centro del mapa</button>
          <button id="me-cov-sector" type="button" disabled>Usar celda de Revisión rápida</button>
          <p id="me-cov-selected" class="me-dq-selected">Sin región seleccionada.</p>
          <button id="me-cov-unfiltered" type="button" disabled>Restablecer filtros y mostrar máscaras</button>
          <button id="me-cov-audit" type="button" disabled>Comprobar anotaciones en servidor</button>
          <p id="me-cov-counts" class="me-cov-info">Sin diagnóstico.</p>
          <p id="me-cov-list" class="me-cov-list"></p>
          <small>Incluye todas las envolventes que tocan la celda, aunque el centro de la copa esté fuera. Puede incluir falsos positivos de intersección. Pendientes y divisiones activas bloquean el acta.</small>
          <fieldset class="me-cov-checks"><legend>Inspección visual completa</legend>
            <label><input id="me-cov-image" type="checkbox"> Imagen válida en toda la celda, sin NoData ni teselas faltantes.</label>
            <label><input id="me-cov-all" type="checkbox"> Revisé con y sin máscaras: ninguna copa visible quedó omitida.</label>
            <label><input id="me-cov-edge" type="checkbox"> Verifiqué las copas que cruzan los bordes.</label>
            <label><input id="me-cov-errors" type="checkbox"> Revisé falsos positivos, duplicados, fusiones y contornos.</label>
            <label><input id="me-cov-class" type="checkbox"> Inspeccioné todas las copas visibles (clase única tree_crown); no presupongo especie.</label>
          </fieldset>
          <label for="me-cov-note">Evidencia y limitaciones observadas (mín. 20 caracteres)</label>
          <textarea id="me-cov-note" rows="3" maxlength="1000" placeholder="Cómo revisaste el área, sombras, bordes, omisiones, limitaciones…"></textarea>
          <button id="me-cov-save" type="button" disabled>Guardar / actualizar acta local</button>
          <small>Declaración visual local, no dictamen científico. No se guarda en Laravel, ni acredita cobertura automática. Puede quedar obsoleta si cambia una anotación relevante.</small>
          <label for="me-cov-records">Actas de este navegador</label><select id="me-cov-records"><option value="">Selecciona un acta</option></select>
          <button id="me-cov-load" type="button" disabled>Enfocar acta anterior</button>
          <button id="me-cov-export" type="button" disabled>↓ Descargar regiones vigentes · GeoJSON</button>
          <button id="me-cov-backup" type="button">↓ Respaldo de todas las actas · JSON</button>
          <small>Descarga el respaldo antes de cambiar de equipo, usuario o limpiar el navegador. La restauración/importación no está incluida en esta versión.</small>
          <p id="me-cov-message" role="status" aria-live="polite">Sin acta seleccionada.</p>
        </div>
      </details>
      <label class="me-search-wrap"><span aria-hidden="true">⌕</span><input id="me-search" type="search" placeholder="OBJ_075, MAN-0041, Eq10055..." autocomplete="off" aria-label="Buscar anotación"></label>
      <div class="me-filter-wrap"><select id="me-status-filter" aria-label="Filtrar estado"><option value="all">Todos los estados</option><option value="pending">Pendientes</option><option value="edited">Corregidas</option><option value="added">Añadidas</option><option value="split">Fusiones por revisar</option><option value="rejected">Rechazadas</option><option value="accepted">Aceptadas históricas</option><option value="superseded">Padres sustituidos</option></select><select id="me-species-filter" aria-label="Filtrar especie"><option value="all">Todas las especies</option><option value="PL">Pinus lawsonii</option><option value="QR">Quercus rugosa</option><option value="O">Otra</option><option value="ND">No determinada</option></select></div>
      <div class="me-list-toolbar"><span id="me-visible-label">Cargando...</span><button id="me-clear-filters" type="button">Restablecer</button></div>
      <label class="me-show-rejected"><input id="me-show-rejected" type="checkbox"> Mostrar rechazadas / eliminadas</label>
      <div class="me-crown-list" id="me-crown-list" role="list" aria-label="Lista de copas"></div>
      <div class="me-sidebar-foot"><span class="me-dot me-dot-teal"></span> Selecciona una copa para editar sus vértices o atributos. <strong>Guardar no aprueba.</strong></div>
    </aside>

    <main class="me-center">
      <div class="me-map-toolbar">
        <div class="me-toolbar-left">
          <div class="me-toolgroup"><button id="me-tool-inspect" class="me-tool is-active" type="button" title="Seleccionar copa (Esc)">↗ <span>Seleccionar</span></button><button id="me-tool-vertices" class="me-tool" type="button" title="Modificar vértices de la copa seleccionada">⌁ <span>Vértices</span></button><button id="me-tool-new" class="me-tool" type="button" title="Dibujar una nueva copa">＋ <span>Nueva copa</span></button><button type="button" id="me-tool-split" class="me-tool" aria-pressed="false" title="Dividir una copa con una línea de dos puntos">✂ <span>Dividir copa</span></button><button type="button" id="me-tool-brush-add" class="me-tool me-brush-tool" data-active="no" aria-pressed="false" title="Pincel para añadir copa">✚ <span>Pincel +</span></button><button type="button" id="me-tool-brush-erase" class="me-tool me-brush-tool me-brush-erase" data-active="no" aria-pressed="false" title="Borrar fragmentos de la copa seleccionada">◌ <span>Pincel −</span></button></div>
          <span class="me-toolbar-separator"></span>
          <button id="me-undo" class="me-tool" type="button" disabled title="Deshacer cambios no guardados">↶ <span>Descartar borrador</span></button>
        </div>
        <div class="me-toolbar-right">
          <div class="me-layout-tools" aria-label="Paneles del laboratorio">
            <button id="me-layout-explorer" class="me-tool me-panel-toggle" type="button" aria-pressed="true" title="Mostrar u ocultar explorador (Alt + 1)">☷ <span>Explorador</span></button>
            <button id="me-layout-inspector" class="me-tool me-panel-toggle" type="button" aria-pressed="true" title="Mostrar u ocultar inspector (Alt + 2)">▤ <span>Inspector</span></button>
          </div>
          <button id="me-delete-quick" class="me-tool me-delete-quick" type="button" title="Eliminar copa seleccionada (guardado directo, con motivo)" disabled>✕ <span>Eliminar copa</span></button>
          <button id="me-sector-toggle" class="me-tool me-sector-launch" type="button" aria-expanded="false" aria-controls="me-sector-panel" title="Gestión operativa por cuadrícula UTM">▦ <span>Sectores</span></button>
          <button id="me-qa-launch" class="me-tool me-qa-launch" type="button" aria-expanded="false" aria-controls="me-qa-panel" title="Auditoría científica exploratoria de máscaras">◎ <span>Auditoría QA</span></button>
          <button id="me-toggle-labels" class="me-tool" type="button" aria-pressed="false"># <span>IDs</span></button><button id="me-toggle-masks" class="me-tool is-active" type="button" aria-pressed="true">◈ <span>Máscaras</span></button><button id="me-fit" class="me-tool" type="button">⛶ <span>Área</span></button><button id="me-zoom-in" class="me-tool" type="button" title="Acercar un nivel">＋</button><button id="me-zoom-out" class="me-tool" type="button" title="Alejar un nivel">−</button><button id="me-zoom-detail" class="me-tool me-zoom-detail" type="button" title="Acercar hasta 16 veces sobre el último nivel nativo (ampliación digital)">⌕ <span>Detalle ×16</span></button><button id="me-zoom-native" class="me-tool me-zoom-native" type="button" title="Volver al nivel de resolución nativa del ortomosaico" disabled>↩ <span>Nativo</span></button></div>
      </div>

      <div class="me-map-wrap" id="me-map-wrap">
        <div id="me-map" tabindex="0" aria-label="Ortomosaico HD y anotaciones del análisis"></div>
        <div class="me-map-corner me-map-corner-top"><span class="me-layer-indicator"><span></span> ORTOMOSAICO HD</span><span id="me-crs">UTM: cargando</span><span id="me-zoom-badge" class="me-zoom-badge" hidden>ZOOM DIGITAL</span></div>
        <div class="me-map-corner me-map-corner-bottom"><span id="me-map-coords">Coordenadas UTM: —</span><span id="me-map-scale">Escala: —</span></div>
        <div class="me-map-tip" id="me-map-tip">Preparando ortomosaico y anotaciones...</div>
        <button id="me-safe-pill" class="me-safe-pill" type="button" aria-live="polite" title="Abrir protección del trabajo">● Inicializando protección</button>
        <div class="me-map-legend"><div><i class="me-dot me-dot-gray"></i> Pendiente</div><div><i class="me-dot me-dot-teal"></i> Editada</div><div><i class="me-dot me-dot-purple"></i> Nueva</div><div><i class="me-dot me-dot-amber"></i> Fusión</div><div><i class="me-dot me-dot-red"></i> Rechazada</div></div>
        <!-- SIGMAD_BRUSH_V0124 · herramientas locales, no guarda automáticamente -->
        <section id="me-brush-dock" class="me-brush-dock" aria-label="Pincel para corrección geométrica" hidden>
          <div class="me-brush-head"><div><strong>Pincel HD · Ajuste de copa</strong><small>Edición local en coordenadas UTM</small></div><button id="me-brush-close" type="button" title="Cerrar pincel" aria-label="Cerrar pincel">×</button></div>
          <div class="me-brush-line"><label for="me-brush-radius">Radio de trazo</label><input id="me-brush-radius" type="range" min="4" max="60" step="1" value="15"><output id="me-brush-radius-text" for="me-brush-radius">0.15 m</output></div>
          <div class="me-brush-nav" aria-label="Navegación durante la corrección">
            <button id="me-brush-hand" type="button" aria-pressed="false" data-active="no" title="Alternar entre pintar y arrastrar el mapa sin perder el pincel">✋ Mover mapa</button>
            <button id="me-brush-zoom-in" type="button" aria-label="Acercar mapa" title="Acercar el mapa">＋</button>
            <button id="me-brush-zoom-out" type="button" aria-label="Alejar mapa" title="Alejar el mapa">−</button>
          </div>
          <div class="me-brush-actions"><button id="me-brush-undo" type="button" disabled>↶ Deshacer trazo</button><button id="me-brush-redo" type="button" disabled>↷ Rehacer trazo</button></div>
          <p id="me-brush-message" class="me-brush-notice" role="status">Pinta arrastrando, o activa «Mover mapa» para navegar. También puedes mantener Espacio y usar la rueda para hacer zoom.</p>
        </section>
        <!-- SIGMAD V0.12.8 · corte no destructivo de una copa (servidor recalcula las dos hijas) -->
        <section id="me-split-dock" class="me-split-dock" aria-label="División provisional de copa" hidden>
          <div class="me-split-head"><div><strong>✂ Dividir copa</strong><small>Corte con dos puntos · vista previa controlada</small></div><button id="me-split-close" type="button" title="Cancelar división">×</button></div>
          <p class="me-split-intro">Marca dos extremos de una línea que cruce completamente la copa elegida. Se conservan los polígonos originales hasta confirmar.</p>
          <div id="me-split-preview" hidden>
            <div class="me-split-metrics">
              <div class="me-split-metric"><span>PADRE</span><strong id="me-split-parent-area">—</strong></div>
              <div class="me-split-metric"><span>HIJA A · PROVISIONAL</span><strong id="me-split-first-area">—</strong></div>
              <div class="me-split-metric"><span>HIJA B · PROVISIONAL</span><strong id="me-split-second-area">—</strong></div>
              <div class="me-split-metric"><span>ERROR DE ÁREA*</span><strong id="me-split-error-area">—</strong></div>
            </div>
            <label class="me-split-label" for="me-split-reason">Justificación técnica de la división</label>
            <textarea id="me-split-reason" maxlength="1000" placeholder="Ej. Dos ápices visibles, contorno original fusionado; delimitación aproximada por sombra..."></textarea>
            <div class="me-split-alert">La máscara padre queda archivada, no eliminada. Las dos hijas reciben nuevos UUID y NO heredan automáticamente especie, identificación de campo ni aprobación científica. *El error mide conservación algebraica, no exactitud contra campo.</div>
          </div>
          <div class="me-split-actions"><button id="me-split-redraw" type="button">↶ Nuevo corte</button><button id="me-split-confirm" type="button" disabled>Confirmar división</button></div>
          <p id="me-split-message" class="me-split-message" role="status">Selecciona un contorno para comenzar.</p>
        </section>
        <section id="me-safe-box" class="me-safe-box" role="region" aria-label="Protección del trabajo" hidden>
          <div class="me-safe-title"><strong id="me-safe-box-title">Borrador recuperable</strong><button id="me-safe-hide" type="button" aria-label="Minimizar aviso">×</button></div>
          <p id="me-safe-box-message">Hay un borrador almacenado en este navegador.</p>
          <div class="me-safe-actions">
            <button type="button" id="me-safe-recover">Restaurar borrador</button>
            <button type="button" id="me-safe-verify" hidden>Comprobar servidor</button>
            <button type="button" id="me-safe-export">Descargar copia</button>
            <button type="button" id="me-safe-forget">Eliminar respaldo</button>
          </div>
        </section>
        <div id="me-map-alert" class="me-map-alert" hidden></div>
        <!-- SIGMAD V0.13.0: cuadrícula UTM para ORGANIZAR trabajo; NO parcelas de campo. -->
        <section id="me-sector-panel" class="me-sector-panel" aria-label="Revisión operativa por sectores" hidden>
          <header class="me-sector-head"><div><span class="me-kicker">SIGMAD / ORGANIZACIÓN FORESTAL</span><h2>Revisión por sectores</h2></div><button type="button" id="me-sector-close" aria-label="Cerrar panel de sectores">×</button></header>
          <p class="me-sector-description">Cuadrícula UTM operativa para revisar copas. <strong>No representa parcelas de campo</strong> ni valida automáticamente árboles.</p>
          <div class="me-sector-toolbar"><label for="me-sector-size">Celda UTM</label><select id="me-sector-size"><option value="25">25 × 25 m</option><option value="50" selected>50 × 50 m</option><option value="100">100 × 100 m</option></select><label class="me-sector-grid-switch"><input type="checkbox" id="me-sector-grid" checked> Límites</label></div>
          <div class="me-sector-summary" id="me-sector-summary" aria-live="polite"><span>Cargando sectores…</span></div>
          <div class="me-sector-focused" id="me-sector-focused" role="status">Mostrando todo el análisis.</div>
          <div class="me-sector-controls"><button type="button" id="me-sector-clear">Ver todo</button><button type="button" id="me-sector-next">Siguiente pendiente</button><button type="button" id="me-sector-export">↓ CSV</button></div>
          <div class="me-sector-rows" id="me-sector-rows" role="list" aria-label="Sectores operativos"></div>
          <div class="me-sector-pagination"><span id="me-sector-page-info">—</span><button type="button" id="me-sector-more" hidden>Mostrar más sectores</button></div>
          <p class="me-sector-warning">“Versionada” indica una operación registrada, <strong>no aprobación geométrica ni verificación de campo</strong>. Cada copa pertenece a una celda según el centro de su envolvente; si ocupa varias celdas solo se cuenta una vez.</p>
        </section>
        <!-- SIGMAD QA V0.12.8: panel no destructivo y sin autorización de entrenamiento -->
        <section id="me-qa-panel" class="me-qa-panel" aria-label="Auditoría científica de las copas" hidden>
          <div class="me-qa-head"><div><div class="me-kicker">SIGMAD / CONTROL DE CALIDAD</div><h2>Auditoría exploratoria</h2></div><button id="me-qa-close" type="button" aria-label="Cerrar auditoría">×</button></div>
          <p class="me-qa-intro">Prioriza casos para revisión humana. Las alertas de área y envolventes no validan ni descartan árboles.</p>
          <div class="me-qa-metrics" aria-live="polite">
            <div class="me-qa-metric"><strong id="me-qa-total">—</strong><span>Registros</span></div>
            <div class="me-qa-metric me-qa-risk"><strong id="me-qa-flagged">—</strong><span>Con alertas</span></div>
            <div class="me-qa-metric me-qa-risk"><strong id="me-qa-invalid">—</strong><span>Geometría básica</span></div>
            <div class="me-qa-metric"><strong id="me-qa-pairs">—</strong><span>Pares BBOX</span></div>
          </div>
          <div class="me-qa-config">
            <div class="me-qa-config-grid">
              <label><span>Área mín. m²</span><input id="me-qa-min" type="number" min="0" max="500" step="0.05" value="0.25"></label>
              <label><span>Área máx. m²</span><input id="me-qa-max" type="number" min="0.1" max="99999" step="1" value="150"></label>
              <label><span>Envolventes %</span><input id="me-qa-overlap" type="number" min="1" max="99" step="5" value="45"></label>
            </div>
            <div class="me-qa-actions"><button class="me-qa-primary" id="me-qa-run" type="button">↻ Analizar copas</button><button id="me-qa-export" type="button">↓ CSV QA</button></div>
          </div>
          <div class="me-qa-filters"><select id="me-qa-type" aria-label="Filtrar anomalías"><option value="all">Todas las alertas</option><option value="invalid">Geometría inválida</option><option value="split">Split histórico</option><option value="campo">IDs de campo repetidos</option><option value="bbox">Envolventes candidatas</option><option value="area">Áreas fuera de umbrales</option><option value="metadata">Metadatos incompletos</option><option value="allActive">Todas las copas activas</option><option value="archived">Registros inactivos</option></select><input id="me-qa-query" type="search" aria-label="Buscar por identificador" placeholder="OBJ_039, E10055..."></div>
          <div id="me-qa-count" class="me-qa-count" role="status">Abre la auditoría para iniciar el diagnóstico.</div>
          <div id="me-qa-list" class="me-qa-list" aria-label="Cola de revisión QA"></div>
          <button id="me-qa-more" type="button" class="me-btn me-btn-secondary" style="margin:7px 12px 10px" hidden>Mostrar 80 registros más</button>
          <div class="me-qa-foot"><strong>Advertencia metodológica.</strong> El análisis de BBOX no es IoU ni prueba solapamiento real. El CSV es un informe de inspección, <strong>NO un dataset aprobado</strong>.<div id="me-qa-diagnostic" style="margin-top:5px"></div></div>
        </section>
        <button id="me-map-open-inspector" class="me-map-open-inspector" type="button">▤ Abrir inspector de copa</button>
      </div>
      <div class="me-map-bottom">
        <label>OPACIDAD DE MÁSCARAS <input id="me-mask-opacity" type="range" min="0" max="100" value="75"><strong id="me-mask-opacity-label">75%</strong></label>
        <span class="me-sep"></span>
        <span id="me-render-count">—</span>
        <span class="me-bottom-note">Los contornos son hipótesis hasta completar revisión científica.</span>
      </div>
    </main>

    <aside class="me-inspector" aria-label="Inspector de copa seleccionada">
      <div class="me-section-head me-inspector-head"><div><span class="me-kicker">INSPECTOR FORESTAL</span><h2>Copa seleccionada</h2></div><span id="me-dirty-dot" class="me-dirty" hidden>Sin guardar</span></div>
      <div id="me-empty" class="me-empty"><div class="me-empty-icon">◎</div><strong>Selecciona una máscara</strong><p>Pulsa sobre una copa del mapa o búscala en el explorador. Aquí podrás editarla y guardar únicamente sus cambios.</p></div>
      <div id="me-selected-panel" hidden>
        <div class="me-selected-identity"><div><span class="me-kicker">IDENTIFICADOR OPERATIVO</span><h3 id="me-selected-id">—</h3><p id="me-selected-uuid">—</p></div><span id="me-selected-badge" class="me-pill">—</span></div>
        <div class="me-metrics"><div><span>ÁREA DE COPA</span><strong id="me-area">—</strong><small>m² geométricos</small></div><div><span>DIÁMETRO EQ.</span><strong id="me-diameter">—</strong><small>m · circular</small></div></div>
        <div class="me-form">
          <div class="me-field"><label for="me-form-status">Estado de revisión</label><select id="me-form-status"><option value="pending">Pendiente</option><option value="edited">Contorno corregido</option><option value="added">Copa añadida</option><option value="split">Fusión por verificar</option><option value="rejected">Rechazada</option><option value="accepted">Aceptada (histórica)</option><option value="superseded">Padre sustituido</option></select></div>
          <div class="me-form-two"><div class="me-field"><label for="me-form-species">Especie estimada</label><select id="me-form-species"><option value="ND">No determinada</option><option value="PL">Pinus lawsonii</option><option value="QR">Quercus rugosa</option><option value="O">Otra</option></select></div><div class="me-field"><label for="me-form-visibility">Visibilidad</label><select id="me-form-visibility"><option value="ND">Sin evaluar</option><option value="F">Fácil</option><option value="M">Moderada</option><option value="D">Difícil</option><option value="MD">Muy difícil</option></select></div></div>
          <div class="me-field"><label for="me-form-confidence">Confianza en contorno</label><select id="me-form-confidence"><option value="ND">No determinada</option><option value="alta">Alta</option><option value="media">Media</option><option value="baja">Baja</option></select></div>
          <div class="me-field"><label for="me-form-tree">Identificador declarado en campo</label><input id="me-form-tree" maxlength="80" placeholder="Ej. E10055, MAN-0041"><small>No implica correspondencia verificada con el árbol medido.</small></div>
          <div class="me-field"><label for="me-form-note">Observaciones e incertidumbre</label><textarea id="me-form-note" rows="3" maxlength="1000" placeholder="Describe las sombras, solapamientos o decisiones... "></textarea></div>
          <div class="me-field"><label for="me-form-reason">Motivo del guardado <em>obligatorio</em></label><textarea id="me-form-reason" rows="2" maxlength="1000" placeholder="Qué cambió y por qué (mínimo 8 caracteres)"></textarea></div>
          <div class="me-form-actions"><button id="me-save" class="me-btn me-btn-primary" type="button" disabled>Guardar esta copa</button><button id="me-discard" class="me-btn me-btn-secondary" type="button" disabled>Descartar</button></div>
        </div>
        <button id="me-delete-crown" class="me-brush-reject me-delete-action" type="button" disabled>✕ Eliminar copa seleccionada</button>
        <p class="me-brush-warning">Elimina la copa de la vista activa con guardado inmediato y motivo obligatorio. Su geometría original y el historial permanecen disponibles.</p>
        <!-- SIGMAD V0.12.8 — dictamen visual independiente y versionado. -->
        <section id="me-geometry-review" class="me-gr-panel" aria-label="Revisión geométrica científica">
          <div class="me-gr-head"><div><span class="me-kicker">SIGMAD / DICTAMEN DE GEOMETRÍA</span><h3>Revisión científica controlada</h3></div><span id="me-gr-state" class="me-gr-status">Sin dictamen</span></div>
          <p class="me-gr-intro">Valida <strong>solo la geometría visible</strong> de esta versión. No verifica especie mediante campo ni autoriza su uso en entrenamiento.</p>
          <div class="me-gr-details" id="me-gr-details">Selecciona una copa guardada para consultar su dictamen.</div>
          <label class="me-gr-label" for="me-gr-evidence">Evidencia utilizada</label>
          <select id="me-gr-evidence" class="me-gr-input"><option value="ortomosaico_hd">Inspección visual del ortomosaico HD</option><option value="fotografia_campo">Fotografía de campo consultada</option><option value="cotejo_campo">Cotejo de campo documentado</option><option value="otra">Otra evidencia documentada</option></select>
          <label class="me-gr-label" for="me-gr-reason">Justificación, limitaciones e incertidumbre</label>
          <textarea id="me-gr-reason" class="me-gr-input" rows="3" maxlength="1000" placeholder="Explica por qué el contorno corresponde a una copa y qué limitaciones hay (mínimo 20 caracteres)."></textarea>
          <div class="me-gr-actions"><button id="me-gr-approve" type="button" class="me-gr-approve" disabled>✓ Aprobar geometría</button><button id="me-gr-revoke" type="button" class="me-gr-revoke" disabled>Revocar dictamen</button></div>
          <p class="me-gr-info" id="me-gr-message" role="status">El dictamen depende de la revisión guardada; cualquier cambio posterior lo deja desactualizado.</p>
          <details class="me-gr-history"><summary>Historial de dictámenes</summary><div id="me-gr-history">Sin eventos registrados.</div></details>
          <div class="me-gr-exports"><a id="me-gr-export-csv" href="#">Exportar bitácora CSV</a><a id="me-gr-export-geojson" href="#">Descargar geometrías revisadas</a></div>
          <small class="me-gr-disclaimer">Los archivos exportados están marcados como NO aprobados para entrenamiento. Identidad de campo y elegibilidad del dataset requieren verificación adicional.</small>
        </section>
        <!-- SIGMAD V0.12.8: auditoría campo–UAV. Solo lectura, sin certificación automática. -->
        <section id="me-fd-panel" class="me-fd-panel" aria-label="Vinculación científica de campo y copa UAV">
          <div class="me-fd-head"><div><span class="me-kicker">SIGMAD / CORRESPONDENCIAS</span><h3>Campo ↔ copa UAV</h3></div><span id="me-fd-state" class="me-fd-state" data-kind="neutral">Sin evaluar</span></div>
          <p class="me-fd-intro">Consulta enlaces <strong>confirmados en SIGMAD Campo</strong> para la misma misión y análisis. Nunca genera coincidencias por proximidad, ID declarado ni GPS.</p>
          <div class="me-fd-metrics">
            <div><strong id="me-fd-approved">—</strong><span>Geometrías vigentes</span></div>
            <div><strong id="me-fd-linked">—</strong><span>Enlaces confirmados</span></div>
            <div><strong id="me-fd-ready">—</strong><span>Candidatos completos</span></div>
          </div>
          <div id="me-fd-details" class="me-fd-details">Selecciona una copa para comprobar si existe una correspondencia documentada.</div>
          <div id="me-fd-blockers" class="me-fd-blockers" hidden></div>
          <div id="me-fd-warnings" class="me-fd-warnings" hidden></div>
          <div class="me-fd-actions"><button id="me-fd-refresh" type="button">↻ Reevaluar vínculos</button><a id="me-fd-field-links" href="#" target="_blank" rel="noopener" hidden>↗ Revisar vínculos en Campo</a></div>
          <div class="me-fd-exports"><a id="me-fd-export-csv" href="#">↓ Matriz de auditoría CSV</a><a id="me-fd-export-geojson" href="#">↓ GeoJSON de candidatos</a></div>
          <small class="me-fd-note"><strong>No aprobado para entrenamiento.</strong> El archivo reúne candidatos para evaluación; falta control de incertidumbre, reconciliación de identidad independiente y partición espacial por parcela/sector sin fugas.</small>
          <p id="me-fd-message" class="me-fd-message" role="status">La elegibilidad se recalcula desde los datos actuales de Campo y las versiones del maestro.</p>
        </section>
        <!-- SIGMAD V0.13.1: matriz biométrica exploratoria; NUNCA habilita entrenamiento. -->
        <section id="me-sd-panel" class="me-sd-panel" aria-label="Matriz científica de máscaras y campo">
          <div class="me-sd-head"><div><span class="me-kicker">SIGMAD / DATASET CIENTÍFICO</span><h3>Matriz biométrica V0.13.1</h3></div><span id="me-sd-status" class="me-sd-chip" data-kind="idle">Sin consulta</span></div>
          <p class="me-sd-intro">Coteja la <strong>versión aprobada de una copa</strong> con el individuo de campo previamente vinculado. No deduce correspondencias y no autoriza ningún ejemplo para entrenamiento.</p>
          <div class="me-sd-numbers">
            <div><strong id="me-sd-versioned">—</strong><span>Versionadas</span></div>
            <div><strong id="me-sd-docs">—</strong><span>Candidatas</span></div>
            <div><strong id="me-sd-preselected">—</strong><span>Preselección</span></div>
          </div>
          <div id="me-sd-selected" class="me-sd-selected">Selecciona una copa para ver métricas y criterios de exclusión.</div>
          <div id="me-sd-reasons" class="me-sd-reasons" hidden></div>
          <p class="me-sd-caution"><strong>Interpretación:</strong> área y perímetro UAV aproximados mediante plano tangente WGS84; área de campo aproximada como elipse de radios N/S/E/O. La diferencia es exploratoria, no un error de segmentación ni un intervalo de confianza.</p>
          <div class="me-sd-actions"><button id="me-sd-refresh" type="button">↻ Recalcular matriz</button><a id="me-sd-csv" href="#">↓ CSV científico</a><a id="me-sd-manifest" href="#">↓ Manifiesto JSON</a></div>
          <p id="me-sd-message" class="me-sd-message" role="status">Solo se incluyen en la evaluación las anotaciones que tienen versiones guardadas. Los 547 contornos iniciales no se consideran aprobados por defecto.</p>
          <small class="me-sd-warning">PRESELECCIÓN ≠ VERDAD DE CAMPO CERTIFICADA. Sin asignación train/val/test. Las parcelas se proponen como grupos independientes, pendientes de protocolo de partición espacial.</small>
        </section>
        <div class="me-history-head"><h3>Historial de esta copa</h3><button id="me-refresh-history" type="button">Actualizar</button></div><div id="me-history" class="me-history"><p class="me-muted">Sin cambios maestros previos.</p></div>
        <div class="me-science-alert"><strong>Control científico</strong><p>Editar una máscara no equivale a aprobarla. Los estados split requieren reconciliación padre–hijo y las etiquetas de campo deben verificarse.</p></div>
      </div>
    </aside>
    <div class="me-resize-handle me-resize-left" id="me-resize-left" role="separator" tabindex="0" aria-orientation="vertical" aria-label="Ajustar anchura del explorador" title="Arrastra para redimensionar · doble clic para restablecer"></div>
    <div class="me-resize-handle me-resize-right" id="me-resize-right" role="separator" tabindex="0" aria-orientation="vertical" aria-label="Ajustar anchura del inspector" title="Arrastra para redimensionar · doble clic para restablecer"></div>
  </div>
  <dialog id="me-delete-dialog" class="me-delete-dialog" aria-labelledby="me-delete-title">
    <div class="me-delete-heading"><span class="me-delete-mark">✕</span><div><span class="me-kicker">OPERACIÓN AUDITADA</span><h2 id="me-delete-title">Eliminar copa del inventario activo</h2></div></div>
    <p>La copa <strong id="me-delete-identity">—</strong> se marcará como <strong>Rechazada</strong>, dejará de mostrarse en el mapa y la lista activa y se registrará una nueva versión.</p>
    <p><strong>No se borra su geometría original.</strong> Puedes consultar el filtro «Rechazadas» y restaurar una versión anterior desde el historial.</p>
    <label for="me-delete-reason" class="me-delete-label">Motivo técnico del rechazo (mínimo 8 caracteres)</label>
    <textarea id="me-delete-reason" rows="3" maxlength="1000" placeholder="Ej. Detección sobre sombra, no corresponde a una copa individual..."></textarea>
    <p id="me-delete-feedback" class="me-delete-feedback" role="status"></p>
    <div class="me-delete-buttons"><button id="me-delete-cancel" type="button">Cancelar</button><button id="me-delete-confirm" type="button" class="me-delete-danger">Confirmar eliminación</button></div>
  </dialog>
  <dialog id="me-layout-help-dialog" class="me-layout-dialog" aria-labelledby="me-layout-help-title">
    <div class="me-dialog-head"><div><span class="me-kicker">ESPACIO DE TRABAJO</span><h2 id="me-layout-help-title">Atajos del laboratorio</h2></div><button type="button" id="me-layout-help-close" class="me-dialog-close" aria-label="Cerrar ayuda">✕</button></div>
    <div class="me-shortcut-list"><div><span>Mapa grande</span><kbd>Alt</kbd> + <kbd>M</kbd></div><div><span>Pantalla completa</span><kbd>Alt</kbd> + <kbd>F</kbd></div><div><span>Explorador</span><kbd>Alt</kbd> + <kbd>1</kbd></div><div><span>Inspector</span><kbd>Alt</kbd> + <kbd>2</kbd></div><div><span>Buscar copa</span><kbd>Alt</kbd> + <kbd>B</kbd></div><div><span>Regresar a selección</span><kbd>Esc</kbd></div><div><span>Mover mapa sin salir del pincel</span><kbd>H</kbd> o <kbd>Espacio</kbd> + arrastrar</div></div>
    <p>Arrastra las divisiones laterales para ampliar el mapa. Haz doble clic en una división para recuperar su tamaño estándar.</p>
    <button type="button" id="me-layout-reset" class="me-btn me-btn-secondary">Restablecer distribución</button>
  </dialog>
  <footer class="me-footer"><span>Laboratorio maestro de anotación · <strong>Pinus lawsonii</strong> / <i>Quercus rugosa</i> acompañante</span><span id="me-save-state">Sin cambios pendientes</span><span>Entrenamiento: NO APROBADO AUTOMÁTICAMENTE</span></footer>
</div>
<script>window.SIGMAD_MASTER_EDITOR_CONFIG = @json($config);</script>
<script src="{{ asset('sigmad-campo-assets/vendor/proj4.js') }}" defer></script>
<script src="{{ asset('sigmad-campo-assets/vendor/ol.js') }}" defer></script>
<script src="{{ asset('sigmad-master-editor-assets/master-split-core.js') }}?v=0125a" defer></script>
<script src="{{ asset('sigmad-master-editor-assets/master-quality-core.js') }}?v=0126qa1" defer></script>
<script src="{{ asset('sigmad-master-editor-assets/master-workspace-ux.js') }}?v=0128ux3" defer></script>
<script src="{{ asset('sigmad-master-editor-assets/master-safety-core.js') }}?v=0129" defer></script>
<script src="{{ asset('sigmad-master-editor-assets/master-sectors-core.js') }}?v=0130" defer></script>
<script src="{{ asset('sigmad-master-editor-assets/master-editor.js') }}?v=0130" defer></script>
<script src="{{ asset('sigmad-master-editor-assets/master-editor-studio.js') }}?v=0123" defer></script>
<script src="{{ asset('sigmad-master-editor-assets/master-brush.js') }}?v=0128ux3" defer></script>
<script src="{{ asset('sigmad-master-editor-assets/master-split.js') }}?v=0128ux3" defer></script>
<script src="{{ asset('sigmad-master-editor-assets/master-quality.js') }}?v=0128ux3" defer></script>
<script src="{{ asset('sigmad-master-editor-assets/master-geometry-review.js') }}?v=0128ux3" defer></script>
<script src="{{ asset('sigmad-master-editor-assets/master-field-dataset.js') }}?v=0128a" defer></script>
<script src="{{ asset('sigmad-master-editor-assets/master-safety.js') }}?v=0129" defer></script>
<script src="{{ asset('sigmad-master-editor-assets/master-sectors.js') }}?v=0130" defer></script>
<script src="{{ asset('sigmad-master-editor-assets/master-scientific-dataset.js') }}?v=0131" defer></script>
<script src="{{ asset('sigmad-master-editor-assets/master-premium.js') }}?v=0133manual1" defer></script>
<script src="{{ asset('sigmad-master-editor-assets/master-export.js') }}?v=0135" defer></script>
<script src="{{ asset('sigmad-master-editor-assets/master-dataset-quality.js') }}?v=0136" defer></script>
<script src="{{ asset('sigmad-master-editor-assets/master-coverage.js') }}?v=0137" defer></script>
@endsection
