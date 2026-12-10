/* SIGMAD V0.13.3 — interfaz premium progresiva (solo navegador).
 * Nunca modifica geometrías, API, revisiones, ni dicta aprobación científica.
 * Un fallo aquí debe dejar intactos los controles originales. */
(() => {
  'use strict';
  const app = document.getElementById('me-app');
  const byId = id => document.getElementById(id);
  const must = ['me-app','me-map-wrap','me-map','me-save','me-selected-panel',
    'me-selected-id','me-tool-inspect','me-form-reason'];
  if (!app || must.some(id => !byId(id))) return;
  if (app.dataset.premiumVersion) return;
  const opts = window.SIGMAD_MASTER_EDITOR_CONFIG || {};
  let state = {tab:'edit',menuOpen:false,space:false,pan:null,ready:false};
  let statusScheduled = false, refreshScheduled = false;
  const native = id => byId(id);
  const scene = byId('me-map-wrap');
  const inspector = app.querySelector('.me-inspector');
  const selectedPanel = byId('me-selected-panel');
  const right = app.querySelector('.me-toolbar-right');
  if (!inspector || !right) return;
  const storeKey = 'sigmad.ui.v0133.preference.' + String(opts.analysisUuid || 'analysis');
  const safeStore = (key,value) => { try { localStorage.setItem(key,value); } catch (_) {} };
  const safeRead = key => { try { return localStorage.getItem(key); } catch (_) { return null; } };
  const el = (tag, cls, label) => {
    const x = document.createElement(tag);if(cls)x.className=cls;if(label!==undefined)x.textContent=label;return x;
  };
  const button = (label,cls) => {const x=el('button',cls,label);x.type='button';return x;};
  const msg = el('div','mp-safe-toast');msg.hidden=true;msg.setAttribute('role','status');scene.appendChild(msg);
  let toastTimer = null;
  function toast(text) {
    msg.textContent=String(text);msg.hidden=false;
    if(toastTimer)clearTimeout(toastTimer);
    toastTimer=setTimeout(()=>{msg.hidden=true;},3300);
  }
  function callOriginal(id) {
    const target=native(id);
    if (!target) {toast('Esta herramienta no está instalada en esta versión.');return false;}
    if (target.disabled) {toast('Completa primero la selección o el guardado actual.');return false;}
    target.click();queueRefresh();return true;
  }
  function queueResize() {
    requestAnimationFrame(()=>requestAnimationFrame(()=>window.dispatchEvent(new Event('sigmad:workspace:resize'))));
  }
  // Las herramientas científicas conservan sus ID y todos los listeners originales.
  const actions = el('div','mp-actions');
  const save = button('Guardar cambios','me-tool mp-save');save.id='mp-save';
  save.title='Guardar la copa seleccionada usando el controlador SIGMAD existente';
  save.addEventListener('click',()=>{callOriginal('me-save');syncSave();});
  const phase = el('span','mp-quiet-status','Sin cambios locales');phase.id='mp-save-status';
  phase.setAttribute('role','status');phase.setAttribute('aria-live','polite');
  const optsWrap = el('div','mp-options');
  const optsButton = button('☷ Opciones','me-tool mp-menu-toggle');optsButton.id='mp-menu-button';
  optsButton.setAttribute('aria-expanded','false');optsButton.setAttribute('aria-controls','mp-menu');
  const menu = el('div','mp-menu');menu.id='mp-menu';menu.hidden=true;
  const menuHeading=el('div','mp-menu-title','Visualización y herramientas');menu.appendChild(menuHeading);
  const menuItems=[
    ['me-toggle-masks','Mostrar / ocultar máscaras'],
    ['me-toggle-labels','Mostrar / ocultar identificadores'],
    ['me-fit','Ver el área completa'],
    ['me-sector-toggle','Organizar por sectores'],
    ['me-qa-launch','Auditoría QA'],
    ['me-layout-explorer','Mostrar / ocultar explorador'],
    ['me-layout-inspector','Mostrar / ocultar inspector'],
    ['me-layout-help','Ayuda y atajos'],
    ['me-safe-verify','Comprobar servidor (si hay aviso)'],
    ['me-zoom-detail','Zoom de detalle'],
    ['me-zoom-native','Zoom a resolución nativa']
  ];
  for(const [id,label] of menuItems) {
    const source=native(id);if(!source)continue;
    const item=button(label);item.dataset.action=id;
    const refresh=()=>item.setAttribute('aria-pressed',source.getAttribute('aria-pressed')||'false');
    item.addEventListener('click',()=>{if(callOriginal(id)){closeMenu();refresh();}});
    menu.appendChild(item);
    // Mantener un enlace, no clonar eventos ni cambiar nodos de los módulos SIGMAD.
    if(['me-toggle-masks','me-toggle-labels','me-fit','me-sector-toggle','me-qa-launch','me-zoom-detail','me-zoom-native'].includes(id)){
      source.classList.add('mp-legacy-hidden');
    }
  }
  const reset = button('Restaurar controles originales');reset.title='Permite comparar con el editor original sin perder cambios';
  reset.addEventListener('click',()=>{
    const enabled=!app.classList.contains('mp-original-tools');
    app.classList.toggle('mp-original-tools',enabled);
    for(const old of app.querySelectorAll('.mp-legacy-hidden'))old.style.display=enabled?'inline-flex':'';
    reset.textContent=enabled?'Volver al diseño simplificado':'Restaurar controles originales';
    closeMenu();queueResize();
  });
  menu.appendChild(reset);
  function closeMenu(){menu.hidden=true;state.menuOpen=false;optsButton.setAttribute('aria-expanded','false');}
  function openMenu(){menu.hidden=false;state.menuOpen=true;optsButton.setAttribute('aria-expanded','true');}
  optsButton.addEventListener('click',()=>state.menuOpen?closeMenu():openMenu());
  document.addEventListener('pointerdown',evt=>{if(!optsWrap.contains(evt.target))closeMenu();},true);
  optsWrap.append(optsButton,menu);actions.append(phase,save,optsWrap);

  const zoom=el('div','mp-zoom');zoom.id='mp-zoom';zoom.setAttribute('aria-label','Controles de zoom');
  const plus=button('+');const minus=button('−');plus.title='Acercar mapa';minus.title='Alejar mapa';
  plus.setAttribute('aria-label','Acercar mapa');minus.setAttribute('aria-label','Alejar mapa');
  plus.addEventListener('click',()=>callOriginal('me-zoom-in'));
  minus.addEventListener('click',()=>callOriginal('me-zoom-out'));
  zoom.append(plus,minus);scene.appendChild(zoom);
  const zoomHint=el('div','mp-workhint','Rueda: zoom · Espacio + arrastrar: desplazar');
  zoomHint.id='mp-zoom-hint';scene.appendChild(zoomHint);
  for(const id of ['me-zoom-in','me-zoom-out'])native(id)?.classList.add('mp-legacy-hidden');

  // Pestañas SIN cambiar la posición de los nodos con listeners propios.
  const tabs=el('div','mp-tabs');tabs.id='mp-tabs';tabs.setAttribute('role','tablist');
  const names=[['edit','Corregir'],['science','Campo y QA'],['history','Historial']];
  const nav={};
  for(const [id,name] of names){
    const t=button(name);t.dataset.tab=id;t.setAttribute('role','tab');t.setAttribute('aria-selected','false');
    t.addEventListener('click',()=>setTab(id));tabs.appendChild(t);nav[id]=t;
  }
  const identity=selectedPanel.querySelector('.me-selected-identity');
  if(identity)identity.insertAdjacentElement('afterend',tabs);else selectedPanel.insertBefore(tabs,selectedPanel.firstChild);
  const classify=(x)=>{
    const id=x.id||'',cls=x.className||'';
    if(x===tabs || x===identity || x.matches('.me-metrics'))return 'always';
    if(x.matches('.me-form') || /delete|reject|split|brush|restore|editor/i.test(id))return 'edit';
    if(x.matches('.me-history,.me-history-head,.me-science-alert')||/history/i.test(id))return 'history';
    if(/(?:field|fd-|scientific|sd-|geometry-review|approval|qa|dataset)/i.test(id+' '+cls))return 'science';
    // Los módulos de la capa antigua no se eliminan ni se ocultan arbitrariamente.
    return 'edit';
  };
  function targets(){
    const nodes=[];
    for(const item of [...selectedPanel.children]){
      if(item===tabs || item===identity || item.matches('.me-metrics'))continue;
      nodes.push([item,classify(item)]);
    }
    // Versiones aditivas que montan paneles como hermanos del panel seleccionado.
    for(const item of [...inspector.children]){
      if(item===selectedPanel || item.id==='me-empty' || item.matches('.me-inspector-head'))continue;
      nodes.push([item,classify(item)]);
    }
    return nodes;
  }
  function renderTabs(){
    for(const [id,t] of Object.entries(nav)){
      t.setAttribute('aria-selected',String(id===state.tab));t.tabIndex=id===state.tab?0:-1;
    }
    for(const [item,group] of targets()){
      item.classList.toggle('mp-tab-hidden',group!=='always'&&group!==state.tab);
    }
  }
  function setTab(tab){
    if(!nav[tab])return;
    state.tab=tab;renderTabs();safeStore(storeKey,tab);queueResize();
  }
  let lastSelection='';
  function onSelect(){
    const id=native('me-selected-id')?.textContent||'';
    if(id&&id!==lastSelection){lastSelection=id;setTab('edit');}
  }
  const selectedName=native('me-selected-id');
  if(selectedName)new MutationObserver(onSelect).observe(selectedName,{childList:true,characterData:true,subtree:true});
  // Observación únicamente de nodos nuevos; evita loops causados por clases.
  const watch=new MutationObserver(()=>{
    if(refreshScheduled)return;
    refreshScheduled=true;
    requestAnimationFrame(()=>{refreshScheduled=false;renderTabs();});
  });
  watch.observe(selectedPanel,{childList:true});
  watch.observe(inspector,{childList:true});

  // El indicador nunca deduce "guardado en servidor" a partir de un clic.
  function resolveState(){
    const bridge=window.SIGMAD_MASTER_BRUSH_BRIDGE;
    const s=bridge?.state;
    const safeText=(native('me-safe-pill')?.textContent||'').trim();
    if(s?.saveUncertain || /sin verificar|incierto|conflicto|error de guardado/i.test(safeText)){
      return ['Verificar servidor','uncertain'];
    }
    if(s?.busy || /guardando|verificando/i.test(safeText))return ['Guardando…','busy'];
    if(s?.dirty || !(native('me-save')?.disabled))return ['Cambios sin guardar','dirty'];
    if(/verificad/i.test(safeText))return ['Guardado verificado','verified'];
    // No afirmar éxito remoto basándonos solamente en controles deshabilitados.
    return ['Sin cambios locales','idle'];
  }
  function syncSave(){
    const orig=native('me-save');
    if(!orig)return;
    const [text,kind]=resolveState();phase.textContent=text;phase.dataset.phase=kind;
    save.textContent=kind==='uncertain'?'Comprobar estado':kind==='busy'?'Guardando…':'Guardar cambios';
    save.dataset.uncertain=kind==='uncertain'?'1':'0';
    save.disabled=!!orig.disabled || kind==='uncertain' || kind==='busy';
    save.title=kind==='uncertain'?'Hay una operación remota incierta; usa Comprobar servidor en el panel de seguridad.':'Guardar la revisión seleccionada';
    if(kind==='uncertain')save.textContent='Sin verificar';
    optsButton.disabled=false;
  }
  function queueRefresh(){
    if(statusScheduled)return;statusScheduled=true;
    requestAnimationFrame(()=>{statusScheduled=false;syncSave();});
  }
  for(const id of ['me-save','me-save-state','me-dirty-dot','me-safe-pill']){
    const node=native(id);if(!node)continue;
    new MutationObserver(queueRefresh).observe(node,{attributes:true,childList:true,characterData:true,subtree:true});
  }
  for(const ev of ['sigmad:master:feature-replaced','sigmad:master:selection-changed',
     'sigmad:master:inventory-changed','sigmad:master:draft-discarded',
     'sigmad:master:brush-bridge'])window.addEventListener(ev,queueRefresh);
  // Solo actúa al usar pincel; en selección/vertices mantiene OpenLayers nativo.
  function isBrush(){
    const mode=String(window.SIGMAD_MASTER_BRUSH_BRIDGE?.state?.mode||'');
    return /brush|pincel/i.test(mode)||[
      'me-tool-brush-add','me-tool-brush-erase','me-tool-brush','me-brush-add','me-brush-erase'
    ].some(id=>native(id)?.classList.contains('is-active'));
  }
  function olMap(){return window.SIGMAD_MASTER_BRUSH_BRIDGE?.state?.map || null;}
  scene.addEventListener('wheel',event=>{
    if(!isBrush()||event.target.closest('button,input,select,textarea,.me-sector-panel,.me-qa-panel'))return;
    const map=olMap();const view=map?.getView?.();
    if(!view||!Number.isFinite(event.deltaY))return; // Fallback seguro OpenLayers original.
    event.preventDefault();event.stopImmediatePropagation();
    const rect=byId('me-map').getBoundingClientRect();
    const pos=[event.clientX-rect.left,event.clientY-rect.top];
    const anchor=map.getCoordinateFromPixel?.(pos);
    const dz=Math.max(-0.58,Math.min(0.58,-event.deltaY/290));
    if(typeof view.adjustZoom==='function')view.adjustZoom(dz,anchor);
    else if(typeof view.setZoom==='function')view.setZoom((view.getZoom()||0)+dz);
  },{capture:true,passive:false});
  // Espacio + botón izquierdo o botón central: desplazar sin cambiar de herramienta.
  const isEditable=target=>!!target.closest?.('input,textarea,select,[contenteditable="true"],button,[role="dialog"]');
  document.addEventListener('keydown',e=>{
    if(e.code==='Space'&&!e.repeat&&!isEditable(e.target)){
      state.space=true;app.classList.add('mp-pan-mode');
      if(app.contains(e.target)){e.preventDefault();}
    }
    if(e.key==='Escape' && state.menuOpen)closeMenu();
  },true);
  document.addEventListener('keyup',e=>{
    if(e.code==='Space') {state.space=false;app.classList.remove('mp-pan-mode');}
  },true);
  scene.addEventListener('pointerdown',e=>{
    if(!isBrush() || !(e.button===1 || (state.space&&e.button===0)))return;
    if(isEditable(e.target))return;
    const map=olMap();const view=map?.getView?.();if(!view)return;
    e.preventDefault();e.stopImmediatePropagation();
    state.pan={pointerId:e.pointerId,x:e.clientX,y:e.clientY};
    app.classList.add('mp-panning');
  },true);
  window.addEventListener('pointermove',e=>{
    const pan=state.pan;if(!pan || e.pointerId!==pan.pointerId)return;
    const map=olMap();const view=map?.getView?.();const res=view?.getResolution?.();const center=view?.getCenter?.();
    if(!view||!Number.isFinite(res)||!Array.isArray(center))return;
    e.preventDefault();e.stopImmediatePropagation();
    const dx=e.clientX-pan.x,dy=e.clientY-pan.y;
    view.setCenter([center[0]-dx*res,center[1]+dy*res]);
    pan.x=e.clientX;pan.y=e.clientY;
  },true);
  function release(e){
    if(!state.pan || (e?.pointerId!==undefined&&e.pointerId!==state.pan.pointerId))return;
    state.pan=null;app.classList.remove('mp-panning');
  }
  window.addEventListener('pointerup',release,true);window.addEventListener('pointercancel',release,true);
  window.addEventListener('blur',()=>{state.space=false;release();app.classList.remove('mp-pan-mode');});
  document.addEventListener('visibilitychange',()=>{if(document.hidden){state.space=false;release();}});

  try{
    // Solo tras crear todos los controles se activa el rediseño.
    right.appendChild(actions);
    const old = safeRead(storeKey);state.tab=['edit','science','history'].includes(old)?old:'edit';
    app.classList.add('me-premium');app.dataset.premiumVersion='0133';
    state.ready=true;renderTabs();syncSave();queueResize();
  } catch(error) {
    console.error('SIGMAD Premium: se conservan controles anteriores',error);
    app.classList.remove('me-premium');app.removeAttribute('data-premium-version');
  }
})();
