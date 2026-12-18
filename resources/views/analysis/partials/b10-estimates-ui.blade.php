    // R104 — reuse existing inspector, authenticated POST forms and queue.
    (()=>{
        const panel=els.inspectorEstimates;
        if(!panel)return;
        function openTab(tab){
            if(window.innerWidth<=1279)openDrawer(els.rightPanel);
            else if(els.workspace.classList.contains('inspector-collapsed'))els.collapseInspector?.click();
            activateInspectorTab(tab);
        }
        document.getElementById('b104-estimate-open')?.addEventListener('click',()=>openTab('estimates'));
        document.querySelectorAll('[data-b104-open]').forEach(button=>button.addEventListener('click',()=>openTab('estimates')));
        panel.querySelectorAll('[data-b104-analysis]').forEach(button=>button.addEventListener('click',()=>openTab('analysis')));
        document.getElementById('b104-refresh')?.addEventListener('click',()=>{
            window.history.replaceState(null,'','#estimaciones');
            window.location.reload();
        });
        const refresh=window.location.hash==='#estimaciones';
        if(refresh)window.history.replaceState(null,'',window.location.pathname+window.location.search);
        if(refresh||panel.dataset.openOnLoad==='1')openTab('estimates');
    })();

    // R105 — read-only monitoring. No automatic re-submission or page reload.
    const B105Monitor = (()=>{
        const duration = value => {
            if (!Number.isFinite(value) || value < 0) return '—';
            const s=Math.floor(value), h=Math.floor(s/3600), m=Math.floor(s%3600/60);
            return (h?`${h} h `:'')+(m||h?`${m} min `:'')+`${s%60} s`;
        };
        const date = value => {
            if(!value)return '—'; const d=new Date(value);
            return Number.isFinite(d.getTime())?d.toLocaleString('es-MX'):'—';
        };
        const mode = (m,saved) => {
            if(saved)return {label:'Guardado',tone:'ready',note:'Resultado ya verificado en esta vista.'};
            if(m.record_present)return {label:'Registro disponible',tone:'ready',note:'Actualiza el mapa para verificar su integridad y cargar las estimaciones.'};
            if(m.state==='pending'){
                if(m.delayed)return {label:'Reintento programado',tone:'wait',note:'Próximo intento a partir de '+date(m.available_at)+'.'};
                return {label:'En espera',tone:'wait',note:m.waiting_long?'Espera prolongada: comprueba la señal del trabajador y el Cron. No implica fallo del modelo.':'La solicitud espera un turno del trabajador.'};
            }
            if(m.state==='running')return {label:'Procesando',tone:'wait',note:m.lease_expired?'La reserva de procesamiento venció; el trabajador deberá recuperar o cerrar la solicitud.':'La cola acredita una solicitud en ejecución; no informa el porcentaje de avance.'};
            if(m.state==='completed')return {label:'Verificar resultado',tone:'failed',note:'La cola terminó pero no se encontró un registro compatible. Consulta al administrador.'};
            if(m.state==='failed')return {label:'No completada',tone:'failed',note:'Actualiza los controles para reintentar si procede.'};
            return {label:m.state==='none'?'Sin solicitud':'Estado desconocido',tone:'',note:''};
        };
        const error = code => ({LEASE_EXPIRED:'Reserva vencida.',EVALUATION_NOT_COMPLETED:'La última evaluación no terminó; la causa exacta no está disponible.',UNKNOWN:'Incidencia sin detalle público.'}[code]||'');
        const worker = w => {
            if(!w)return {label:'Sin señal registrada',detail:'Ejecuta el trabajador y comprueba el Cron; no se acredita que esté detenido.'};
            const recent=Number.isFinite(w.age_seconds)&&w.age_seconds<180;
            const label=recent?'Señal reciente':'Sin señal reciente';
            const outcome=({B08_IDLE:'Sin solicitudes disponibles',B08_REQUEST_COMPLETED:'Solicitud completada',B08_REQUEST_RETRY:'Reintento registrado',B08_REQUEST_FAILED:'Solicitud no completada',B08_TICK_ERROR:'Error del trabajador'}[w.outcome]||'Sin resultado registrado');
            return {label,detail:`Última señal: ${date(w.seen_at)} (${duration(w.age_seconds)}). ${w.phase==='started'?'Inicio de tick registrado; no acredita actividad continua.':outcome+'.'} No certifica ejecución periódica.`};
        };
        return {duration,date,mode,error,worker};
    })();
    (()=>{
        const panel=els.inspectorEstimates, root=document.getElementById('b105-monitor');
        if(!panel||!root)return;
        const get=id=>document.getElementById(id), text=(node,value)=>{if(node)node.textContent=value;};
        const query=get('b105-query'), probe=get('b105-probe'), refresh=get('b104-refresh');
        let busy=false, stopped=false, api=null;
        const cards=Array.from(panel.querySelectorAll('[data-b105-mode]'));
        const visible=()=>!panel.hidden&&!document.hidden;
        const setBusy=value=>{busy=value;for(const b of [query,probe])if(b)b.disabled=value;};
        function render(data){
            if(data.available!==true||!data.modes)throw new Error('status');
            const worker=B105Monitor.worker(data.worker);
            text(get('b105-worker'),worker.label);text(get('b105-worker-detail'),worker.detail);
            if(data.api&&typeof data.api.available==='boolean')api=data.api;
            if(api){text(get('b105-api'),api.available?'Disponible en la última prueba':'No verificable en la última prueba');text(get('b105-api-detail'),`Comprobación: ${B105Monitor.date(api.checked_at)}. No es una garantía de disponibilidad actual.`);}
            let needsReload=false;
            for(const card of cards){
                const m=data.modes[card.dataset.b105Mode];if(!m)continue;
                const saved=card.dataset.b105Saved==='1', status=B105Monitor.mode(m,saved);
                const badge=card.querySelector('.b104-badge');
                if(badge){badge.className='b104-badge'+(status.tone?' is-'+status.tone:'');text(badge,status.label);}
                const detail=card.querySelector('[data-b105-detail]');if(detail)detail.hidden=false;
                text(card.querySelector('[data-b105-attempts]'),`Intentos del ciclo actual: ${Number.isInteger(m.attempts)?m.attempts:'—'}`);
                const timing=Number.isFinite(m.elapsed_seconds)?`Tiempo registro → cierre: ${B105Monitor.duration(m.elapsed_seconds)}`:Number.isFinite(m.age_seconds)?`Desde la solicitud: ${B105Monitor.duration(m.age_seconds)}`:'';
                text(card.querySelector('[data-b105-time]'),[timing,m.updated_at?'Actualizado: '+B105Monitor.date(m.updated_at):'',m.record_created_at?'Registro: '+B105Monitor.date(m.record_created_at):''].filter(Boolean).join(' · '));
                text(card.querySelector('[data-b105-note]'),[status.note,B105Monitor.error(m.error_code)].filter(Boolean).join(' '));
                const form=card.querySelector('.b104-form');
                // Keep an unsent consent intact. Never show a stale form for an active or persisted request.
                if(form)form.hidden=saved||m.record_present||!['none','failed'].includes(m.state)||card.dataset.b105Initial!==m.state;
                const old=card.querySelector('.b104-status-copy');if(old)old.hidden=true;
                const warning=card.querySelector('[data-b105-old-warning]');if(warning)warning.hidden=true;
                if(!saved&&(m.record_present||card.dataset.b105Initial!==m.state&&['failed','completed','none'].includes(m.state)))needsReload=true;
            }
            text(get('b105-message'),needsReload?'Hay cambios disponibles. Usa «Actualizar mapa y cargar resultados»; se recargará la vista.':'Estados consultados. No se ha enviado ninguna evaluación adicional.');
            if(refresh)refresh.classList.toggle('b104-primary',needsReload);
            text(get('b105-poll-state'),'Última consulta: '+B105Monitor.date(data.checked_at));
        }
        async function load(checkApi=false){
            if(busy||stopped||!visible())return;
            setBusy(true);
            const controller=new AbortController(), timeout=setTimeout(()=>controller.abort(),12000);
            try{
                const url=new URL(root.dataset.url,window.location.href);
                if(url.origin!==window.location.origin)throw new Error('origin');
                if(checkApi)url.searchParams.set('probe','1');
                const r=await fetch(url.toString(),{method:'GET',credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'},signal:controller.signal});
                if(r.status===401||r.status===403||r.redirected){stopped=true;throw new Error('auth');}
                if(!r.ok)throw new Error('http');
                const data=await r.json();render(data);
            }catch(e){
                text(get('b105-poll-state'),'Consulta no disponible');
                text(get('b105-message'),stopped?'Sesión no disponible. Actualiza la página e inicia sesión.':'No se pudo actualizar el estado. Se conservan los últimos datos visibles; no implica que la evaluación haya fallado.');
            }finally{clearTimeout(timeout);setBusy(false);}
        }
        query?.addEventListener('click',()=>load());probe?.addEventListener('click',()=>load(true));
        const timer=setInterval(()=>load(),15000);
        document.addEventListener('visibilitychange',()=>{if(visible())load();});
        const observer=new MutationObserver(()=>{if(visible())load();});observer.observe(panel,{attributes:true,attributeFilter:['hidden']});
        window.addEventListener('pagehide',e=>{if(!e.persisted){stopped=true;clearInterval(timer);observer.disconnect();}},{once:true});
        if(visible())load();
    })();
