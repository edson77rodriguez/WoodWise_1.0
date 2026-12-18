<section class="section-block" aria-label="Solicitudes dasométricas">
    <div class="section-label">Procesamiento dasométrico</div>
    @if(session('b08_notice'))<div class="method-note" role="status">{{ session('b08_notice') }}</div>@endif
    @if(empty($b08Requests['available']))
        <div class="method-note">Cola de evaluación no disponible. Los resultados existentes se conservan.</div>
    @else
        @php($stateLabels = ['pending'=>'En espera','running'=>'Procesando','completed'=>'Completada','failed'=>'No completada; puede reintentar'])
        @foreach(['strict'=>['ESTRICTO','Evaluación estricta'],'scenario'=>['ESCENARIO_HIPOTETICO','Escenario exploratorio']] as $kind => [$mode,$label])
            @php($state = data_get($b08Requests, $kind.'.status'))
            <div style="border:1px solid #e1ebe4;border-radius:12px;padding:12px;margin:8px 0;background:#f8fbf9;">
                <strong style="display:block;font-size:12px;color:#133d30;">{{ $label }}</strong>
                @if(!empty($b08[$kind]))
                    <div class="method-note">Resultado guardado · disponible</div>
                @else
                    <div class="method-note">{{ $stateLabels[$state] ?? 'Sin solicitud' }}</div>
                    @if(!in_array($state,['pending','running'],true))
                        <form method="POST" action="{{ route('analysis.b08.request',['analysisUuid'=>$job->uuid]) }}">
                            @csrf
                            <input type="hidden" name="mode" value="{{ $mode }}">
                            @if($kind==='scenario')
                                <label style="display:flex;gap:8px;align-items:flex-start;font-size:11px;line-height:1.5;margin:10px 0;color:#6b4b18;">
                                    <input type="checkbox" name="consent" value="1" required style="margin-top:3px;">
                                    <span>Autorizo el escenario hipotético de <em>Pinus lawsonii</em> sin validación de campo. Las copas y especies son supuestos; no es inventario ni censo.</span>
                                </label>
                            @endif
                            <button type="submit" style="border:0;border-radius:8px;background:#0d7755;color:#fff;font-weight:700;padding:10px;width:100%;cursor:pointer;">{{ $state==='failed'?'Reintentar':'Solicitar evaluación' }}</button>
                        </form>
                    @endif
                @endif
            </div>
        @endforeach
        <div class="method-note">Las solicitudes se ejecutan fuera de la petición web. Actualice la página para ver el resultado. El escenario nunca se activa sin consentimiento por análisis.</div>
        <button type="button" onclick="window.location.reload()" style="border:1px solid #bed5c8;border-radius:8px;background:white;color:#124d38;font-weight:700;padding:8px;width:100%;cursor:pointer;">Actualizar estado</button>
    @endif
</section>
