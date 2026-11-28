/* SIGMAD V0.11.2 · Inspector de sectores: módulo aditivo, no modifica geometrías.
 * No emite ninguna autorización de entrenamiento. Requiere editor SIGMAD V0.10. */
(() => {
  'use strict';
  const boot = window.SIGMAD_REVIEW_BOOT;
  const host = () => window.SIGMAD_SECTORS_HOST?.snapshot?.() || null;
  const $ = id => document.getElementById(id);
  if (!boot || !$('sv-panel') || !window.ol) return;
  let gridData = null, sectors = [], approvals = {}, currentId = '', layer = null;
  let pending = false, generation = 0, layerMap = null;
  const choose = $('sv-select');
  const colors = {pending:'#94a69f',in_progress:'#e2a842',inspected:'#278e68',stale:'#df7055'};
  const styles = {};
  const buttonIds = ['sv-start','sv-inspect','sv-reopen','sv-approve','sv-revoke'];

  function say(message, error = false) {
    $('sv-message').textContent = message;
    $('sv-message').dataset.error = error ? 'yes' : 'no';
  }
  function endpoint(kind, missionUuid) {
    const key = kind === 'sectors' ? 'sectors_url' : 'approvals_url';
    const template = boot[key];
    if (!template || !missionUuid) throw new Error('Falta URL de '+kind+' o misión.');
    return template.replace('__UUID__', encodeURIComponent(missionUuid));
  }
  async function api(address, options = {}) {
    const res = await fetch(address, {
      credentials:'same-origin', cache:'no-store', ...options,
      headers:{Accept:'application/json', ...(options.headers || {})}
    });
    const body = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(body.message || Object.values(body.errors || {})[0]?.[0] || `HTTP ${res.status}`);
    return body;
  }
  function post(url, body) {
    return api(url, {method:'POST', headers:{'Content-Type':'application/json','X-CSRF-TOKEN':boot.csrf},body:JSON.stringify(body)});
  }
  function current() { return sectors.find(s => s.id === currentId) || null; }
  function selectedFeature() { return host()?.selected_feature || null; }
  function selectedId() { return host()?.selected_id || ''; }
  function allowedNow(requireSaved = false) {
    const h = host();
    if (!h || pending || !gridData || h.dirty || h.busy || h.block_save || h.mode !== 'select') return false;
    if (requireSaved && !h.revision_no) return false;
    return true;
  }
  function styleFor(feature) {
    const selected = feature.get('sector_id') === currentId;
    const status = feature.get('sector_status') || 'pending';
    const key = status + ':' + selected;
    if (!styles[key]) styles[key] = new ol.style.Style({
      stroke:new ol.style.Stroke({color:selected?'#f9f28f':(colors[status] || colors.pending),width:selected?3:1.1,lineDash:selected?undefined:[4,4]}),
      fill:new ol.style.Fill({color:selected?'rgba(245,230,70,.085)':'rgba(0,0,0,0)'})
    });
    return styles[key];
  }
  function polygon(bounds) {
    const [x1,y1,x2,y2] = bounds;
    return new ol.geom.Polygon([[[x1,y1],[x2,y1],[x2,y2],[x1,y2],[x1,y1]]]);
  }
  function drawGrid() {
    const h = host();
    if (!h?.map || !gridData) return;
    if (layer && layerMap) { layerMap.removeLayer(layer); }
    layer = null; layerMap = null;
    const features = sectors.map(s => {
      const f = new ol.Feature({geometry:polygon(s.bounds),sector_id:s.id,sector_status:s.status});
      return f;
    });
    layer = new ol.layer.Vector({source:new ol.source.Vector({features,wrapX:false}),style:styleFor,zIndex:7});
    h.map.addLayer(layer);layerMap = h.map;
    layer.setVisible($('sv-show-grid').checked);
  }
  function updateGridStyle() {
    if (!layer) return;
    for (const f of layer.getSource().getFeatures()) {
      const s = sectors.find(s => s.id === f.get('sector_id'));
      if (s) f.set('sector_status',s.status);
    }
    layer.changed();
  }
  function focusSelected() {
    const s = current(), h = host();
    if (!s || !h?.map) return;
    const [x1,y1,x2,y2] = s.bounds;
    h.map.getView().fit([x1,y1,x2,y2], {
      size:h.map.getSize(),padding:[55,55,55,55],duration:300,
      maxZoom:Math.max(0, (h.map.getView().getResolutions()?.length || 16) - 4)
    });
  }
  function paintCounters() {
    const total = sectors.length;
    const n = state => sectors.filter(s => s.status===state).length;
    $('sv-counter').textContent = `${total} sectores · ${n('inspected')} inspeccionados · ${n('in_progress')} en proceso · ${n('stale')} desactualizados`;
    $('sv-approval-total').textContent = String(Object.keys(approvals).length);
  }
  function updateControls() {
    const s = current();
    const h = host();
    const ok = allowedNow();
    $('sv-start').disabled = !s || !ok || s.status === 'in_progress';
    $('sv-inspect').disabled = !s || !allowedNow(true) || s.status === 'inspected';
    $('sv-reopen').disabled = !s || !ok || !['inspected','stale'].includes(s.status);
    const f = selectedFeature();
    const id = selectedId();
    $('sv-selected-id').textContent = id ? `Copa seleccionada: ${id}` : 'Selecciona una copa en el mapa';
    const eligibleStatus = f && ['accepted','edited','added','split'].includes(f.get('review_status'));
    $('sv-approve').disabled = !allowedNow(true) || !id || !eligibleStatus || !!approvals[id];
    $('sv-revoke').disabled = !allowedNow(true) || !id || !approvals[id];
    $('sv-approval-state').textContent = !id ? 'Sin selección' : approvals[id] ? 'Aprobación vigente para la revisión actual' : 'Sin aprobación vigente';
    $('sv-status').textContent = s ? `Estado: ${s.status === 'inspected' ? 'inspección declarada' : s.status === 'in_progress' ? 'en revisión' : s.status === 'stale' ? 'declaración desactualizada' : 'pendiente'}` : 'Elige un sector';
    if (!h?.revision_no) $('sv-save-warning').textContent = 'Guarda primero una revisión V1 o superior antes de declarar inspección o aprobar máscaras.';
    else if (h.dirty) $('sv-save-warning').textContent = 'Hay cambios sin guardar. Guarda la revisión de máscaras antes de continuar.';
    else $('sv-save-warning').textContent = 'La inspección declarada NO certifica cobertura ni habilita entrenamiento.';
    paintCounters();
  }
  function fillSelect() {
    choose.replaceChildren(new Option('Selecciona un sector…',''));
    const names = {pending:'Pendiente',in_progress:'En revisión',inspected:'Inspeccionado',stale:'Desactualizado'};
    for (const s of sectors) choose.add(new Option(`${s.id} · ${names[s.status] || s.status}`,s.id));
    if (!sectors.some(s => s.id === currentId)) currentId = '';
    choose.value = currentId;
  }
  async function load() {
    const h = host(), token = ++generation;
    if (!h?.mission_uuid || !h.map) return;
    say('Cargando sectores y aprobaciones de la misión…');
    try {
      const [sectorData, approvalData] = await Promise.all([
        api(endpoint('sectors',h.mission_uuid)),api(endpoint('approvals',h.mission_uuid))
      ]);
      if (token !== generation || h.mission_uuid !== host()?.mission_uuid) return;
      gridData = sectorData.grid;
      sectors = sectorData.sectors;
      approvals = approvalData.approvals || {};
      fillSelect();drawGrid();updateControls();
      say('Cuadrícula cargada. Los estados son sólo declaraciones de revisión humana, NO certificación de campo.');
    } catch(e) {
      if (token !== generation) return;
      gridData = null;sectors = [];approvals = {};fillSelect();updateControls();
      say('No se pudo cargar el gestor: '+e.message,true);
    }
  }
  async function updateSector(action) {
    const h = host(), s = current();
    if (!s || !allowedNow(action==='inspect')) return;
    const note = $('sv-note').value.trim();
    const checklist = {
      crowns_examined:$('sv-check-crowns').checked,
      omissions_searched:$('sv-check-omissions').checked,
      conflicts_reviewed:$('sv-check-conflicts').checked,
      uncertainty_documented:$('sv-check-uncertainty').checked,
    };
    if (action === 'inspect' && (!Object.values(checklist).every(Boolean) || note.length < 12)) {
      return say('Confirma los cuatro controles y escribe un procedimiento de inspección (mínimo 12 caracteres).',true);
    }
    if (action === 'inspect' && !confirm(`¿Declarar INSPECCIONADO ${s.id}? Esto no certifica cobertura ni habilita entrenamiento.`)) return;
    pending = true;updateControls();
    try {
      const address = `${endpoint('sectors',h.mission_uuid)}/${encodeURIComponent(s.id)}`;
      const result = await post(address, {
        action, expected_revision:h.revision_no,source_sha256:h.source_sha256,
        grid_sha256:gridData.grid_sha256,note,checklist
      });
      const entry = sectors.find(x => x.id === s.id);
      if (entry) entry.status = result.status;
      fillSelect();updateGridStyle();say(`${s.id}: ${result.status}. Ninguna máscara fue modificada.`);
    } catch(e) {say('No se pudo actualizar el sector: '+e.message,true);}
    finally {pending = false;updateControls();}
  }
  async function decide(action) {
    const h = host(), id = selectedId();
    if (!id || !allowedNow(true)) return;
    const note = $('sv-approval-note').value.trim();
    const flags = {
      geometry_confirmed:$('sv-geometry').checked,
      species_confirmed:$('sv-species').checked,
      visibility_confirmed:$('sv-visibility').checked,
      boundary_confirmed:$('sv-boundary').checked
    };
    if (note.length < 12 || (action==='approve' && !Object.values(flags).every(Boolean))) {
      return say('La aprobación requiere cuatro comprobaciones y una justificación de al menos 12 caracteres.',true);
    }
    if (!confirm(`${action==='approve'?'¿Aprobar':'¿Revocar aprobación de'} ${id} para la revisión V${h.revision_no}?`)) return;
    pending=true;updateControls();
    try {
      const result = await post(endpoint('approvals',h.mission_uuid),{
        action, annotation_uuid:id,expected_revision:h.revision_no,source_sha256:h.source_sha256,
        ...flags,note
      });
      if (action === 'approve') approvals[id] = {decision:'approved',geometry_sha256:result.geometry_sha256};
      else delete approvals[id];
      $('sv-approval-note').value = '';
      ['sv-geometry','sv-species','sv-visibility','sv-boundary'].forEach(x => $(x).checked=false);
      say(`${id}: ${result.decision}. La elegibilidad de entrenamiento permanece bloqueada.`);
    } catch(e) {say('No se pudo registrar la decisión: '+e.message,true);}
    finally {pending=false;updateControls();}
  }
  function onMissionChanged() {
    currentId='';gridData=null;sectors=[];approvals={};
    if (layer && layerMap) layerMap.removeLayer(layer);
    layer=null;layerMap=null;updateControls();
    void load();
  }
  choose.addEventListener('change',()=>{
    currentId=choose.value;updateGridStyle();updateControls();focusSelected();
  });
  $('sv-show-grid').addEventListener('change',()=>layer?.setVisible($('sv-show-grid').checked));
  $('sv-start').addEventListener('click',()=>void updateSector('start'));
  $('sv-inspect').addEventListener('click',()=>void updateSector('inspect'));
  $('sv-reopen').addEventListener('click',()=>void updateSector('reopen'));
  $('sv-approve').addEventListener('click',()=>void decide('approve'));
  $('sv-revoke').addEventListener('click',()=>void decide('revoke'));
  $('sv-reload').addEventListener('click',()=>void load());
  document.addEventListener('sigmad:mission-loaded',onMissionChanged);
  document.addEventListener('sigmad:review-saved',()=>void load());
  document.addEventListener('sigmad:selection-changed',updateControls);
  document.addEventListener('sigmad:dirty-changed',updateControls);
  say('Abre una misión para inspeccionar sectores.');
  updateControls();
})();
