/* SIGMAD V0.13.8 — Actas locales de inspección de cobertura. GET únicamente.
 * No certifica cobertura, no aprueba entrenamiento, no cambia anotaciones. */
(function(root){
'use strict';
const statuses=new Set(['pending','edited','added','accepted','split','rejected','superseded']);
const candidate=new Set(['edited','added','accepted']);
const valid=e=>Array.isArray(e)&&e.length===4&&e.every(Number.isFinite)&&e[0]<e[2]&&e[1]<e[3];
const intersects=(a,b)=>a[0]<=b[2]&&a[2]>=b[0]&&a[1]<=b[3]&&a[3]>=b[1];
const contains=(a,b)=>a[0]<=b[0]&&a[1]<=b[1]&&a[2]>=b[2]&&a[3]>=b[3];
const id=f=>f?.properties?.annotation_uuid;
const stable=x=>JSON.stringify(x,(_,v)=>v&&typeof v==='object'&&!Array.isArray(v)?Object.fromEntries(Object.keys(v).sort().map(k=>[k,v[k]])):v);
function merge(base,edits,hash,count){
 if(base?.type!=='FeatureCollection'||!Array.isArray(base.features)||base.features.length!==count||edits?.base_sha256!==hash||!Array.isArray(edits.changes))throw Error('Base o revisiones incompatibles.');
 const m=new Map(),legacy=new Set(),seen=new Set();
 function check(f){if(f?.type!=='Feature'||typeof id(f)!=='string'||!id(f)||!statuses.has(f.properties.review_status)||!['Polygon','MultiPolygon'].includes(f.geometry?.type))throw Error('Anotación incompatible.');}
 for(const f of base.features){check(f);if(m.has(id(f)))throw Error('UUID duplicado en base.');m.set(id(f),f);if(f.properties.review_status==='split')legacy.add(id(f));}
 for(const c of edits.changes){const f=c.feature;check(f);if(c.annotation_uuid!==id(f)||seen.has(id(f))||!Number.isInteger(c.revision_no)||c.revision_no<1||f.properties.master_revision!==c.revision_no||(!m.has(id(f))&&!id(f).startsWith('master:')))throw Error('Revisión incompatible: '+id(f));seen.add(id(f));m.set(id(f),f);}
 return {features:[...m.values()].sort((a,b)=>id(a)<id(b)?-1:id(a)>id(b)?1:0),legacy};
}
function bounds(f,project){
 const polys=f.geometry.type==='Polygon'?[f.geometry.coordinates]:f.geometry.coordinates;let e=[Infinity,Infinity,-Infinity,-Infinity];
 if(!Array.isArray(polys)||!polys.length)throw Error('Geometría vacía.');
 for(const p of polys){if(!Array.isArray(p)||!p.length)throw Error('Polígono vacío.');for(const ring of p){if(!Array.isArray(ring)||ring.length<4)throw Error('Anillo incompatible.');for(const point of ring){if(!Array.isArray(point)||point.length<2||!Number.isFinite(point[0])||!Number.isFinite(point[1])||Math.abs(point[0])>180||Math.abs(point[1])>90)throw Error('Coordenadas WGS84 inválidas.');const [x,y]=project(point);if(!Number.isFinite(x)||!Number.isFinite(y))throw Error('Proyección inválida.');e=[Math.min(e[0],x),Math.min(e[1],y),Math.max(e[2],x),Math.max(e[3],y)];}}}
 if(!valid(e))throw Error('Envolvente inválida.');return e;
}
function inspect(rows,e){
 if(!valid(e))throw Error('Región inválida.');
 const hits=rows.filter(r=>intersects(r.extent,e));
 const active=hits.filter(r=>!['rejected','superseded'].includes(r.status));
 const pending=active.filter(r=>r.status==='pending'),split=active.filter(r=>r.split),cross=active.filter(r=>!contains(e,r.extent));
 return {hits,active,pending,split,cross,candidates:active.filter(r=>candidate.has(r.status)),rejected:hits.filter(r=>r.status==='rejected'),eligible:!pending.length&&!split.length&&active.every(r=>candidate.has(r.status))};
}
function region(center,size){if(!Array.isArray(center)||!center.every(Number.isFinite)||![25,50,100].includes(size))throw Error('Celda inválida.');const x=Math.floor(center[0]/size)*size,y=Math.floor(center[1]/size)*size;return [x,y,x+size,y+size];}
const core={merge,bounds,inspect,region,stable,valid,contains,intersects};if(typeof module==='object'&&module.exports){module.exports=core;return;}
const $=id=>document.getElementById(id),cfg=root.SIGMAD_MASTER_EDITOR_CONFIG,panel=$('me-cov-panel');if(!cfg||!panel)return;
const state=()=>root.SIGMAD_MASTER_BRUSH_BRIDGE?.state;
const blocked=()=>{const s=state();return !s?.map||s.dirty||s.busy||s.saveUncertain||s.selectedIsNew||!!s.invalid||!!s.outside||!/^EPSG:(326|327)\d{2}$/.test(s.crs||'');};
const key='sigmad:coverage:v0137:'+cfg.analysisUuid+':'+cfg.baseSha;
// Una acción explícita confirma toda la declaración visible; no hay casillas ocultas.
let records=[],storageOK=true,base=null,selected=null,review=null,busy=false,layer=null,source=null,epoch=0;
const say=(m,error=false)=>{$('me-cov-message').textContent=m;$('me-cov-message').dataset.error=error?'yes':'no';};
try{const raw=JSON.parse(localStorage.getItem(key)||'[]');if(!Array.isArray(raw)||raw.some(r=>!valid(r.extent)||typeof r.fingerprint!=='string'||typeof r.id!=='string'||r.analysis_uuid!==cfg.analysisUuid||r.base_sha256!==cfg.baseSha))throw Error('Actas locales incompatibles.');records=raw;}catch(e){storageOK=false;say('No se puede leer el almacenamiento local: '+e.message,true);}
const hash=async text=>Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',typeof text==='string'?new TextEncoder().encode(text):text)),v=>v.toString(16).padStart(2,'0')).join('');
async function get(url){const u=new URL(url,location.origin);if(u.origin!==location.origin)throw Error('Origen no permitido.');const r=await fetch(u,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json, application/geo+json'}});if(!r.ok)throw Error('HTTP '+r.status);return r;}
function guard(){if(blocked())throw Error('Guarda o descarta los cambios y verifica el servidor antes de continuar.');if(!root.isSecureContext||!root.crypto?.subtle)throw Error('Se requiere HTTPS.');}
function sameScene(features){const s=state();if(s.features.length!==features.length)return false;return features.every(f=>{const v=s.featureIndex.get(id(f));return v&&Number(v.get('master_revision')||0)===Number(f.properties.master_revision||0)&&v.get('review_status')===f.properties.review_status;});}
async function snapshot(){
 guard();const crs=state().crs;
 if(!base){const bytes=await (await get(cfg.annotationsUrl)).arrayBuffer();if(await hash(bytes)!==cfg.baseSha)throw Error('Huella de base incompatible.');base=JSON.parse(new TextDecoder('utf-8',{fatal:true}).decode(bytes));}
 const edits=await (await get(cfg.changesUrl)).json(),data=merge(base,edits,cfg.baseSha,Number(cfg.expectedCount));
 guard();if(crs!==state().crs||!sameScene(data.features))throw Error('El servidor y el mapa no tienen las mismas revisiones. Recarga el editor.');
 const result=await Promise.all(data.features.map(async f=>{const p=f.properties;return {id:id(f),status:p.review_status,revision:Number(p.master_revision||0),split:p.review_status==='split'||data.legacy.has(id(f))||!!(p.master_split_requires_validation||p.master_split_parent_uuid||p.master_split_children?.length),extent:bounds(f,pt=>root.proj4('EPSG:4326',crs,pt)),digest:await hash(stable(f))};}));
 guard();if(!sameScene(data.features))throw Error('La escena cambió durante la consulta.');return {rows:result,crs,digest:await hash(stable(result.map(r=>[r.id,r.digest])))};
}
const fingerprint=async (e,snap,report)=>hash(stable({analysis_uuid:cfg.analysisUuid,base_sha256:cfg.baseSha,crs:snap.crs,extent:e,features:report.hits.map(r=>[r.id,r.digest])}));
const recordId=e=>e.join(':');
function clearChecks(){$('me-cov-note').value='';}
function invalidate(){epoch++;review=null;clearChecks();render();}
function draw(){if(!selected||!state()?.map)return;if(!source){source=new ol.source.Vector();layer=new ol.layer.Vector({source,style:new ol.style.Style({stroke:new ol.style.Stroke({color:'#00d6e3',width:3,lineDash:[8,4]})})});layer.setZIndex(100);state().map.addLayer(layer);}source.clear();source.addFeature(new ol.Feature(ol.geom.Polygon.fromExtent(selected)));layer.setVisible(panel.open);}
function focus(){if(blocked()||!selected)return;draw();state().map.getView().fit(selected,{size:state().map.getSize(),padding:[28,28,28,28],duration:200});}
function setRegion(e){if(!valid(e)||!contains(state().extent,e))throw Error('La celda sale de la extensión rectangular del ortomosaico. Selecciona otra celda o reduce el tamaño.');selected=e.slice();invalidate();draw();focus();say('Celda enfocada. Inspecciona toda la región con y sin máscaras.');}
function render(){
 const unsafe=blocked()||busy,rr=review?.report,s=state();
 const unfiltered=s?.filterStatus==='all'&&s?.filterSpecies==='all'&&!s?.query&&!s?.sectorFilter&&s?.masks;
 for(const k of ['me-cov-center','me-cov-sector'])$(k).disabled=unsafe;
 $('me-cov-export').disabled=unsafe||!records.length;
 $('me-cov-load').disabled=unsafe||!$('me-cov-records').value;
 $('me-cov-audit').disabled=unsafe||!selected;
 $('me-cov-result').hidden=!selected;
 $('me-cov-selected').textContent=selected?`Zona de ${selected[2]-selected[0]} × ${selected[3]-selected[1]} m`:'';
 $('me-cov-counts').textContent=rr?`${rr.candidates.length} ${rr.candidates.length===1?'copa trabajada':'copas trabajadas'} · ${rr.pending.length} ${rr.pending.length===1?'pendiente':'pendientes'}${rr.split.length?' · '+rr.split.length+' por separar':''}`:(busy?'Comprobando zona…':'Actualiza para ver el avance.');
 const issues=rr?[...rr.pending,...rr.split].map(r=>r.id.replace(/^original:/,'')).filter((v,i,a)=>a.indexOf(v)===i):[];
 $('me-cov-list').hidden=!issues.length;
 $('me-cov-list').textContent=issues.length?'Por revisar: '+issues.slice(0,8).join(', ')+(issues.length>8?' y '+(issues.length-8)+' más.':''):'';
 $('me-cov-unfiltered').hidden=!selected||!!unfiltered;
 $('me-cov-unfiltered').disabled=unsafe;
 $('me-cov-confirm').hidden=!rr?.eligible;
 $('me-cov-confirm-text').textContent=(rr?.eligible&&!rr.active.length?'No hay copas activas registradas. Guarda solo si realmente no hay árboles visibles. ':'')+'Antes de guardar, revisa con y sin máscaras: todas las copas visibles y sus bordes, sin omisiones, fusiones ni duplicados. La imagen debe estar completa. Incluye todas las especies.';
 $('me-cov-save').disabled=unsafe||!storageOK||!rr?.eligible||!unfiltered;
 $('me-cov-save').textContent=busy?'Comprobando…':(rr?.eligible&&!rr.active.length?'Confirmar zona sin árboles':'Marcar zona revisada');
 $('me-cov-total').textContent=records.length+' guardada'+(records.length===1?'':'s');
}
function backup(){const payload={schema:'sigmad-coverage-local-backup-v0137',analysis_uuid:cfg.analysisUuid,base_sha256:cfg.baseSha,exported_at_utc:new Date().toISOString(),training_approved:false,records};const u=URL.createObjectURL(new Blob([JSON.stringify(payload)],{type:'application/json'})),a=document.createElement('a');a.href=u;a.download='SIGMAD_actas_locales_'+new Date().toISOString().replace(/[:.]/g,'-')+'.json';document.body.appendChild(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(u),60000);say('Respaldo local descargado; no se ha comprobado su vigencia.');}
function refreshRecords(){const sel=$('me-cov-records'),old=sel.value;sel.replaceChildren(new Option('Selecciona un acta',''));for(const r of records)sel.add(new Option(`${r.extent[0]}, ${r.extent[1]} · ${r.extent[2]-r.extent[0]} m`,r.id));sel.value=records.some(r=>r.id===old)?old:'';render();}
async function run(fn){if(busy)return;busy=true;render();try{guard();await fn();}catch(e){say(e.message||String(e),true);}finally{busy=false;render();}}
async function audit(){if(!selected)return;const e=selected.slice(),stamp=epoch;review=null;clearChecks();render();say('Consultando base y revisiones actuales…');const snap=await snapshot(),report=inspect(snap.rows,e),fp=await fingerprint(e,snap,report);guard();if(stamp!==epoch)throw Error('El mapa cambió. Repite la inspección.');review={report,fingerprint:fp};say(report.eligible?'Revisa la imagen antes de marcar la zona.':'Termina las copas pendientes o divisiones y actualiza la zona.',!report.eligible);}
function unfilter(){if(blocked()||busy)return;$('me-clear-filters').click();$('me-sector-clear')?.click();if(!state().masks)$('me-toggle-masks').click();render();say('Filtros restablecidos. Alterna máscaras para comprobar omisiones.');}
async function save(){if(!review||!selected||!review.report.eligible||!storageOK)return;const e=selected.slice(),old=review.fingerprint,stamp=epoch,note=$('me-cov-note').value.trim();const snap=await snapshot(),report=inspect(snap.rows,e),fp=await fingerprint(e,snap,report);guard();if(stamp!==epoch||fp!==old||!report.eligible){invalidate();throw Error('Las anotaciones cambiaron. Repite la inspección.');}
 const s=state();if(s.query||s.sectorFilter||s.filterStatus!=='all'||s.filterSpecies!=='all'||!s.masks||note!==$('me-cov-note').value.trim())throw Error('Muestra todas las copas y vuelve a confirmar la zona.');
 const r={id:recordId(e),analysis_uuid:cfg.analysisUuid,base_sha256:cfg.baseSha,crs:snap.crs,extent:e,fingerprint:fp,recorded_at_utc:new Date().toISOString(),note,confirmation_method:'explicit_visual_declaration_v0138',checklist:{imagery_visually_inspected:true,omissions_checked:true,borders_checked:true,false_detections_and_duplicates_checked:true,single_class_tree_crown_scope:true},annotation_refs:report.hits.map(x=>({annotation_uuid:x.id,revision:x.revision,status:x.status,sha256:x.digest})),coverage_declaration:'human_visual_local',coverage_verified:false,training_approved:false};
 const latest=JSON.parse(localStorage.getItem(key)||'[]');if(stable(latest)!==stable(records))throw Error('Las actas cambiaron en otra pestaña. Recarga antes de actualizar.');const next=records.filter(x=>x.id!==r.id).concat(r);localStorage.setItem(key,JSON.stringify(next));records=next;review=null;clearChecks();refreshRecords();say('Zona guardada en este navegador. Puedes continuar con otra.');}
async function exportRegions(){say('Verificando vigencia de todas las actas…');const snap=await snapshot(),features=[],stale=[];for(const r of records){const report=inspect(snap.rows,r.extent);if(r.crs!==snap.crs||!contains(state().extent,r.extent)||!report.eligible||await fingerprint(r.extent,snap,report)!==r.fingerprint){stale.push(r.id);continue;}const [x,y,X,Y]=r.extent;const corners=[[x,y],[X,y],[X,Y],[x,Y],[x,y]].map(p=>root.proj4(snap.crs,'EPSG:4326',p));features.push({type:'Feature',geometry:{type:'Polygon',coordinates:[corners]},properties:{...r,annotation_refs:r.annotation_refs,current_at_export:true}});}guard();const out={type:'FeatureCollection',features,sigmad_export:{schema:'sigmad-coverage-local-v0137',analysis_uuid:cfg.analysisUuid,base_sha256:cfg.baseSha,geometry_crs:'EPSG:4326',native_crs:snap.crs,effective_feature_set_sha256:snap.digest,exported_at_utc:new Date().toISOString(),current_count:features.length,stale_count:stale.length,stale_region_ids:stale,coverage_verified:false,training_approved:false,warning:'Actas locales declarativas, no certificación. Envolventes conservadoras; límites UTM exactos en properties.extent. Verificar imagen válida, cobertura y topología localmente antes de generar dataset.'}};const url=URL.createObjectURL(new Blob([JSON.stringify(out)],{type:'application/geo+json'})),a=document.createElement('a');a.href=url;a.download='SIGMAD_regiones_inspeccionadas_'+cfg.analysisUuid+'_'+new Date().toISOString().replace(/[:.]/g,'-')+'.geojson';document.body.appendChild(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),60000);say(`${features.length} actas vigentes descargadas; ${stale.length} obsoletas excluidas. Conserva el respaldo junto a la capa completa.`);}
$('me-cov-center').onclick=()=>{if(blocked()||busy)return;try{unfilter();setRegion(region(state().map.getView().getCenter(),Number($('me-cov-size').value)));run(audit);}catch(e){say(e.message,true);}};
$('me-cov-sector').onclick=()=>{if(blocked()||busy)return;try{const v=$('me-dq-sector').value.split(':').map(Number),n=Number($('me-dq-size').value);if(v.length!==2||!v.every(Number.isInteger))throw Error('Selecciona una celda en Revisión rápida → Diagnóstico por celda UTM.');unfilter();setRegion([v[0]*n,v[1]*n,(v[0]+1)*n,(v[1]+1)*n]);run(audit);}catch(e){say(e.message,true);}};
$('me-cov-load').onclick=()=>{if(blocked()||busy)return;const r=records.find(r=>r.id===$('me-cov-records').value);if(r)try{unfilter();setRegion(r.extent);run(audit);}catch(e){say(e.message,true);}};
$('me-cov-backup').onclick=backup;
$('me-cov-records').onchange=render;$('me-cov-audit').onclick=()=>run(audit);$('me-cov-save').onclick=()=>run(save);$('me-cov-export').onclick=()=>run(exportRegions);$('me-cov-unfiltered').onclick=unfilter;
$('me-cov-note').addEventListener('input',render);
for(const e of ['feature-replaced','inventory-changed','draft-discarded'])root.addEventListener('sigmad:master:'+e,invalidate);
root.addEventListener('sigmad:master:safety',()=>{if(blocked()){if(review||busy)invalidate();else render();}else render();});
root.addEventListener('sigmad:master:brush-bridge',render);
for(const k of ['me-search','me-status-filter','me-species-filter','me-clear-filters','me-sector-clear','me-sector-rows','me-toggle-masks'])$(k)?.addEventListener('click',()=>setTimeout(render,0));
for(const k of ['me-search','me-status-filter','me-species-filter'])for(const e of ['change','input'])$(k)?.addEventListener(e,()=>setTimeout(render,0));
panel.addEventListener('toggle',()=>{if(layer)layer.setVisible(panel.open);render();});
refreshRecords();
})(typeof window==='object'?window:globalThis);
