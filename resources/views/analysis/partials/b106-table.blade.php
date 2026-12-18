<section id="b106-panel" class="section-block b106-panel" aria-label="Tabla dasométrica">
    <details id="b106-details">
        <summary><span>FOREST DATA EXPLORER · B106<strong>Tabla dasométrica</strong></span><span class="b106-summary-icon" aria-hidden="true">⌄</span></summary>
        <p class="b106-note">Consulta candidatos y localiza sus copas. Las cifras condicionadas suponen <em>Pinus lawsonii</em>; no son un inventario confirmado.</p>
        <div class="b11-export-actions" style="margin:0 0 10px"><a class="b11-export-btn" href="{{ route('analysis.b11.xlsx', ['analysisUuid' => $job->uuid]) }}">Exportar esta evaluación a Excel</a></div>
        <div class="b106-controls">
            <label>Buscar ID<input id="b106-search" type="search" placeholder="Identificador de copa" maxlength="160"></label>
            <label>Alcance<select id="b106-scope"><option value="visible">Visibles en mapa</option><option value="all">Todos los candidatos</option></select></label>
            <label>Estado<select id="b106-state"><option value="all">Todos los estados</option><option value="included">Condicionados</option><option value="excluded">Excluidos del escenario</option><option value="strict">Abstención estricta</option><option value="missing">Sin dato compatible</option><option value="unevaluated">Sin evaluación</option></select></label>
            <label>Ordenar por<select id="b106-sort"><option value="id">Identificador</option><option value="state">Estado</option></select></label>
            <label>Dirección<select id="b106-direction"><option value="asc">Ascendente</option><option value="desc">Descendente</option></select></label>
            <label>Columnas<select id="b106-columns"><option value="main">Principales</option><option value="all">Todas las variables</option></select></label>
        </div>
        <p id="b106-status" class="b106-status" role="status" aria-live="polite">Abre la tabla para consultar el catálogo.</p>
        <div class="b106-scroll" tabindex="0" role="region" aria-label="Tabla desplazable de candidatos">
            <table class="b106-table"><caption class="b106-sr">Candidatos forestales y estimaciones condicionadas</caption><thead id="b106-head"></thead><tbody id="b106-rows"></tbody></table>
        </div>
        <div class="b106-page"><button id="b106-prev" type="button">Anterior</button><span id="b106-page-text">—</span><button id="b106-next" type="button">Siguiente</button><label>Filas<select id="b106-size"><option>10</option><option selected>25</option><option>50</option><option>100</option></select></label></div>
        <p class="b106-note">El área de copa es un atributo geométrico, no una predicción. F+R: fuste y ramas. —: sin valor; no equivale a cero. Localizar respeta los filtros actuales. Sin incertidumbre individual calibrada.</p>
    </details>
</section>
