<section class="section-block" aria-label="Resultados forestales B08">
    <div class="section-label">SIGMAD Forest Intelligence · B08</div>
    @if(!empty($b08['error']))
        <div class="warning-note">Lectura de B08 no disponible. El mapa original se conserva.</div>
    @elseif(empty($b08['strict']) && empty($b08['scenario']))
        <div class="method-note">Sin evaluación B08 persistida. La segmentación permanece disponible.</div>
    @else
        @php($b08Control = $b08['strict']['control'] ?? $b08['scenario']['control'])
        <div class="property-list">
            <div class="property-row"><div class="property-key">Candidatos</div><div class="property-value">{{ $b08Control['n_recibidos'] }}</div></div>
            <div class="property-row"><div class="property-key">Estimaciones estrictas</div><div class="property-value">{{ $b08Control['n_estimados'] }}</div></div>
            <div class="property-row"><div class="property-key">Abstenciones estrictas</div><div class="property-value">{{ $b08Control['n_abstenciones'] }}</div></div>
        </div>
        @if(!empty($b08['scenario']))
            @php($b08Scenario = $b08['scenario']['scenario'])
            <div class="warning-note"><strong>Escenario hipotético · Pinus lawsonii</strong><br>Supuestos no verificados; no es inventario confirmado.</div>
            <div class="metric-grid" style="margin-top:8px;">
                <div class="metric-box"><div class="metric-label">Incluidos</div><div class="metric-value">{{ $b08Scenario['n_condicionados'] }}</div></div>
                <div class="metric-box"><div class="metric-label">Excluidos</div><div class="metric-value">{{ $b08Scenario['n_excluidos_escenario'] }}</div></div>
            </div>
            @if(is_array($b08Scenario['sumas_condicionadas']))
                <div class="property-list">
                    @foreach(['area_basal_m2'=>['Área basal','m²',4], 'volumen_m3'=>['Volumen','m³',4], 'biomasa_fuste_kg'=>['Biomasa de fuste','kg',2], 'biomasa_ramas_kg'=>['Biomasa de ramas','kg',2], 'biomasa_fuste_ramas_kg'=>['Biomasa de fuste y ramas','kg',2], 'carbono_kg'=>['Carbono almacenado','kg',2], 'co2_equivalente_kg'=>['CO₂ equivalente almacenado','kg',2]] as $key => [$label,$unit,$precision])
                        <div class="property-row"><div class="property-key">{{ $label }}</div><div class="property-value">{{ number_format($b08Scenario['sumas_condicionadas'][$key], $precision, '.', ',') }} {{ $unit }}</div></div>
                    @endforeach
                </div>
            @else
                <div class="method-note">Sin candidatos incluidos; sumas no disponibles.</div>
            @endif
            <div class="method-note">Seleccione una copa en el mapa para consultar sus variables. Sin incertidumbre calibrada ni equivalencia metodológica demostrada. Biomasa parcial; CO₂ almacenado, no captura anual.</div>
            <details><summary>Identidad de ejecución</summary><small style="overflow-wrap:anywhere;">{{ $b08['scenario']['execution_key'] }}</small></details>
        @else
            <div class="method-note">No existe un escenario hipotético autorizado y persistido.</div>
        @endif
    @endif
</section>
