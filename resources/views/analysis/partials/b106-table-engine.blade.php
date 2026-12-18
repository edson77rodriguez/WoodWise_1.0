    // B106: projection of validated spatial rows. Never computes forest predictions.
    const B106Table=(()=>{
        const metrics=Object.freeze({area:['Copa','m²',2],dap_cm:['DAP','cm',2],altura_m:['Altura','m',2],volumen_m3:['Volumen','m³',4],biomasa_fuste_ramas_kg:['Biomasa F+R','kg',2],carbono_kg:['Carbono','kg C',2],area_basal_m2:['Área basal','m²',5],biomasa_fuste_kg:['Fuste','kg',2],biomasa_ramas_kg:['Ramas','kg',2],co2_equivalente_kg:['CO₂e almacenado','kg CO₂e',2]});
        const main=['area','dap_cm','altura_m','volumen_m3','biomasa_fuste_ramas_kg','carbono_kg'];
        const keys=Object.keys(metrics).filter(k=>k!=='area');
        const labels={included:'Condicionado',excluded:'Excluido del escenario',strict:'Abstención estricta',missing:'Sin dato compatible',unevaluated:'Sin evaluación'};
        const positive=v=>typeof v==='number'&&Number.isFinite(v)&&v>0;
        function catalog(features,visible,model,data){
            const vis=new Set(visible), counts=new Map();
            for(const f of features){const id=f.get('operational_id');counts.set(id,(counts.get(id)||0)+1);}
            return features.map((f,index)=>{
                const rawId=f.get('operational_id'), validId=typeof rawId==='string'&&rawId.trim()&&counts.get(rawId)===1;
                const id=typeof rawId==='string'&&rawId.trim()?rawId:'(sin identificador)';
                const geomArea=f.get('crown_area_m2'), row=model.available&&validId?model.rows.get(f):null;
                let state=data?.error||model.problem||data?.strict||data?.scenario?'missing':'unevaluated', values=null;
                if(row?.kind==='included'&&keys.every(k=>positive(row.values?.[k]))){state='included';values=Object.fromEntries(keys.map(k=>[k,row.values[k]]));}
                else if(row?.kind==='excluded'||row?.kind==='strict')state=row.kind;
                const source=row&&validId?data?.rows?.['id:'+rawId]:null;
                const reasons=state==='excluded'?source?.exclusions:state==='strict'?source?.blockers:null;
                return {index,feature:f,id,visible:vis.has(f),locatable:Boolean(validId&&vis.has(f)),state,area:positive(geomArea)?geomArea:null,values,reasons:Array.isArray(reasons)?reasons.filter(x=>typeof x==='string'):[]};
            });
        }
        const value=(row,key)=>key==='area'?row.area:row.values?.[key]??null;
        function query(rows,{scope='visible',search='',state='all',sort='id',direction='asc',page=1,size=25}={}){
            const term=String(search).trim().toLocaleLowerCase('es');
            const subset=rows.filter(r=>(scope==='all'||r.visible)&&(state==='all'||r.state===state)&&(!term||r.id.toLocaleLowerCase('es').includes(term)));
            const dir=direction==='desc'?-1:1;
            const key=sort==='state'||sort==='id'||Object.hasOwn(metrics,sort)?sort:'id';
            subset.sort((a,b)=>{
                let x=key==='id'?a.id:key==='state'?labels[a.state]:value(a,key),y=key==='id'?b.id:key==='state'?labels[b.state]:value(b,key);
                if(x===null||y===null)return x===y?a.index-b.index:x===null?1:-1;
                const c=typeof x==='number'?x-y:x.localeCompare(y,'es',{numeric:true});return c*dir||a.index-b.index;
            });
            const limit=[10,25,50,100].includes(size)?size:25, pages=Math.max(1,Math.ceil(subset.length/limit));
            const current=Math.min(pages,Math.max(1,Number.isSafeInteger(page)?page:1));
            return {rows:subset.slice((current-1)*limit,current*limit),total:subset.length,included:subset.filter(r=>r.state==='included').length,page:current,pages,limit};
        }
        return {metrics,main,labels,catalog,value,query};
    })();
