/* SIGMAD V0.12.9 · Protección local y reconciliación sin sobrescrituras.
 * Autorespaldo local no es autoguardado en el servidor. La revisión remota
 * solamente cambia mediante una acción explícita y motivo documentado.
 */
(() => {
  'use strict';
  const cfg=window.SIGMAD_MASTER_EDITOR_CONFIG;
  const core=window.SigmadMasterSafetyCore;
  const $=id=>document.getElementById(id);
  if(!cfg||!core||!$('me-safe-pill'))return;
  const keys=['review_status','species','visibility','boundary_confidence','field_tree_id','note'];
  const ids=['me-form-status','me-form-species','me-form-visibility','me-form-confidence','me-form-tree','me-form-note'];
  const oldTitle='SIGMAD · borrador local';
  let bridge=null, timer=null, pending=null, activeEntry=null;
  let writing=false, storageReady=false, lastStatus='ready', initialized=false, hiddenByUser=false;
  const ux=()=>window.SIGMAD_MASTER_UX;
  const notify=(text,type='info')=>ux()?.notify(String(text),type);
  const pill=$('me-safe-pill'), box=$('me-safe-box');

  function setStatus(text,kind='ready'){
    lastStatus=kind;
    pill.textContent=text;
    pill.dataset.status=kind;
    pill.setAttribute('title',text+' · Haz clic para ver la protección del trabajo');
  }
  function showBanner(title,message,recover=true,verify=false){
    $('me-safe-box-title').textContent=title;
    $('me-safe-box-message').textContent=message;
    $('me-safe-recover').hidden=!recover;
    $('me-safe-verify').hidden=!verify;
    box.hidden=hiddenByUser;
  }
  function hideBanner(){box.hidden=true;hiddenByUser=true;}
  function storageCheck(){
    try{
      const probe=core.scope(cfg)+'probe';
      localStorage.setItem(probe,'1');localStorage.removeItem(probe);
      return true;
    }catch(err){console.warn('SIGMAD no dispone de almacenamiento local',err);return false;}
  }
  function listEntries(){
    if(!storageReady)return [];
    const prefix=core.scope(cfg), results=[];
    try{
      for(let n=0;n<localStorage.length;n++){
        const k=localStorage.key(n);
        if(!k?.startsWith(prefix))continue;
        try{
          const obj=JSON.parse(localStorage.getItem(k));
          if(core.checkDraft(obj,cfg).ok)results.push({key:k,draft:obj});
        }catch(err){console.warn('SIGMAD respaldo local ilegible',k,err);}
      }
    }catch(err){console.warn('No se pudieron enumerar los respaldos',err);}
    return results.sort((a,b)=>(b.draft.updatedAt||0)-(a.draft.updatedAt||0));
  }
  function snapshot(){
    if(!bridge?.state?.selected||!bridge.state.dirty)return null;
    const s=bridge.state,f=s.selected;
    const fields={};keys.forEach((k,i)=>fields[k]=$(ids[i]).value);
    const geometry=f.getGeometry();
    return {
      schema:core.VERSION,analysisUuid:cfg.analysisUuid,baseSha:cfg.baseSha,userId:String(cfg.userId),
      annotationUuid:s.selectedIsNew?'':String(f.get('annotation_uuid')||''),
      isNew:!!s.selectedIsNew,
      expectedRevision:s.selectedIsNew?0:Number(f.get('master_revision')||0),
      geometryChanged:!!(s.modified||s.selectedIsNew),
      geometry:(s.modified||s.selectedIsNew)?{type:geometry.getType(),coordinates:geometry.getCoordinates()}:null,
      editMethod:s.geometryEditMethod||null,
      fields,reason:$('me-form-reason').value,updatedAt:Date.now(),
      pendingReceipt:pending?.receipt||null
    };
  }
  function storeDraft(){
    timer=null;
    if(!storageReady||!bridge?.state?.dirty)return;
    const d=snapshot();if(!d)return;
    const key=core.draftKey(cfg,d.annotationUuid);
    const json=JSON.stringify(d);
    if(core.bytes(json)>core.MAX_BYTES){
      setStatus('⚠️ Borrador supera almacenamiento local','error');
      showBanner('Borrador demasiado grande','El contorno excede el límite de protección local (1,25 MB). Descarga inmediatamente una copia manual desde este panel.',false,false);
      return;
    }
    try{
      const existing=localStorage.getItem(key);
      if(existing){
        const current=JSON.parse(existing);
        // Si otro navegador cambió una copia del MISMO ID, no pisarla.
        if(current?.updatedAt && current.updatedAt>lastSeen[key] && lastSeen[key]!==undefined){
          setStatus('⚠️ Posible conflicto entre pestañas','conflict');
          showBanner('Otra pestaña tiene un borrador','Descarga el borrador local y revisa qué pestaña tiene la edición más reciente. No sobrescribiremos el respaldo de la otra sesión.',false,false);
          return;
        }
        if(current?.pendingReceipt && !d.pendingReceipt)d.pendingReceipt=current.pendingReceipt;
        if(current?.mayHaveCommitted)d.mayHaveCommitted=true;
      }
      localStorage.setItem(key,JSON.stringify(d));
      lastSeen[key]=d.updatedAt;
      if(['ready','draft','confirmed'].includes(lastStatus))setStatus('● Borrador protegido en este navegador','draft');
      pill.dataset.savedAt=new Date(d.updatedAt).toLocaleTimeString('es-MX');
    }catch(error){
      setStatus('⚠️ Sin respaldo local','error');
      showBanner('No se pudo proteger el borrador','Almacenamiento local bloqueado o lleno. Descarga una copia antes de salir. '+error.message,false,false);
    }
  }
  const lastSeen=Object.create(null);
  function schedule(){
    if(timer)clearTimeout(timer);
    timer=setTimeout(storeDraft,600);
  }
  function flush(){if(timer){clearTimeout(timer);timer=null;}storeDraft();}
  function clearDraftFor(id){
    if(!storageReady)return;
    try{localStorage.removeItem(core.draftKey(cfg,id||''));}catch(error){console.warn(error);}
    lastSeen[core.draftKey(cfg,id||'')]=undefined;
  }
  function showAvailable(){
    const entries=listEntries();
    if(!entries.length){
      activeEntry=null;
      box.hidden=true;
      if(lastStatus!=='error'&&lastStatus!=='saving'&&lastStatus!=='verifying')
        setStatus('✓ Sin borradores pendientes','ready');
      return;
    }
    activeEntry=entries[0];
    const d=activeEntry.draft;
    const count=entries.length;
    const who=d.isNew?'Copa nueva':d.annotationUuid.slice(0,26);
    const when=new Date(d.updatedAt).toLocaleString('es-MX');
    const current=d.isNew?null:bridge?.state.featureIndex.get(d.annotationUuid);
    const revision=Number(current?.get('master_revision')||0);
    const conflict=!d.isNew && (!current || !core.revisionCheck(d,revision).ok);
    const needsVerify=!!d.pendingReceipt;
    const uncertainCreation=d.isNew&&d.mayHaveCommitted;
    const caution=conflict?'CONFLICTO: la versión del mapa cambió; descarga el respaldo.'
      :needsVerify?'Primero comprueba el recibo SHA-256 del servidor: el guardado podría estar completo.'
      :uncertainCreation?'La creación pudo completarse SIN respuesta: busca un posible duplicado antes de restaurar.'
      :'La copia aún NO está confirmada en el servidor.';
    showBanner('Borrador local recuperable'+(count>1?' ('+count+' copas)':''),
      who+' · '+when+' · '+caution,
      !conflict&&!needsVerify,needsVerify);
    if(!bridge?.state.dirty)setStatus('● '+count+' borrador(es) por resolver',conflict?'conflict':'draft');
  }
  function resolveEntry(){
    const entry=activeEntry;
    if(!entry)return null;
    const d=entry.draft;
    if(!core.checkDraft(d,cfg).ok)return null;
    return entry;
  }
  function toGeometry(data){
    if(data?.type==='Polygon')return new ol.geom.Polygon(data.coordinates);
    if(data?.type==='MultiPolygon')return new ol.geom.MultiPolygon(data.coordinates);
    throw Error('Geometría incompatible con el editor.');
  }
  function restoreDraft(){
    const entry=resolveEntry();if(!entry||!bridge?.state.map)return;
    const d=entry.draft, s=bridge.state;
    if(d.pendingReceipt){
      notify('Hay un comprobante remoto pendiente. Pulsa «Comprobar servidor» antes de restaurar: podría duplicar una copa ya creada.','warning');return;
    }
    if(s.busy||s.dirty){notify('Guarda o descarta primero los cambios actuales antes de recuperar otro borrador.','warning');return;}
    let f;
    if(d.isNew){
      if(d.mayHaveCommitted){
        notify('Esta copa pudo crearse en el servidor antes de perder la conexión. Revisa las anotaciones nuevas antes de recuperar el dibujo.','warning');return;
      }
      if(!d.geometryChanged)throw Error('La nueva copa no incluye geometría.');
      f=new ol.Feature({geometry:toGeometry(d.geometry)});
      f.setProperties({_newDraft:true,annotation_uuid:'',review_status:'added',species:'ND',
        visibility:'ND',boundary_confidence:'ND',field_tree_id:'',note:'',edit_method:'manual_draw'});
      s.draftSource.addFeature(f);
    }else{
      f=s.featureIndex.get(d.annotationUuid);
      const actual=Number(f?.get('master_revision')||0);
      const check=core.revisionCheck(d,actual);
      if(!f||!check.ok){
        setStatus('⚠️ Revisión cambiada: no se restaura','conflict');
        showBanner('Conflicto de revisión',check.reason+'. Descarga el borrador y compara el historial; nunca sobrescribas automáticamente un cambio externo.',false,!!d.pendingReceipt);
        return;
      }
    }
    bridge.selectFeature(f,true);
    if(d.geometryChanged){
      f.setGeometry(toGeometry(d.geometry));
      s.modified=true;
      s.geometryEditMethod=d.editMethod||'vertices';
      bridge.updateMetrics();s.vector.changed();
    }
    keys.forEach((key,i)=>{if(typeof d.fields[key]==='string')$(ids[i]).value=d.fields[key];});
    $('me-form-reason').value=d.reason;
    bridge.setDirty(true);
    hiddenByUser=true;box.hidden=true;
    schedule();
    notify('Borrador RESTAURADO SOLO EN PANTALLA. Escribe o comprueba el motivo y usa «Guardar esta copa».','warning');
    setStatus('● Borrador restaurado, aún sin guardar','draft');
  }
  function exportDraft(){
    let d=bridge?.state.dirty?snapshot():null;
    if(!d)d=resolveEntry()?.draft;
    if(!d){notify('No hay borrador local que exportar.','info');return;}
    const json=JSON.stringify(d,null,2);
    const blob=new Blob([json],{type:'application/json;charset=utf-8'});
    const url=URL.createObjectURL(blob);
    const link=document.createElement('a');
    const base=d.isNew?'nueva':d.annotationUuid.replace(/[^a-zA-Z0-9_-]/g,'_').slice(0,40);
    link.href=url;link.download='SIGMAD_BORRADOR_LOCAL_'+base+'.json';
    document.body.appendChild(link);link.click();link.remove();
    setTimeout(()=>URL.revokeObjectURL(url),1000);
    notify('Copia local descargada. Contiene la geometría y campos de la ficha; almacénala de forma privada.','info');
  }
  async function forgetDraft(){
    const entry=resolveEntry();if(!entry)return;
    const agree=await ux()?.confirm('¿Eliminar solamente el respaldo de este navegador? No se modifica ni se guarda nada en el servidor. Guarda primero una copia JSON si necesitas conservarlo.',{
      title:'Eliminar respaldo local',confirmText:'Eliminar respaldo',danger:true
    });
    if(!agree)return;
    localStorage.removeItem(entry.key);
    lastSeen[entry.key]=undefined;
    activeEntry=null;hiddenByUser=false;
    showAvailable();
    notify('Respaldo local eliminado. Las versiones del servidor no han cambiado.','info');
  }
  async function verifyRecovered(){
    const entry=resolveEntry();
    if(!entry||!bridge?.state.map)return;
    const d=entry.draft;
    if(!d.pendingReceipt){notify('Este borrador no tiene comprobante de escritura previo. Consulta el historial del servidor antes de reintentar.','warning');return;}
    setStatus('◌ Comprobando comprobante remoto…','verifying');
    try{
      const remote=await bridge.readPersistedState(d.pendingReceipt.annotation_uuid);
      if(!core.receiptMatches(d.pendingReceipt,remote,cfg)){
        setStatus('⚠️ Revisión remota no coincide','conflict');
        notify('No coincide el comprobante SHA-256 de la copa. Conserva el borrador y no lo sobreescribas.','error');
        return;
      }
      // En la sesión activa, el editor aplica la respuesta original;
      // al regresar a una sesión nueva, requiere recarga para volver a cargar HEAD.
      if(pending&&bridge.state.dirty&&bridge.retryVerify)await bridge.retryVerify();
      else {
        localStorage.removeItem(entry.key);activeEntry=null;
        showAvailable();
        setStatus('✓ Confirmado en servidor; recarga para verlo','confirmed');
        notify('La versión y su huella SHA-256 coinciden en el servidor. Recarga el editor para ver el resultado.','success');
      }
    }catch(error){
      setStatus('⚠️ Sin conexión para comprobar','error');
      notify('No fue posible verificar el servidor: '+error.message,'warning');
    }
  }
  function mount(b){
    if(initialized)return;
    initialized=true;bridge=b;
    storageReady=storageCheck();
    if(!storageReady){
      setStatus('⚠️ Autorespaldo no disponible','error');
      showBanner('Almacenamiento local bloqueado','Activa el almacenamiento del sitio o utiliza «Descargar copia» para resguardar manualmente la máscara.',false,false);
    }else{
      showAvailable();
      if(!activeEntry)setStatus('✓ Editor protegido · sin cambios','ready');
    }
    // Reaccionar al estado REAL del motor; no inferir éxito de un HTTP cualquiera.
    window.addEventListener('sigmad:master:safety',event=>{
      const d=event.detail||{};
      switch(d.kind){
        case 'dirty':schedule();break;
        case 'flush':flush();break;
        case 'saving':setStatus('◌ Guardando en servidor…','saving');break;
        case 'receipt':
          flush();
          if(storageReady){
            const key=core.draftKey(cfg,d.annotation_uuid||'');
            // Para nueva copa la clave sigue siendo __new__ hasta confirmar.
            const actualKey=bridge.state.selectedIsNew?core.draftKey(cfg,''):key;
            try{
              const old=JSON.parse(localStorage.getItem(actualKey)||'null');
              if(old){old.pendingReceipt=d.receipt;localStorage.setItem(actualKey,JSON.stringify(old));}
            }catch(err){console.warn(err);}
          }
          pending={receipt:d.receipt};
          break;
        case 'verifying':setStatus('◌ Verificando revisión remota…','verifying');break;
        case 'saved':
          pending=null;
          clearDraftFor(d.annotation_uuid);
          clearDraftFor('');
          hiddenByUser=false;showAvailable();
          setStatus('✓ Guardado VERIFICADO · versión '+d.revision_no,'confirmed');
          break;
        case 'server-operation':
          clearDraftFor(d.annotation_uuid);showAvailable();break;
        case 'uncertain':
          if(bridge.state.selectedIsNew && !pending && storageReady){
            const key=core.draftKey(cfg,'');
            try{
              flush();
              const copy=JSON.parse(localStorage.getItem(key)||'null');
              if(copy){copy.mayHaveCommitted=true;localStorage.setItem(key,JSON.stringify(copy));}
            }catch(error){console.warn('No se pudo marcar una creación ambigua',error);}
          }
          hiddenByUser=false;
          setStatus('⚠️ Guardado SIN VERIFICAR','uncertain');
          showBanner('Resultado de guardado incierto','No cierres la página ni reenvíes la operación. Pulsa «Comprobar servidor» para buscar el comprobante SHA-256. '+(d.message||''),false,true);
          break;
        case 'retry-allowed':
          pending=null;
          setStatus('● Servidor no cambió · puedes reintentar','draft');
          showBanner('Reintento permitido','La versión del servidor no avanzó. Comprueba la ficha y vuelve a guardar con motivo. El borrador sigue protegido.',false,false);
          break;
        case 'conflict':
          hiddenByUser=false;
          setStatus('⚠️ Conflicto de revisión','conflict');
          showBanner('Revisión remota cambiada',d.message||'Exporta el borrador antes de salir. No se sobrescribirá la edición externa.',false,false);
          break;
        case 'error':
          hiddenByUser=false;
          setStatus('⚠️ No se guardó · borrador disponible','error');
          showBanner('Error de guardado','Tus cambios permanecen en el editor y en el respaldo local. Corrige el error antes de guardar de nuevo. '+(d.message||''),false,!!pending);
          break;
        case 'clean':break;
        default:break;
      }
    });
    window.addEventListener('sigmad:master:draft-discarded',()=>{
      clearDraftFor(bridge.state.selectedIsNew?String(bridge.state.selected?.get('annotation_uuid')||''):
        String(bridge.state.selected?.get('annotation_uuid')||''));
      showAvailable();
    });
    $('me-form-reason').addEventListener('input',schedule);
    window.addEventListener('pagehide',flush);
    document.addEventListener('visibilitychange',()=>{if(document.hidden)flush();});
    window.addEventListener('storage',event=>{
      if(event.key?.startsWith(core.scope(cfg))){
        if(bridge.state.dirty){
          setStatus('⚠️ Otra pestaña editó respaldos','conflict');
          showBanner('Posible edición simultánea','Se detectaron cambios de respaldo en otra pestaña. No cierres ninguna hasta confirmar o exportar los borradores.',false,false);
        } else showAvailable();
      }
    });
    pill.addEventListener('click',()=>{hiddenByUser=false;
      if(activeEntry)showAvailable();
      else showBanner('Protección de trabajo',
        bridge.state.dirty?'Los cambios actuales se guardan localmente mientras editas. Para guardar en servidor, utiliza «Guardar esta copa».':'Sin borradores pendientes. El servidor solo se modifica mediante acciones explícitas.',false,!!pending);
    });
    $('me-safe-hide').addEventListener('click',hideBanner);
    $('me-safe-recover').addEventListener('click',()=>{try{restoreDraft();}catch(err){notify('No se pudo restaurar: '+err.message,'error');}});
    $('me-safe-export').addEventListener('click',exportDraft);
    $('me-safe-forget').addEventListener('click',forgetDraft);
    $('me-safe-verify').addEventListener('click',async()=>{
      if(bridge.state.dirty&&bridge.state.saveUncertain){
        await bridge.retryVerify();
      } else await verifyRecovered();
    });
  }
  window.addEventListener('sigmad:master:brush-bridge',()=>mount(window.SIGMAD_MASTER_BRUSH_BRIDGE));
  if(window.SIGMAD_MASTER_BRUSH_BRIDGE)mount(window.SIGMAD_MASTER_BRUSH_BRIDGE);
})();
