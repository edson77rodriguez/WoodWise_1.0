@extends('layouts.uav')
@section('title', 'SIGMAD · Forest Intelligence')
@push('styles')
<style>
.fvp{--ink:#17362d;--green:#24664e;--muted:#52685e;--line:#dbe5df;--surface:#fff;max-width:1520px;margin:auto;padding:clamp(12px,2vw,30px) clamp(12px,2.5vw,36px) 48px;color:var(--ink);font:inherit;line-height:1.5}
.fvp,.fvp *{box-sizing:border-box}.fvp h1,.fvp h2,.fvp h3,.fvp p{margin:0}.fvp h1{font-size:clamp(30px,3.5vw,48px);letter-spacing:-.045em;line-height:1.08}.fvp h2{font-size:21px;letter-spacing:-.025em}.fvp h3{font-size:15px}.fvp .eyebrow{font-size:11px;font-weight:800;letter-spacing:.14em;color:var(--green);text-transform:uppercase}.fvp .muted{color:var(--muted);font-size:13px}.fvp .head,.fvp .section-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap}.fvp .head{margin-bottom:22px;align-items:flex-end}.fvp .head p{margin-top:8px}.fvp .btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;text-decoration:none!important;border:1px solid var(--green);background:var(--green);color:#fff!important;border-radius:9px;padding:10px 13px;font-family:inherit;font-size:13px;font-weight:700;line-height:1.25;cursor:pointer;white-space:normal}.fvp .btn.alt{background:#fff;color:var(--green)!important;border-color:var(--line)}.fvp .btn:hover:not(:disabled){filter:brightness(.95)}.fvp .btn:disabled{opacity:.55;cursor:not-allowed}.fvp :focus-visible{outline:3px solid #be8d3d;outline-offset:3px}.fvp .shell{background:var(--surface);border:1px solid var(--line);border-radius:15px;min-width:0}.fvp .pad{padding:clamp(15px,2vw,23px)}.fvp .stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:1px;background:var(--line);overflow:hidden;margin-bottom:18px}.fvp .stat{background:white;padding:15px 19px}.fvp .stat strong{display:block;font-size:30px;letter-spacing:-.05em;font-variant-numeric:tabular-nums;line-height:1.25}.fvp .intro{display:grid;grid-template-columns:minmax(0,1.9fr) minmax(270px,1fr);gap:18px;align-items:start;margin-bottom:18px}.fvp .notice,.fvp .message{padding:12px 15px;border-radius:9px;font-size:13px;margin:12px 0;background:#faf4e8;color:#705320;border-left:3px solid #ab8740}.fvp .message{background:#edf5ef;color:#275943;border-color:#398360}.fvp .tag{display:inline-block;border-radius:6px;padding:4px 8px;background:#edf2ef;color:#42594f;font-size:11px;font-weight:700;line-height:1.35;overflow-wrap:anywhere}.fvp .tag.ok{background:#e6f2e9;color:#285e42}.fvp .tag.warn{background:#fbefd8;color:#77591f}.fvp .tag.fail{background:#f8e9e8;color:#913b36}.fvp .filters{display:grid;grid-template-columns:minmax(0,1fr) minmax(140px,.48fr);gap:9px;margin:16px 0 8px}.fvp .filters label{display:grid;gap:4px;font-size:12px;font-weight:650}.fvp .filters input,.fvp .filters select{font:inherit;font-size:13px;border:1px solid var(--line);border-radius:8px;background:white;color:var(--ink);padding:10px;min-width:0;width:100%}.fvp .mosaic-list{display:grid;gap:10px;margin-top:12px;max-height:none;overflow:visible}.fvp [hidden]{display:none!important}.fvp .mosaic{display:grid;grid-template-columns:116px minmax(0,1fr);align-items:start;gap:14px;border:1px solid var(--line);border-radius:12px;padding:12px;min-width:0}.fvp .mosaic:hover{border-color:#9db9a8}.fvp .thumb{aspect-ratio:4/3;position:relative;background:#e7eee8;border-radius:8px;overflow:hidden;display:grid;place-items:center;color:#718e7d;font-size:11px;text-align:center}.fvp .thumb svg{width:32px;height:32px;display:block;margin:0 auto 3px}.fvp .thumb img{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;background:#e7eee8}.fvp .mosaic-info{min-width:0}.fvp .mosaic-info h3{overflow-wrap:anywhere;line-height:1.35;margin:5px 0}.fvp .meta{display:flex;gap:6px 12px;flex-wrap:wrap;margin:7px 0}.fvp .meta span{font-size:12px;color:var(--muted)}.fvp .mosaic-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-top:10px}.fvp .mosaic-actions form{margin:0}.fvp .check{display:flex;gap:7px;align-items:flex-start;font-size:12px;margin:6px 0}.fvp .check input{margin-top:4px}.fvp .engine{background:#19392f;color:#f4faf6;border-color:#19392f}.fvp .engine .muted,.fvp .engine .eyebrow{color:#b9d1c2}.fvp .engine .btn.alt{background:#294c3e;border-color:#638474;color:#f2faf4!important}.fvp .detail-grid{display:grid;grid-template-columns:1fr 1fr;gap:13px;margin:18px 0}.fvp .detail-grid div{min-width:0;overflow-wrap:anywhere}.fvp .detail-grid b{display:block;font-size:13px}.fvp .engine .detail-grid{padding:15px 0;border-top:1px solid #456557;border-bottom:1px solid #456557}.fvp .features{display:flex;flex-wrap:wrap;gap:6px;margin:10px 0}.fvp .engine details summary{cursor:pointer;font-size:13px;font-weight:700;color:#e1f2e7;margin-top:12px}.fvp .engine-note{border-top:1px solid #456557;padding-top:13px;margin-top:16px}.fvp .table-wrap{overflow-x:auto}.fvp table{width:100%;border-collapse:collapse;text-align:left;font-size:13px}.fvp th{background:#f2f6f3;color:var(--muted);font-size:11px;letter-spacing:.06em;text-transform:uppercase;white-space:nowrap}.fvp th,.fvp td{padding:13px 16px;border-bottom:1px solid var(--line);vertical-align:top}.fvp td strong,.fvp td small{display:block;overflow-wrap:anywhere}.fvp td small{font-size:11px;color:var(--muted);max-width:270px}.fvp .actions{display:flex;gap:6px;flex-wrap:wrap}.fvp .actions form{margin:0}.fvp .empty{padding:30px 16px;text-align:center;background:#f8faf8;border-radius:9px}.fvp .empty h3{margin-bottom:5px}.fvp .pagination{padding:12px 16px}.fvp .pagination svg{width:20px;height:20px}.fvp .foot{margin-top:18px;font-size:12px;color:var(--muted)}.fvp .block-note{font-size:12px;color:#705320;margin:7px 0}.fvp .count{font-size:12px;color:var(--muted)}
@media(min-width:1300px){.fvp .mosaic-list{grid-template-columns:repeat(2,minmax(0,1fr))}.fvp .mosaic{grid-template-columns:90px minmax(0,1fr)}}
@media(max-width:880px){.fvp .intro{grid-template-columns:1fr}.fvp .stats{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:480px){.fvp .filters{grid-template-columns:1fr}.fvp .mosaic{grid-template-columns:76px minmax(0,1fr);gap:9px;padding:9px}.fvp .stat{padding:12px}.fvp .detail-grid{grid-template-columns:1fr 1fr}}
</style>
@endpush
@section('content')
<div class="fvp" id="forest-vision-premium">
    <header class="head">
        <div><div class="eyebrow">SIGMAD / Forest Intelligence</div><h1>Centro de operaciones</h1><p class="muted">Análisis UAV · Geometría de copas · Inventario forestal georreferenciado</p></div>
        <a class="btn alt" href="{{ route('analysis.index') }}">← Análisis anteriores</a>
    </header>
    @if(session('fv_message')) <div class="message" role="status">{{ session('fv_message') }}</div> @endif
    @if(session('fv_error')) <div class="notice" role="alert">{{ session('fv_error') }}</div> @endif
    @if($errors->any()) <div class="notice" role="alert">Confirma la solicitud antes de iniciar el análisis.</div> @endif
    <section class="shell stats" aria-label="Resumen de Forest Vision">
        <div class="stat"><span class="muted">Proyectos con mosaicos listos</span><strong>{{ $mosaics->pluck('project_id')->unique()->count() }}</strong></div>
        <div class="stat"><span class="muted">Ortomosaicos listos</span><strong>{{ $mosaics->count() }}</strong></div>
        <div class="stat"><span class="muted">Trabajos V3.1 en seguimiento</span><strong>{{ (int)($counts['queued'] ?? 0) + (int)($counts['processing'] ?? 0) }}</strong></div>
        <div class="stat"><span class="muted">Inventarios registrados</span><strong>{{ (int)($counts['completed'] ?? 0) }}</strong></div>
    </section>
    <div class="intro">
        <section class="shell pad">
            <div class="section-head"><div><div class="eyebrow">01 / Catálogo</div><h2>Ortomosaicos disponibles</h2></div><a class="btn alt" href="{{ route('mosaics.index') }}">Mis ortomosaicos</a></div>
            <p class="muted">Tus proyectos · Perfil VISION_ONLY</p>
            @if(!$enabled)<div class="notice">Modo de preparación. El inicio de trabajos reales permanece deshabilitado.</div>@endif
            @if($mosaics->isEmpty())
                <div class="empty"><h3>Sin ortomosaicos listos</h3><p class="muted">Carga o inspecciona un ortomosaico para comenzar.</p></div>
            @else
                <div class="filters">
                    <label>Buscar ortomosaico<input id="fvp-search" type="search" placeholder="Nombre, ID, proyecto o CRS" autocomplete="off"></label>
                    <label>Estado<select id="fvp-filter"><option value="all">Todos</option><option value="free">Sin bloqueo</option><option value="busy">Con trabajo pendiente</option></select></label>
                </div>
                <p class="count" id="fvp-count" aria-live="polite">{{ $mosaics->count() }} ortomosaicos</p>
                <div class="mosaic-list">
                    @foreach($mosaics as $mosaic)
                        @php($busy = in_array((int)$mosaic->id, $activeMosaicIds, true))
                        @php($blocks = $activeByMosaic->get($mosaic->id, []))
                        @php($canStart = $enabled && ($probe['ok'] ?? false) && ($probe['vision'] ?? false) && ($probe['external'] ?? false) && !$busy)
                        <article class="mosaic" data-fvp-item data-busy="{{ $busy ? 'busy' : 'free' }}" data-search="{{ $mosaic->id }} {{ $mosaic->uuid }} {{ $mosaic->original_name }} {{ $mosaic->project?->name }} {{ $mosaic->crs }}">
                            <div class="thumb">
                                <span><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><path d="m4 17 5-5 4 4 3-3 5 5"/><circle cx="15.5" cy="8.5" r="1.5"/></svg>Sin miniatura</span>
                                @if(filled($mosaic->preview_object_key))
                                    <img loading="lazy" decoding="async" referrerpolicy="no-referrer" src="{{ route('forest-vision.preview', $mosaic->uuid) }}" alt="Vista previa de {{ $mosaic->original_name }}" data-fvp-preview>
                                @endif
                            </div>
                            <div class="mosaic-info">
                                <div class="meta"><span class="tag ok">Listo</span><span>ID #{{ $mosaic->id }}</span></div>
                                <h3>{{ $mosaic->original_name }}</h3>
                                <p class="muted">{{ $mosaic->project?->name ?? 'Proyecto' }}</p>
                                <div class="meta"><span>{{ $mosaic->crs ?? 'CRS ND' }}</span><span>{{ $mosaic->width ?? '—' }} × {{ $mosaic->height ?? '—' }} px</span><span>GSD {{ $mosaic->gsd_cm ?? 'ND' }} cm</span></div>
                                @if($busy)
                                    @foreach($blocks as $block)
                                        <p class="block-note"><span class="tag warn">{{ $block['current'] ? 'Forest Vision' : 'Histórico' }} · {{ $block['version'] ?? 'Versión ND' }}</span> Trabajo #{{ $block['id'] }} · {{ $block['status'] }}</p>
                                    @endforeach
                                    <p class="muted">Inicio bloqueado hasta revisar el trabajo registrado.</p>
                                @elseif($canStart)
                                    <div class="mosaic-actions"><form method="POST" action="{{ route('forest-vision.start', $mosaic->uuid) }}">@csrf<label class="check"><input type="checkbox" name="confirm" value="1" required>Confirmo iniciar un trabajo GPU.</label><button class="btn" type="submit">Iniciar análisis</button></form></div>
                                @else
                                    <div class="mosaic-actions"><button class="btn alt" disabled>Iniciar análisis</button></div>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
                <div class="empty" id="fvp-no-results" hidden><h3>Sin coincidencias</h3><p class="muted">Prueba otro nombre o filtro.</p></div>
            @endif
        </section>
        <section class="shell pad engine">
            <div class="section-head"><div><div class="eyebrow">02 / Motor</div><h2>Motor de inteligencia artificial</h2></div></div>
            @if(!$configured)<span class="tag warn">Sin configurar</span>@elseif($probe === null)<span class="tag">Sin consulta reciente</span>@elseif($probe['ok'])<span class="tag ok">Conexión comprobada</span>@else<span class="tag warn">Conexión no confirmada</span>@endif
            <div class="detail-grid"><div><span class="muted">Runtime</span><b>{{ $probe['runtime'] ?? 'No consultado' }}</b></div><div><span class="muted">Perfil</span><b>{{ ($probe['vision'] ?? false) ? 'VISION_ONLY' : 'No confirmado' }}</b></div><div><span class="muted">Trabajos en espera</span><b>{{ $probe['queued'] ?? 'ND' }}</b></div><div><span class="muted">Procesos simultáneos</span><b>{{ $probe['parallel'] ?? 'ND' }}</b></div></div>
            @if($probe && $probe['ok'])<p class="muted">Release: {{ $probe['release'] }}</p><p class="muted">Solicitudes externas: {{ $probe['external'] ? 'Habilitadas por el motor' : 'Deshabilitadas por el motor' }}</p><details><summary>Capacidades informadas</summary><div class="features">@foreach($probe['features'] as $name => $active)<span class="tag {{ $active === true ? 'ok' : '' }}">{{ str_replace('_',' ',$name) }} · {{ $active === null ? 'ND' : ($active ? 'Sí' : 'No') }}</span>@endforeach</div><p class="muted">Validación independiente: {{ $probe['field'] ? 'Informada como disponible' : 'No acreditada por el motor' }}. Producción: {{ $probe['production'] ? 'Informada como disponible' : 'No acreditada' }}.</p></details>@endif
            <form method="POST" action="{{ route('forest-vision.connection') }}" style="margin-top:15px">@csrf<button class="btn alt" type="submit" @disabled(!$configured)>Comprobar conexión</button></form>
            <p class="muted" style="margin-top:8px">{{ $probe ? 'Última consulta: '.date('H:i:s', $probe['checked']).' (hora del servidor). Válida por 2 min.' : 'No se realizan consultas al motor al abrir esta página.' }}</p>
            <div class="engine-note"><p class="muted">El servicio se consulta bajo demanda. Las propuestas de especie no son confirmaciones de campo.</p></div>
        </section>
    </div>
    <section class="shell">
        <div class="pad section-head" style="margin-bottom:0"><div><div class="eyebrow">03 / Historial</div><h2>Historial Forest Vision</h2><p class="muted">Estados persistentes de V3.1 · Fallidos: {{ (int)($counts['failed'] ?? 0) }}.</p></div><a class="btn alt" href="{{ route('forest-vision.index') }}">Recargar historial</a></div>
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
            <td><div class="actions">@if($enabled && $submission === 'accepted' && in_array($remote,['QUEUED','RUNNING',null],true) && in_array($job->status,['queued','processing'],true))<form method="POST" action="{{ route('forest-vision.refresh',$job->uuid) }}">@csrf<button class="btn alt" type="submit">Consultar estado</button></form>@elseif($enabled && $remote === 'SUCCEEDED' && ($p['import_state'] ?? null) === 'pending_verification' && $job->status === 'processing')<form method="POST" action="{{ route('forest-vision.import',$job->uuid) }}">@csrf<button class="btn" type="submit">Verificar inventario</button></form>@elseif($verified)<a class="btn" href="{{ route('forest-vision.explorer', $job->uuid) }}">Abrir explorador</a>@else<span class="muted">Sin acción disponible</span>@endif</div></td></tr>
        @endforeach
        </tbody></table></div><div class="pagination">{{ $jobs->links() }}</div>@endif
    </section>
    <p class="foot">Las unidades forestales son propuestas de IA, no árboles confirmados. Las especies son provisionales. DAP, altura, volumen y biomasa requieren un módulo validado. Esta interfaz no estima porcentajes de avance.</p>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const root = document.getElementById('forest-vision-premium');
    if (!root) return;
    const search = root.querySelector('#fvp-search');
    const filter = root.querySelector('#fvp-filter');
    const rows = Array.from(root.querySelectorAll('[data-fvp-item]'));
    const normalize = value => String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    function apply() {
        const q = normalize(search.value);
        let visible = 0;
        rows.forEach(row => {
            const match = normalize(row.dataset.search).includes(q) && (filter.value === 'all' || filter.value === row.dataset.busy);
            row.hidden = !match;
            if (match) visible++;
        });
        root.querySelector('#fvp-count').textContent = visible + ' de ' + rows.length + ' ortomosaicos';
        root.querySelector('#fvp-no-results').hidden = visible !== 0;
    }
    if (search && filter) {
        search.addEventListener('input', apply);
        filter.addEventListener('change', apply);
        apply();
    }
    root.querySelectorAll('[data-fvp-preview]').forEach(img => {
        const fallback = () => { img.hidden = true; };
        img.addEventListener('error', fallback);
        if (img.complete && img.naturalWidth === 0) fallback();
    });
})();
</script>
@endpush
