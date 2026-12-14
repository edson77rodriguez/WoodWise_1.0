@extends('layouts.uav')
@section('title', 'SIGMAD · Forest Intelligence')
@push('styles')
<style>
.fv{--fv-green:#245c49;--fv-ink:#162e28;--fv-muted:#586b64;--fv-line:#dce5df;color:var(--fv-ink);max-width:1440px;margin:0 auto;padding:24px clamp(12px,2.5vw,32px) 48px;font-family:inherit;line-height:1.5;box-sizing:border-box}.fv *{box-sizing:border-box}.fv h1,.fv h2,.fv h3,.fv p{margin:0}.fv h1{font-size:clamp(29px,4vw,46px);letter-spacing:-.045em;line-height:1.12}.fv h2{font-size:20px;letter-spacing:-.025em}.fv .muted{color:var(--fv-muted);font-size:13px}.fv .eyebrow{font-size:11px;font-weight:750;letter-spacing:.15em;text-transform:uppercase;color:var(--fv-green)}.fv .head{display:flex;justify-content:space-between;align-items:flex-end;gap:20px;flex-wrap:wrap;margin-bottom:24px}.fv .head p{margin-top:9px;max-width:720px}.fv .btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;background:var(--fv-green);color:#fff!important;border:1px solid var(--fv-green);border-radius:9px;padding:10px 14px;font-size:13px;font-weight:650;text-decoration:none;cursor:pointer;white-space:normal;line-height:1.35}.fv .btn:hover{filter:brightness(.94)}.fv .btn.alt{background:#fff;color:var(--fv-green)!important;border-color:var(--fv-line)}.fv .btn:disabled{opacity:.55;cursor:not-allowed}.fv :focus-visible{outline:3px solid #bc8d39;outline-offset:3px}.fv .shell{border:1px solid var(--fv-line);border-radius:15px;background:#fff;overflow:hidden}.fv .pad{padding:20px}.fv .intro{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(0,1fr);gap:16px;margin-bottom:16px}.fv .section-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px}.fv .notice{border-left:3px solid #9c7834;background:#faf6ed;padding:12px 14px;border-radius:7px;font-size:13px;margin:12px 0;color:#6b5228}.fv .message{background:#edf5ef;color:#275943;padding:12px;border-radius:9px;margin-bottom:14px}.fv .stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:1px;background:var(--fv-line);margin-bottom:16px}.fv .stat{background:#fff;padding:16px}.fv .stat strong{display:block;font-size:28px;font-weight:720;letter-spacing:-.045em;line-height:1.2;font-variant-numeric:tabular-nums}.fv .tag{display:inline-block;border-radius:999px;padding:3px 9px;background:#edf1ee;color:#42594f;font-size:11px;font-weight:700}.fv .tag.ok{background:#e6f2e9;color:#285e42}.fv .tag.warn{background:#fbf0d9;color:#77591f}.fv .tag.fail{background:#f8e9e8;color:#913b36}.fv .detail-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:14px 0}.fv .detail-grid div{min-width:0;overflow-wrap:anywhere}.fv .detail-grid b{display:block;font-size:13px}.fv .select{width:100%;padding:12px;border:1px solid var(--fv-line);border-radius:9px;background:white;color:var(--fv-ink);font:inherit;margin:8px 0}.fv .table-wrap{overflow-x:auto}.fv table{width:100%;border-collapse:collapse;text-align:left;font-size:13px}.fv th{font-size:11px;text-transform:uppercase;letter-spacing:.06em;background:#f5f8f6;color:#52665c;white-space:nowrap}.fv th,.fv td{padding:13px 16px;border-bottom:1px solid var(--fv-line);vertical-align:top}.fv td strong{display:block}.fv tr:last-child td{border-bottom:0}.fv td small{display:block;color:var(--fv-muted);font-size:11px;overflow-wrap:anywhere;max-width:270px}.fv .actions{display:flex;gap:6px;flex-wrap:wrap}.fv .actions form{margin:0}.fv .empty{padding:42px 20px;text-align:center;background:#fbfcfb}.fv .empty h3{font-size:17px;margin-bottom:5px}.fv .features{display:flex;flex-wrap:wrap;gap:6px;margin-top:10px}.fv .foot{margin-top:18px;color:var(--fv-muted);font-size:12px}.fv .check{display:flex;gap:8px;align-items:flex-start;margin:10px 0;font-size:13px}.fv .check input{margin-top:4px}.fv .mosaic-list{display:grid;gap:8px;max-height:290px;overflow:auto;margin-top:12px}.fv .mosaic{display:flex;align-items:center;justify-content:space-between;gap:12px;border:1px solid var(--fv-line);border-radius:10px;padding:12px}.fv .mosaic strong{display:block;overflow-wrap:anywhere}.fv .mosaic form{flex-shrink:0}.fv .mosaic .check{max-width:190px}.fv .mosaic-info{min-width:0}.fv .pagination{padding:12px 16px}.fv .pagination a{color:var(--fv-green);font-weight:650}.fv .pagination svg{width:20px;height:20px}.fv details summary{cursor:pointer;font-size:13px;font-weight:650;color:var(--fv-green);margin-top:10px}@media(max-width:850px){.fv .intro{grid-template-columns:1fr}.fv .stats{grid-template-columns:repeat(2,minmax(0,1fr))}.fv .head{align-items:flex-start}}@media(max-width:480px){.fv .pad{padding:14px}.fv .mosaic{align-items:flex-start;flex-direction:column}.fv .detail-grid{grid-template-columns:1fr}}
</style>
@endpush
@section('content')
<div class="fv">
    <header class="head">
        <div><div class="eyebrow">SIGMAD / Inteligencia forestal</div><h1>Centro de análisis</h1><p class="muted">Procesamiento UAV, unidades forestales y evidencia geométrica en un solo espacio.</p></div>
        <a class="btn alt" href="{{ route('analysis.index') }}">← Análisis anteriores</a>
    </header>
    @if(session('fv_message')) <div class="message" role="status">{{ session('fv_message') }}</div> @endif
    @if(session('fv_error')) <div class="notice" role="alert">{{ session('fv_error') }}</div> @endif
    @if($errors->any()) <div class="notice" role="alert">Confirma la solicitud antes de iniciar el análisis.</div> @endif
    <section class="shell stats" aria-label="Resumen de análisis locales">
        <div class="stat"><span class="muted">Ortomosaicos listos</span><strong>{{ $mosaics->count() }}</strong></div>
        <div class="stat"><span class="muted">En seguimiento</span><strong>{{ (int)($counts['queued'] ?? 0) + (int)($counts['processing'] ?? 0) }}</strong></div>
        <div class="stat"><span class="muted">Inventarios registrados</span><strong>{{ (int)($counts['completed'] ?? 0) }}</strong></div>
        <div class="stat"><span class="muted">Análisis fallidos</span><strong>{{ (int)($counts['failed'] ?? 0) }}</strong></div>
    </section>
    <div class="intro">
        <section class="shell pad">
            <div class="section-head"><div><div class="eyebrow">01 / Entrada</div><h2>Seleccionar ortomosaico</h2></div><a class="btn alt" href="{{ route('mosaics.index') }}">Mis ortomosaicos</a></div>
            <p class="muted">Solo se muestran ortomosaicos listos de tus proyectos. Perfil de análisis: VISION_ONLY.</p>
            @if(!$enabled)<div class="notice">Modo de preparación. Las solicitudes reales están deshabilitadas hasta validar el motor y la importación externa.</div>@endif
            @if($mosaics->isEmpty())<div class="empty"><h3>Sin ortomosaicos listos</h3><p class="muted">Carga o inspecciona un ortomosaico para comenzar.</p></div>@else
                <div class="mosaic-list">
                @foreach($mosaics as $mosaic)
                    @php($busy = in_array((int)$mosaic->id, $activeMosaicIds, true))
                    @php($canStart = $enabled && ($probe['ok'] ?? false) && ($probe['vision'] ?? false) && ($probe['external'] ?? false) && !$busy)
                    <article class="mosaic">
                        <div class="mosaic-info"><strong>{{ $mosaic->original_name }}</strong><p class="muted">{{ $mosaic->project?->name ?? 'Proyecto' }} · {{ $mosaic->crs ?? 'CRS no disponible' }}</p><p class="muted">{{ $mosaic->width ?? '—' }} × {{ $mosaic->height ?? '—' }} px · GSD {{ $mosaic->gsd_cm ?? 'ND' }} cm</p></div>
                        @if($busy)<span class="tag warn">Análisis activo</span>@elseif($canStart)
                            <form method="POST" action="{{ route('forest-vision.start', $mosaic->uuid) }}">@csrf<label class="check"><input type="checkbox" name="confirm" value="1" required>Confirmo iniciar un trabajo GPU.</label><button class="btn" type="submit">Iniciar análisis</button></form>
                        @else <button class="btn alt" disabled>Iniciar análisis</button>@endif
                    </article>
                @endforeach
                </div>
            @endif
        </section>
        <section class="shell pad">
            <div class="section-head"><div><div class="eyebrow">02 / Servicio</div><h2>Motor de inteligencia artificial</h2></div></div>
            @if(!$configured)<span class="tag warn">Sin configurar</span>@elseif($probe === null)<span class="tag">Sin consulta reciente</span>@elseif($probe['ok'])<span class="tag ok">Conexión comprobada</span>@else<span class="tag warn">Conexión no confirmada</span>@endif
            <div class="detail-grid"><div><span class="muted">Runtime</span><b>{{ $probe['runtime'] ?? 'No consultado' }}</b></div><div><span class="muted">Perfil</span><b>{{ ($probe['vision'] ?? false) ? 'VISION_ONLY' : 'No confirmado' }}</b></div><div><span class="muted">Trabajos en espera</span><b>{{ $probe['queued'] ?? 'ND' }}</b></div><div><span class="muted">Procesos simultáneos</span><b>{{ $probe['parallel'] ?? 'ND' }}</b></div></div>
            @if($probe && $probe['ok'])<p class="muted">Release: {{ $probe['release'] }}</p><p class="muted">Solicitudes externas: {{ $probe['external'] ? 'Habilitadas por el motor' : 'Deshabilitadas por el motor' }}</p><details><summary>Capacidades informadas</summary><div class="features">@foreach($probe['features'] as $name => $active)<span class="tag {{ $active === true ? 'ok' : '' }}">{{ str_replace('_',' ',$name) }} · {{ $active === null ? 'ND' : ($active ? 'Sí' : 'No') }}</span>@endforeach</div><p class="muted">Validación independiente: {{ $probe['field'] ? 'Informada como disponible' : 'No acreditada por el motor' }}. Producción: {{ $probe['production'] ? 'Informada como disponible' : 'No acreditada' }}.</p></details>@endif
            <form method="POST" action="{{ route('forest-vision.connection') }}" style="margin-top:15px">@csrf<button class="btn alt" type="submit" @disabled(!$configured)>Comprobar conexión</button></form>
            <p class="muted" style="margin-top:8px">{{ $probe ? 'Última consulta: '.date('H:i:s', $probe['checked']).' (hora del servidor). Válida por 2 min.' : 'No se realizan consultas al motor al abrir esta página.' }}</p>
        </section>
    </div>
    <section class="shell">
        <div class="pad section-head" style="margin-bottom:0"><div><div class="eyebrow">03 / Historial</div><h2>Análisis Forest Vision</h2><p class="muted">Estados persistentes; no dependen de mantener abierta la página.</p></div><a class="btn alt" href="{{ route('forest-vision.index') }}">Recargar historial</a></div>
        @if($jobs->isEmpty())<div class="empty"><h3>Aún no hay análisis de Forest Vision</h3><p class="muted">Los análisis históricos se conservan en su sección original.</p></div>@else
        <div class="table-wrap"><table><thead><tr><th>Ortomosaico / análisis</th><th>Estado</th><th>Etapa remota</th><th>Inventario</th><th>Acciones</th></tr></thead><tbody>
        @foreach($jobs as $job)
            @php($p = $job->parameters ?? [])
            @php($submission = $p['submission_state'] ?? null)
            @php($remote = $p['remote_state'] ?? null)
            @php($verified = $job->status === 'completed' && ($p['import_state'] ?? null) === 'verified')
            @php($uncertain = in_array($submission,['uncertain','submitting'],true))
            <tr><td><strong>{{ $job->mosaic?->original_name ?? 'Ortomosaico' }}</strong><small>{{ $job->mosaic?->project?->name }}</small><small>{{ $job->uuid }}</small><small>{{ $job->created_at?->format('d/m/Y H:i') ?? '—' }}</small></td>
            <td><span class="tag {{ $verified ? 'ok' : ($job->status === 'failed' ? 'fail' : 'warn') }}">{{ $verified ? 'Verificado' : ($uncertain ? 'Confirmación pendiente' : ($remote === 'SUCCEEDED' ? 'Por verificar' : match($job->status){'queued'=>'En cola','processing'=>'Procesando','failed'=>'Fallido',default=>'Estado no confirmado'})) }}</span>@if($uncertain)<small>No reenviar. Requiere reconciliación.</small>@endif</td>
            <td>{{ $p['remote_stage'] ?? 'No informada' }}<small>{{ $remote ?? 'ND' }}</small><small>{{ $job->forest_vision_remote_job_id ?? 'Sin ID remoto' }}</small></td>
            <td>@if($verified)<strong>{{ data_get($job->summary,'forest_units') ?? 'ND' }} unidades</strong><small>Cobertura propuesta: {{ data_get($job->summary,'coverage_pct') !== null ? data_get($job->summary,'coverage_pct').' %' : 'ND' }}</small>@else<span class="muted">No disponible</span>@endif</td>
            <td><div class="actions">@if($enabled && $submission === 'accepted' && in_array($remote,['QUEUED','RUNNING',null],true) && in_array($job->status,['queued','processing'],true))<form method="POST" action="{{ route('forest-vision.refresh',$job->uuid) }}">@csrf<button class="btn alt" type="submit">Consultar estado</button></form>@elseif($enabled && $remote === 'SUCCEEDED' && ($p['import_state'] ?? null) === 'pending_verification' && $job->status === 'processing')<form method="POST" action="{{ route('forest-vision.import',$job->uuid) }}">@csrf<button class="btn" type="submit">Verificar inventario</button></form>@elseif($verified)<span class="muted">Explorador: fase 09F</span>@else<span class="muted">Sin acción disponible</span>@endif</div></td></tr>
        @endforeach
        </tbody></table></div><div class="pagination">{{ $jobs->links() }}</div>@endif
    </section>
    <p class="foot">Las unidades forestales son propuestas de IA, no árboles confirmados. Las especies son provisionales. DAP, altura, volumen y biomasa requieren un módulo validado. Esta interfaz no estima porcentajes de avance.</p>
</div>
@endsection
