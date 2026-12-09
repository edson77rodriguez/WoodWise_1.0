/* SIGMAD V0.12.6 — explorador científico no destructivo.
 * Solo accede al estado de OpenLayers cuando el maestro ha terminado de cargar.
 * Nunca llama endpoints de escritura ni modifica una máscara.
 */
(() => {
 'use strict';
 const $=id=>document.getElementById(id);
 const root=$('me-qa-panel');
 if(!root) return;
 const core=window.SigmadQualityCore;
 if(!core){console.error('SIGMAD QA: falta master-quality-core.js');return;}
 let bridge=null,report=null,rows=[],filter='all',query='',limit=80,runVersion=0,refreshTimer=null;
 const statusLabels={pending:'Pendiente',edited:'Corregida',added:'Nueva',split:'Split histórico',accepted:'Aceptada histórica',rejected:'Rechazada',superseded:'Padre archivado'};
 const issueLabels={geometria:'Geometría inválida',geometria_compleja:'Geometría compleja',muchos_vertices:'Muchos vértices',area_pequena:'Área pequeña',area_grande:'Área grande',split_historico:'Split histórico',especie_no_determinada:'Especie ND',visibilidad_no_documentada:'Visibilidad ND',contorno_sin_confianza:'Confianza ND',campo_repetido:'ID de campo repetido',bbox_candidata:'Envolventes cruzadas',uuid_duplicado:'UUID duplicado'};
 function say(s){$('me-qa-count').textContent=s;}
 function getBridge(){return window.SIGMAD_MASTER_BRUSH_BRIDGE?.state?.source ? window.SIGMAD_MASTER_BRUSH_BRIDGE : null;}
 function currentRaw(){
   const b=getBridge();if(!b)return null;
   const f=b.state.features;
   return f.filter(x=>b.state.source.hasFeature(x)).map(x=>({
     id:String(x.get('annotation_uuid')||''),
     properties:{...x.getProperties(),geometry:undefined},
     geometry:{type:x.getGeometry().getType(),coordinates:x.getGeometry().getCoordinates()}
   }));
 }
 function makeReport(){
   bridge=getBridge();
   if(!bridge){say('Ortomosaico todavía no listo. Intenta nuevamente.');return;}
   const minArea=Number($('me-qa-min').value),maxArea=Number($('me-qa-max').value),overlap=Number($('me-qa-overlap').value)/100;
   if(!Number.isFinite(minArea)||minArea<0||!Number.isFinite(maxArea)||maxArea<=minArea||!Number.isFinite(overlap)||overlap<.01||overlap>.99){
     say('Revisa los umbrales: área mínima >=0, máxima > mínima y BBOX entre 1% y 99%.');return;
   }
   try{
     const raw=currentRaw();if(!raw) return;
     report=core.scan(raw,{minArea,maxArea,candidateRatio:overlap});runVersion++;
     $('me-qa-total').textContent=report.tallies.total;
     $('me-qa-flagged').textContent=report.tallies.flagged;
     $('me-qa-invalid').textContent=report.tallies.invalid;
     $('me-qa-pairs').textContent=report.tallies.bboxPairs;
     const notes=[];
     if(bridge.state.dirty)notes.push('Incluye cambios locales SIN GUARDAR.');
     if(report.tallies.archived)notes.push(report.tallies.archived+' registros inactivos o archivados excluidos de pares.');
     $('me-qa-diagnostic').textContent=notes.join(' ')||'Cálculo terminado sobre las anotaciones cargadas en esta sesión.';
     limit=80;render();
   }catch(e){console.error('SIGMAD QA:',e);say('No se pudo calcular el diagnóstico: '+e.message);}
 }
 function filteredRows(){
   if(!report)return [];
   let a=report.results.filter(r=>{
     if(filter==='all'&&!r.issues.length)return false;
     if(filter==='invalid'&&!r.issues.some(i=>i.type==='geometria'||i.type==='uuid_duplicado'))return false;
     if(filter==='campo'&&!r.issues.some(i=>i.type==='campo_repetido'))return false;
     if(filter==='split'&&!r.issues.some(i=>i.type==='split_historico'))return false;
     if(filter==='area'&&!r.issues.some(i=>i.type==='area_pequena'||i.type==='area_grande'))return false;
     if(filter==='bbox'&&!r.issues.some(i=>i.type==='bbox_candidata'))return false;
     if(filter==='metadata'&&!r.issues.some(i=>['especie_no_determinada','visibilidad_no_documentada','contorno_sin_confianza'].includes(i.type)))return false;
     if(filter==='allActive'&&!r.active)return false;
     if(filter==='archived'&&r.active)return false;
     if(query&&![r.id,r.operationalId,r.treeId].some(x=>x.toLowerCase().includes(query)))return false;
     return true;
   });
   a.sort((x,y)=>y.score-x.score || x.operationalId.localeCompare(y.operationalId,'es',{numeric:true}));
   return a;
 }
 function element(name,className,text){const e=document.createElement(name);if(className)e.className=className;if(text!==undefined)e.textContent=String(text);return e;}
 function focusInMap(id){
   const b=getBridge();if(!b){say('Espera a que termine de cargarse el ortomosaico.');return;}
   if(b.state.dirty){window.SIGMAD_MASTER_UX.notify('Guarda o descarta primero el borrador actual para abrir otra copa.','warning');return;}
   const f=b.state.featureIndex.get(id);
   if(!f){say('La copa ya no está disponible en esta versión del maestro.');return;}
   if(b.state.mode!=='inspect')b.switchMode('inspect');
   // selectFeature conserva su propia validación de cambios no guardados.
   b.selectFeature(f,true);
   if(b.state.selected===f){root.hidden=true;$('me-qa-launch').classList.remove('is-active');$('me-qa-launch').setAttribute('aria-expanded','false');}
 }
 function render(){
   const list=$('me-qa-list');list.replaceChildren();
   const shown=filteredRows();rows=shown;
   say(`Se muestran ${Math.min(limit,shown.length)} de ${shown.length} registros en la cola · diagnóstico #${runVersion}`);
   const fragment=document.createDocumentFragment();
   for(const r of shown.slice(0,limit)){
     const row=element('article','me-qa-row');
     const top=element('div','me-qa-row-top');
     top.append(element('b','',r.operationalId),element('small','',`${statusLabels[r.status]||r.status} · ${r.area!==null?r.area+' m²':'área no calculable'}`));
     row.append(top);
     const tags=element('div','me-qa-tags');
     for(const issue of r.issues.slice(0,4)){
       const badge=element('span','me-qa-tag '+issue.severity,issueLabels[issue.type]||issue.type);
       badge.title=issue.detail;tags.append(badge);
     }
     if(r.issues.length>4)tags.append(element('span','me-qa-tag','+'+(r.issues.length-4)+' más'));
     if(tags.childElementCount)row.append(tags);
     const issue=r.issues.find(x=>x.severity==='alta')||r.issues.find(x=>x.severity==='media')||r.issues[0];
     if(issue)row.append(element('p','',issue.detail));
     const btn=element('button','','Ver copa en mapa');btn.type='button';btn.addEventListener('click',()=>focusInMap(r.id));row.append(btn);
     fragment.append(row);
   }
   if(!shown.length)list.append(element('p','me-qa-empty',report?'No hay registros para este filtro.':'Abre la auditoría para iniciar el diagnóstico.'));
   list.append(fragment);
   const load=$('me-qa-more');load.hidden=shown.length<=limit;
 }
 function csvCell(value){const s=String(value??'');return '"'+s.replace(/"/g,'""')+'"';}
 function exportCsv(){
   if(!report){say('Primero ejecuta el diagnóstico.');return;}
   const header=['annotation_uuid','operational_id','review_status','species','field_tree_id_declarado','area_utm_m2','diametro_equivalente_m','vertices','revision','activo','score_qa','advertencias'];
   const csv=[header.map(csvCell).join(',')];
   for(const r of report.results){
     const diameter=r.area&&r.area>0?2*Math.sqrt(r.area/Math.PI):'';
     csv.push([r.id,r.operationalId,r.status,r.species,r.treeId,r.area??'',diameter?r.area===null?'':diameter.toFixed(3):'',r.vertices,r.revision,r.active?'si':'no',r.score,r.issues.map(i=>i.type).join('|')].map(csvCell).join(','));
   }
   const blob=new Blob(['\uFEFF'+csv.join('\r\n')],{type:'text/csv;charset=utf-8'});
   const u=URL.createObjectURL(blob),a=document.createElement('a');
   a.href=u;a.download='SIGMAD_QA_EXPLORATORIO_'+String(window.SIGMAD_MASTER_EDITOR_CONFIG?.analysisUuid||'analisis')+'.csv';
   document.body.append(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(u),1000);
 }
 function launch(){
   const nowHidden=!root.hidden;
   root.hidden=nowHidden;
   $('me-qa-launch').classList.toggle('is-active',!nowHidden);
   $('me-qa-launch').setAttribute('aria-expanded',String(!nowHidden));
   if(!nowHidden)makeReport();
 }
 function queueRefresh(){if(root.hidden)return;if(refreshTimer)clearTimeout(refreshTimer);refreshTimer=setTimeout(makeReport,220);}
 $('me-qa-launch')?.addEventListener('click',launch);
 $('me-qa-close')?.addEventListener('click',launch);
 $('me-qa-run')?.addEventListener('click',makeReport);
 $('me-qa-export')?.addEventListener('click',exportCsv);
 $('me-qa-type')?.addEventListener('change',e=>{filter=e.target.value;limit=80;render();});
 $('me-qa-query')?.addEventListener('input',e=>{query=e.target.value.toLowerCase().trim();limit=80;render();});
 $('me-qa-more')?.addEventListener('click',()=>{limit+=80;render();});
 ['me-qa-min','me-qa-max','me-qa-overlap'].forEach(id=>$(id)?.addEventListener('change',makeReport));
 window.addEventListener('sigmad:master:feature-replaced',queueRefresh);
 window.addEventListener('sigmad:master:draft-discarded',queueRefresh);
 window.addEventListener('sigmad:master:brush-bridge',()=>{bridge=getBridge();if(!root.hidden)makeReport();});
 // No se incluyen eventos de borrador: el informe se recalcula únicamente a demanda o tras guardado.
})();
