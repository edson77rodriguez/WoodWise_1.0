@php
    // B09 is a read-only presentation of the already validated B08 map payload.
    try {
        $b09 = \App\Services\SigmadB09Inventory::fromMapData($b08 ?? []);
    } catch (\Throwable $b09Exception) {
        $b09 = ['state'=>'unavailable'];
    }
    $b09Format = static fn($v, $p = 2) => $v === null ? '—' : number_format($v, $p, '.', ',');
@endphp
<style>
    .b09-panel { --b09-ink:#173b31; --b09-muted:#556d63; --b09-green:#087b58; --b09-line:#dce9e1; color:var(--b09-ink); }
    .b09-panel .b09-head { border-radius:14px; background:#103e32; padding:15px 13px; color:#fff; margin:0 0 12px; }
    .b09-panel .b09-eyebrow { font-size:9px; font-weight:800; letter-spacing:.12em; color:#a9e0ca; text-transform:uppercase; }
    .b09-panel .b09-title { font-size:17px; font-weight:800; line-height:1.25; margin:5px 0; }
    .b09-panel .b09-sub { font-size:11px; line-height:1.5; color:inherit; opacity:.9; margin:5px 0 0; }
    .b09-panel .b09-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:7px; margin:10px 0; }
    .b09-panel .b09-card { min-width:0; padding:10px; border:1px solid var(--b09-line); border-radius:11px; background:#f6faf7; }
    .b09-panel .b09-label { font-size:10px; font-weight:650; color:var(--b09-muted); line-height:1.4; display:block; }
    .b09-panel .b09-num { font-size:19px; font-weight:800; font-variant-numeric:tabular-nums; display:block; margin:4px 0 0; overflow-wrap:anywhere; line-height:1.25; }
    .b09-panel .b09-num small { font-size:10px; font-weight:650; }
    .b09-panel .b09-warning { font-size:11px; line-height:1.55; border:1px solid #eed7a5; background:#fff9eb; color:#735016; border-radius:10px; padding:10px; margin:10px 0; }
    .b09-panel .b09-caption { font-size:10px; color:var(--b09-muted); line-height:1.5; margin:6px 0; }
    .b09-panel .b09-h { font-size:12px; font-weight:800; margin:15px 0 7px; }
    .b09-panel .b09-track { display:flex; height:9px; overflow:hidden; border-radius:9px; background:#e4ece7; margin:7px 0; }
    .b09-panel .b09-track > span { display:block; background:#087b58; }
    .b09-panel .b09-details { border:1px solid var(--b09-line); border-radius:10px; margin:8px 0; padding:10px; background:#fff; }
    .b09-panel .b09-details > summary { font-size:12px; font-weight:750; cursor:pointer; }
    .b09-panel .b09-rows { margin:6px 0; }
    .b09-panel .b09-row { display:flex; justify-content:space-between; gap:8px; padding:7px 0; border-bottom:1px solid #eaf1ec; font-size:11px; line-height:1.45; }
    .b09-panel .b09-row span { color:var(--b09-muted); min-width:0; overflow-wrap:anywhere; }
    .b09-panel .b09-row strong { text-align:right; flex-shrink:0; font-variant-numeric:tabular-nums; }
    .b09-panel .b09-bin { display:grid; grid-template-columns:66px minmax(0,1fr) 26px; gap:6px; align-items:center; margin:7px 0; font-size:10px; font-variant-numeric:tabular-nums; }
    .b09-panel .b09-bin-track { height:12px; border-radius:4px; background:#edf3ef; overflow:hidden; }
    .b09-panel .b09-bin-track span { display:block; height:100%; background:#1b9870; border-radius:4px; }
    .b09-panel .b09-bin strong { text-align:right; }
    .b09-panel .b09-key { overflow-wrap:anywhere; font-size:10px; font-family:monospace; }
    @media (max-width:360px) { .b09-panel .b09-grid { grid-template-columns:1fr; } }
</style>
<section class="section-block b09-panel" aria-label="Estadística forestal B09">
    <div class="b09-head">
        <div class="b09-eyebrow">SIGMAD · Forest Intelligence / B09</div>
        <div class="b09-title">Estadística forestal</div>
        <div class="b09-sub">Conjunto evaluado · Resultados experimentales</div>
    </div>
    @if($b09['state']==='unavailable')
        <div class="warning-note">No fue posible verificar los resultados estadísticos. El mapa y los registros originales se conservan.</div>
    @elseif($b09['state']==='not_evaluated')
        <div class="method-note">No existe una evaluación B08 persistida. Puede solicitarla en Procesamiento dasométrico.</div>
    @else
        <div class="b09-grid">
            <div class="b09-card"><span class="b09-label">Candidatos detectados</span><strong class="b09-num">{{ $b09['n'] }}</strong></div>
            <div class="b09-card"><span class="b09-label">Estimaciones estrictas</span><strong class="b09-num">{{ $b09['strict_n'] }}</strong></div>
            <div class="b09-card"><span class="b09-label">Abstenciones estrictas</span><strong class="b09-num">{{ $b09['strict_abstentions'] }}</strong></div>
            <div class="b09-card"><span class="b09-label">Potenciales B07 + dominio</span><strong class="b09-num">{{ $b09['potential'] }}</strong></div>
        </div>
        @if($b09['state']==='strict_only')
            <div class="b09-warning">Sin evidencia individual suficiente para estimar en modo estricto. No hay escenario hipotético autorizado. Las variables y sumas no están disponibles.</div>
        @else
            <div class="b09-warning"><strong>Escenario hipotético · <em>Pinus lawsonii</em></strong><br>Especie y copa-individuo no verificadas. No es un inventario confirmado ni un censo.</div>
            <div class="b09-grid">
                <div class="b09-card"><span class="b09-label">Incluidos en escenario</span><strong class="b09-num">{{ $b09['included'] }}</strong></div>
                <div class="b09-card"><span class="b09-label">Excluidos del escenario</span><strong class="b09-num">{{ $b09['excluded'] }}</strong></div>
            </div>
            @if($b09['coverage_pct']!==null)
                <div class="b09-label">Fracción de candidatos incluidos · {{ $b09Format($b09['coverage_pct'],1) }} %</div>
                <div class="b09-track" aria-hidden="true"><span style="width:{{ $b09Format($b09['coverage_pct'],4) }}%"></span></div>
                <div class="b09-caption">No representa precisión, cobertura del bosque ni confianza predictiva.</div>
            @endif
            @if($b09['stats']!==null)
                <div class="b09-h">Indicadores condicionados</div>
                <div class="b09-grid">
                    <div class="b09-card"><span class="b09-label">DAP medio</span><strong class="b09-num">{{ $b09Format($b09['stats']['dap_cm']['mean']) }} <small>cm</small></strong></div>
                    <div class="b09-card"><span class="b09-label">Altura media</span><strong class="b09-num">{{ $b09Format($b09['stats']['altura_m']['mean']) }} <small>m</small></strong></div>
                    <div class="b09-card"><span class="b09-label">Volumen acumulado</span><strong class="b09-num">{{ $b09Format($b09['totals']['volumen_m3'],4) }} <small>m³</small></strong></div>
                    <div class="b09-card"><span class="b09-label">Área basal acumulada</span><strong class="b09-num">{{ $b09Format($b09['totals']['area_basal_m2'],4) }} <small>m²</small></strong></div>
                    <div class="b09-card"><span class="b09-label">Biomasa fuste + ramas</span><strong class="b09-num">{{ $b09Format($b09['totals']['biomasa_fuste_ramas_kg']/1000,3) }} <small>t</small></strong></div>
                    <div class="b09-card"><span class="b09-label">Carbono almacenado</span><strong class="b09-num">{{ $b09Format($b09['totals']['carbono_kg']/1000,3) }} <small>tC</small></strong></div>
                </div>
                @foreach(['dap_bins'=>['Distribución diamétrica','cm',5], 'height_bins'=>['Distribución de altura','m',2]] as $binKey=>$binSpec)
                    <div class="b09-h">{{ $binSpec[0] }}</div>
                    <div class="b09-caption">Clases de {{ $binSpec[2] }} {{ $binSpec[1] }} · n = {{ $b09['included'] }} · [inferior, superior)</div>
                    @php($b09MaxBin = max(1, max(array_column($b09[$binKey],'n'))))
                    <div role="group" aria-label="{{ $binSpec[0] }}">
                        @foreach($b09[$binKey] as $bin)
                            <div class="b09-bin"><span>{{ $bin['lo'] }}–&lt;{{ $bin['hi'] }}</span><div class="b09-bin-track" aria-hidden="true"><span style="width:{{ $b09Format(100*$bin['n']/$b09MaxBin,4) }}%"></span></div><strong>{{ $bin['n'] }}</strong></div>
                        @endforeach
                    </div>
                    <div class="b09-caption">Frecuencia absoluta de candidatos incluidos.</div>
                @endforeach
                @foreach(['dap_cm'=>['DAP','cm',2], 'altura_m'=>['Altura','m',2], 'volumen_m3'=>['Volumen individual','m³',4]] as $statKey=>$statSpec)
                    <details class="b09-details">
                        <summary>{{ $statSpec[0] }} · estadísticos descriptivos</summary>
                        <div class="b09-rows">
                            @foreach(['mean'=>'Media','median'=>'Mediana','min'=>'Mínimo','q1'=>'Primer cuartil','q3'=>'Tercer cuartil','max'=>'Máximo','sd'=>'Desviación estándar muestral','cv_pct'=>'Coeficiente de variación'] as $metric=>$metricLabel)
                                <div class="b09-row"><span>{{ $metricLabel }}</span><strong>{{ $b09Format($b09['stats'][$statKey][$metric], $metric==='cv_pct'?2:$statSpec[2]) }} @if($b09['stats'][$statKey][$metric]!==null){{ $metric==='cv_pct'?'%':$statSpec[1] }}@endif</strong></div>
                            @endforeach
                            @if($statKey==='dap_cm')<div class="b09-row"><span>Diámetro cuadrático medio</span><strong>{{ $b09Format($b09['stats'][$statKey]['quadratic_mean']) }} cm</strong></div>@endif
                        </div>
                    </details>
                @endforeach
                <details class="b09-details">
                    <summary>Balance dasométrico y ambiental</summary>
                    <div class="b09-rows">
                        @foreach(['area_basal_m2'=>['Área basal','m²',4,1], 'volumen_m3'=>['Volumen','m³',4,1], 'biomasa_fuste_kg'=>['Biomasa fuste','kg',2,1], 'biomasa_ramas_kg'=>['Biomasa ramas','kg',2,1], 'biomasa_fuste_ramas_kg'=>['Biomasa fuste + ramas','kg',2,1], 'carbono_kg'=>['Carbono almacenado','kgC',2,1], 'co2_equivalente_kg'=>['CO₂ equivalente almacenado','tCO₂e',3,1000]] as $totalKey=>$totalSpec)
                            <div class="b09-row"><span>{{ $totalSpec[0] }}</span><strong>{{ $b09Format($b09['totals'][$totalKey]/$totalSpec[3],$totalSpec[2]) }} {{ $totalSpec[1] }}</strong></div>
                        @endforeach
                    </div>
                </details>
            @else
                <div class="method-note">Ningún candidato incluido. Estadísticos y sumas no disponibles; no se sustituyen por cero.</div>
            @endif
            <details class="b09-details">
                <summary>Exclusiones del escenario</summary>
                @forelse($b09['exclusions'] as $reason=>$count)
                    <div class="b09-row"><span>{{ ['EXCLUSION_PRELIMINAR_B07'=>'Exclusión preliminar B07','FUERA_RANGO_AREA_ENTRENAMIENTO'=>'Fuera del dominio de área'][$reason] ?? $reason }}</span><strong>{{ $count }}</strong></div>
                @empty
                    <div class="b09-caption">Sin motivos de exclusión en este escenario.</div>
                @endforelse
                <div class="b09-caption">Un candidato puede tener varios motivos; sus frecuencias no son necesariamente aditivas.</div>
            </details>
        @endif
        <details class="b09-details">
            <summary>Alcance y confiabilidad</summary>
            <p class="b09-caption">Área de referencia no certificada: indicadores por hectárea no disponibles. Las estadísticas consideran todo el conjunto persistido incluido en el escenario, independientemente de los filtros visuales.</p>
            <p class="b09-caption">No existe incertidumbre individual calibrada ni validación externa independiente. Equivalencia metodológica de copas pendiente. La dispersión descriptiva de las predicciones no mide su error. Biomasa parcial de fuste y ramas; CO₂e almacenado, no captura anual.</p>
            <p class="b09-caption">Desviación estándar con n−1 y CV = 100 × s/media, no disponibles si n &lt; 2. Cuartiles con interpolación lineal. No se extrapola a candidatos excluidos.</p>
            @if($b09['execution_key'])<div class="b09-caption">Identidad del escenario</div><div class="b09-key">{{ $b09['execution_key'] }}</div>@endif
            @if($b09['strict_key'])<div class="b09-caption">Identidad estricta</div><div class="b09-key">{{ $b09['strict_key'] }}</div>@endif
        </details>
    @endif
</section>
