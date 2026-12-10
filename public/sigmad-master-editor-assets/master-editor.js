/* SIGMAD V0.12.2 — Editor maestro incremental. No contiene SAM ni pincel.
 * Geometrías en mapa UTM, transferencias al backend en WGS84 (EPSG:4326).
 * Una modificación NO representa aprobación científica.
 */
(() => {
  'use strict';
  const cfg = window.SIGMAD_MASTER_EDITOR_CONFIG;
  const $ = id => document.getElementById(id);
  const ux = window.SIGMAD_MASTER_UX;
  const notify = (message,type='warning') => ux?.notify(String(message),type);
  const ask = (message,opts={}) => ux?.confirm(String(message),opts) ?? Promise.resolve(false);
  if (!cfg) return;
  const colors = {pending:'#9aaab1',edited:'#0a9983',added:'#9876d5',split:'#d9a04a',rejected:'#d46a71',accepted:'#5c9bd3',superseded:'#a9a9a9'};
  const statusNames = {pending:'Pendiente',edited:'Corregida',added:'Añadida',split:'Fusión',rejected:'Rechazada',accepted:'Aceptada',superseded:'Padre sustituido'};
  const state = { map:null, vector:null, source:null, draftSource:null, selected:null, selectedIsNew:false,
    modified:false, dirty:false, snapshot:null, originalProps:null, featureIndex:new Map(), features:[],
    mode:'inspect', filterStatus:'all', filterSpecies:'all', query:'', labels:false, masks:true, showRejected:false,
    maskOpacity:.75, crs:'', extent:[], resolutions:[], viewResolutions:[], format:null, modify:null, draw:null,
    modifyCollection:null, busy:false, versionedCount:0, invalid:0, outside:0, geometryEditMethod:null,
    formBaseline:null, saveUncertain:false, sectorFilter:null, sectorSize:50 };

  const msg = (message, type='info') => {
    $('me-map-tip').textContent = message;
    $('me-save-state').textContent = message;
    $('me-map-tip').style.background = type === 'error' ? 'rgba(115,35,37,.94)' : 'rgba(18,41,50,.9)';
  };
  function alertBox(message) {
    const node=$('me-map-alert'); node.hidden=!message; node.textContent=message||'';
  }
  async function api(url, options={}) {
    const response=await fetch(url,{credentials:'same-origin',cache:'no-store',headers:{'Accept':'application/json',...(options.body?{'Content-Type':'application/json','X-CSRF-TOKEN':cfg.csrf}:{})},...options});
    let body=null;
    try {body=await response.json();} catch { /* HTML/empty */ }
    if (!response.ok) {
      const entries=body?.errors ? Object.entries(body.errors) : [];
      const errors=entries.map(([field,messages])=>{
        const detail=Array.isArray(messages)?messages[0]:String(messages||'');
        return field+': '+detail;
      }).filter(Boolean);
      const err=new Error(errors.join(' | ') || (body && body.message) || ('HTTP '+response.status));
      err.httpStatus=response.status;
      throw err;
    }
    return body;
  }
  function coord0(geometry) {
    let v=geometry && geometry.coordinates;
    while(Array.isArray(v)&&Array.isArray(v[0]))v=v[0];
    return Array.isArray(v)&&Number.isFinite(+v[0])&&Number.isFinite(+v[1]) ? [+v[0],+v[1]] : null;
  }
  function featureFromRaw(raw) {
    const coord=coord0(raw.geometry);
    if(!coord)throw new Error('Sin coordenadas');
    const geographic=Math.abs(coord[0])<=180&&Math.abs(coord[1])<=90;
    const feature=state.format.readFeature(raw,{dataProjection:geographic?'EPSG:4326':state.crs,featureProjection:state.crs});
    if(!['Polygon','MultiPolygon'].includes(feature.getGeometry()?.getType()))throw new Error('Geometría no poligonal');
    return feature;
  }
  function idOf(f){return String(f?.get('annotation_uuid')||'');}
  function labelOf(f){
    const original=String(f?.get('source_operational_id')||f?.get('operational_id')||'');
    if(f?.get('review_status')==='superseded')return (original||'PADRE')+' · ARCHIVADA';
    if(f?.get('master_split_parent_uuid'))return 'HIJA · '+idOf(f).slice(-8);
    return original||'NUEVA COPA';
  }
  function statusOf(f){return String(f?.get('review_status')||'pending');}
  function filtered(f){return (!state.sectorFilter || window.SIGMAD_SECTOR_CORE?.idForExtent(f.getGeometry()?.getExtent(),state.sectorSize)===state.sectorFilter) && (state.showRejected||state.filterStatus==='rejected'||state.filterStatus!=='all'||statusOf(f)!=='rejected') && (state.filterStatus==='all'||state.filterStatus===statusOf(f)) && (state.filterSpecies==='all'||state.filterSpecies===(f.get('species')||'ND')) && (!state.query||[labelOf(f),f.get('annotation_uuid'),f.get('field_tree_id')].some(v=>String(v||'').toLowerCase().includes(state.query)));}
  function addToIndex(feature){const id=idOf(feature);if(!id)throw Error('Anotación sin UUID'); if(state.featureIndex.has(id))throw Error('UUID duplicado '+id);state.featureIndex.set(id,feature);state.features.push(feature);}
  function rebuildFeatureFromServer(raw) {
    const fresh=featureFromRaw(raw);
    const id=idOf(fresh);
    if(!id)throw new Error('El backend devolvió una anotación sin UUID.');
    const previous=state.featureIndex.get(id);
    if(previous){state.source.removeFeature(previous);state.features=state.features.filter(f=>f!==previous);state.featureIndex.delete(id);}
    addToIndex(fresh);state.source.addFeature(fresh);
    window.dispatchEvent(new CustomEvent('sigmad:master:feature-replaced', {detail:{annotation_uuid:id}}));
    return fresh;
  }
  function signalSafety(kind, detail={}){
    window.dispatchEvent(new CustomEvent('sigmad:master:safety', {
      detail:{kind, annotation_uuid:state.selected?String(state.selected.get('annotation_uuid')||''):null, ...detail}
    }));
  }
  function setDirty(value){
    state.dirty=!!value;
    $('me-dirty-dot').hidden=!value;
    $('me-save').disabled=!value||state.busy;
    $('me-discard').disabled=!value||state.busy;
    signalSafety(value?'dirty':'clean');
  }
  function lockSaving(on){
    state.busy=!!on;
    // Mientras viaja una petición se inmovilizan atributos y vértices; no se
    // puede mezclar un nuevo trazo con el snapshot que se está confirmando.
    const fields=['me-form-status','me-form-species','me-form-visibility',
      'me-form-confidence','me-form-tree','me-form-note','me-form-reason'];
    if(on){
      state._lockFields=fields.map(id=>[id,$(id).disabled]);
      for(const id of fields)$(id).disabled=true;
      state.modify?.setActive(false);
    }else{
      for(const [id,wasDisabled] of state._lockFields||[])$(id).disabled=wasDisabled;
      state._lockFields=[];
      state.modify?.setActive(!state.saveUncertain && state.mode==='vertices');
    }
    setDirty(state.dirty);
  }
  function clearSnapshot(){state.snapshot=null;state.originalProps=null;state.modified=false;state.geometryEditMethod=null;state.formBaseline=null;setDirty(false);$('me-form-reason').value='';}
  function snapshotOf(feature){return {geometry:feature.getGeometry().clone(),props:{...feature.getProperties()}};}
  function discardQuiet() {
    if(state.saveUncertain){notify('No descartes una edición cuyo guardado aún está por comprobar.');return;}
    if(!state.selected||!state.dirty)return;
    if(state.selectedIsNew){state.draftSource.removeFeature(state.selected);state.selected=null;state.selectedIsNew=false;}
    else if(state.snapshot){state.selected.setGeometry(state.snapshot.geometry.clone());}
    clearSnapshot();
    window.dispatchEvent(new Event('sigmad:master:draft-discarded'));
    if(state.selected)fillForm(state.selected);
    updateMetrics();updateSelection();renderList();
  }
  function allowLeave(){
    if(state.saveUncertain){notify('Hay una operación sin verificar. Comprueba el servidor antes de cambiar de copa.');return false;}
    if(!state.dirty)return true;
    notify('Hay cambios sin guardar. Guarda esta copa o utiliza «Descartar» antes de cambiar de selección. No se ha perdido tu borrador.','warning');
    return false;
  }
  function updateSelection(){state.modifyCollection.clear();if(state.selected && !state.selectedIsNew && state.mode==='vertices')state.modifyCollection.push(state.selected);state.vector.changed();}
  function selectFeature(feature, focus=false) {
    if(state.selected===feature && (feature!==null || $('me-selected-panel').hidden))return;
    if(!allowLeave())return;
    state.selected=feature;state.selectedIsNew=!!feature?.get('_newDraft');
    if(feature&&statusOf(feature)==='rejected'&&!state.showRejected&&state.filterStatus!=='rejected'){
      state.showRejected=true;$('me-show-rejected').checked=true;
    }
    $('me-delete-quick').disabled=!feature||state.selectedIsNew||['rejected','superseded'].includes(statusOf(feature));
    clearSnapshot();
    $('me-empty').hidden=!!feature;
    $('me-selected-panel').hidden=!feature;
    if(feature) {
      state.snapshot=snapshotOf(feature);
      fillForm(feature);updateMetrics();
      if(focus)fitFeature(feature);
      refreshHistory();
    }
    if(!feature)$('me-delete-quick').disabled=true;
    updateSelection();renderList();
    window.dispatchEvent(new CustomEvent('sigmad:master:selection-changed', {
      detail: {annotation_uuid: feature?String(feature.get('annotation_uuid')||''):null}
    }));
  }
  // V0.12.4.1: el pincel y las teselas siguen usando la resolución NATIVA.
  // La vista agrega 4 niveles digitales (×2, ×4, ×8, ×16) sin solicitar
  // imágenes z inexistentes ni alterar el tamaño de celda del pincel.
  function zoomLimit(){return Math.max(0,state.viewResolutions.length-1);}
  function zoomToDetail(){
    if(!state.map)return;
    const view=state.map.getView();
    const location=state.selected
      ? ol.extent.getCenter(state.selected.getGeometry().getExtent())
      : view.getCenter();
    view.animate({center:location,zoom:zoomLimit(),duration:220});
  }
  function zoomToNative(){
    if(!state.map)return;
    const view=state.map.getView();
    const nativeMax=Math.max(0,state.resolutions.length-1);
    const zoom=Math.min(view.getZoom()||0,nativeMax);
    view.animate({zoom,duration:200});
  }
  function fitFeature(f){state.map.getView().fit(f.getGeometry().getExtent(),{size:state.map.getSize(),padding:[95,100,95,100],duration:250,maxZoom:Math.max(0,zoomLimit()-1)});}
  function fillForm(f){
    const p=f.getProperties();
    $('me-selected-id').textContent=labelOf(f);
    $('me-selected-uuid').textContent=idOf(f)||'Nueva copa pendiente de guardar';
    $('me-selected-badge').textContent=statusNames[statusOf(f)]||statusOf(f);
    $('me-form-status').value=statusOf(f);
    const archived=statusOf(f)==='superseded';
    for(const id of ['me-form-status','me-form-species','me-form-visibility','me-form-confidence','me-form-tree','me-form-note']) $(id).disabled=archived;
    $('me-delete-crown').disabled=archived||statusOf(f)==='rejected'||state.selectedIsNew;
    $('me-delete-quick').disabled=archived||statusOf(f)==='rejected'||state.selectedIsNew;
    $('me-save').disabled=archived;
    $('me-form-species').value=p.species||'ND';
    $('me-form-visibility').value=p.visibility||'ND';
    $('me-form-confidence').value=p.boundary_confidence||'ND';
    $('me-form-tree').value=p.field_tree_id||'';
    $('me-form-note').value=p.note||'';
    $('me-form-reason').value='';
    [...$('me-form-status').options].forEach(o=>{
      o.disabled=(o.value==='accepted'&&statusOf(f)!=='accepted')||(o.value==='split'&&statusOf(f)!=='split')||(state.selectedIsNew&&o.value!=='added');
    });
    // Capturar exactamente los valores MOSTRADOS, también para datos históricos
    // extensos o con tipos no textuales. Así no se reenvían si no se tocaron.
    state.formBaseline=attrs();
  }
  function attrs(){return {review_status:$('me-form-status').value,species:$('me-form-species').value,visibility:$('me-form-visibility').value,boundary_confidence:$('me-form-confidence').value,field_tree_id:$('me-form-tree').value,note:$('me-form-note').value};}
  function attributesChanged(baseline, current, isNew){
    if(isNew)return {...current};
    const changed={};
    for(const [key,value] of Object.entries(current)){
      if(!baseline || !Object.prototype.hasOwnProperty.call(baseline,key) || baseline[key]!==value)changed[key]=value;
    }
    return changed;
  }
  function validateChangedText(attributes){
    for(const [key,limit,description,element] of [
      ['field_tree_id',80,'Identificador de campo','me-form-tree'],
      ['note',1000,'Observaciones e incertidumbre','me-form-note']
    ]){
      if(!Object.prototype.hasOwnProperty.call(attributes,key))continue;
      const length=Array.from(attributes[key]).length;
      if(length>limit){
        $(element).focus();
        throw new Error(description+' tiene '+length+' caracteres; el máximo permitido es '+limit+'. Corrige solo este campo o déjalo sin modificar.');
      }
    }
  }
  function areaM2(feature) {
    // El mapa se encuentra en coordenadas UTM (m); área plana por elipses/segmentos.
    const geometry=feature.getGeometry();
    function ringArea(ring){let sum=0;for(let i=0;i<ring.length-1;i++)sum+=ring[i][0]*ring[i+1][1]-ring[i+1][0]*ring[i][1];return Math.abs(sum/2);}
    function polygonArea(rings){return Math.max(0,ringArea(rings[0]||[])-rings.slice(1).reduce((a,r)=>a+ringArea(r),0));}
    const coords=geometry.getCoordinates();
    return geometry.getType()==='Polygon'?polygonArea(coords):coords.reduce((a,p)=>a+polygonArea(p),0);
  }
  function updateMetrics(){if(!state.selected)return;const a=areaM2(state.selected);$('me-area').textContent=Number.isFinite(a)?a.toLocaleString('es-MX',{maximumFractionDigits:2}):'—';$('me-diameter').textContent=Number.isFinite(a)?(2*Math.sqrt(a/Math.PI)).toFixed(2):'—';}
  function geometryForServer(feature){return state.format.writeGeometryObject(feature.getGeometry(),{dataProjection:'EPSG:4326',featureProjection:state.crs,decimals:8});}
  function geometryInsideMap(f){const e=f.getGeometry().getExtent();return e[0]>=state.extent[0]&&e[1]>=state.extent[1]&&e[2]<=state.extent[2]&&e[3]<=state.extent[3];}
  function updateStats(){
    const counts={};for(const f of state.features)counts[statusOf(f)]=(counts[statusOf(f)]||0)+1;
    $('me-total').textContent=state.features.length;
    $('me-pending').textContent=counts.pending||0;
    $('me-edited').textContent=counts.edited||0;
    $('me-split').textContent=counts.split||0;
    $('me-versioned').textContent=state.features.filter(f=>(+f.get('master_revision')||0)>0).length;
    $('me-render-count').textContent='Capa: '+state.features.length+' anotaciones';
    window.dispatchEvent(new Event('sigmad:master:inventory-changed'));
  }
  function renderList(){
    const list=$('me-crown-list');list.replaceChildren();const visible=state.features.filter(filtered);
    $('me-list-count').textContent=String(visible.length);$('me-visible-label').textContent=visible.length+' resultados';
    const frag=document.createDocumentFragment();
    for(const f of visible){
      const item=document.createElement('button');item.type='button';item.className='me-crown'+(f===state.selected?' is-selected':'');item.setAttribute('role','listitem');
      const marker=document.createElement('span');marker.className='me-crown-marker';marker.textContent='♧';
      const txt=document.createElement('span');txt.className='me-crown-text';
      const name=document.createElement('b');name.textContent=labelOf(f);
      const sub=document.createElement('small');sub.textContent=[f.get('field_tree_id')||'',f.get('species')||'ND',(+f.get('master_revision')||0)?'v'+f.get('master_revision'):'V67'].filter(Boolean).join(' · ');
      txt.append(name,sub);
      const pill=document.createElement('span');pill.className='me-crown-state '+statusOf(f);pill.textContent=statusNames[statusOf(f)]||statusOf(f);
      item.append(marker,txt,pill);item.addEventListener('click',()=>{switchMode('inspect');selectFeature(f,true);});frag.appendChild(item);
    }
    list.appendChild(frag);
  }
  function applyFilters(){state.query=$('me-search').value.trim().toLowerCase();state.filterStatus=$('me-status-filter').value;state.filterSpecies=$('me-species-filter').value;renderList();state.vector.changed();}
  function switchMode(mode){
    if(state.busy||state.saveUncertain){
      if(state.saveUncertain)notify('Guarda una copia local y comprueba el estado remoto antes de continuar editando.');
      return;
    }
    if(!['inspect','vertices','new'].includes(mode))return;
    if(mode==='new'&&!allowLeave())return;
    if(state.draw){state.map.removeInteraction(state.draw);state.draw=null;}
    state.mode=mode;
    window.dispatchEvent(new CustomEvent('sigmad:master:mode',{detail:{mode}}));
    for(const [type,id] of [['inspect','me-tool-inspect'],['vertices','me-tool-vertices'],['new','me-tool-new']])$(id).classList.toggle('is-active',mode===type);
    state.modify.setActive(mode==='vertices');updateSelection();
    if(mode==='new'){
      state.draw=new ol.interaction.Draw({source:state.draftSource,type:'Polygon'});
      state.map.addInteraction(state.draw);
      state.draw.on('drawend',evt=>{
        const f=evt.feature;
        f.setProperties({_newDraft:true,annotation_uuid:'',source_operational_id:null,review_status:'added',species:'ND',visibility:'ND',boundary_confidence:'ND',field_tree_id:'',note:'',edit_method:'manual_draw'});
        // Delay until OpenLayers inserts the draw feature into its layer source.
        setTimeout(()=>{state.selected=f;state.selectedIsNew=true;state.snapshot=snapshotOf(f);$('me-empty').hidden=true;$('me-selected-panel').hidden=false;fillForm(f);updateMetrics();setDirty(true);switchMode('inspect');msg('Nueva copa dibujada. Etiquétala y guarda para conservarla.');},0);
      });
      msg('Haz clic para dibujar una copa y doble clic para terminar el polígono.');
    } else if(mode==='vertices') {
      if(!state.selected){msg('Selecciona primero la copa que quieres corregir.');}
      else msg('Arrastra vértices o bordes de la copa. Guarda el resultado cuando termines.');
    } else msg('Modo inspección: selecciona una máscara o utiliza el explorador.');
  }
  async function refreshHistory(){
    const area=$('me-history');area.replaceChildren();if(!state.selected||state.selectedIsNew){area.textContent='Copa nueva sin historial persistente.';return;}
    const id=idOf(state.selected);
    const isArchived=statusOf(state.selected)==='superseded';
    const u=new URL(cfg.historyUrl,window.location.origin);u.searchParams.set('annotation_uuid',id);
    try{
      const h=await api(u.href);
      if(state.selected===null||idOf(state.selected)!==id)return;
      if(!h.versions.length){const p=document.createElement('p');p.className='me-muted';p.textContent='Sin ediciones maestras; versión base V67.';area.appendChild(p);return;}
      for(const v of h.versions){
        const row=document.createElement('div');row.className='me-history-row';
        const div=document.createElement('div');const b=document.createElement('b');b.textContent='Versión '+v.revision_no+' · '+(v.operation||'edición');
        const small=document.createElement('small');small.textContent=(v.reason||'')+' · '+(v.created_at||'');div.append(b,small);row.appendChild(div);
        if(!isArchived && +v.revision_no<(+state.selected.get('master_revision')||0)){
          const btn=document.createElement('button');btn.type='button';btn.textContent='Restaurar';btn.addEventListener('click',()=>restoreVersion(+v.revision_no));row.appendChild(btn);
        }
        area.appendChild(row);
      }
      if(isArchived){const p=document.createElement('p');p.className='me-muted';p.textContent='Padre archivado por división: no se puede restaurar aisladamente sin duplicar las hijas.';area.appendChild(p);}
      if(h.base_available && !isArchived){const row=document.createElement('div');row.className='me-history-row';const b=document.createElement('b');b.textContent='Versión 0 · Maestro V67';row.appendChild(b);const btn=document.createElement('button');btn.type='button';btn.textContent='Restaurar base';btn.addEventListener('click',()=>restoreVersion(0));row.appendChild(btn);area.appendChild(row);}
    }catch(e){area.textContent='No fue posible recuperar el historial: '+e.message;}
  }
  async function restoreVersion(target){
    const f=state.selected;if(!f||state.selectedIsNew||state.busy||state.saveUncertain)return;
    if(state.dirty){notify('Descarta o guarda los cambios actuales antes de restaurar.');return;}
    const reason=$('me-form-reason').value.trim();if(reason.length<8){notify('Escribe un motivo de restauración de al menos ocho caracteres.');$('me-form-reason').focus();return;}
    if(!await ask('Se creará una NUEVA versión que restaura la versión '+target+'. El historial anterior no se eliminará. ¿Continuar?',{title:'Restaurar versión',confirmText:'Crear revisión de restauración'}))return;
    if(state.selected!==f||state.dirty)return;
    state.busy=true;let restoreReply=null;try{
      const response=await api(cfg.restoreUrl,{method:'POST',body:JSON.stringify({annotation_uuid:idOf(f),target_revision:target,expected_revision:+f.get('master_revision')||0,base_sha256:cfg.baseSha,reason})});
      restoreReply=response;
      const server=await readPersistedState(idOf(f));
      if(!verifyServerReceipt(server,response,idOf(f)))throw new Error('Restauración no confirmada por la lectura del servidor.');
      const saved=rebuildFeatureFromServer(response.feature);state.selected=null;selectFeature(saved,true);updateStats();renderList();msg('Restauración verificada en servidor como versión '+response.revision_no+'.');
      signalSafety('server-operation',{operation:'restore',annotation_uuid:idOf(saved),revision_no:response.revision_no});
    }catch(e){
      if(restoreReply){state.saveUncertain=true;pendingReceipt={response:restoreReply,annotationUuid:idOf(f),feature:f,isNew:false};signalSafety('uncertain',{message:e.message});}
      msg('Restauración no verificada: '+e.message,'error');notify(e.message);
    }finally{state.busy=false;}
  }
  // V0.12.8.1: retiro lógico. No se envía geometría, no se pierden etiquetas de campo
  // ni se hace un DELETE SQL. Se persiste como nueva revisión de la misma copa.
  async function openDeleteDialog(){
    const f=state.selected;
    if(!f){notify('Selecciona una copa para eliminarla.');return;}
    if(state.selectedIsNew){
      if(await ask('¿Descartar esta copa NUEVA que todavía no has guardado?',{title:'Descartar copa sin guardar',confirmText:'Descartar borrador',danger:true}) && state.selected===f){
        discardQuiet();selectFeature(null,false);
      }
      return;
    }
    if(state.busy||state.saveUncertain)return;
    if(state.dirty){
      notify('Hay modificaciones sin guardar. Guárdalas o descártalas antes de eliminar la copa para evitar perder trabajo.');
      return;
    }
    if(state.mode!=='inspect')switchMode('inspect');
    const st=statusOf(f);
    if(st==='superseded'){
      notify('Este padre ya está archivado por división. Revisa sus copas hijas.');return;
    }
    if(st==='rejected'){
      msg('Esta copa ya está rechazada. Puedes consultar el historial para restaurarla.');return;
    }
    $('me-delete-identity').textContent=labelOf(f)+' · '+idOf(f);
    $('me-delete-reason').value='';
    $('me-delete-feedback').textContent='La operación no borrará la geometría original ni sus revisiones.';
    $('me-delete-confirm').disabled=false;
    $('me-delete-dialog').showModal();
    $('me-delete-reason').focus();
  }
  async function confirmDelete(){
    const f=state.selected;
    if(!f||state.selectedIsNew||state.busy||state.dirty||state.saveUncertain)return;
    const reason=$('me-delete-reason').value.trim();
    if(reason.length<8){
      $('me-delete-feedback').textContent='Escribe un motivo real de al menos ocho caracteres.';
      $('me-delete-reason').focus();return;
    }
    const id=idOf(f);
    const revision=+f.get('master_revision')||0;
    state.busy=true;
    let rejectReply=null;
    $('me-delete-confirm').disabled=true;
    $('me-delete-cancel').disabled=true;
    $('me-delete-feedback').textContent='Registrando rechazo en el servidor…';
    try{
      const reply=await api(cfg.rejectUrl,{method:'POST',body:JSON.stringify({
        annotation_uuid:id,expected_revision:revision,base_sha256:cfg.baseSha,reason
      })});
      rejectReply=reply;
      // Una respuesta 200 con feature persistida es obligatoria: nunca ocultar
      // si el servidor falla o la versión no coincide.
      if(!reply||!reply.feature||statusOf(featureFromRaw(reply.feature))!=='rejected'){
        throw Error('El servidor no confirmó el estado rechazado de esta copa.');
      }
      const server=await readPersistedState(id);
      if(!verifyServerReceipt(server,reply,id))throw Error('El servidor todavía no confirmó la revisión y huella del rechazo.');
      const saved=rebuildFeatureFromServer(reply.feature);
      state.selected=null;state.selectedIsNew=false;clearSnapshot();
      if(state.showRejected||state.filterStatus==='rejected')selectFeature(saved,false);
      else selectFeature(null,false);
      updateStats();renderList();state.vector.changed();
      $('me-delete-dialog').close();
      msg('Copa '+(saved.get('source_operational_id')||id.slice(-8))+
        ' eliminada de la vista activa y registrada como versión '+reply.revision_no+
        '. Puedes recuperarla desde el filtro Rechazadas y su historial.');
      notify('Rechazo guardado en el servidor (versión '+reply.revision_no+').','success');
      signalSafety('server-operation',{operation:'reject',annotation_uuid:id,revision_no:reply.revision_no});
    }catch(error){
      const uncertain=!!rejectReply||!error.httpStatus||error.httpStatus>=500;
      if(uncertain){
        state.saveUncertain=true;state.modify?.setActive(false);
        if(rejectReply)pendingReceipt={response:rejectReply,annotationUuid:id,feature:f,isNew:false,operation:'reject'};
        signalSafety('uncertain',{message:error.message});
      }
      const text=(uncertain?'Rechazo aún NO VERIFICADO: ':'No se pudo eliminar: ')+error.message;
      $('me-delete-feedback').textContent=text;
      msg(text,'error');
      notify((uncertain?'La confirmación remota es incierta; NO envíes de nuevo hasta comprobar el servidor. ':'La copa NO se eliminó. ')+error.message);
    }finally{
      state.busy=false;
      $('me-delete-cancel').disabled=false;
      $('me-delete-confirm').disabled=false;
    }
  }

  async function readPersistedState(id){
    const url=new URL(cfg.persistedStateUrl,window.location.origin);
    url.searchParams.set('annotation_uuid',id);
    return api(url.href);
  }
  function verifyServerReceipt(server,receipt,id){
    return !!(server && server.exists && server.annotation_uuid===id
      && server.base_sha256===cfg.baseSha
      && +server.revision_no===+receipt.revision_no
      && typeof receipt.feature_sha256==='string'
      && server.feature_sha256===receipt.feature_sha256);
  }
  function applyConfirmedSave(receipt,original,isNew){
    if(isNew)state.draftSource.removeFeature(original);
    const saved=rebuildFeatureFromServer(receipt.feature);
    state.selected=null;state.selectedIsNew=false;clearSnapshot();
    if(statusOf(saved)==='rejected'&&!state.showRejected&&state.filterStatus!=='rejected'){
      selectFeature(null,false);
    }else selectFeature(saved,false);
    updateStats();renderList();state.vector.changed();
    signalSafety('saved',{annotation_uuid:idOf(saved),revision_no:+receipt.revision_no});
    msg(statusOf(saved)==='rejected'
      ? 'Rechazo confirmado en servidor, versión '+receipt.revision_no+'. Copa oculta del inventario activo.'
      : 'Guardado comprobado en servidor, versión '+receipt.revision_no+'. No implica aprobación científica.');
    notify('Guardado VERIFICADO en el servidor · versión '+receipt.revision_no+'.','success');
  }
  let pendingReceipt=null;
  async function retryVerify(){
    // Se conserva el borrador mientras no exista prueba de persistencia.
    const receipt=pendingReceipt;
    if(state.busy)return;
    if(!receipt){
      if(!state.saveUncertain||!state.selected)return;
      if(state.selectedIsNew){
        notify('La petición de alta perdió su respuesta y aún desconocemos el UUID asignado. Exporta el borrador y busca una nueva copa en el historial antes de reintentar.','warning');
        return;
      }
      try{
        const current=await readPersistedState(idOf(state.selected));
        const expected=Number(state.selected.get('master_revision')||0);
        if(Number(current.revision_no)===expected){
          state.saveUncertain=false;
          state.modify?.setActive(state.mode==='vertices');
          signalSafety('retry-allowed');
          notify('El servidor conserva la revisión anterior. Puedes revisar el borrador y volver a guardar.','info');
        }else{
          signalSafety('conflict',{message:'Servidor v'+current.revision_no+', borrador basado en v'+expected});
          notify('Se detectó una revisión nueva o simultánea. Descarga el borrador y revisa el historial antes de sobrescribir.','error');
        }
      }catch(error){notify('No fue posible comprobar la revisión remota: '+error.message,'warning');}
      return;
    }
    lockSaving(true);signalSafety('verifying');
    try{
      const server=await readPersistedState(receipt.annotationUuid);
      if(!verifyServerReceipt(server,receipt.response,receipt.annotationUuid)){
        throw new Error('La revisión actual del servidor no coincide con el comprobante. Exporta el borrador y revisa el historial antes de reintentar.');
      }
      pendingReceipt=null;state.saveUncertain=false;
      applyConfirmedSave(receipt.response,receipt.feature,receipt.isNew);
      if(receipt.operation==='reject' && $('me-delete-dialog')?.open)$('me-delete-dialog').close();
    }catch(err){
      signalSafety('uncertain',{message:err.message});
      notify('La verificación no pudo concluir: '+err.message,'warning');
    }finally{lockSaving(false);}
  }
  async function save(){
    const f=state.selected;if(!f||!state.dirty||state.busy)return;
    if(state.saveUncertain){notify('Hay un resultado anterior sin verificar. Usa «Comprobar servidor» antes de guardar de nuevo.');return;}
    if(pendingReceipt){
      notify('Existe un guardado pendiente de verificación. Usa «Comprobar en servidor» antes de enviar otra vez.');
      return;
    }
    const reason=$('me-form-reason').value.trim();
    if(reason.length<8){notify('Escribe por qué corriges esta copa (mínimo 8 caracteres).');$('me-form-reason').focus();return;}
    const isNew=state.selectedIsNew;
    if((isNew||state.modified)&&!geometryInsideMap(f)){notify('La geometría cae fuera de la extensión del ortomosaico. Corrígela antes de guardar.');return;}
    if(!isNew && f.get('review_status')==='accepted'&&state.modified){notify('Esta copa aparece aceptada históricamente. Revisa su estado antes de editarla.');return;}
    const attributes=attributesChanged(state.formBaseline,attrs(),isNew);
    try{validateChangedText(attributes);}catch(error){notify(error.message);return;}
    if(!isNew&&!state.modified&&Object.keys(attributes).length===0){
      setDirty(false);msg('No hay cambios nuevos que guardar.');return;
    }
    const body={attributes,reason,base_sha256:cfg.baseSha};
    if(state.modified)body.attributes.edit_method=state.geometryEditMethod||'vertices';
    if(isNew){body.geometry=geometryForServer(f);}else{
      body.annotation_uuid=idOf(f);body.expected_revision=+f.get('master_revision')||0;
      if(state.modified)body.geometry=geometryForServer(f);
    }
    // Antes de tocar la red, guardar sincrónicamente la última edición local.
    signalSafety('flush');
    lockSaving(true);
    $('me-save').textContent='Guardando…';
    signalSafety('saving');
    try{
      const response=await api(isNew?cfg.createUrl:cfg.saveUrl,{method:'POST',body:JSON.stringify(body)});
      if(!response?.feature||!Number.isInteger(Number(response.revision_no)) ||
         !response.feature_sha256 || !String(response.feature?.properties?.annotation_uuid||'')){
        throw new Error('El servidor no devolvió un comprobante completo. No se descarta el borrador.');
      }
      const id=String(response.feature.properties.annotation_uuid);
      // Si llegó HTTP 200 pero falló la comprobación, no se muestra un éxito falso.
      pendingReceipt={response,annotationUuid:id,feature:f,isNew};
      signalSafety('receipt',{receipt:{annotation_uuid:id,revision_no:+response.revision_no,
        feature_sha256:response.feature_sha256}});
      const server=await readPersistedState(id);
      if(!verifyServerReceipt(server,response,id)){
        throw new Error('El servidor respondió al guardado, pero la lectura posterior no coincide con la revisión o su huella.');
      }
      pendingReceipt=null;state.saveUncertain=false;
      applyConfirmedSave(response,f,isNew);
    }catch(e){
      const uncertain=!!pendingReceipt || !e.httpStatus || e.httpStatus>=500;
      if(uncertain){state.saveUncertain=true;state.modify?.setActive(false);}
      const message=uncertain
        ? 'No se pudo verificar si el servidor terminó de guardar. Conservamos el borrador; comprueba su estado antes de volver a enviar.'
        : 'No se guardó la modificación. '+e.message;
      msg(message,'error');
      signalSafety(uncertain?'uncertain':'error',{message:e.message,http_status:e.httpStatus||null});
      notify(message+' '+e.message,uncertain?'warning':'error');
    }finally{
      lockSaving(false);
      $('me-save').textContent='Guardar esta copa';
      setDirty(state.dirty);
    }
  }
/* SIGMAD V0.12.4 · INCORPORACIÓN PINCEL */
  function bindControls(){
    $('me-search').addEventListener('input',applyFilters);
    $('me-status-filter').addEventListener('change',applyFilters);
    $('me-species-filter').addEventListener('change',applyFilters);
    $('me-clear-filters').addEventListener('click',()=>{$('me-search').value='';$('me-status-filter').value='all';$('me-species-filter').value='all';applyFilters();});
    $('me-tool-inspect').addEventListener('click',()=>switchMode('inspect'));
    $('me-tool-vertices').addEventListener('click',()=>{if(!state.selected){notify('Selecciona primero una copa.');return;}if(statusOf(state.selected)==='superseded'){notify('La máscara padre fue archivada al dividirse. Edita una hija.');return;}switchMode('vertices');});
    $('me-tool-new').addEventListener('click',()=>switchMode('new'));
    $('me-undo').addEventListener('click',async()=>{if(state.dirty&&await ask('¿Descartar el borrador de esta copa?',{title:'Descartar cambios',danger:true,confirmText:'Descartar borrador'})){discardQuiet();msg('Borrador descartado; no se modificó el historial.');}});
    $('me-discard').addEventListener('click',async()=>{if(state.dirty&&await ask('¿Descartar cambios no guardados?',{title:'Descartar cambios',danger:true,confirmText:'Descartar'})){discardQuiet();msg('Cambios locales descartados.');}});
    $('me-save').addEventListener('click',save);
    $('me-show-rejected').addEventListener('change', event=>{
      state.showRejected=!!event.target.checked;
      renderList();state.vector.changed();
      msg(state.showRejected?'Mostrando también las máscaras rechazadas.':'Máscaras rechazadas ocultas de la vista activa.');
    });
    $('me-delete-crown').addEventListener('click',openDeleteDialog);
    $('me-delete-quick').addEventListener('click',openDeleteDialog);
    $('me-delete-cancel').addEventListener('click',()=>{if(!state.busy)$('me-delete-dialog').close();});
    $('me-delete-confirm').addEventListener('click',confirmDelete);
    $('me-delete-dialog').addEventListener('close',()=>{if(!state.busy)$('me-delete-reason').value='';});
    $('me-delete-dialog').addEventListener('cancel',event=>{if(state.busy)event.preventDefault();});
    $('me-refresh-history').addEventListener('click',refreshHistory);
    for(const id of ['me-form-status','me-form-species','me-form-visibility','me-form-confidence','me-form-tree','me-form-note']){
      $(id).addEventListener('input',()=>{if(state.selected)setDirty(true);});
      $(id).addEventListener('change',()=>{if(state.selected)setDirty(true);});
    }
    $('me-fit').addEventListener('click',()=>state.map.getView().fit(state.extent,{size:state.map.getSize(),padding:[22,22,22,22],duration:250}));
    $('me-zoom-in').addEventListener('click',()=>state.map.getView().setZoom(Math.min(zoomLimit(),(state.map.getView().getZoom()||0)+1)));
    $('me-zoom-out').addEventListener('click',()=>state.map.getView().setZoom(Math.max(0,(state.map.getView().getZoom()||0)-1)));
    $('me-zoom-detail').addEventListener('click',zoomToDetail);
    $('me-zoom-native').addEventListener('click',zoomToNative);
    $('me-mask-opacity').addEventListener('input',evt=>{state.maskOpacity=(+evt.target.value)/100;$('me-mask-opacity-label').textContent=evt.target.value+'%';state.vector.changed();});
    $('me-toggle-labels').addEventListener('click',()=>{state.labels=!state.labels;$('me-toggle-labels').classList.toggle('is-active',state.labels);$('me-toggle-labels').setAttribute('aria-pressed',String(state.labels));state.vector.changed();});
    $('me-toggle-masks').addEventListener('click',()=>{state.masks=!state.masks;$('me-toggle-masks').classList.toggle('is-active',state.masks);$('me-toggle-masks').setAttribute('aria-pressed',String(state.masks));state.vector.setVisible(state.masks);});
    window.addEventListener('beforeunload',evt=>{if(state.dirty){evt.preventDefault();evt.returnValue='';}});
    document.addEventListener('keydown',evt=>{if(evt.key==='Escape'&&!document.querySelector('#me-app dialog[open]')&&!(evt.target instanceof HTMLInputElement)&&!(evt.target instanceof HTMLTextAreaElement)){switchMode('inspect');}});
  }
  async function start(){
    if(!window.ol||!window.proj4)throw new Error('Falta OpenLayers o Proj4. Verifica las bibliotecas locales del editor original.');
    msg('Cargando ortomosaico y geometrías; no se alterará V67.');
    const [manifest,base,changes]=await Promise.all([api(cfg.hdManifestUrl),api(cfg.annotationsUrl),api(cfg.changesUrl)]);
    const m=manifest.manifest||manifest;
    if(changes.base_sha256!==cfg.baseSha)throw Error('La capa de ediciones no coincide con el hash maestro.');
    if(!/^EPSG:(326|327)\d{2}$/.test(m.crs||'')||!Array.isArray(m.extent)||m.extent.length!==4||!Array.isArray(m.origin)||m.origin.length!==2||!Array.isArray(m.resolutions)||!m.resolutions.length||!Array.isArray(base.features)||base.features.length!==cfg.expectedCount){throw Error('Manifiesto UTM o geometrías base incompatibles.');}
    state.crs=m.crs;state.extent=m.extent.map(Number);state.resolutions=m.resolutions.map(Number);state.format=new ol.format.GeoJSON();
    if(state.resolutions.some((r,i)=>r<=0||(i>0&&r>=state.resolutions[i-1])))
      throw Error('Resoluciones nativas del HD inválidas: se requiere orden decreciente.');
    // Ampliación de PANTALLA exclusivamente. state.resolutions conserva las
    // resoluciones de teselas y los cálculos métricos del pincel sin cambios.
    state.viewResolutions=state.resolutions.slice();
    for(let i=0;i<4;i++)state.viewResolutions.push(state.viewResolutions.at(-1)/2);
    if([...state.extent,...m.origin,...state.resolutions].some(n=>!Number.isFinite(Number(n))))throw Error('Valores geoespaciales no numéricos.');
    const epsg=+m.crs.split(':')[1],zone=epsg%100;if(zone<1||zone>60)throw Error('Zona UTM incorrecta.');
    proj4.defs(state.crs,'+proj=utm +zone='+zone+(epsg>=32700?' +south':'')+' +datum=WGS84 +units=m +no_defs');
    const projection=new ol.proj.Projection({code:state.crs,units:'m',extent:state.extent});ol.proj.addProjection(projection);
    ol.proj.addCoordinateTransforms('EPSG:4326',projection,c=>proj4('EPSG:4326',state.crs,c),c=>proj4(state.crs,'EPSG:4326',c));
    const grid=new ol.tilegrid.TileGrid({extent:state.extent,origin:m.origin.map(Number),resolutions:state.resolutions,tileSize:+m.tile_size||256});
    const tiles=new ol.source.XYZ({url:cfg.tileTemplate,projection,tileGrid:grid,wrapX:false,transition:0});
    state.source=new ol.source.Vector();state.draftSource=new ol.source.Vector();
    for(const raw of base.features){try{const feature=featureFromRaw(raw);addToIndex(feature);if(!ol.extent.intersects(feature.getGeometry().getExtent(),state.extent))state.outside++;}catch(e){state.invalid++;console.warn('Máscara base inválida',raw?.properties?.annotation_uuid,e);}}
    // FIX V0.12.2-P1: indexar no agrega geometrías al origen cartográfico.
    // Primero insertar las máscaras base, y luego sustituirlas con las versiones guardadas.
    state.source.addFeatures(state.features);
    for(const change of changes.changes||[]){try{rebuildFeatureFromServer(change.feature);}catch(e){state.invalid++;console.warn('Revisión no representable',change.annotation_uuid,e);}}
    if(state.source.getFeatures().length!==state.features.length){
      throw new Error('El origen vectorial no coincide con las anotaciones cargadas.');
    }
    const styles=new Map();
    function styleFor(f,resolution){
      if(!state.masks)return null;
      const st=statusOf(f);if(!filtered(f))return null;
      // Padre sustituido: visible en historial/lista, pero NO se superpone a las dos hijas.
      if(st==='superseded' && state.filterStatus!=='superseded' && f!==state.selected)return null;
      const chosen=f===state.selected;
      const color=chosen?'#ffd05b':colors[st]||colors.pending;
      const text=state.labels&&resolution<1.3?labelOf(f):'';
      const key=[st,chosen,state.maskOpacity,text].join(':');
      if(!styles.has(key)){
        // Se usa transparencia contenida para mantener visible la textura de las copas.
        const hex=color.replace('#','');const rgb=parseInt(hex,16);const r=rgb>>16,g=(rgb>>8)&255,b=rgb&255;
        styles.set(key,new ol.style.Style({stroke:new ol.style.Stroke({color:chosen?'#ffce4c':color,width:chosen?3.5:1.7}),fill:new ol.style.Fill({color:`rgba(${r},${g},${b},${(chosen?.21:.08)*state.maskOpacity})`}),text:text?new ol.style.Text({text,font:'bold 11px sans-serif',fill:new ol.style.Fill({color:'#fff'}),stroke:new ol.style.Stroke({color:'#102733',width:3}),overflow:true}):undefined}));
        if(styles.size>4000)styles.clear();
      }
      return styles.get(key);
    }
    state.vector=new ol.layer.Vector({source:state.source,style:styleFor,updateWhileInteracting:false});
    const draftLayer=new ol.layer.Vector({source:state.draftSource,style:new ol.style.Style({stroke:new ol.style.Stroke({color:'#ffd05b',width:3}),fill:new ol.style.Fill({color:'rgba(255,208,91,.16)'})})});
    state.map=new ol.Map({target:'me-map',layers:[new ol.layer.Tile({source:tiles}),state.vector,draftLayer],view:new ol.View({projection,center:ol.extent.getCenter(state.extent),resolutions:state.viewResolutions,zoom:0,extent:state.extent})});
    // V0.12.3: actualización segura del mapa al ampliar/contraer paneles.
    window.addEventListener('sigmad:workspace:resize',()=>{if(state.map)state.map.updateSize();});
    state.modifyCollection=new ol.Collection();state.modify=new ol.interaction.Modify({features:state.modifyCollection});state.modify.setActive(false);state.map.addInteraction(state.modify);
    state.modify.on('modifystart',()=>{if(state.selected && !state.snapshot)state.snapshot=snapshotOf(state.selected);});
    state.modify.on('modifyend',()=>{if(state.selected){state.geometryEditMethod=state.geometryEditMethod==='brush_hd'?'manual_mixed':'vertices';state.modified=true;setDirty(true);updateMetrics();if(!geometryInsideMap(state.selected))alertBox('Atención: el contorno sale de la extensión del ortomosaico. Corrige antes de guardar.');else alertBox('');msg('Contorno modificado. Debes guardar para conservar esta versión.');}});
    state.map.on('singleclick',event=>{
      if(state.mode==='new'||state.mode==='brush-add'||state.mode==='brush-erase'||state.mode==='split')return;
      if(state.mode==='vertices')return;
      const found=state.map.forEachFeatureAtPixel(event.pixel,f=>f,{hitTolerance:5,layerFilter:layer=>layer===state.vector});
      if(found)selectFeature(found,false);
    });
    state.map.on('pointermove',evt=>{const c=evt.coordinate;if(!c)return;$('me-map-coords').textContent='UTM: '+c[0].toFixed(1)+' E / '+c[1].toFixed(1)+' N';});
    state.map.getView().on('change:resolution',()=>{
      const r=state.map.getView().getResolution();
      if(!Number.isFinite(r)||r<=0)return;
      const nativeMin=state.resolutions.at(-1);
      const factor=nativeMin/r;
      const digitallyEnlarged=factor>1.05;
      $('me-map-scale').textContent='Pantalla: '+(r*100).toFixed(2)+' cm/px'+(digitallyEnlarged?' · ampliación digital ×'+factor.toFixed(1):' · resolución nativa');
      const label=$('me-zoom-badge');
      label.hidden=!digitallyEnlarged;
      if(digitallyEnlarged)label.textContent='ZOOM DIGITAL ×'+factor.toFixed(1)+' · sin detalle fotográfico adicional';
      $('me-zoom-native').disabled=!digitallyEnlarged;
    });
    tiles.on('tileloaderror',()=>alertBox('Algunas teselas HD no pudieron cargarse; revisa la consola y la ruta de mosaicos.'));
    // El pincel obtiene acceso limitado al estado sin duplicar el editor ni su persistencia.
    function applySplitResult(response){
      // El servidor ya guardó padre e hijas dentro de una misma transacción.
      // Actualizamos la escena sin sobrescribir historial o reiniciar la vista.
      state.selected=null;state.selectedIsNew=false;clearSnapshot();
      rebuildFeatureFromServer(response.parent);
      const daughters=response.children.map(raw=>rebuildFeatureFromServer(raw));
      $('me-search').value='';$('me-status-filter').value='all';$('me-species-filter').value='all';
      state.query='';state.filterStatus='all';state.filterSpecies='all';
      selectFeature(daughters[0],true);
      updateStats();renderList();state.vector.changed();
      signalSafety('server-operation',{operation:'split'});
    }
    window.SIGMAD_MASTER_BRUSH_BRIDGE = Object.freeze({state, switchMode, selectFeature, renderList, setDirty, updateMetrics, msg, alertBox, api, applySplitResult, readPersistedState, retryVerify});
    window.dispatchEvent(new Event('sigmad:master:brush-bridge'));
    bindControls();renderList();updateStats();state.map.getView().fit(state.extent,{size:state.map.getSize(),padding:[23,23,23,23]});
    state.map.getView().dispatchEvent('change:resolution');
    $('me-crs').textContent=state.crs;
    if(state.invalid||state.outside)alertBox('Geometrías no representables: '+state.invalid+' · Fuera de la extensión: '+state.outside+'. Valida coordenadas antes de editar.');
    msg('Laboratorio listo: '+state.features.length+' copas · Selecciona una para comenzar.');
  }
  start().catch(err=>{console.error('SIGMAD Master Editor',err);msg('No pudo iniciarse el editor: '+err.message,'error');alertBox('No se realizaron cambios. Comprueba dependencias, rutas y manifiesto.');});
})();
