/* SIGMAD V0.12.5 · División de copas sin GPU.
 * Las dos geometrías se proponen en navegador; PHP recalcula el corte atómicamente.
 * Solo divide Polygon sencillo de anillo exterior, dos cruces de línea.
 * NO aprueba ninguna hija para entrenamiento; NO elimina máscara padre.
 */
(() => {
 'use strict';
 let active=false, bridge=null, draw=null, layer=null, source=null;
 let proposal=null, pendingLine=null, sending=false;
 const $ = id => document.getElementById(id);
 const msg=(text,error=false)=>{const target=$('me-split-message');if(target){target.textContent=text;target.dataset.error=error?'yes':'no';}};
 function ringArea(geom){return window.SigmadSplitCore.area(geom.coordinates[0]);}
 function canSplit(show=true){
  if(!bridge?.state?.map)return false;
  const s=bridge.state, f=s.selected;
  if(s.busy||s.saveUncertain){if(show)msg('Guarda o comprueba primero la operación anterior.',true);return false;}
  if(!f||s.selectedIsNew||!s.source.hasFeature(f)){
   if(show)msg('Selecciona una copa guardada antes de dividirla.',true);return false;
  }
  if(s.dirty){if(show)msg('Guarda o descarta primero los cambios pendientes de esta copa.',true);return false;}
  if(['rejected','accepted','superseded'].includes(f.get('review_status'))){
   if(show)msg('No se puede dividir una copa rechazada, aceptada o ya sustituida.',true);return false;
  }
  const geom=f.getGeometry();
  if(geom?.getType()!=='Polygon'||geom.getCoordinates().length!==1){
   if(show)msg('Este corte solo admite Polygon sin huecos. Usa Vértices para resolver primero las geometrías complejas.',true);return false;
  }
  if(!s.masks){if(show)msg('Activa la capa Máscaras antes de cortar.',true);return false;}
  return true;
 }
 function toolState(){
  const button=$('me-tool-split');
  if(button){button.classList.toggle('is-active',active);button.setAttribute('aria-pressed',String(active));}
 }
 function clearProposal(){
  proposal=null;pendingLine=null;
  if(source)source.clear();
  $('me-split-preview').hidden=true;
  $('me-split-confirm').disabled=true;
 }
 function stop(fromEditor=false){
  if(draw){bridge.state.map.removeInteraction(draw);draw=null;}
  active=false;
  clearProposal();
  $('me-split-dock').hidden=true;
  toolState();
  if(!fromEditor)bridge.switchMode('inspect');
  else if(bridge.state.mode==='split')bridge.state.mode='inspect';
 }
 function drawCut(){
  if(draw)bridge.state.map.removeInteraction(draw);
  draw=new ol.interaction.Draw({source,type:'LineString',maxPoints:2,stopClick:true});
  bridge.state.map.addInteraction(draw);
  draw.on('drawend',e=>{
   // El corte dibujado se considera provisional, sin tocar la geometría original.
   const coords=e.feature.getGeometry().getCoordinates();
   try{
    if(!canSplit())throw new Error('La copa ya no está disponible para dividir.');
    const current=bridge.state.selected.getGeometry().getCoordinates();
    proposal=SigmadSplitCore.split(current,coords);
    pendingLine=coords.map(p=>p.slice());
    source.clear(); // drawend añade la línea después del callback; reemplazamos después.
    setTimeout(()=>{
      if(!active||!proposal)return;
      source.clear();
      const styles=[['#13bd9f','rgba(19,189,159,.27)'],['#a78ae4','rgba(167,138,228,.24)']];
      proposal.geometries.forEach((g,i)=>{
       const feature=new ol.Feature({geometry:new ol.geom.Polygon(g.coordinates)});
       feature.setStyle(new ol.style.Style({
        stroke:new ol.style.Stroke({color:styles[i][0],width:3}),
        fill:new ol.style.Fill({color:styles[i][1]})
       }));
       source.addFeature(feature);
      });
      const line=new ol.Feature({geometry:new ol.geom.LineString(pendingLine)});
      line.setStyle(new ol.style.Style({stroke:new ol.style.Stroke({color:'#ffd562',width:3,lineDash:[7,5]})}));
      source.addFeature(line);
     },0);
    const number=n=>n.toLocaleString('es-MX',{maximumFractionDigits:2,minimumFractionDigits:2});
    $('me-split-parent-area').textContent=number(proposal.parentArea)+' m²';
    $('me-split-first-area').textContent=number(proposal.areas[0])+' m²';
    $('me-split-second-area').textContent=number(proposal.areas[1])+' m²';
    $('me-split-error-area').textContent=(proposal.relativeError*100).toFixed(4)+' %';
    $('me-split-preview').hidden=false;
    $('me-split-confirm').disabled=false;
    msg('Vista previa lista: revisa la posición y ambas áreas; confirma con motivo.');
    // Tras dibujar, desactiva la interacción para evitar un segundo corte involuntario.
    draw.setActive(false);
   }catch(err){
    clearProposal();msg(err.message,true);
    // Permite reintentar con otro trazo sin reactivar el pincel.
    setTimeout(()=>{if(active&&draw)draw.setActive(true);},0);
   }
  });
 }
 function begin(){
  if(active){stop();return;}
  if(!bridge?.state?.map){return msg('El ortomosaico todavía no terminó de cargar.',true);}
  if(!canSplit())return;
  bridge.switchMode('inspect'); // Desactiva pincel, dibujo y modificación de vértices.
  bridge.state.mode='split';
  active=true;
  $('me-split-dock').hidden=false;
  $('me-split-reason').value='';
  clearProposal();toolState();drawCut();
  const f=bridge.state.selected;
  msg(`Seleccionada ${f.get('source_operational_id')||f.get('annotation_uuid')}. Haz clic en dos extremos de una línea que atraviese la copa.`);
  bridge.msg('División: dibuja una línea de dos puntos. No se guarda hasta confirmar.');
 }
 async function submit(){
  const s=bridge.state;
  if(!active||!proposal||!pendingLine||sending||!canSplit())return;
  const reason=$('me-split-reason').value.trim();
  if(reason.length<12){msg('Escribe al menos 12 caracteres que justifiquen la división.',true);$('me-split-reason').focus();return;}
  if(!await window.SIGMAD_MASTER_UX.confirm('Se conservará la máscara padre como SUSTITUIDA y se crearán dos hijas SIN etiqueta de campo ni aprobación científica. ¿Confirmas esta división?',{title:'Confirmar división de copa',confirmText:'Dividir copa'}))return;
  if(!active||!canSplit(false)||!proposal||!pendingLine)return;
  const original=s.selected;
  const cutUtm=pendingLine.map(p=>p.slice());
  const cutWgs84=cutUtm.map(p=>ol.proj.transform(p,s.crs,'EPSG:4326'));
  const body={annotation_uuid:original.get('annotation_uuid'),expected_revision:+original.get('master_revision')||0,
   base_sha256:window.SIGMAD_MASTER_EDITOR_CONFIG.baseSha,cut_utm:cutUtm,cut_wgs84:cutWgs84,reason};
  sending=true;$('me-split-confirm').disabled=true;
  msg('Registrando división transaccional...');
  try{
   const response=await bridge.api(window.SIGMAD_MASTER_EDITOR_CONFIG.splitUrl,{method:'POST',body:JSON.stringify(body)});
   if(!response.ok||!Array.isArray(response.children)||response.children.length!==2)throw new Error('La respuesta del servidor es incompleta; recarga antes de continuar.');
   stop();
   bridge.applySplitResult(response);
   bridge.msg('División guardada: un padre archivado y dos hijas provisionales. Se requiere revisión científica.');
   window.dispatchEvent(new CustomEvent('sigmad:master:split-saved',{detail:{split_uuid:response.split_uuid}}));
  }catch(error){
   msg('No se pudo confirmar la división: '+error.message+'. Si hubo pérdida de conexión, recarga y verifica el historial antes de intentar de nuevo.',true);
   bridge.msg('No se confirmó la división: '+error.message,'error');
  }finally{sending=false;$('me-split-confirm').disabled=!proposal;}
 }
 function mount(next){
  if(bridge||!next?.state?.map||!window.SigmadSplitCore)return;
  bridge=next;
  source=new ol.source.Vector();
  layer=new ol.layer.Vector({source,zIndex:600});
  bridge.state.map.addLayer(layer);
  $('me-tool-split')?.addEventListener('click',begin);
  $('me-split-close')?.addEventListener('click',()=>stop());
  $('me-split-redraw')?.addEventListener('click',()=>{if(!active||sending)return;clearProposal();drawCut();msg('Dibuja una línea nueva.');});
  $('me-split-confirm')?.addEventListener('click',submit);
  window.addEventListener('sigmad:master:mode',event=>{
   if(active&&event.detail?.mode!=='split')stop(true);
  });
  window.addEventListener('sigmad:master:feature-replaced',()=>{if(active)stop(true);});
  window.addEventListener('sigmad:master:draft-discarded',()=>{if(active)stop(true);});
  toolState();
 }
 window.addEventListener('sigmad:master:brush-bridge',()=>mount(window.SIGMAD_MASTER_BRUSH_BRIDGE));
 if(window.SIGMAD_MASTER_BRUSH_BRIDGE)mount(window.SIGMAD_MASTER_BRUSH_BRIDGE);
})();
