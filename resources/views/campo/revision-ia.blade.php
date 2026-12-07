@extends('layouts.uav')
@section('title', 'SIGMAD · Smart Annotation Studio')
@push('styles')
<link rel="stylesheet" href="{{ asset('sigmad-campo-assets/vendor/ol.css') }}">
<link rel="stylesheet" href="{{ asset('sigmad-revision-assets/revision-ia.css') }}?v=0114">
<link rel="stylesheet" href="{{ asset('sigmad-revision-assets/sam-interactive.css') }}?v=010c">
<link rel="stylesheet" href="{{ asset('sigmad-revision-assets/sectors-manager.css') }}?v=0112">
<link rel="stylesheet" href="{{ asset('sigmad-revision-assets/field-priority-v0115.css') }}?v=0115a">
@endpush
@section('content')
<main id="review-app" class="rv-wrap">
  <div class="rv-header">
    <div>
      <p class="rv-eyebrow">SIGMAD / LABORATORIO FORESTAL</p>
      <h1>Editor de copas forestales</h1>
      <p class="rv-muted">Selecciona una copa, corrige su contorno y guarda la revisión</p>
    </div>
    <div class="rv-header-right"><span class="rv-pill">SIGMAD V0.11.5 · Campo + UAV</span><a href="{{ url('/campo') }}" class="rv-link">Volver a Campo</a></div>
  </div>

  <div class="rv-topbar">
    <label class="rv-field rv-grow"><span>Conjunto de anotaciones a revisar</span>
      <select id="rv-mission" aria-label="Seleccionar misión"><option value="">Elige una misión…</option></select>
    </label>
    <button type="button" id="rv-load" class="rv-primary">Abrir área de trabajo</button>
    <div class="rv-meta"><span id="rv-version">Sin revisión</span><small id="rv-dirty">Sin cambios</small></div>
  </div>
  <div id="rv-alert" class="rv-alert" role="status" aria-live="polite">Selecciona un conjunto de anotaciones. El mapa HD maestro se carga por análisis, independientemente de las misiones de campo.</div>

  <div class="rv-overview" aria-label="Estado del laboratorio">
    <div class="rv-overview-intro"><span class="rv-overview-icon">✦</span><div><b>Laboratorio geoespacial de precisión</b><span>Verifica, corrige y documenta cada copa con su evidencia original.</span></div></div>
    <div class="rv-overview-stat"><strong id="rv-top-total">—</strong><span>Copas revisables</span></div>
    <div class="rv-overview-stat"><strong id="rv-top-manual">—</strong><span>Marcas de campo</span></div>
    <div class="rv-overview-stat"><strong id="rv-top-validated">—</strong><span>Aceptadas/corregidas</span></div>
  </div>
  <div class="rv-layout">
    <section class="rv-canvas-card" id="rv-canvas-card" aria-label="Editor cartográfico">
      <div class="rv-workspace-head">
        <div><span class="rv-section-eyebrow">MAPA INTERACTIVO</span><h2>Ortomosaico maestro HD</h2></div>
        <div class="rv-map-status" id="rv-map-quality" data-quality="waiting">● Selecciona un conjunto</div>
      </div>
      <details class="rv-tools rv-simple-tools rv-tools-fold" id="rv-tools-fold">
        <summary class="rv-tools-summary">Herramientas y opciones avanzadas <span>Pincel, contornos, dibujo y capas</span></summary>
        <div class="rv-workflow-step">
          <span class="rv-step-number">1</span>
          <div class="rv-step-description"><strong>Elige una copa</strong><small>Haz clic dentro de un contorno turquesa. Después selecciona cómo quieres corregirlo.</small></div>
          <span class="rv-selection-state" data-ready="no" id="rv-selection-state">Sin copa seleccionada</span>
        </div>
        <div class="rv-brush-workbench" role="group" aria-label="Editor visual de máscaras">
          <div class="rv-brush-heading"><div class="rv-step-description"><span class="rv-step-number">2</span><div><strong>Corrige con un pincel</strong><small>Trabaja sobre la copa seleccionada. Sin GPU ni alterar la IA original.</small></div></div><span class="rv-brush-chip">HD · LOCAL</span></div>
          <div class="rv-brush-controls rv-brush-primary">
            <button id="rv-brush-add" type="button" class="rv-brush-add" title="Añadir parte faltante a la copa" disabled>＋ Agregar</button>
            <button id="rv-brush-erase" type="button" class="rv-brush-erase" title="Borrar directamente una pequeña zona" disabled>− Borrar directo</button>
            <button id="rv-brush-mark" type="button" class="rv-brush-mark" title="Marcar en rojo una zona sin borrarla todavía" disabled>▧ Marcar para borrar</button>
            <button id="rv-brush-exit" type="button" disabled>↖ Terminar pincel</button>
            <label class="rv-brush-size" for="rv-brush-size">Tamaño <input id="rv-brush-size" type="range" min="3" max="45" value="12" step="1" disabled><output id="rv-brush-size-value">12 px</output></label>
          </div>
          <div class="rv-mark-actions">
            <span id="rv-mark-count" class="rv-mark-count">Sin zona marcada</span>
            <button id="rv-delete-mark" type="button" class="rv-delete-mark" disabled>Eliminar zona marcada</button>
            <button id="rv-clear-mark" type="button" disabled>Cancelar marca</button>
          </div>
          <p id="rv-brush-status" class="rv-brush-status" role="status" aria-live="polite">Selecciona una copa en el mapa para empezar.</p>
        </div>
        <div class="rv-simple-utilities">
          <div class="rv-tool-row"><button id="rv-undo" type="button" disabled>↶ Deshacer</button><button id="rv-redo" type="button" disabled>↷ Rehacer</button><span id="rv-mode">Modo: seleccionar</span></div>
        </div>
        <details class="rv-advanced">
          <summary>Herramientas adicionales <span>Dividir, dibujar copas, etiquetas y capas</span></summary>
          <div class="rv-tool-row">
            <button id="rv-accept" type="button" disabled>✓ Aceptar contorno</button>
            <button id="rv-edit" type="button" disabled>✎ Mover vértices</button>
            <button id="rv-split" type="button" disabled>⑂ Dividir</button>
            <button id="rv-add" type="button" disabled>＋ Nueva copa</button>
            <button id="rv-reject" type="button" disabled>✕ Descartar copa completa</button>
            <button id="rv-restore" type="button" disabled>↺ Restaurar</button>
          </div>
          <div class="rv-tool-row rv-tool-secondary">
            <label><input id="rv-show-original" type="checkbox"> Mostrar predicción IA original</label>
            <label><input id="rv-show-manual" type="checkbox" checked> Mostrar marcas MAN</label>
            <button id="rv-finish-draw" type="button" hidden>Terminar dibujo</button>
            <button id="rv-cancel-draw" type="button" hidden>Cancelar dibujo</button>
          </div>
        </details>
      </details>
      <details id="rv-sam-fold" class="rv-sam-fold">
        <summary>✦ SAM 2.1 · Asistente inteligente <span>Mostrar controles de Colab</span></summary>
        <div id="rv-sam-mount"></div>
      </details>
      <div class="rv-map-shell" id="rv-map-shell">
        <div id="rv-map" class="rv-map" aria-label="Ortomosaico maestro, predicciones y copas corregidas"></div>
        <canvas id="rv-brush-overlay" class="rv-brush-overlay" aria-label="Pincel geoespacial para modificar la copa seleccionada"></canvas>
        <nav id="rv-quick-dock" class="rv-quick-dock" aria-label="Herramientas rápidas de copas">
          <div class="rv-quick-top"><strong>Corregir copas</strong><span id="rv-quick-selected">Selecciona una copa</span></div>
          <div class="rv-quick-actions" role="group" aria-label="Herramientas de edición">
            <button id="rv-quick-select" type="button" title="Navegar sin pintar (N)" aria-label="Navegar por el mapa">↖ <span>Mover</span></button>
            <button id="rv-quick-add" type="button" title="Agregar área a la copa seleccionada (A)" disabled>＋ <span>Agregar</span></button>
            <button id="rv-quick-erase" type="button" title="Borrar parte de la copa (B)" disabled>− <span>Borrar</span></button>
            <button id="rv-quick-mark" type="button" title="Marcar zona para borrarla (M)" disabled>▧ <span>Marcar</span></button>
            <button id="rv-quick-undo" type="button" title="Deshacer Ctrl+Z" disabled>↶ <span>Deshacer</span></button>
            <button id="rv-quick-redo" type="button" title="Rehacer Ctrl+Y" disabled>↷ <span>Rehacer</span></button>
          </div>
          <div class="rv-quick-bottom">
            <label class="rv-quick-size" for="rv-quick-brush-size">Pincel <input id="rv-quick-brush-size" type="range" min="3" max="45" step="1" value="12" disabled><output id="rv-quick-size-output">12 px</output></label>
            <button id="rv-quick-sam" type="button" title="Refinar copa seleccionada con SAM">✦ SAM</button>
            <button id="rv-quick-sam-new" type="button" title="Crear una máscara para un árbol omitido con SAM" disabled>✦ Nueva IA</button>
            <button id="rv-quick-labels" type="button" title="Editar atributos de la copa seleccionada" disabled>✎ Etiquetas</button>
            <button id="rv-quick-sectors" type="button" title="Mostrar inspección por sectores">▦ Sectores</button>
            <button id="fp-toggle" type="button" title="Mostrar árboles prioritarios sobre el mapa" aria-pressed="false">◎ Campo</button>
            <button id="rv-quick-save" type="button" class="rv-quick-save" disabled>Guardar avance</button>
          </div>
          <p id="rv-quick-progress" class="rv-quick-progress" data-state="idle" role="status" aria-live="polite">Abre una misión para comenzar.</p>
          <p class="rv-quick-help">Rueda: zoom · Espacio + arrastrar: mover · Botón central: mover</p>
        </nav>
        <div class="rv-floating-tools" aria-label="Navegación del mapa">
          <button id="rv-fullscreen-toggle" type="button" title="Ampliar el editor a pantalla completa (F)" aria-pressed="false">⛶ <span>Pantalla completa</span></button>
          <button id="rv-fit-all" type="button" title="Ver área completa" disabled>⛶ <span>Área completa</span></button>
          <button id="rv-focus" type="button" title="Enfocar la copa seleccionada" disabled>◎ <span>Enfocar copa</span></button>
          <button id="rv-zoom-in" type="button" title="Acercar" disabled>＋ <span>Acercar</span></button>
          <button id="rv-zoom-out" type="button" title="Alejar" disabled>− <span>Alejar</span></button>
          <button id="rv-zoom-detail" type="button" title="Ampliar hasta inspeccionar píxeles nativos" disabled>⌕ <span>Zoom de detalle</span></button>
        </div>
        <div id="rv-context-menu" class="rv-context-menu" role="menu" aria-label="Acciones de anotación" hidden>
          <strong id="rv-context-title">Acciones del mapa</strong>
          <button type="button" data-action="labels" role="menuitem">✎ Editar etiquetas</button>
          <button type="button" data-action="brush" role="menuitem">＋ Corregir con pincel</button>
          <button type="button" data-action="refine" role="menuitem">✦ Refinar con SAM</button>
          <button type="button" data-action="reject" role="menuitem">✕ Descartar predicción</button>
          <button type="button" data-action="restore" role="menuitem">↺ Restaurar máscara</button>
          <button type="button" data-action="remove" role="menuitem">🗑 Eliminar máscara nueva sin guardar</button>
          <button type="button" data-action="new-sam" role="menuitem">✦ Nueva copa con SAM</button>
          <button type="button" data-action="manual" role="menuitem">＋ Dibujar copa manualmente</button>
          <button type="button" data-action="show-rejected" role="menuitem">◉ Mostrar / ocultar descartadas</button>
        </div>
        <section id="rv-map-labels" class="rv-map-labels" aria-label="Etiquetas de copa" hidden>
          <div class="rv-map-labels-head"><strong>Etiquetar copa</strong><button type="button" id="rv-map-labels-close" title="Cerrar etiquetas" aria-label="Cerrar etiquetas">✕</button></div>
          <p id="rv-map-labels-id" class="rv-mini-muted">Sin selección</p>
          <div class="rv-map-labels-two">
            <label>Especie <select id="rv-map-label-species"><option value="ND">No determinada</option><option value="PL">Pinus lawsonii</option><option value="QR">Quercus rugosa</option><option value="O">Otra</option></select></label>
            <label>Visibilidad <select id="rv-map-label-visibility"><option value="ND">Sin evaluar</option><option value="F">Fácil</option><option value="M">Moderada</option><option value="D">Difícil</option><option value="MD">Muy difícil / suprimido</option></select></label>
          </div>
          <label>Confianza del contorno <select id="rv-map-label-confidence"><option value="ND">Sin evaluar</option><option value="alta">Alta</option><option value="media">Media</option><option value="baja">Baja</option></select></label>
          <label>Tree ID de campo <input id="rv-map-label-tree" maxlength="80" placeholder="Ej. P04-025-A"></label>
          <label>Observaciones / incertidumbre <textarea id="rv-map-label-note" maxlength="1000" rows="3" placeholder="Justificación y dudas de delimitación…"></textarea></label>
          <button type="button" id="rv-map-label-apply" class="rv-map-label-apply">Aplicar etiquetas a borrador</button>
          <p class="rv-mini-muted">Después pulsa «Guardar avance». Etiquetar no aprueba la copa.</p>
        </section>
        <button type="button" id="rv-toggle-rejected" class="rv-toggle-rejected" title="Mostrar u ocultar predicciones descartadas" aria-pressed="true">Descartadas visibles</button>
        <div class="rv-map-corner"><span id="rv-zoom-warning" class="rv-zoom-warning" hidden>Ampliación digital · no añade detalle</span><span id="rv-map-scale">Escala: —</span><span id="rv-map-position">UTM: —</span></div>
      </div>
      <div class="rv-map-footer">
        <span><i class="rv-dot original"></i> IA original</span>
        <span><i class="rv-dot pending"></i> Pendiente</span>
        <span><i class="rv-dot accepted"></i> Aceptada</span>
        <span><i class="rv-dot new"></i> Añadida / dividida</span>
        <span><i class="rv-dot rejected"></i> Rechazada</span>
      </div>
    </section>

    <aside class="rv-side">
      {{-- V0.11.5 · Prioridad de campo. Sólo lectura, sin medidas dasométricas visibles. --}}
      <details class="rv-side-fold" id="fp-panel" open>
        <summary>◎ Árboles de campo prioritarios <span>Una sola capa maestra · sin DAP ni altura</span></summary>
        <section class="rv-panel fp-panel" aria-label="Prioridad de revisión campo UAV">
          <p id="fp-status" class="fp-status" role="status" aria-live="polite">Abre una misión para consultar registros vinculables.</p>
          <div id="fp-summary" class="fp-summary" aria-label="Indicadores de correspondencia">
            <span><strong id="fp-total">—</strong>Registros</span>
            <span><strong id="fp-candidates">—</strong>Candidatos</span>
            <span><strong id="fp-confirmed">—</strong>Confirmados</span>
            <span><strong id="fp-pending">—</strong>Otros / pendientes</span>
          </div>
          <label class="rv-field"><span>Buscar árbol, candidato o UUID</span>
            <input id="fp-search" type="search" maxlength="120" placeholder="Tree ID · OBJ_..." autocomplete="off">
          </label>
          <div class="fp-filters">
            <label class="rv-field"><span>Brigada</span><select id="fp-brigade"><option value="">Todas las brigadas</option></select></label>
            <label class="rv-field"><span>Correspondencia</span><select id="fp-match">
              <option value="">Todos los estados</option><option value="candidata">Candidata</option>
              <option value="confirmada">Confirmada</option><option value="dudosa">Dudosa</option>
              <option value="conflicto">Conflicto</option><option value="sin_vinculo">Sin vínculo</option>
              <option value="otros">Otras incidencias</option></select></label>
            <label class="rv-field"><span>Especie de campo</span><select id="fp-species">
              <option value="">Todas las especies</option><option value="PL">Pinus lawsonii</option>
              <option value="QR">Quercus rugosa</option><option value="O">Otras</option>
              <option value="ND">Sin determinar</option></select></label>
          </div>
          <label class="fp-toggle"><input type="checkbox" id="fp-only-map">
            Mostrar en el mapa solo copas de esta lista filtrada</label>
          <div class="fp-navigation"><button id="fp-prev" type="button" disabled>← Anterior</button>
            <span id="fp-current">0 / 0</span><button id="fp-next" type="button" disabled>Siguiente →</button>
            <button id="fp-refresh" type="button">Actualizar</button></div>
          <div id="fp-list" class="fp-list" aria-label="Árboles prioritarios"></div>
          <p class="fp-help">La coincidencia por ID es candidata, nunca aprobación. Las mediciones de DAP, altura, radios y volumen no se cargan en esta vista. Los filtros solo modifican la visualización.</p>
        </section>
      </details>
      {{-- V0.11.2 · Inspección por sector, separada de revisión y aprobación. --}}
      <details class="rv-side-fold" id="rv-sectors-fold"><summary>▦ Inspección por sectores <span>Revisar zonas y aprobar copas</span></summary>
      <section class="rv-panel sv-panel" id="sv-panel" aria-label="Gestor de sectores forestales">
        <div class="sv-head"><div><h2>Inspección por sectores</h2><p>Cuadrícula UTM de 25 m. Mantiene intactas las máscaras y SAM.</p></div><button type="button" id="sv-reload">Actualizar</button></div>
        <p id="sv-counter" class="sv-mini">Abre una misión para ver los sectores.</p>
        <label class="rv-field"><span>Sector de inspección</span><select id="sv-select"><option value="">Selecciona un sector…</option></select></label>
        <div class="sv-row"><label class="sv-check"><input type="checkbox" id="sv-show-grid" checked> Mostrar cuadrícula sobre el mapa</label></div>
        <p id="sv-status" class="sv-mini">Elige un sector</p>
        <div class="sv-actions"><button id="sv-start" type="button" disabled>Iniciar revisión</button><button id="sv-reopen" type="button" disabled>Reabrir</button></div>
        <details><summary>Declarar sector inspeccionado</summary>
          <p class="sv-mini">Confirma únicamente el trabajo que realmente realizaste en este sector.</p>
          <label class="sv-check"><input type="checkbox" id="sv-check-crowns"> Revisé las copas registradas en este sector.</label>
          <label class="sv-check"><input type="checkbox" id="sv-check-omissions"> Busqué árboles visibles omitidos por la IA.</label>
          <label class="sv-check"><input type="checkbox" id="sv-check-conflicts"> Inspeccioné solapamientos y contornos dudosos.</label>
          <label class="sv-check"><input type="checkbox" id="sv-check-uncertainty"> Documenté las incertidumbres y limitaciones.</label>
          <label class="rv-field"><span>Procedimiento y hallazgos</span><textarea id="sv-note" maxlength="1000" placeholder="Qué revisaste, copas omitidas o casos pendientes…"></textarea></label>
          <button id="sv-inspect" class="rv-outlined rv-wide" type="button" disabled>Registrar inspección</button>
        </details>
        <hr class="sv-separator">
        <div class="sv-head"><div><h2>Aprobación de copa</h2><p id="sv-selected-id">Selecciona una copa en el mapa</p></div></div>
        <p class="sv-mini"><span id="sv-approval-state">Sin selección</span> · <span id="sv-approval-total">0</span> aprobaciones vigentes en la revisión.</p>
        <details><summary>Controles científicos de la copa</summary>
          <label class="sv-check"><input type="checkbox" id="sv-geometry"> Verifiqué la geometría en el ortomosaico.</label>
          <label class="sv-check"><input type="checkbox" id="sv-species"> Verifiqué la etiqueta de especie.</label>
          <label class="sv-check"><input type="checkbox" id="sv-visibility"> Clasifiqué la visibilidad real de la copa.</label>
          <label class="sv-check"><input type="checkbox" id="sv-boundary"> Revisé incertidumbre y calidad del contorno.</label>
          <label class="rv-field"><span>Justificación de aprobación / revocación</span><textarea id="sv-approval-note" maxlength="1000" placeholder="Evidencia usada y limitaciones encontradas…"></textarea></label>
          <div class="sv-actions"><button type="button" id="sv-approve" disabled>Aprobar copa</button><button type="button" id="sv-revoke" disabled>Revocar</button></div>
        </details>
        <p id="sv-save-warning" class="sv-warn">Las aprobaciones requieren una revisión guardada.</p>
        <p id="sv-message" role="status" aria-live="polite">Abre una misión para inspeccionar sectores.</p>
      </section>
      </details>
      <details class="rv-side-fold"><summary>◎ Buscar marca de campo <span>Navegación MAN</span></summary>
      <section class="rv-panel rv-navigation-panel">
        <div class="rv-panel-title"><h2>Buscar objetivo</h2><span>Localización rápida</span></div>
        <label class="rv-field"><span>Marca manual a inspeccionar</span><select id="rv-jump-man" disabled><option value="">Seleccionar marca MAN…</option></select></label>
        <p class="rv-hint">Selecciona una marca para centrar el mapa en su ubicación. Una marca MAN todavía no confirma un árbol omitido.</p>
      </section>
      </details>
      <section class="rv-panel">
        <div class="rv-panel-title"><h2>Copa seleccionada</h2><span id="rv-selected">Ninguna seleccionada</span></div>
        <details class="rv-attrs-details"><summary>Etiquetas, especie y atributos <span>Opcional</span></summary>
        <div class="rv-fields">
          <label class="rv-field"><span>Estado de revisión</span><select id="rv-status" disabled>
            <option value="pending">Pendiente</option><option value="accepted">IA correcta · aceptada</option>
            <option value="edited">Contorno corregido</option><option value="split">Parte de una fusión</option>
            <option value="added">Copa nueva / omitida</option><option value="superseded">Máscara fusionada (sustituida)</option>
            <option value="rejected">Predicción descartada</option>
          </select></label>
          <div class="rv-two">
            <label class="rv-field"><span>Especie probable</span><select id="rv-species" disabled>
              <option value="PL">Pinus lawsonii</option><option value="QR">Quercus rugosa</option>
              <option value="O">Otra</option><option value="ND">No determinada</option>
            </select></label>
            <label class="rv-field"><span>Visibilidad</span><select id="rv-visibility" disabled>
              <option value="ND">Sin evaluar</option><option value="F">Fácil</option>
              <option value="M">Moderada</option><option value="D">Difícil</option><option value="MD">Muy difícil</option>
            </select></label>
          </div>
          <label class="rv-field"><span>Confianza en el contorno</span><select id="rv-confidence" disabled>
            <option value="ND">Sin evaluar</option><option value="alta">Alta</option>
            <option value="media">Media</option><option value="baja">Baja</option>
          </select></label>
          <label class="rv-field"><span>Máscara IA de origen</span><input id="rv-origin" disabled placeholder="OBJ_... o sin predicción"></label>
          <label class="rv-field"><span>Vincular marca manual (opcional)</span><select id="rv-manual" disabled><option value="">Sin vínculo MAN</option></select></label>
          <label class="rv-field"><span>Tree ID de campo (opcional)</span><input id="rv-tree" maxlength="80" placeholder="Ej. P04-025-A" disabled></label>
          <label class="rv-field"><span>Observaciones / incertidumbre</span><textarea id="rv-note" rows="3" maxlength="1000" placeholder="Motivo de corrección, límites dudosos…" disabled></textarea></label>
          <button id="rv-apply-attrs" type="button" class="rv-primary" disabled>Aplicar etiquetas</button>
        </div></details>
        <p class="rv-brush-metrics" id="rv-brush-metrics">Selecciona una copa para editar su máscara.</p>
        <p class="rv-hint">Las marcas MAN son indicios precampo. No equivalen automáticamente a falsos negativos. Un árbol oculto no debe recibir una máscara inventada.</p>
      </section>

      <section class="rv-panel">
        <div class="rv-panel-title"><h2>Guardar y continuar después</h2></div>
        <div class="rv-kpis">
          <div><strong id="rv-kpi-total">—</strong><span>Copas V2</span></div>
          <div><strong id="rv-kpi-pending">—</strong><span>Pendientes</span></div>
          <div><strong id="rv-kpi-rejected">—</strong><span>Descartadas</span></div>
          <div><strong id="rv-kpi-new">—</strong><span>Añadidas / divididas</span></div>
        </div>
        <label class="rv-field"><span>Motivo obligatorio del guardado</span>
          <textarea id="rv-reason" rows="2" placeholder="Ej. Se separaron copas fusionadas tras revisar el ortomosaico."></textarea>
        </label>
        <button type="button" class="rv-primary rv-wide" id="rv-save" disabled>Guardar revisión versionada</button>
        <button type="button" class="rv-outlined rv-wide" id="rv-export" disabled>Exportar GeoJSON V2</button>
        <p class="rv-hint">Puedes guardar tantas veces como necesites y retomar otro día: al abrir la misión se carga la última revisión guardada. Guardar NO aprueba las copas ni autoriza entrenamiento.</p>
      </section>

      <section class="rv-panel">
        <div class="rv-panel-title"><h2>Historial de revisiones</h2><button type="button" id="rv-history-refresh" disabled>Actualizar</button></div>
        <div id="rv-history" class="rv-history"><p class="rv-muted">Sin misión abierta.</p></div>
      </section>
    </aside>
  </div>
