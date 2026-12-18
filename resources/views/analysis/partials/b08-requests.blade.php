<section class="b104-panel" aria-label="Procesamiento dasométrico">
    <header class="b104-head">
        <span>SIGMAD · Forest Regression V1</span>
        <h3>Estimaciones forestales</h3>
        <p>Calcula DAP, altura, volumen, biomasa de fuste y ramas y carbono sobre las copas elegibles de este análisis, sin volver a segmentar.</p>
    </header>
    @if(session('b08_notice'))
        <div class="b104-notice" role="status">{{ session('b08_notice') }}</div>
    @endif
    @error('mode')<div class="warning-note" role="alert">{{ $message }}</div>@enderror
    @error('consent')<div class="warning-note" role="alert">{{ $message }}</div>@enderror
    @if(!empty($b08['error']))
        <div class="warning-note">No se pudo verificar la lectura de resultados. No se enviarán nuevas solicitudes desde este panel hasta resolver la incidencia.</div>
    @elseif(empty($b08Requests['available']))
        <div class="warning-note">Evaluación no disponible. Se requiere un análisis B07 compatible, completado, con artefactos registrados y una cola B08 accesible. El mapa y sus resultados históricos se conservan.</div>
    @endif
    @php($b104CanRequest = !empty($b08Requests['available']) && empty($b08['error']))
    @php($b104Modes = ['scenario'=>['ESCENARIO_HIPOTETICO','Escenario exploratorio'],'strict'=>['ESTRICTO','Evaluación estricta']])
    @foreach($b104Modes as $kind => [$mode,$label])
        @php($state = data_get($b08Requests, $kind.'.status'))
        @php($saved = empty($b08['error']) && !empty($b08[$kind]))
        <article class="b104-card{{ $kind==='scenario' ? ' b104-scenario' : '' }}">
            <div class="b104-card-top">
                <strong>{{ $label }}</strong>
                @if($saved)
                    <span class="b104-badge is-ready">Guardado</span>
                @elseif(!$b104CanRequest)
                    <span class="b104-badge">No disponible</span>
                @elseif($state==='pending' || $state==='running')
                    <span class="b104-badge is-wait">{{ $state==='pending'?'En espera':'Procesando' }}</span>
                @elseif($state==='failed')
                    <span class="b104-badge is-failed">No completada</span>
                @elseif($state==='completed')
                    <span class="b104-badge is-failed">Verificar resultado</span>
                @else
                    <span class="b104-badge">Sin solicitud</span>
                @endif
            </div>
            @if($kind==='scenario')
                <p>Calcula valores condicionados a la hipótesis de <em>Pinus lawsonii</em> en las copas que superen los filtros preliminares y el dominio del modelo. No es inventario confirmado.</p>
            @else
                <p>Respeta las restricciones originales de especie e individualidad confirmadas. La API actual no admite evidencia individual de campo; puede abstenerse en todas las copas.</p>
            @endif
            @if($saved)
                @if($kind==='scenario')
                    <p class="b104-result">{{ data_get($b08,'scenario.scenario.n_condicionados',0) }} candidatos con estimación condicionada.</p>
                @else
                    <p class="b104-result">{{ data_get($b08,'strict.control.n_estimados',0) }} estimaciones · {{ data_get($b08,'strict.control.n_abstenciones',0) }} abstenciones.</p>
                @endif
                <button type="button" class="b104-secondary" data-b104-analysis>Ver resultados y estadísticas</button>
            @elseif($b104CanRequest)
                @if(in_array($state,['pending','running'],true))
                    <p class="b104-status-copy">La solicitud ya está registrada. No es necesario enviarla de nuevo. Actualiza el estado para consultar los avances.</p>
                @elseif($state==='completed')
                    <div class="warning-note">La cola reporta finalización, pero no existe un resultado verificable en el mapa. Consulta al administrador antes de intentar otra evaluación.</div>
                @else
                    <form method="POST" action="{{ route('analysis.b08.request',['analysisUuid'=>$job->uuid]) }}" class="b104-form">
                        @csrf
                        <input type="hidden" name="mode" value="{{ $mode }}">
                        @if($kind==='scenario')
                            <label class="b104-consent">
                                <input type="checkbox" name="consent" value="1" required>
                                <span>Autorizo el escenario hipotético de <em>Pinus lawsonii</em> sin validación de campo. La especie y la correspondencia copa-individuo son supuestos; no es inventario ni censo.</span>
                            </label>
                        @endif
                        <button type="submit" class="b104-primary">{{ $state==='failed' ? 'Reintentar evaluación' : ($kind==='scenario'?'Generar estimaciones exploratorias':'Ejecutar evaluación estricta') }}</button>
                    </form>
                @endif
            @endif
        </article>
    @endforeach
    <div class="b104-footer">
        <button id="b104-refresh" type="button" class="b104-secondary">Actualizar estado</button>
        <p>El trabajador B08 procesa las solicitudes fuera del navegador cuando está activo y Colab está disponible. No modifica la segmentación ni los resultados históricos. Incertidumbre individual no calibrada.</p>
    </div>
</section>
