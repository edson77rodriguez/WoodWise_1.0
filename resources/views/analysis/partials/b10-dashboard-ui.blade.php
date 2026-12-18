    function b10RenderDashboard() {
        const panel=document.getElementById('b10d-panel'); if(!panel) return;
        const $=id=>document.getElementById(id), body=$('b10d-body'), status=$('b10d-status'), chart=$('b10d-chart');
        const open=$('b10d-open'),clearMap=$('b10d-clear-map');
        const hasClass=Boolean(b10DashClass);
        clearMap.hidden=!hasClass; $('b10d-clear').hidden=!hasClass;
        if(open) open.disabled=false;
        if(!b10Model.available || !b10Model.scenario || !b10Model.scales.size){
            body.hidden=true; status.textContent=b10Model.problem || 'Sin estimaciones condicionadas compatibles. El resumen B09 conserva el estado de la evaluación.';return;
        }
        body.hidden=false;
        const base=allFeatures.filter(b10BaseVisible), visible=base.filter(f=>B10Dashboard.matches(b10Model,f,b10DashClass));
        const summary=B10Dashboard.summarize(b10Model,visible), full=B10Dashboard.summarize(b10Model,allFeatures);
        const fmt=(v,d=2)=>v===null?'—':formatNumber(v,d);
        const cls=b10DashClass, spec=cls?B10Dashboard.specs[cls.key]:null;
        const classText=spec?`${spec.label} ${cls.index*spec.width}–<${(cls.index+1)*spec.width} ${spec.unit}`:'';
        status.textContent=`Vista filtrada: ${summary.candidates} de ${allFeatures.length} candidatos · ${summary.n} de ${full.n} con valores compatibles.${hasClass?' Clase activa: '+classText+'.':''}${b10Zone?' Zona espacial activa; totales del subconjunto.':''}`;
        clearMap.textContent=hasClass?'Quitar '+classText+' ×':'Quitar clase ×';
        $('b10d-kpis').innerHTML=[['Con valores visibles',`${summary.n} / ${summary.candidates}`],['DAP medio',fmt(summary.dap)+' cm'],['Altura media',fmt(summary.height)+' m'],['Volumen visible',fmt(summary.volume,4)+' m³'],['Biomasa fuste + ramas',fmt(summary.biomass===null?null:summary.biomass/1000,3)+' t'],['Carbono almacenado',fmt(summary.carbon===null?null:summary.carbon/1000,3)+' tC']].map(([k,v])=>`<div class="b10d-card"><span>${k}</span><strong>${v}</strong></div>`).join('');
        const key=$('b10d-metric').value, bins=B10Dashboard.bins(b10Model,allFeatures,base,key), max=Math.max(1,...bins.map(b=>b.total));
        const focus=chart.contains(document.activeElement)?document.activeElement?.dataset?.bin:null;
        chart.innerHTML=bins.map(b=>{
            const pressed=cls?.key===key && cls.index===b.index;
            return `<button type="button" class="b10d-bin" data-bin="${b.index}" aria-pressed="${pressed}" ${!b.n&&!pressed?'disabled':''} title="${b.n} disponibles de ${b.total} en el conjunto compatible"><span>${b.lo}–&lt;${b.hi}</span><span class="b10d-track" aria-hidden="true"><i style="width:${100*b.total/max}%"></i><b style="width:${100*b.n/max}%"></b></span><strong>${b.n}</strong></button>`;
        }).join('') || '<p class="b10d-caption">No hay clases disponibles.</p>';
        if(focus!==null) Array.from(chart.querySelectorAll('button')).find(b=>b.dataset.bin===focus&&!b.disabled)?.focus({preventScroll:true});
        const scatter=$('b10d-scatter'), xs=b10Model.scales.get('dap_cm'),ys=b10Model.scales.get('altura_m');
        if(!summary.n || !xs || !ys){scatter.textContent='Sin pares visibles.';return;}
        const pos=(v,scale,start,length)=>start+(scale.min===scale.max ? 0.5 :(v-scale.min)/(scale.max-scale.min))*length;
        // Bounded SVG: above 500 pairs use a 24 × 16 density grid; no sampling.
        const points=visible.filter(f=>B10Dashboard.value(b10Model,f,'dap_cm')!==null);
        const grid=new Map(); let marks='';
        for(const f of points){const x=pos(B10Dashboard.value(b10Model,f,'dap_cm'),xs,42,222),y=pos(B10Dashboard.value(b10Model,f,'altura_m'),ys,126,-106);
            if(points.length<=500) marks+=`<circle cx="${x.toFixed(2)}" cy="${y.toFixed(2)}" r="3.8" fill="#168365" fill-opacity=".72" stroke="#fff" stroke-width=".7"/>`;
            else {const i=Math.min(23,Math.max(0,Math.floor((x-42)/222*24))),j=Math.min(15,Math.max(0,Math.floor((y-20)/106*16))),k=i+':'+j;grid.set(k,(grid.get(k)||0)+1);}
        }
        if(grid.size){const peak=Math.max(...grid.values());for(const [k,n] of grid){const [i,j]=k.split(':').map(Number);marks+=`<rect x="${42+i*222/24}" y="${20+j*106/16}" width="${222/24}" height="${106/16}" fill="#168365" opacity="${.15+.85*n/peak}"><title>${n} candidatos</title></rect>`;}}
        scatter.innerHTML=`<svg viewBox="0 0 286 158" role="img" aria-label="DAP frente a altura, ${summary.n} pares visibles"><path d="M42 20V126H264" fill="none" stroke="#a9c6b7"/><text x="42" y="13">Altura (m)</text><text x="42" y="141">${fmt(xs.min,1)}</text><text x="264" y="141" text-anchor="end">${fmt(xs.max,1)}</text><text x="154" y="154" text-anchor="middle">DAP (cm)</text><text x="37" y="25" text-anchor="end">${fmt(ys.max,1)}</text><text x="37" y="126" text-anchor="end">${fmt(ys.min,1)}</text>${marks}</svg>${grid.size?'<div class="b10d-caption">Densidad de pares por celda; intensidad relativa.</div>':''}`;
    }
    document.getElementById('b10d-open')?.addEventListener('click',()=>{
        activateInspectorTab('analysis'); if(window.innerWidth<=1279) openDrawer(els.rightPanel);
        document.getElementById('b10d-panel')?.scrollIntoView({block:'nearest',inline:'nearest'});
    });
    function b10ClearClass(){b10DashClass=null;applyFilters();}
    document.getElementById('b10d-clear')?.addEventListener('click',b10ClearClass);
    document.getElementById('b10d-clear-map')?.addEventListener('click',b10ClearClass);
    document.getElementById('b10d-metric')?.addEventListener('change',()=>{b10DashClass=null;applyFilters();});
    document.getElementById('b10d-chart')?.addEventListener('click',event=>{
        const button=event.target.closest('button[data-bin]'); if(!button || button.disabled) return;
        const key=document.getElementById('b10d-metric').value,index=Number(button.dataset.bin);
        if(!B10Dashboard.specs[key] || !Number.isSafeInteger(index) || !b10Model.scales.has(key))return;
        b10DashClass=b10DashClass?.key===key&&b10DashClass.index===index?null:{key,index};
        if(b10DashClass){b10Mode=key;b10Select.value=key;crownStyleCache.clear();}
        applyFilters();
    });