</main>
<script>
  window.SIGMAD_REVIEW_BOOT = {
    missions: @json($missions),
    csrf: @json(csrf_token()),
    data_url: @json(route('campo.review.data', ['mission' => '__UUID__'])),
    save_url: @json(route('campo.review.save', ['mission' => '__UUID__'])),
    history_url: @json(route('campo.review.history', ['mission' => '__UUID__'])),
    revision_url: @json(route('campo.review.revision', ['mission' => '__UUID__', 'version' => '__VERSION__'])),
    sectors_url: @json(route('campo.review.sectors.index', ['mission' => '__UUID__'])),
    approvals_url: @json(route('campo.review.approvals.index', ['mission' => '__UUID__'])),
    field_priority_url: @json(route('campo.review.field.priority', ['mission' => '__UUID__']))
  };
</script>
<script src="{{ asset('sigmad-campo-assets/vendor/proj4.js') }}" defer></script>
<script src="{{ asset('sigmad-campo-assets/vendor/ol.js') }}" defer></script>
<script src="{{ asset('sigmad-revision-assets/mask-engine.js') }}?v=090" defer></script>
<script src="{{ asset('sigmad-revision-assets/revision-ia.js') }}?v=0115a" defer></script>
<script src="{{ asset('sigmad-revision-assets/sam-interactive.js') }}?v=0114" defer></script>
<script src="{{ asset('sigmad-revision-assets/sectors-manager.js') }}?v=0112" defer></script>
<script src="{{ asset('sigmad-revision-assets/field-priority-v0115.js') }}?v=0115a" defer></script>
@endsection
