    // Use the same verified feature objects and filters as B10. No network or writes.
    let b106Page=1,b106Rows=[],b106Error=false,b106Ready=false;
    function b106Refresh(){
        const details=document.getElementById('b106-details');if(!details||!b106Ready)return;
        if(details.open)b106Render();
    }
    function b106Loaded(){b106Error=false;}
    function b106LoadError(){b106Error=true;b106Rows=[];b106Render();}
    function b106Render(){
        const $=id=>document.getElementById(id), details=$('b106-details');if(!details||!details.open)return;
        const rows=b106Error?[]:B106Table.catalog(allFeatures,filteredFeatures,b10Model,b08Data);
        const res=B106Table.query(rows,{scope:$('b106-scope').value,search:$('b106-search').value,state:$('b106-state').value,sort:$('b106-sort').value,direction:$('b106-direction').value,page:b106Page,size:Number($('b106-size').value)});
        b106Page=res.page;b106Rows=res.rows;
        const cols=$('b106-columns').value==='all'?Object.keys(B106Table.metrics):B106Table.main;
        const cell=(tag,txt)=>{const n=document.createElement(tag);n.textContent=txt;return n;};
        const head=document.createElement('tr');for(const text of ['Candidato','Estado',...cols.map(k=>B106Table.metrics[k].slice(0,2).join(' · '))]){const th=cell('th',text);th.scope='col';head.append(th);}$('b106-head').replaceChildren(head);
        const body=document.createDocumentFragment();
        const reasonLabels={EXCLUSION_PRELIMINAR_B07:'Exclusión preliminar B07',FUERA_RANGO_AREA_ENTRENAMIENTO:'Fuera del dominio de entrenamiento',ESPECIE_NO_CONFIRMADA:'Especie no confirmada',COPA_INDIVIDUAL_NO_VALIDADA:'Copa sin validación individual',EQUIVALENCIA_METODOLOGICA_ENTRENAMIENTO_PENDIENTE:'Equivalencia metodológica pendiente'};
        res.rows.forEach((row,i)=>{
            const tr=document.createElement('tr'),id=cell('td',row.id),btn=cell('button','Localizar');btn.type='button';btn.dataset.row=String(i);btn.disabled=!row.locatable;btn.title=row.locatable?'Localizar copa y abrir inspector':'No disponible con los filtros actuales o ID no único';id.append(btn);tr.append(id);
            const state=cell('td',''),badge=cell('span',B106Table.labels[row.state]);badge.className='b106-state '+row.state;state.append(badge);if(row.reasons.length)state.append(cell('small',row.reasons.map(x=>reasonLabels[x]||x.replace(/_/g,' ').toLowerCase()).join(' · ')));tr.append(state);
            for(const k of cols){const v=B106Table.value(row,k);tr.append(cell('td',v===null?'—':formatNumber(v,B106Table.metrics[k][2])));}body.append(tr);
        });
        if(!res.rows.length){const tr=document.createElement('tr'),td=cell('td','No hay candidatos para esta consulta.');td.colSpan=cols.length+2;tr.append(td);body.append(tr);}
        $('b106-rows').replaceChildren(body);
        $('b106-status').textContent=b106Error?'No se pudo cargar el catálogo espacial.':`${res.total} de ${rows.length} candidatos · ${res.included} con valores condicionados compatibles.${b10Model.problem?' '+b10Model.problem:''}${b08Data.error?' Evaluación no verificable.':''}`;
        $('b106-page-text').textContent=`Página ${res.page} de ${res.pages}`;$('b106-prev').disabled=res.page<=1;$('b106-next').disabled=res.page>=res.pages;
    }
    (()=>{
        const $=id=>document.getElementById(id),details=$('b106-details');if(!details)return;
        for(const [k,spec] of Object.entries(B106Table.metrics)){const option=document.createElement('option');option.value=k;option.textContent=spec[0];$('b106-sort').append(option);}
        const reset=()=>{b106Page=1;b106Render();};
        details.addEventListener('toggle',()=>{if(details.open)b106Render();});
        $('b106-search').addEventListener('input',reset);
        for(const id of ['scope','state','sort','direction','columns','size'])$('b106-'+id).addEventListener('change',reset);
        $('b106-prev').addEventListener('click',()=>{b106Page--;b106Render();});$('b106-next').addEventListener('click',()=>{b106Page++;b106Render();});
        $('b106-rows').addEventListener('click',e=>{const button=e.target.closest('button[data-row]');if(!button||button.disabled)return;const row=b106Rows[Number(button.dataset.row)];if(!row?.locatable||!allFeatures.includes(row.feature)||!isFeatureVisible(row.feature)||b10Drawing)return;selectFeature(row.feature,true);});
        $('b106-open')?.addEventListener('click',()=>{
            if(window.innerWidth>=1280&&els.workspace.classList.contains('inspector-collapsed'))els.collapseInspector?.click();
            activateInspectorTab('analysis');if(window.innerWidth<=1279)openDrawer(els.rightPanel);
            details.open=true;b106Render();$('b106-panel').scrollIntoView({block:'nearest'});
        });
        b106Ready=true;
    })();
