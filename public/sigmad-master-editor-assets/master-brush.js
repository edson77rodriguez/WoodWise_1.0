/* SIGMAD MASTER V0.12.4 · PINCEL GEORREFERENCIADO
 * Un trazo afecta únicamente la copa seleccionada y SOLO en memoria del navegador.
 * El guardado lo realiza el editor V0.12.3 con motivo, historial y concurrencia.
 * Mantiene originales y rechazos en la base; no elimina datos físicos.
 */
(() => {
  'use strict';
  let mounted = false;
  function mount(bridge) {
    if (mounted) return;
    if (!bridge?.state?.map || !window.ol) return;
    mounted = true;
    const {state, switchMode, setDirty, updateMetrics, msg, alertBox} = bridge;
    const $ = id => document.getElementById(id);
    const map = state.map;
    const viewport = map.getViewport();
    let mode = null, previousDrag = [], drawing = null, spacePanning = false, handMode = false;
    let undo = [], redo = [], historyId = null;
    const MAX_PX = 2048;
    const MAX_VERTICES = 11000; // El backend limita el total a 12 000 vértices.
    const MAX_HISTORY = 14;
    const previewSource = new ol.source.Vector();
    const previewLayer = new ol.layer.Vector({
      source:previewSource, zIndex:550, style: (feature) => {
        const viewRes = map.getView().getResolution() || 1;
        const width = Math.max(2, 2*radius()/viewRes);
        const erasing = mode === 'erase';
        if(feature.get('cursor')) {
          return new ol.style.Style({
            stroke:new ol.style.Stroke({color:erasing?'#ff7747':'#0de1b3',width:2}),
            fill:new ol.style.Fill({color:erasing?'rgba(255,112,70,.16)':'rgba(5,214,160,.18)'})
          });
        }
        return new ol.style.Style({stroke:new ol.style.Stroke({color:erasing?'rgba(245,83,48,.60)':'rgba(0,231,169,.55)',width, lineCap:'round',lineJoin:'round'})});
      }
    });
    map.addLayer(previewLayer);
    const cursor = new ol.Feature({geometry:new ol.geom.Circle([0,0],radius())});
    cursor.set('cursor',true);
    previewSource.addFeature(cursor);
    previewLayer.setVisible(false);

    function radius() {return (Number($('me-brush-radius')?.value || 15))/100;}
    function radiusLabel() { $('me-brush-radius-text').textContent = radius().toFixed(2)+' m'; }
    function say(value, error=false) {
      $('me-brush-message').textContent=value;
      $('me-brush-message').dataset.error=error?'yes':'no';
    }
    function toolState() {
      for(const [id,m] of [['me-tool-brush-add','add'],['me-tool-brush-erase','erase']]) {
        const b = $(id); b.dataset.active = mode===m?'yes':'no';
        b.setAttribute('aria-pressed',String(mode===m));
      }
      const hand=$('me-brush-hand');
      if(hand){hand.dataset.active=handMode?'yes':'no';hand.setAttribute('aria-pressed',String(handMode));hand.textContent=handMode?'✎ Volver al pincel':'✋ Mover mapa';}
      const valid = !!state.selected && !state.selectedIsNew;
      $('me-brush-undo').disabled = !valid || !undo.length;
      $('me-brush-redo').disabled = !valid || !redo.length;
    }
    function canEdit(withMessage=true) {
      if(state.busy||state.saveUncertain){if(withMessage)say('Espera a que el servidor confirme el guardado o resuelve el resultado incierto.',true);return false;}
      const f=state.selected;
      if(state.masks===false){if(withMessage)say('Activa la capa Máscaras antes de usar el pincel.',true);return false;}
      if(!f || state.selectedIsNew || !state.source.hasFeature(f)) {
        if(withMessage) say('Selecciona primero una copa existente. Para copas nuevas utiliza «Nueva copa».',true);
        return false;
      }
      if(['rejected','accepted','superseded'].includes(f.get('review_status'))) {
        if(withMessage) say('Esta anotación es rechazada, aceptada históricamente o reemplazada. Revisa su estado antes de modificarla.',true);
        return false;
      }
      if(!['Polygon','MultiPolygon'].includes(f.getGeometry()?.getType())) {
        if(withMessage) say('La geometría elegida no es poligonal.',true);
        return false;
      }
      return true;
    }
    function clearPreview() {
      previewSource.clear();
      previewSource.addFeature(cursor);
      cursor.getGeometry().setCenter([0,0]);
    }
    function setPanDisabled(disable) {
      if(disable) {
        if(previousDrag.length)return;
        previousDrag = [];
        map.getInteractions().forEach(i=>{
          if(i instanceof ol.interaction.DragPan){previousDrag.push([i,i.getActive()]);i.setActive(false);}
        });
      } else {
        previousDrag.forEach(([i,wasActive])=>i.setActive(wasActive));
        previousDrag = [];
      }
    }
    function deactivate(fromEditorModeChange=false) {
      if(!mode) return;
      drawing = null;
      spacePanning = false;
      handMode = false;
      setPanDisabled(false);
      mode=null;
      // No pisar 'new' o 'vertices' cuando el editor ya cambió de herramienta.
      if(!fromEditorModeChange) state.mode='inspect';
      previewLayer.setVisible(false); clearPreview();
      $('me-brush-dock').hidden=true;
      viewport.style.cursor='';
      toolState();
      if(!fromEditorModeChange) switchMode('inspect');
    }
    function activate(type) {
      if(mode===type) {deactivate();return;}
      if(!canEdit())return;
      switchMode('inspect');
      mode=type;
      handMode=false;
      state.mode=type==='add'?'brush-add':'brush-erase';
      setPanDisabled(true);
      $('me-tool-inspect')?.classList.remove('is-active');
      previewLayer.setVisible(true);
      viewport.style.cursor='crosshair';
      $('me-brush-dock').hidden=false;
      toolState();
      say(type==='add'?'Pincel + activo. Usa «Mover mapa» para navegar, rueda o +/− para zoom.':'Pincel − activo. Usa «Mover mapa» para navegar, rueda o +/− para zoom.');
      msg('Pincel activo. El resultado es provisional hasta Guardar esta copa.');
    }
    function ensureHistory() {
      const id=String(state.selected?.get('annotation_uuid') || '');
      if(id!==historyId){historyId=id;undo=[];redo=[];toolState();}
    }
    function remember(before) {
      undo.push({geometry:before.clone(),status:$('me-form-status').value});
      if(undo.length>MAX_HISTORY)undo.shift();redo=[];
      toolState();
    }
    function restoreFromStack(from,to) {
      if(!canEdit() || !from.length) return;
      ensureHistory();if(!from.length) return;
      const f=state.selected;
      to.push({geometry:f.getGeometry().clone(),status:$('me-form-status').value});
      if(to.length>MAX_HISTORY)to.shift();
      const previous=from.pop();
      f.setGeometry(previous.geometry);
      $('me-form-status').value=previous.status;
      $('me-form-status').dispatchEvent(new Event('change',{bubbles:true}));
      state.geometryEditMethod=state.geometryEditMethod==='vertices'?'manual_mixed':'brush_hd';
      state.modified=true;setDirty(true);updateMetrics();state.vector.changed();toolState();
      msg('Contorno provisional modificado. Guarda con motivo para conservar esta versión.');
      say('Modificación local aplicada. Aún no está guardada.');
    }
    function ringArea(r) {let a=0;for(let i=0;i<r.length-1;i++)a+=r[i][0]*r[i+1][1]-r[i+1][0]*r[i][1];return a/2;}
    function contains(pt,r) {
      let inside=false;
      for(let i=0,j=r.length-1;i<r.length;j=i++){
        const a=r[i],b=r[j];
        if((a[1]>pt[1]) !== (b[1]>pt[1]) && pt[0] < (b[0]-a[0])*(pt[1]-a[1])/(b[1]-a[1])+a[0])inside=!inside;
      }
      return inside;
    }
    function polygonize(bitmap, w,h, meta) {
      // Recorre aristas de celdas binarias. Interior a la derecha; Y positivo hacia abajo.
      const outgoing = new Map(); const vertex = (x,y)=>y*(w+1)+x;
      const coords = k=>[k%(w+1),Math.floor(k/(w+1))];
      let total=0;
      function edge(x,y,d) {
        const k=vertex(x,y);let arr=outgoing.get(k);if(!arr){arr=[];outgoing.set(k,arr);}
        const vx=[1,0,-1,0][d],vy=[0,1,0,-1][d];
        arr.push({to:vertex(x+vx,y+vy),dir:d});total++;
      }
      for(let y=0;y<h;y++)for(let x=0;x<w;x++)if(bitmap[y*w+x]){
        if(y===0||!bitmap[(y-1)*w+x]) edge(x,y,0);
        if(x===w-1||!bitmap[y*w+x+1]) edge(x+1,y,1);
        if(y===h-1||!bitmap[(y+1)*w+x]) edge(x+1,y+1,2);
        if(x===0||!bitmap[y*w+x-1]) edge(x,y+1,3);
      }
      if(!total)throw new Error('El pincel eliminó toda la copa. Usa «Rechazar máscara» para conservar su auditoría.');
      if(total>MAX_VERTICES*5)throw new Error('Contorno demasiado complejo. Reduce el área de edición y usa Vértices.');
      const ambiguous=new Set([...outgoing].filter(([,v])=>v.length>1).map(([k])=>k));
      const outers=[],holes=[];let visited=0;
      while(outgoing.size){
        const start=outgoing.keys().next().value;let current=start,previous=-1;const r=[coords(start)];let safe=0;
        do{
          const possibilities=outgoing.get(current);
          if(!possibilities?.length)throw new Error('Borde raster incompleto: cancela la edición.');
          let i=0;
          if(previous>=0&&possibilities.length>1){
            const order=[(previous+1)%4,previous,(previous+3)%4,(previous+2)%4];
            i=order.map(d=>possibilities.findIndex(e=>e.dir===d)).find(i=>i>=0) ?? 0;
          }
          const e=possibilities.splice(i,1)[0]; if(!possibilities.length)outgoing.delete(current);
          current=e.to;previous=e.dir;r.push(coords(current));visited++;safe++;
          if(safe>total+1)throw new Error('Recorrido raster no convergente.');
        }while(current!==start);
        if(r.length<5||Math.abs(ringArea(r))<0.5)continue;
        // Corrección subpíxel de esquinas compartidas por componentes diagonales.
        if(ambiguous.size){
          const pts=r.slice(0,-1),n=pts.length;
          for(let i=0;i<n;i++){
            const p=pts[i];if(!ambiguous.has(vertex(p[0],p[1])))continue;
            const a=pts[(i+n-1)%n],b=pts[(i+1)%n];
            pts[i]=[p[0]+0.12*(Math.sign(a[0]-p[0])+Math.sign(b[0]-p[0])),p[1]+0.12*(Math.sign(a[1]-p[1])+Math.sign(b[1]-p[1]))];
          }
          r.splice(0,r.length,...pts,pts[0]);
        }
        if(r.length>MAX_VERTICES)throw new Error('Demasiados vértices en un anillo.');
        const area=ringArea(r);if(Math.abs(area)<0.45)continue;
        (area>0?outers:holes).push({ring:r,area:Math.abs(area),holes:[]});
      }
      if(visited!==total || !outers.length)throw new Error('No se pudo reconstruir el contorno completo.');
      for(const hole of holes){
        const holder=outers.filter(o=>contains(hole.ring[0],o.ring)).sort((a,b)=>a.area-b.area)[0];
        if(!holder)throw new Error('Se detectó un hueco sin polígono contenedor.');
        holder.holes.push(hole.ring);
      }
      const toMap = p => [meta.minX+p[0]*meta.res,meta.maxY-p[1]*meta.res];
      // Cambio del eje Y invierte la orientación: revertir anillos para
      // exterior antihorario y agujeros horarios en coordenadas cartesianas.
      const polys=outers.map(o=>[o.ring,...o.holes].map(r=>r.slice().reverse().map(toMap)));
      const count=polys.reduce((a,p)=>a+p.reduce((b,r)=>b+r.length,0),0);
      if(count>MAX_VERTICES)throw new Error('La geometría supera '+MAX_VERTICES+' vértices; usa ediciones más pequeñas.');
      if(polys.length===1)return new ol.geom.Polygon(polys[0]);
      return new ol.geom.MultiPolygon(polys);
    }
    function setupRaster(geometry, brushRadius) {
      const extent=geometry.getExtent();
      const full=state.extent;
      const gsd=Math.min(...state.resolutions.map(Number));
      if(!Number.isFinite(gsd)||gsd<.005||gsd>.15)throw new Error('Resolución HD desconocida: no se puede rasterizar con confianza.');
      const pad=Math.max(brushRadius*2.5,.3);
      // Mantener la misma cuadrícula UTM entre trazos impide desplazamientos
      // acumulativos de bordes por cambios del bbox tras cada pincelada.
      const requestedLeft=Math.max(full[0],extent[0]-pad);
      const requestedTop=Math.min(full[3],extent[3]+pad);
      const minX=full[0]+Math.floor((requestedLeft-full[0])/gsd)*gsd;
      const maxY=full[3]-Math.floor((full[3]-requestedTop)/gsd)*gsd;
      const maxX=Math.min(full[2],extent[2]+pad),minY=Math.max(full[1],extent[1]-pad);
      const w=Math.ceil((maxX-minX)/gsd),h=Math.ceil((maxY-minY)/gsd);
      if(w<2||h<2||w>MAX_PX||h>MAX_PX||w*h>MAX_PX*MAX_PX)throw new Error('Copa demasiado grande para el pincel HD local (límite 2048×2048 píxeles). Usa Vértices.');
      const canvas=document.createElement('canvas');canvas.width=w;canvas.height=h;
      const ctx=canvas.getContext('2d',{willReadFrequently:true});
      if(!ctx)throw new Error('El navegador no admite el rasterizador local.');
      ctx.clearRect(0,0,w,h);ctx.fillStyle='#fff';
      const polys=geometry.getType()==='Polygon'?[geometry.getCoordinates()]:geometry.getCoordinates();
      for(const p of polys){
        ctx.beginPath();
        for(const ring of p){
          if(!ring.length)continue;
          for(let i=0;i<ring.length;i++){
            const pt=ring[i],x=(pt[0]-minX)/gsd,y=(maxY-pt[1])/gsd;
            if(i===0)ctx.moveTo(x,y);else ctx.lineTo(x,y);
          }
          ctx.closePath();
        }
        ctx.fill('evenodd');
      }
      const rgba=ctx.getImageData(0,0,w,h).data;
      const bits=new Uint8Array(w*h);
      for(let i=0;i<bits.length;i++)bits[i]=rgba[i*4+3]>=128?1:0;
      return {bits,w,h,res:gsd,minX,maxY,changeCount:0};
    }
    function inBounds(c){const e=state.extent;return c[0]>=e[0]&&c[0]<=e[2]&&c[1]>=e[1]&&c[1]<=e[3];}
    function paintDot(raster,point,add,brushRadius) {
      if(!inBounds(point))return;
      const r=brushRadius/raster.res,cx=(point[0]-raster.minX)/raster.res,cy=(raster.maxY-point[1])/raster.res;
      const x1=Math.max(0,Math.floor(cx-r-1)),x2=Math.min(raster.w-1,Math.ceil(cx+r+1));
      const y1=Math.max(0,Math.floor(cy-r-1)),y2=Math.min(raster.h-1,Math.ceil(cy+r+1));
      const radiusSq=r*r;
      for(let y=y1;y<=y2;y++)for(let x=x1;x<=x2;x++){
        if(((x+.5-cx)**2+(y+.5-cy)**2)>radiusSq)continue;
        const offset=y*raster.w+x,next=add?1:0;
        if(raster.bits[offset]!==next){raster.bits[offset]=next;raster.changeCount++;}
      }
    }
    function paintSegment(raster,a,b,add,brushRadius) {
      const distance=Math.hypot(b[0]-a[0],b[1]-a[1]);
      const segments=Math.min(400,Math.max(1,Math.ceil(distance/Math.max(raster.res,brushRadius*.35))));
      for(let i=1;i<=segments;i++){
        const t=i/segments;paintDot(raster,[a[0]+(b[0]-a[0])*t,a[1]+(b[1]-a[1])*t],add,brushRadius);
      }
    }
    function coordinate(event) { return map.getEventCoordinate(event); }
    function onPointerDown(event) {
      if(!mode||spacePanning||handMode||event.button!==0 || drawing) return;
      if(event.target.closest?.('button,input,select,textarea'))return;
      if(!canEdit())return;
      ensureHistory();
      try{
        const f=state.selected;
        const c=coordinate(event);
        if(!inBounds(c))throw new Error('El trazo debe estar dentro del ortomosaico.');
        const raster=setupRaster(f.getGeometry(),radius());
        drawing={id:f.get('annotation_uuid'),pointerId:event.pointerId,before:f.getGeometry().clone(),raster,last:c,path:[c],radius:radius(),add:mode==='add'};
        paintDot(raster,c,drawing.add,drawing.radius);
        viewport.setPointerCapture?.(event.pointerId);
        event.preventDefault();
      }catch(err){say(err.message,true);msg('Pincel cancelado: '+err.message,'error');}
    }
    function onPointerMove(event) {
      if(!mode||spacePanning||handMode)return;
      const c=coordinate(event);
      if(inBounds(c))cursor.getGeometry().setCenter(c);
      cursor.getGeometry().setRadius(radius());
      if(!drawing||drawing.pointerId!==event.pointerId)return;
      paintSegment(drawing.raster,drawing.last,c,drawing.add,drawing.radius);
      drawing.last=c;if(drawing.path.length<5000)drawing.path.push(c);
      if(drawing.path.length>1){
        for(const f of previewSource.getFeatures())if(f!==cursor)previewSource.removeFeature(f);
        previewSource.addFeature(new ol.Feature({geometry:new ol.geom.LineString(drawing.path)}));
      }
      event.preventDefault();
    }
    async function onPointerUp(event) {
      if(!drawing||drawing.pointerId!==event.pointerId)return;
      const stroke=drawing;drawing=null; clearPreview();
      try{if(viewport.hasPointerCapture?.(event.pointerId))viewport.releasePointerCapture(event.pointerId);}catch{}
      if(!state.selected || String(state.selected.get('annotation_uuid'))!==String(stroke.id)){
        say('La selección cambió durante el trazo; no se aplicó ningún cambio.',true);return;
      }
      if(!stroke.raster.changeCount){say('Sin cambios: el pincel no alcanzó la superficie editable.');return;}
      try{
        const next=polygonize(stroke.raster.bits,stroke.raster.w,stroke.raster.h,stroke.raster);
        const e=next.getExtent(),full=state.extent;
        if(e[0]<full[0]-.001||e[1]<full[1]-.001||e[2]>full[2]+.001||e[3]>full[3]+.001)throw Error('Contorno fuera del límite de análisis.');
        const beforeArea=stroke.before.getArea(),afterArea=next.getArea();
        const changePct=beforeArea>0 ? Math.abs(afterArea-beforeArea)/beforeArea : 0;
        if(changePct>0.20 && !await window.SIGMAD_MASTER_UX.confirm('Esta pincelada cambia el área de copa en '+(changePct*100).toFixed(1)+'%. ¿Aplicarla provisionalmente?',{title:'Cambio geométrico significativo',confirmText:'Aplicar trazo'})){
          say('Cambio grande cancelado sin modificar la geometría.');return;
        }
        if(!state.selected || String(state.selected.get('annotation_uuid'))!==String(stroke.id))return;
        remember(stroke.before);
        state.selected.setGeometry(next);
        if(state.selected.get('review_status')==='pending'){
          const status=$('me-form-status'); if(status){status.value='edited';status.dispatchEvent(new Event('change',{bubbles:true}));}
        }
        state.geometryEditMethod=state.geometryEditMethod==='vertices'?'manual_mixed':'brush_hd';
        state.modified=true;setDirty(true);updateMetrics();state.vector.changed();
        say('Trazo aplicado en memoria ('+stroke.raster.changeCount+' píxeles cambiados). Falta Guardar esta copa.');
        msg('Corrección provisional lista. Revisa el contorno y guarda con un motivo.');
      }catch(err){say('No se aplicó el trazo: '+err.message,true);msg('La geometría se mantuvo intacta: '+err.message,'error');alertBox(err.message);}
    }
    viewport.addEventListener('pointerdown',onPointerDown);
    viewport.addEventListener('pointermove',onPointerMove);
    viewport.addEventListener('pointerup',onPointerUp);
    viewport.addEventListener('pointercancel',event=>{drawing=null;clearPreview();try{if(viewport.hasPointerCapture?.(event.pointerId))viewport.releasePointerCapture(event.pointerId);}catch{}});
    window.addEventListener('sigmad:master:mode',event=>{
      if(mode && event.detail?.mode && !['brush-add','brush-erase'].includes(event.detail.mode))deactivate(true);
    });
    // Navegar mientras pintas: mantén Espacio + arrastra con el botón izquierdo.
    // Se restaura el DragPan de OpenLayers solo mientras Espacio esté pulsada.
    document.addEventListener('keydown', event=>{
      if(!mode || spacePanning || event.code!=='Space' || event.repeat || drawing) return;
      const t=event.target;
      if(t?.matches?.('input,textarea,select,button') || t?.isContentEditable) return;
      spacePanning=true;setPanDisabled(false);viewport.style.cursor='grab';event.preventDefault();
      say('Navegación temporal: arrastra el mapa. Suelta Espacio para continuar pintando.');
    });
    document.addEventListener('keyup', event=>{
      if(event.code!=='Space' || !spacePanning) return;
      spacePanning=false;if(mode){setPanDisabled(!handMode);viewport.style.cursor=handMode?'grab':'crosshair';}
      event.preventDefault();
    });
    window.addEventListener('blur',()=>{
      if(spacePanning){spacePanning=false;if(mode){setPanDisabled(!handMode);viewport.style.cursor=handMode?'grab':'crosshair';}}
    });
    // Alternancia persistente Mano/Pincel sin alterar la selección ni el borrador.
    function toggleHand(){
      if(!mode || drawing)return;
      handMode=!handMode;
      setPanDisabled(!handMode && !spacePanning);
      previewLayer.setVisible(!handMode);
      viewport.style.cursor=handMode?'grab':'crosshair';
      toolState();
      say(handMode?'Mano activa: arrastra libremente para mover, usa la rueda o +/− para acercar y alejar.':'Pincel activo: vuelve a arrastrar sobre la copa para corregirla.');
    }
    function zoomStep(direction){
      if(!mode)return;
      const view=map.getView();
      const maximum=Math.max(0,(state.viewResolutions?.length||1)-1);
      const current=Number(view.getZoom()||0);
      view.animate({zoom:Math.min(maximum,Math.max(0,current+direction)),duration:130});
    }
    $('me-brush-hand')?.addEventListener('click',toggleHand);
    $('me-brush-zoom-in')?.addEventListener('click',()=>zoomStep(1));
    $('me-brush-zoom-out')?.addEventListener('click',()=>zoomStep(-1));
    document.addEventListener('keydown',event=>{
      if(!mode || drawing || event.altKey||event.ctrlKey||event.metaKey || event.repeat || event.key.toLowerCase()!=='h')return;
      const t=event.target;if(t?.matches?.('input,textarea,select,button')||t?.isContentEditable)return;
      toggleHand();event.preventDefault();
    });
    $('me-tool-brush-add')?.addEventListener('click',()=>activate('add'));
    $('me-tool-brush-erase')?.addEventListener('click',()=>activate('erase'));
    $('me-brush-close')?.addEventListener('click',()=>{deactivate();msg('Modo seleccionar activo.');});
    $('me-brush-radius')?.addEventListener('input',()=>{radiusLabel();cursor.getGeometry().setRadius(radius());});
    $('me-brush-undo')?.addEventListener('click',()=>restoreFromStack(undo,redo));
    $('me-brush-redo')?.addEventListener('click',()=>restoreFromStack(redo,undo));
    $('me-brush-reject')?.addEventListener('click',async()=>{
      if(!canEdit())return;
      if(!await window.SIGMAD_MASTER_UX.confirm('¿Marcar esta máscara como RECHAZADA? Se conserva la geometría y su historial. Debes escribir un motivo y pulsar «Guardar esta copa».',{title:'Rechazo provisional',confirmText:'Marcar rechazada',danger:true}))return;
      if(!canEdit(false))return;
      deactivate();
      $('me-form-status').value='rejected';
      $('me-form-status').dispatchEvent(new Event('change',{bubbles:true}));
      setDirty(true);
      $('me-form-reason').focus();
      msg('Rechazo provisional. Indica el motivo y guarda; no se borrará la fuente original.');
    });
    map.on('change:target',()=>deactivate());
    window.addEventListener('beforeunload',()=>deactivate());
    // Limpiar historia solo tras confirmación real del backend o descarte,
    // no al pulsar Guardar (una petición puede fallar y necesita conservar deshacer).
    const forgetLocalHistory=()=>{undo=[];redo=[];historyId=null;toolState();};
    window.addEventListener('sigmad:master:feature-replaced',()=>{deactivate();forgetLocalHistory();});
    window.addEventListener('sigmad:master:draft-discarded',()=>{deactivate();forgetLocalHistory();});
    $('me-brush-undo').disabled=true;$('me-brush-redo').disabled=true;
    radiusLabel();toolState();
  }
  window.SigmadMasterBrush = Object.freeze({mount});
  if (window.SIGMAD_MASTER_BRUSH_BRIDGE) mount(window.SIGMAD_MASTER_BRUSH_BRIDGE);
  else window.addEventListener('sigmad:master:brush-bridge',()=>mount(window.SIGMAD_MASTER_BRUSH_BRIDGE),{once:true});
})();
