    // B10 R101: read-only, spatially matched, conditional values only.
    const B10Dashboard = (() => {
        const specs=Object.freeze({dap_cm:{width:5,unit:'cm',label:'DAP'},altura_m:{width:2,unit:'m',label:'Altura'}});
        const value=(model,f,key)=>{const r=model.rows.get(f);const v=r?.values?.[key];return model.available && model.scenario && r?.kind==='included' && typeof v==='number' && Number.isFinite(v) && v>0?v:null;};
        function matches(model,f,filter) {
            if(!filter) return true;
            const spec=specs[filter.key],v=value(model,f,filter.key);
            return Boolean(spec && Number.isSafeInteger(filter.index) && v!==null && Math.floor(v/spec.width)===filter.index);
        }
        function bins(model,all,base,key) {
            const spec=specs[key]; if(!spec) return [];
            const counts=new Map(), visible=new Map();
            for(const f of all) {const v=value(model,f,key);if(v===null) continue;const i=Math.floor(v/spec.width);counts.set(i,(counts.get(i)||0)+1);}
            if(!counts.size) return [];
            const low=Math.min(...counts.keys()),high=Math.max(...counts.keys());
            if(!Number.isSafeInteger(low)||!Number.isSafeInteger(high)||high-low>200) return [];
            for(const f of base) {const v=value(model,f,key);if(v===null)continue;const i=Math.floor(v/spec.width);visible.set(i,(visible.get(i)||0)+1);}
            return Array.from({length:high-low+1},(_,j)=>{const i=low+j;return {index:i,lo:i*spec.width,hi:(i+1)*spec.width,total:counts.get(i)||0,n:visible.get(i)||0};});
        }
        function summarize(model,features) {
            let n=0,d=0,h=0,v=0,b=0,c=0;
            for(const f of features) {
                const a=value(model,f,'dap_cm'),z=value(model,f,'altura_m'),vol=value(model,f,'volumen_m3'),bio=value(model,f,'biomasa_fuste_ramas_kg'),car=value(model,f,'carbono_kg');
                if([a,z,vol,bio,car].includes(null))continue;
                n++;d+=a;h+=z;v+=vol;b+=bio;c+=car;
            }
            return {candidates:features.length,n,dap:n?d/n:null,height:n?h/n:null,volume:n?v:null,biomass:n?b:null,carbon:n?c:null};
        }
        function legendDigits(scale,minimum) {
            for(let d=minimum;d<=10;d++) if(new Set(scale.breaks.map(v=>v.toFixed(d))).size===scale.breaks.length || scale.min===scale.max) return d;
            return 10;
        }
        return {specs,value,matches,bins,summarize,legendDigits};
    })();
