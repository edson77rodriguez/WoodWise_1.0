/* SIGMAD V0.13.6 — Revisión operativa de segmentación. Sin rutas nuevas.
 * Las únicas escrituras usan el guardado normal del Editor Maestro, por acción explícita.
 * Las envolventes y el avance por centro de BBOX NO certifican cobertura ni topología.
 */
(function(root){
 'use strict';
 const ACTIVE=new Set(['pending','edited','added','accepted','split']);
 const CANDIDATE=new Set(['edited','added','accepted']);
 const validExtent=e=>Array.isArray(e)&&e.length===4&&e.every(Number.isFinite)&&e[2]>e[0]&&e[3]>e[1];
 const area=e=>(e[2]-e[0])*(e[3]-e[1]);
 function cell(e,size){return [Math.floor((e[0]+e[2])/2/size),Math.floor((e[1]+e[3])/2/size)];}
 function analyze(rows,size=50,threshold=.25){
   if(![25,50,100].includes(size))throw Error('Tamaño de celda no permitido.');
   const ids=new Set(), sectors=new Map(), invalid=[], active=[], hits=new Map();
   for(const r of rows){
     if(!r.id||ids.has(r.id))throw Error('Identificador ausente o duplicado.');ids.add(r.id);
     if(!validExtent(r.extent)){invalid.push(r.id);continue;}
     const [x,y]=cell(r.extent,size), key=x+':'+y;
     if(!sectors.has(key))sectors.set(key,{key,x,y,total:0,pending:0,candidates:0,split:0,splitAlerts:0,rejected:0,superseded:0,unknown:0,versioned:0,overlap:0,edge:0,other:0});
     const s=sectors.get(key);s.total++;r.cell=key;
     if(r.status==='pending')s.pending++;
     else if(CANDIDATE.has(r.status))s.candidates++;
     else if(r.status==='split')s.split++;
     else if(r.status==='rejected')s.rejected++;
     else if(r.status==='superseded')s.superseded++;
     else s.other++;
     if(ACTIVE.has(r.status)){
       active.push(r);
       if(r.status==='split'||r.splitWarning)s.splitAlerts++;
       if(!r.visibility||r.visibility==='ND')s.unknown++;
       if(r.extent[0]<x*size||r.extent[1]<y*size||r.extent[2]>(x+1)*size||r.extent[3]>(y+1)*size)s.edge++;
     }
     if(r.revision>0)s.versioned++;
   }
   active.sort((a,b)=>a.extent[0]-b.extent[0]||a.id.localeCompare(b.id));
   let pairs=0;
   for(let i=0;i<active.length;i++){
     const a=active[i],e=a.extent;
     for(let j=i+1;j<active.length&&active[j].extent[0]<e[2];j++){
       const b=active[j],f=b.extent,w=Math.min(e[2],f[2])-Math.max(e[0],f[0]),h=Math.min(e[3],f[3])-Math.max(e[1],f[1]);
       if(w<=0||h<=0)continue;
       const fraction=w*h/Math.min(area(e),area(f));
       if(fraction>=threshold){pairs++;for(const [r,other] of [[a,b],[b,a]]){const old=hits.get(r.id);if(!old||fraction>old.fraction)hits.set(r.id,{other:other.id,fraction});}}
     }
   }
   for(const r of active)if(hits.has(r.id))sectors.get(r.cell).overlap++;
   return {sectors:[...sectors.values()].sort((a,b)=>(b.pending+b.splitAlerts)-(a.pending+a.splitAlerts)||b.overlap-a.overlap||a.x-b.x||a.y-b.y),invalid,hits,pairs};
 }
 function eligible(r,mode,hits){
   if(mode==='pending')return r.status==='pending';
   if(mode==='candidate')return CANDIDATE.has(r.status);
   if(mode==='split')return r.status==='split'||(CANDIDATE.has(r.status)&&r.splitWarning);
   if(mode==='overlap')return ACTIVE.has(r.status)&&hits.has(r.id);
   if(mode==='unknown')return ACTIVE.has(r.status)&&(!r.visibility||r.visibility==='ND');
   if(mode==='difficult')return ACTIVE.has(r.status)&&['D','MD'].includes(r.visibility);
   return ACTIVE.has(r.status);
 }
 const core={analyze,eligible,validExtent,cell};
 if(typeof module==='object'&&module.exports){module.exports=core;return;}
 const $=id=>document.getElementById(id),panel=$('me-dq-panel'),cfg=root.SIGMAD_MASTER_EDITOR_CONFIG;
 if(!panel||!cfg)return;
 const bridge=()=>root.SIGMAD_MASTER_BRUSH_BRIDGE;
 const state=()=>bridge()?.state;
 const idOf=f=>String(f?.get('annotation_uuid')||'');
 const say=(msg,error=false)=>{const el=$('me-dq-message');el.textContent=msg;el.dataset.error=error?'yes':'no';};
 const blocked=()=>{const s=state();return !s?.map||s.dirty||s.busy||s.saveUncertain||s.selectedIsNew||!!s.invalid||!!s.outside||!/^EPSG:(326|327)\d{2}$/.test(s.crs||'');};
 let result=null, rows=[],timer=null,stale=true,reviewSelection='',legacyIds=null,legacyLoading=false;
 const noteDrafts=new Map();let pendingNote=null;
 const size=()=>Number($('me-dq-size').value);
 const label=f=>String(f.get('source_operational_id')||f.get('operational_id')||idOf(f));
 function refresh(){
   if(blocked()){stale=true;render();return;}
   const s=state();
   try{
     rows=s.features.map(f=>({id:idOf(f),f,status:String(f.get('review_status')||'pending'),visibility:f.get('visibility')||'ND',species:f.get('species')||'ND',revision:Number(f.get('master_revision'))||0,extent:f.getGeometry()?.getExtent()?.slice(),splitWarning:!!(legacyIds?.has(idOf(f))||f.get('master_split_requires_validation')||f.get('master_split_parent_uuid')||f.get('master_split_children')?.length)}));
     result=analyze(rows,size());stale=false;
     const selected=$('me-dq-sector').value;
     const options=[new Option('Todos los sectores','')];
     for(const x of result.sectors)options.push(new Option(`${x.x*size()}, ${x.y*size()} · ${x.pending} pendientes / ${x.splitAlerts} alertas división`,x.key));
     $('me-dq-sector').replaceChildren(...options);
     $('me-dq-sector').value=result.sectors.some(x=>x.key===selected)?selected:'';
     render();
   }catch(e){result=null;stale=true;render();say(e.message,true);}
 }
 function visible(r){
   const s=state();if(!s)return false;
   if(s.sectorFilter&&root.SIGMAD_SECTOR_CORE?.idForExtent(r.extent,s.sectorSize)!==s.sectorFilter)return false;
   if(s.filterStatus!=='all'&&s.filterStatus!==r.status)return false;
   if(s.filterSpecies!=='all'&&s.filterSpecies!==r.species)return false;
   if(s.query&&![label(r.f),r.id,r.f.get('field_tree_id')].some(v=>String(v||'').toLowerCase().includes(s.query)))return false;
   return true;
 }
 function queue(){
   if(!result||stale)return [];
   const sector=$('me-dq-sector').value,mode=$('me-dq-mode').value;
   const ranks=new Map(result.sectors.map((s,i)=>[s.key,i]));
   return rows.filter(r=>validExtent(r.extent)&&(!sector||r.cell===sector)&&eligible(r,mode,result.hits)&&visible(r))
     .sort((a,b)=>ranks.get(a.cell)-ranks.get(b.cell)||a.id.localeCompare(b.id,undefined,{numeric:true}));
 }
 function render(){
   const unsafe=blocked()||stale||!result;
   const q=unsafe?[]:queue(),f=state()?.selected,id=idOf(f),r=rows.find(x=>x.id===id),sector=result?.sectors.find(x=>x.key===$('me-dq-sector').value);
   if(id!==reviewSelection){$('me-dq-note').value=noteDrafts.get(id)||'';reviewSelection=id;}
   $('me-dq-summary').textContent=unsafe?'Esperando una capa limpia y verificable.':`${rows.length} anotaciones · ${result.sectors.length} celdas con anotaciones · ${q.length} en esta cola`;
   $('me-dq-detail').textContent=unsafe?'Guarda y verifica los cambios pendientes antes de navegar o exportar.':sector?`${sector.total} registros · ${sector.pending} pendientes · ${sector.candidates} candidatas · ${sector.splitAlerts} alertas división · ${sector.overlap} con alerta BBOX · ${sector.edge} cruzan el límite. ${sector.pending+sector.splitAlerts===0?(legacyIds?'Sin pendientes o alertas de división conocidas; cobertura NO verificada.':'Sin pendientes o alertas declaradas; falta consultar linaje V67.') :''}`:`${result.pairs} pares BBOX candidatos · ${result.invalid.length} envolventes no válidas. No es IoU de máscaras.`;
   const pos=q.findIndex(x=>x.id===id), hit=result?.hits.get(id);
   $('me-dq-selected').textContent=f?`${label(f)} · ${f.get('review_status')} · ${pos>=0?`${pos+1}/${q.length} en la cola`:'fuera de esta cola'}${hit&&!unsafe?` · BBOX: ${(100*hit.fraction).toFixed(1)}% con ${hit.other}`:''}`:'Sin copa seleccionada.';
   for(const k of ['me-dq-prev','me-dq-next'])$(k).disabled=unsafe||!q.length;
   $('me-dq-fit').disabled=unsafe||!sector;
   $('me-dq-csv').disabled=unsafe;
   const canInspect=!!(!unsafe&&r&&(CANDIDATE.has(r.status)||r.status==='pending'));
   $('me-dq-note-save').disabled=!canInspect;
   $('me-dq-dictamen').disabled=!canInspect||!r.revision;
   $('me-dq-legacy').disabled=unsafe||legacyLoading||!!legacyIds;
   $('me-dq-legacy-state').textContent=legacyIds?`${legacyIds.size} fusiones históricas identificadas desde la base verificada.`:'Linaje V67 aún no consultado; la cola solo muestra fusiones y alertas declaradas en la capa actual.';
   if(unsafe)say('Navegación suspendida mientras el editor tiene cambios, está ocupado o no se ha verificado.');
 }
 function schedule(){stale=true;clearTimeout(timer);timer=setTimeout(refresh,120);}
 function navigate(dir){
   if(blocked()||stale){say('Guarda o descarta el borrador antes de navegar.',true);return;}
   const q=queue();if(!q.length){say('No hay copas en esta cola. Revisa los filtros del explorador.');return;}
   const idx=q.findIndex(r=>r.id===idOf(state().selected));
   const target=q[idx<0?(dir>0?0:q.length-1):(idx+dir+q.length)%q.length];
   $('me-tool-inspect').click();if(blocked())return;
   bridge().selectFeature(target.f,true);render();say('Copa seleccionada: '+label(target.f)+'.');
 }
 function inspectNote(){
   if(blocked()||stale)return;
   const f=state().selected,r=rows.find(x=>x.id===idOf(f));
   if(!r||(!CANDIDATE.has(r.status)&&r.status!=='pending'))return;
   const note=$('me-dq-note').value.trim();if(note.length<20){say('Escribe una observación visual real de al menos 20 caracteres.',true);return;}
   const field=$('me-form-note'),reason=$('me-form-reason');
   const entry='[Inspección visual sin redibujar] '+note;
   if(field.value.split('\n').includes(entry)){say('Esta nota ya está en el inspector. No se duplicó.',true);return;}
   const combined=(field.value?field.value+'\n':'')+entry;
   if(combined.length>1000){say('La nota completa excede 1000 caracteres. Usa el inspector para editarla sin perder información.',true);return;}
   if(field.disabled||reason.disabled){say('El inspector no permite editar esta copa.',true);return;}
   $('me-tool-inspect').click();if(blocked()||state().selected!==f)return;
   field.value=combined;reason.value='Inspección visual documentada sin cambiar el contorno.';
   field.dispatchEvent(new Event('input',{bubbles:true}));
   // El editor original conserva el borrador, comprueba la revisión y verifica el recibo.
   if(!state().dirty||$('me-save').disabled){say('No se pudo preparar el guardado. Consulta el inspector.',true);return;}
   pendingNote={id:r.id,previousRevision:r.revision,note};$('me-save').click();say('Guardado solicitado al editor. Comprueba su confirmación de servidor; no se cambia el estado ni se emite dictamen.');
 }
 async function loadLegacy(){
   if(blocked()||legacyLoading||legacyIds)return;
   legacyLoading=true;render();
   try{
     const u=new URL(cfg.annotationsUrl,location.origin);if(u.origin!==location.origin||!root.crypto?.subtle)throw Error('Se requiere origen local HTTPS.');
     const response=await fetch(u.href,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/geo+json, application/json'}});if(!response.ok)throw Error('HTTP '+response.status);
     const bytes=await response.arrayBuffer(),hash=Array.from(new Uint8Array(await root.crypto.subtle.digest('SHA-256',bytes)),x=>x.toString(16).padStart(2,'0')).join('');
     if(hash!==cfg.baseSha)throw Error('Hash de la base incompatible.');
     const fc=JSON.parse(new TextDecoder('utf-8',{fatal:true}).decode(bytes));
     if(fc.type!=='FeatureCollection'||!Array.isArray(fc.features)||fc.features.length!==Number(cfg.expectedCount))throw Error('Base incompatible.');
     legacyIds=new Set(fc.features.filter(f=>f.properties?.review_status==='split').map(f=>f.properties.annotation_uuid));
     schedule();say('Linaje histórico leído y verificado. Selecciona la cola de fusiones.');
   }catch(e){say('No se pudo consultar el linaje: '+e.message,true);}
   finally{legacyLoading=false;render();}
 }
 function openDictamen(){
   if(blocked()||stale)return;
   const f=state().selected,r=rows.find(x=>x.id===idOf(f));if(!r||!r.revision)return;
   const inspector=$('me-map-open-inspector');if(inspector&&inspector.getClientRects().length)inspector.click();
   const target=$('me-geometry-review');
   // No se fuerza ningún dictamen ni se toca el botón de aprobación.
   if(target?.getClientRects().length){target.scrollIntoView({block:'nearest'});$('me-gr-reason')?.focus();}
   say('Abre Campo y QA → Revisión científica controlada. Confirma la evidencia y el motivo; usa el dictamen original.');
 }
 function csv(){
   if(blocked()||stale||!result)return;
   const header=['analysis_uuid','base_sha256','crs','cell_m','utm_min_x','utm_min_y','total','pending','candidates','split','split_alerts','rejected','superseded','versioned','visibility_unknown','bbox_alert_crowns','cross_cell','other','legacy_lineage_loaded','coverage_verified','training_approved'];
   const lines=[header.join(',')];for(const x of result.sectors)lines.push([cfg.analysisUuid,cfg.baseSha,state().crs,size(),x.x*size(),x.y*size(),x.total,x.pending,x.candidates,x.split,x.splitAlerts,x.rejected,x.superseded,x.versioned,x.unknown,x.overlap,x.edge,x.other,!!legacyIds,false,false].join(','));
   const url=URL.createObjectURL(new Blob(['\ufeff'+lines.join('\r\n')],{type:'text/csv;charset=utf-8'})),a=document.createElement('a');
   a.href=url;a.download='SIGMAD_sectores_operativos_'+new Date().toISOString().replace(/[:.]/g,'-')+'.csv';document.body.appendChild(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),60000);say('CSV del inventario cargado en esta sesión; no certifica cobertura.');
 }
 $('me-dq-refresh').addEventListener('click',refresh);
 $('me-dq-size').addEventListener('change',refresh);
 for(const k of ['me-dq-mode','me-dq-sector'])$(k).addEventListener('change',render);
 $('me-dq-prev').addEventListener('click',()=>navigate(-1));$('me-dq-next').addEventListener('click',()=>navigate(1));
 $('me-dq-note').addEventListener('input',()=>{if(reviewSelection)noteDrafts.set(reviewSelection,$('me-dq-note').value);});
 $('me-dq-legacy').addEventListener('click',loadLegacy);
 $('me-dq-note-save').addEventListener('click',inspectNote);$('me-dq-dictamen').addEventListener('click',openDictamen);
 $('me-dq-fit').addEventListener('click',()=>{if(blocked()||stale)return;const x=result?.sectors.find(s=>s.key===$('me-dq-sector').value);if(!x)return;const n=size(),map=state().map;map.getView().fit([x.x*n,x.y*n,(x.x+1)*n,(x.y+1)*n],{size:map.getSize(),padding:[24,24,24,24],duration:250});say('Celda UTM enfocada. No se modificaron los filtros del mapa.');});
 $('me-dq-csv').addEventListener('click',csv);
 for(const evt of ['brush-bridge','inventory-changed','feature-replaced','draft-discarded'])root.addEventListener('sigmad:master:'+evt,schedule);
 root.addEventListener('sigmad:master:selection-changed',render);
 root.addEventListener('sigmad:master:safety',e=>{
   const d=e.detail||{};if(pendingNote&&d.kind==='saved'&&d.annotation_uuid===pendingNote.id&&d.revision_no>pendingNote.previousRevision){
     const current=state()?.featureIndex?.get(pendingNote.id);
     if(String(current?.get('note')||'').includes('[Inspección visual sin redibujar] '+pendingNote.note)){noteDrafts.delete(pendingNote.id);if(reviewSelection===pendingNote.id)$('me-dq-note').value='';pendingNote=null;say('Nota confirmada por el guardado del editor. Dictamen separado.');}
   }
   if(blocked()){stale=true;render();}else if(stale)schedule();else render();});
 for(const k of ['me-search','me-status-filter','me-species-filter','me-clear-filters','me-sector-clear','me-sector-next','me-sector-rows','me-sector-size']){
   const el=$(k);if(el)for(const evt of ['input','change','click'])el.addEventListener(evt,()=>setTimeout(render,0));
 }
 panel.addEventListener('toggle',()=>{if(panel.open)refresh();});
 if(bridge())schedule();
})(typeof window==='object'?window:globalThis);
