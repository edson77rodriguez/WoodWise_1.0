<div class="b10-control" aria-label="Mapas temáticos dasométricos">
    <label class="b10-label" for="b10-mode">INTELIGENCIA FORESTAL <span>B10</span></label>
    <select id="b10-mode" disabled>
        <option value="original">Segmentación original</option>
        <option value="dap_cm">DAP · cm</option>
        <option value="altura_m">Altura · m</option>
        <option value="volumen_m3">Volumen · m³</option>
        <option value="biomasa_fuste_ramas_kg">Biomasa fuste + ramas · kg</option>
        <option value="carbono_kg">Carbono almacenado · kg C</option>
        <option value="co2_equivalente_kg">CO₂ equivalente · kg</option>
        <option value="eligibility">Elegibilidad / exclusiones</option>
    </select>
    <div class="b10d-toolbar"><button id="b10d-open" type="button">Estadísticas ↗</button><button id="b10d-clear-map" type="button" hidden>Quitar clase ×</button></div>
    @include('analysis.partials.b10-zone-controls')
    <div id="b10-legend" role="status" aria-live="polite" class="b10-legend">Comprobando resultados persistidos…</div>
</div>
