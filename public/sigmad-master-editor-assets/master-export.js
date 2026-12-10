/* SIGMAD V0.13.5 — Exportación de segmentación. Exclusivamente GET.
 * El servidor es la fuente de verdad. No usa geometrías de borradores.
 */
(() => {
 'use strict';
 const cfg=window.SIGMAD_MASTER_EDITOR_CONFIG;
 const panel=document.getElementById('me-export-panel');
 if(!cfg||!panel)return;
 const $=id=>document.getElementById(id);
 const buttons=[$('me-export-full'),$('me-export-reviewed'),$('me-export-audit')];
 const say=(s,error=false)=>{$('me-export-status').textContent=s;$('me-export-status').dataset.error=error?'yes':'no';};
 const fail=s=>{throw new Error(s);};
 const sha=async bytes=>Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',bytes)),b=>b.toString(16).padStart(2,'0')).join('');
 const statuses=new Set(['pending','edited','added','split','rejected','accepted','superseded']);
 const guard=()=>{
   const s=window.SIGMAD_MASTER_BRUSH_BRIDGE?.state;
   if(!s?.map)fail('Espera a que el editor esté listo.');
   if(s.dirty||s.busy||s.saveUncertain)fail('Guarda y verifica el trabajo pendiente o descarta el borrador antes de exportar.');
 };
 function featureId(f){
   const p=f?.properties,id=p?.annotation_uuid;
   if(f?.type!=='Feature'||typeof id!=='string'||!id||!statuses.has(p.review_status)||!['Polygon','MultiPolygon'].includes(f.geometry?.type))fail('Anotación incompatible.');
   return id;
 }
 function merge(base,edits){
   if(base?.type!=='FeatureCollection'||!Array.isArray(base.features)||base.features.length!==Number(cfg.expectedCount))fail('Cantidad o formato de base incompatible.');
   if(edits?.base_sha256!==cfg.baseSha||!Array.isArray(edits.changes))fail('Las revisiones no corresponden a esta base.');
   const map=new Map(),seen=new Set(),legacy=[];
   for(const f of base.features){
     const id=featureId(f);
     if(map.has(id))fail('UUID duplicado en base: '+id);
     map.set(id,f);
     if(f.properties.review_status==='split')legacy.push(id);
   }
   let replaced=0,added=0;
   for(const c of edits.changes){
     const id=featureId(c.feature);
     if(c.annotation_uuid!==id||seen.has(id)||!Number.isInteger(c.revision_no)||c.revision_no<1||c.feature.properties.master_revision!==c.revision_no)fail('Revisión incompatible: '+id);
     seen.add(id);
     if(map.has(id))replaced++;
     else {if(!id.startsWith('master:'))fail('Anotación nueva sin identidad maestra: '+id);added++;}
     map.set(id,c.feature);
   }
   const full=Array.from(map.values());
   return {full,legacy,replaced,added,versioned:seen.size};
 }
 function candidates(result){
   return result.full.filter(f=>['edited','added','accepted'].includes(f.properties.review_status));
 }
 function audit(result){
   const subset=candidates(result), legacy=new Set(result.legacy);
   const stats={total:result.full.length,candidates:subset.length,versioned:result.versioned,holes:0,multipolygons:0,legacy_split:0,unknown_species:0,pinus_lawsonii:0,status_counts:{}};
   for(const f of result.full){const k=f.properties.review_status;stats.status_counts[k]=(stats.status_counts[k]||0)+1;}
   for(const f of subset){
     const g=f.geometry,p=f.properties,polys=g.type==='Polygon'?[g.coordinates]:g.coordinates;
     if(polys.some(r=>r.length>1))stats.holes++;
     if(g.type==='MultiPolygon')stats.multipolygons++;
     if(legacy.has(p.annotation_uuid)||p.master_split_requires_validation)stats.legacy_split++;
     if(!p.species||p.species==='ND')stats.unknown_species++;
     if(p.species==='PL')stats.pinus_lawsonii++;
   }
   return stats;
 }
 function showAudit(stats){
   const el=$('me-export-audit-summary');
   el.hidden=false;
   el.textContent=[
     stats.total+' anotaciones · '+stats.versioned+' versionadas',
     stats.candidates+' candidatas (corregidas, nuevas, aceptadas)',
     (stats.status_counts.pending||0)+' pendientes · '+(stats.status_counts.rejected||0)+' rechazadas · '+(stats.status_counts.split||0)+' fusiones históricas pendientes',
     stats.holes+' con huecos · '+stats.multipolygons+' multipolígonos',
     stats.legacy_split+' candidatas con división por verificar',
     stats.pinus_lawsonii+' Pinus lawsonii · '+stats.unknown_species+' especie ND',
     'Control estructural; no verifica topología ni cobertura de sectores.'
   ].join('\n');
 }
 function makeExport(result,mode){
   const features=mode==='effective'?result.full:candidates(result);
   const counts={};
   for(const f of features){const s=f.properties.review_status;counts[s]=(counts[s]||0)+1;}
   return {type:'FeatureCollection',features,sigmad_export:{
     schema:'sigmad-segmentation-snapshot-v0135',analysis_uuid:cfg.analysisUuid,
     base_revision:Number(cfg.baseRevision),base_sha256:cfg.baseSha,geometry_crs:'EPSG:4326',crs:'EPSG:4326',mode,
     only_current_geometry_reviews:false,is_field_ground_truth:false,
     base_count:Number(cfg.expectedCount),versioned_count:result.versioned,replaced_count:result.replaced,new_count:result.added,
     effective_count:result.full.length,export_count:features.length,status_counts:counts,
     legacy_split_requires_verification:result.legacy,exported_at_utc:new Date().toISOString(),
     training_approved:false,annotation_completeness_verified:false,quality_summary:audit(result),
     warning:'Instantánea persistida, no dataset listo para entrenar. Revisar regiones completas, especies, divisiones y dictámenes. Áreas históricas no recalculadas; no se verifica topología en navegador.'
   }};
 }
 async function get(url){
   const parsed=new URL(url,location.origin);
   if(parsed.origin!==location.origin)fail('Origen de descarga no permitido.');
   const r=await fetch(parsed.href,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json, application/geo+json'}});
   if(!r.ok)fail('Error de lectura HTTP '+r.status);
   return r;
 }
 function download(bytes,name,type){
   const url=URL.createObjectURL(new Blob([bytes],{type}));
   const a=document.createElement('a');a.href=url;a.download=name;
   document.body.appendChild(a);a.click();a.remove();
   setTimeout(()=>URL.revokeObjectURL(url),60000);
 }
 let busy=false;
 async function run(mode){
   if(busy)return;
   busy=true;buttons.forEach(b=>b.disabled=true);
   try{
     guard();
     if(!window.isSecureContext||!window.crypto?.subtle)fail('Se requiere HTTPS para verificar el SHA-256.');
     say('Leyendo base y revisiones persistidas…');
     const baseResponse=await get(cfg.annotationsUrl);
     const bytes=await baseResponse.arrayBuffer();
     if(await sha(bytes)!==cfg.baseSha)fail('SHA-256 de base no coincide. Exportación cancelada.');
     const base=JSON.parse(new TextDecoder('utf-8',{fatal:true}).decode(bytes));
     const edits=await (await get(cfg.changesUrl)).json();
     const result=merge(base,edits);
     guard();
     showAudit(audit(result));
     if(mode==='audit'){say('Consulta actualizada desde el servidor. No se descargó ni modificó ningún archivo.');return;}
     const fc=makeExport(result,mode);
     const text=JSON.stringify(fc);
     const encoded=new TextEncoder().encode(text);
     const digest=await sha(encoded);
     guard();
     const prefix=mode==='effective'?'SIGMAD_MASTER_EFFECTIVE':'SIGMAD_geometrias_corregidas';
     const suffix=new Date().toISOString().replace(/[:.]/g,'-');
     const filename=prefix+'_'+cfg.analysisUuid+'_'+suffix+'.geojson';
     download(encoded,filename,'application/geo+json');
     say('Descarga iniciada: '+fc.features.length+' anotaciones · '+result.versioned+' versionadas. SHA-256: '+digest+'. No incluye borradores.');
   }catch(e){say(e.message||String(e),true);}
   finally{busy=false;buttons.forEach(b=>b.disabled=false);}
 }
 buttons[0].addEventListener('click',()=>void run('effective'));
 buttons[1].addEventListener('click',()=>void run('reviewed_exploratory'));
 buttons[2].addEventListener('click',()=>void run('audit'));
})();
