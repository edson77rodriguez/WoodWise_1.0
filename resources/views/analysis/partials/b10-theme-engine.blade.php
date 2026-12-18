    // B10: motor cartográfico puro; no recalcula ni modifica inferencias.
    const B10Theme = (() => {
        const metrics = Object.freeze({
            dap_cm: {label:'DAP', unit:'cm', digits:2, palette:['#443983','#31688e','#21918c','#35b779','#fde725']},
            altura_m: {label:'Altura', unit:'m', digits:2, palette:['#eff3ff','#bdd7e7','#6baed6','#3182bd','#08519c']},
            volumen_m3: {label:'Volumen', unit:'m³', digits:4, palette:['#ffffb2','#c7e9b4','#7fcdbb','#41b6c4','#225ea8']},
            biomasa_fuste_ramas_kg: {label:'Biomasa fuste + ramas', unit:'kg', digits:2, palette:['#ffffd4','#fed98e','#fe9929','#d95f0e','#993404']},
            carbono_kg: {label:'Carbono almacenado', unit:'kg C', digits:2, palette:['#edf8e9','#bae4b3','#74c476','#31a354','#006d2c']},
            co2_equivalente_kg: {label:'CO₂ equivalente almacenado', unit:'kg CO₂e', digits:2, palette:['#f2f0f7','#cbc9e2','#9e9ac8','#756bb1','#54278f']}
        });
        const has = (obj,key) => Object.prototype.hasOwnProperty.call(obj,key);
        const positive = v => typeof v === 'number' && Number.isFinite(v) && v > 0;
        function build(features,data) {
            const rows = new Map(), scales = new Map(), ids = new Set();
            const result = {rows,scales,available:false,scenario:false,problem:null};
            if (!data || data.error || (!data.strict && !data.scenario)) return result;
            const source = data.rows || {};
            for (const feature of features) {
                const id = feature.get('operational_id');
                if (typeof id !== 'string' || !id.trim() || ids.has(id)) {result.problem='Identificadores espaciales ausentes o duplicados.';return result;}
                ids.add(id);
            }
            if (Object.keys(source).length !== ids.size || [...ids].some(id=>!has(source,'id:'+id))) {
                result.problem='El catálogo espacial no coincide con la evaluación persistida.';return result;
            }
            result.available = features.length > 0;
            result.scenario = Boolean(data.scenario);
            for (const feature of features) {
                const row = source['id:'+feature.get('operational_id')];
                const area = feature.get('crown_area_m2');
                if (!row || !positive(area) || !positive(row.area) || Math.abs(area-row.area)>Math.max(1e-6,row.area*1e-8) || row.strict!=='ABSTENCION') continue;
                if (!result.scenario) {rows.set(feature,{kind:'strict',values:null});continue;}
                if (row.scenario==='EXCLUIDO_ESCENARIO' && row.values===null) {rows.set(feature,{kind:'excluded',values:null});continue;}
                if (row.scenario==='ESTIMACION_CONDICIONADA' && row.values && Object.keys(metrics).every(key=>positive(row.values[key]))) {
                    rows.set(feature,{kind:'included',values:row.values});
                }
            }
            for (const [key,spec] of Object.entries(metrics)) {
                let min=Infinity,max=-Infinity,n=0;
                for (const row of rows.values()) if (row.kind==='included') {const v=row.values[key];min=Math.min(min,v);max=Math.max(max,v);n++;}
                if (!n) continue;
                const count=min===max ? 1 : 5;
                const breaks=Array.from({length:count+1},(_,i)=>i===count?max:min+(max-min)*i/count);
                scales.set(key,{min,max,n,breaks,colors:count===1?[spec.palette[2]]:spec.palette});
            }
            return result;
        }
        function classify(scale,value) {
            if (!scale || !positive(value) || value<scale.min || value>scale.max) return -1;
            for(let i=0;i<scale.colors.length-1;i++) if(value<scale.breaks[i+1]) return i;
            return scale.colors.length-1;
        }
        const missing={key:'missing',color:'#9ca3af',dash:true};
        function paint(model,feature,mode) {
            const row=model.rows.get(feature);
            if (!row) return missing;
            if (mode==='eligibility') {
                if(row.kind==='included') return {key:'included',color:'#14b8a6',dash:false};
                if(row.kind==='excluded') return {key:'excluded',color:'#f59e0b',dash:true};
                return {key:'strict',color:'#94a3b8',dash:true};
            }
            if (row.kind!=='included') return missing;
            const scale=model.scales.get(mode),i=classify(scale,row.values[mode]);
            return i<0 ? missing : {key:mode+':'+i,color:scale.colors[i],dash:false};
        }
        return {metrics,build,classify,paint};
    })();
