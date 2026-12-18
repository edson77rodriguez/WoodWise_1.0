<section class="b11-export-card" aria-label="Exportación profesional Excel">
    <div class="b11-kicker">SIGMAD · B11 / Professional Export</div>
    <h3>Libro Excel científico</h3>
    <p>Exporta el análisis persistido en formato XLSX con inventario dasométrico, estadística, confiabilidad, trazabilidad SHA-256 y diccionario de datos. Los valores no elegibles permanecen vacíos, nunca se convierten en cero.</p>
    <div class="b11-export-actions">
        <a class="b11-export-btn" href="{{ route('analysis.b11.xlsx', ['analysisUuid' => $job->uuid]) }}">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 2h9l4 4v16H6z"/><path d="M15 2v5h5M9 11l6 6m0-6-6 6"/></svg>
            Exportar Excel profesional
        </a>
        <span class="b11-export-meta">6 hojas · XLSX real · sin inferencia nueva</span>
    </div>
</section>
