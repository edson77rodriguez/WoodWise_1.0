/* SIGMAD Campo V0.7.0 AutoSync + DataGuard: captura dasométrica offline con IndexedDB.
   Sin dependencias externas. No interpreta una predicción IA como verdad de campo. */
(() => {
  'use strict';
  const root = document.getElementById('campo-root');
  if (!root) return;
  const DATABASE = 'sigmad-campo-v01';
  let db, context, currentGPS = null, editId = null;
  let syncing=false, saving=false, authBlocked=false, syncTimer=null, nextRetry=0, failures=0;
  let syncState='idle', syncDetail='', pendingCount=0, syncedCount=0, draft=null, draftUuid=null, countsReady=false, gpsToken=0;
  let draftQueue=Promise.resolve(), draftPaused=false, draftError=false, mapReady=Promise.resolve(), leaveBound=false;
  const rejected=new Map();
  const draftKey=()=>`draft-v070:${context.user_id}`;
  const $ = sel => root.querySelector(sel);
  const numberOrNull = value => value === '' || value == null ? null : Number(value);

  function dbOpen() {
    return new Promise((resolve, reject) => {
      const req = indexedDB.open(DATABASE, 1);
      req.onupgradeneeded = () => {
        const d = req.result;
        if (!d.objectStoreNames.contains('records')) d.createObjectStore('records', {keyPath: 'uuid'});
        if (!d.objectStoreNames.contains('settings')) d.createObjectStore('settings', {keyPath: 'key'});
      };
      req.onsuccess = () => resolve(req.result);
      req.onerror = () => reject(req.error);
    });
  }
  function store(name, mode = 'readonly') { return db.transaction(name, mode).objectStore(name); }
  function reqPromise(req) {
    return new Promise((resolve, reject) => { req.onsuccess = () => resolve(req.result); req.onerror = () => reject(req.error); });
  }
  const setting = key => reqPromise(store('settings').get(key));
  // A request success is not a durable transaction commit.
  function write(name, operation) {
    return new Promise((resolve,reject)=>{
      const tx=db.transaction(name,'readwrite');
      tx.oncomplete=()=>resolve();
      tx.onabort=()=>reject(tx.error||new Error('Transacción cancelada'));
      tx.onerror=()=>reject(tx.error||new Error('Error de almacenamiento'));
      try {operation(tx.objectStore(name));} catch(e){try{tx.abort();}catch(_){} reject(e);}
    });
  }
  const setSetting = (key,value)=>write('settings',s=>s.put({key,value}));
  // Compare and write in the SAME transaction, including when another tab is open.
  function commitRecord(record, expected){
    return new Promise((resolve,reject)=>{
      const tx=db.transaction('records','readwrite'), st=tx.objectStore('records');let conflict=false;
      tx.oncomplete=()=>resolve();tx.onabort=()=>reject(new Error(conflict?'El registro cambió en otra pestaña; revisa antes de continuar.':(tx.error?.message||'Transacción cancelada')));
      tx.onerror=()=>reject(tx.error||new Error('Error de almacenamiento'));
      const req=st.get(record.uuid);
      req.onsuccess=()=>{
        if(JSON.stringify(req.result??null)!==JSON.stringify(expected??null)){conflict=true;tx.abort();return;}
        st.put(record);
      };
    });
  }
  const allRecords = () => reqPromise(store('records').getAll());
  const myRecords = async () => (await allRecords()).filter(r => String(r.user_id) === String(context.user_id)).sort((a,b) => b.client_created_at.localeCompare(a.client_created_at));
  function message(str, error = false) { const n = $('#campo-msg'); n.textContent = str; n.className = 'message' + (error ? ' error' : ''); n.hidden = false; }

  function render() {
    root.innerHTML = `
      <div class="smallhead"><div><h1>SIGMAD Campo</h1><p class="intro">Inventario digital · Protocolo de validación UAV V0.8A · Piloto V0.2.1</p></div><span class="pill" id="connection">Comprobando conexión</span></div>
      <div id="campo-msg" class="message" hidden></div>
      <section class="campo-map-section" aria-label="Mapa de levantamiento forestal">
        <div class="campo-map-top"><div><h2>Mapa de campo</h2><p class="intro">El punto azul muestra el GPS estimado. La selección de copas NO confirma identidad por sí misma.</p></div>${context.is_admin&&context.mission_admin_url?`<a class="campo-map-link" href="${context.mission_admin_url}">Preparar misiones</a>`:''}</div>
        <div class="campo-map-tools"><label>Parcela / misión <select id="campo-mission"><option value="">Elegir misión…</option></select></label><button type="button" class="secondary" id="map-download">Descargar misión</button><button type="button" class="secondary" id="map-download-hd">Descargar mapa HD</button><button type="button" class="secondary" id="map-follow">Centrar mi GPS</button></div>
        <div class="campo-map-canvas" id="campo-map" aria-label="Ubicación y copas asignadas"></div>
        <div class="campo-map-footer"><span id="map-gps">GPS: esperando permiso</span><span id="map-choice">Toca una copa para vincularla</span></div>
        <div id="map-feedback" class="campo-map-feedback" role="status">Selecciona una misión descargable.</div>
        <div id="map-preview-status" class="campo-map-feedback" role="status" aria-live="polite">Fondo preliminar: pendiente de verificar.</div>
        <div id="map-hd-status" class="campo-map-feedback" role="status" aria-live="polite">Mapa HD: pendiente de verificar.</div>
        <button type="button" id="map-manual" class="campo-manual-btn">+ Registrar árbol no detectado / registro independiente</button>
      </section>
      <div class="cards"><div>
      <div class="card"><h2>Registrar árbol</h2><p class="intro">Captura directa sin Excel. Los valores quedan en este teléfono hasta confirmación del servidor.</p>
        <form id="tree-form">
          <div class="fieldgrid">
            <div><label for="grupo">Grupo de muestreo</label><select id="grupo" name="grupo" required><option value="A">A · Candidato de IA</option><option value="B">B · Censo independiente</option><option value="H">H · Hallazgo sin propuesta IA</option><option value="C">C · Remedición de control</option></select></div>
            <div><label for="parcela">Parcela</label><select id="parcela" name="parcela" required></select></div>
            <div><label for="candidate_id">ID del candidato IA</label><input id="candidate_id" name="candidate_id" maxlength="80" placeholder="Ej. A012"></div>
            <div><label for="tree_id">Tree ID de campo</label><input id="tree_id" name="tree_id" maxlength="80" placeholder="Ej. P01-023"></div>
            <div><label for="localizado">¿Localizado?</label><select id="localizado" name="localizado"><option value="">Seleccionar…</option><option value="si">Sí</option><option value="dudoso">Dudoso</option><option value="no">No</option></select></div>
            <div><label for="especie">Especie verificada</label><select id="especie" name="especie"><option value="">Seleccionar…</option><option value="PL">Pinus lawsonii</option><option value="QR">Quercus rugosa</option><option value="O">Otra</option><option value="ND">No determinada</option></select></div>
            <div><label for="estado">Estado</label><select id="estado" name="estado"><option value="">Seleccionar…</option><option value="vivo">Vivo</option><option value="muerto">Muerto</option><option value="ND">No determinado</option></select></div>
            <div><label for="dap_cm">DAP a 1.30 m (cm)</label><input type="number" step="0.01" min="0.01" id="dap_cm" name="dap_cm" inputmode="decimal" placeholder="Ej. 28.4"></div>
            <div><label for="altura_m">Altura total (m)</label><input type="number" step="0.01" min="0.01" id="altura_m" name="altura_m" inputmode="decimal" placeholder="Ej. 17.2"></div>
            <div><label for="conf_altura">Confianza altura</label><select id="conf_altura" name="conf_altura"><option value="">Seleccionar…</option><option value="alta">Alta</option><option value="media">Media</option><option value="baja">Baja</option></select></div>
          </div>
          <div class="section"><h2>Radios de copa desde el fuste (m)</h2><div class="fieldgrid">
            <div><label for="r_n_m">Norte</label><input id="r_n_m" name="r_n_m" type="number" step="0.01" min="0" inputmode="decimal"></div>
            <div><label for="r_s_m">Sur</label><input id="r_s_m" name="r_s_m" type="number" step="0.01" min="0" inputmode="decimal"></div>
            <div><label for="r_e_m">Este</label><input id="r_e_m" name="r_e_m" type="number" step="0.01" min="0" inputmode="decimal"></div>
            <div><label for="r_o_m">Oeste</label><input id="r_o_m" name="r_o_m" type="number" step="0.01" min="0" inputmode="decimal"></div>
            <div><label for="dominancia">Dominancia</label><select id="dominancia" name="dominancia"><option value="">Seleccionar…</option><option value="D">Dominante</option><option value="CD">Codominante</option><option value="I">Intermedio</option><option value="S">Suprimido</option></select></div>
            <div><label for="solapamiento">Solapamiento</label><select id="solapamiento" name="solapamiento"><option value="">Seleccionar…</option><option value="0">0 · Ninguno</option><option value="1">1 · Bajo</option><option value="2">2 · Moderado</option><option value="3">3 · Alto</option></select></div>
            <div><label for="visibilidad">Visibilidad</label><select id="visibilidad" name="visibilidad"><option value="">Seleccionar…</option><option value="F">F · Fácil</option><option value="M">M · Moderado</option><option value="D">D · Difícil</option><option value="MD">MD · Muy difícil</option></select></div>
          </div></div>
          <div class="section"><h2>Georreferenciación del fuste</h2><p class="intro">Ubícate junto al tronco y captura la posición del teléfono. La coordenada del dispositivo no equivale necesariamente a la del fuste.</p>
            <div class="actions"><button class="secondary" type="button" id="capture-gps">◎ Capturar GPS</button><button type="button" class="ghost" id="no-gps">Guardar sin GPS</button></div>
            <p id="gps-status" class="gps-status">Sin posición registrada. Se conservará la precisión reportada.</p>
          </div>
          <div class="section"><div class="fieldgrid"><div class="span2"><label for="motivo_sin_medicion">Motivo si faltan mediciones</label><input id="motivo_sin_medicion" name="motivo_sin_medicion" maxlength="300" placeholder="No localizado / sin instrumento / copa inaccesible…"></div><div class="span2"><label for="observaciones">Observaciones</label><textarea id="observaciones" name="observaciones" maxlength="3000" placeholder="Dificultades, método y condición del árbol…"></textarea></div></div></div>
          <div class="actions"><button type="submit" id="save-record">Guardar en este dispositivo</button><button type="button" id="reset-form" class="ghost">Nuevo registro</button></div>
        </form>
        <div id="draft-banner" class="campo-draft-banner" hidden role="status"><strong>Borrador recuperable</strong><p id="draft-description"></p><div class="actions"><button type="button" id="draft-resume">Continuar borrador</button><button type="button" class="ghost" id="draft-discard">Descartar borrador</button></div></div>
      </div></div><div>
      <div class="card"><div class="smallhead"><h2>Estado del levantamiento</h2><span id="pending-count" class="pill warn">0 pendientes</span></div><p class="intro">Los datos no se borrarán cuando se interrumpa la conexión.</p><div id="local-count" class="kpi">0</div><p class="intro">Fichas en este dispositivo</p><div class="actions"><button type="button" id="sync-records">Sincronizar pendientes</button><button class="secondary" type="button" id="export-records">Exportar respaldo JSON</button></div><p class="offline-note">Antes de salir de campo, descarga un respaldo. V0.1 no guarda fotografías, mapas ni coordenadas UTM transformadas.</p></div>
      <div class="card"><h2>Registros</h2><div id="records-list"></div></div></div></div>
      <aside class="campo-sync-float" aria-label="Estado de sincronización">
        <div id="sync-panel" class="campo-sync-panel" hidden><strong>Protección de registros</strong><p id="sync-summary" role="status"></p><p id="sync-advice"></p><div class="actions"><button type="button" id="sync-float-now">Sincronizar ahora</button><button type="button" class="secondary" id="sync-float-backup">Descargar respaldo JSON</button></div></div>
        <button type="button" id="sync-bubble" aria-expanded="false" aria-controls="sync-panel" data-state="idle">Comprobando registros…</button>
        <p id="sync-hint" class="campo-sync-hint" hidden></p><span id="sync-live" class="campo-visually-hidden" aria-live="polite"></span>
      </aside>`;
    const select = $('#parcela');
    (context.parcelas || []).forEach(p => select.add(new Option(p.name, String(p.id))));
    if (!select.options.length) select.add(new Option('Sin parcelas asignadas', ''));
    $('#grupo').addEventListener('change', updateGroup);
    $('#tree-form').addEventListener('submit', save);
    $('#capture-gps').addEventListener('click', captureGPS);
    $('#no-gps').addEventListener('click', () => { gpsToken++;$('#capture-gps').disabled=false;currentGPS = {gps_metodo: 'sin_gps'}; updateGPS(); queueDraft(); });
    $('#reset-form').addEventListener('click', async()=>{
      if(saving||draftPaused)return;
      if(draft && !confirm('¿Descartar el borrador actual? Los registros ya guardados se conservan.'))return;
      if(await clearDraft())resetForm();
    });
    $('#sync-records').addEventListener('click',()=>synchronize(true));
    $('#export-records').addEventListener('click', exportBackup);
    $('#sync-bubble').addEventListener('click',()=>{const panel=$('#sync-panel');panel.hidden=!panel.hidden;$('#sync-bubble').setAttribute('aria-expanded',String(!panel.hidden));});
    $('#sync-float-now').addEventListener('click',()=>synchronize(true));
    $('#sync-float-backup').addEventListener('click',exportBackup);
    $('#draft-resume').addEventListener('click',resumeDraft);
    $('#draft-discard').addEventListener('click',async()=>{if(confirm('¿Descartar únicamente el borrador?')&&await clearDraft()){$('#draft-banner').hidden=true;$('#tree-form').inert=false;draftPaused=false;resetForm();}});
    $('#tree-form').addEventListener('input',queueDraft);
    $('#tree-form').addEventListener('change',queueDraft);
    root.addEventListener('sigmad:association-change',queueDraft);
    updateGroup(); updateConnection(); updateGPS();
    mapReady=Promise.resolve(window.SIGMAD_CAMPO_MAP?.initialize(context));
  }

  function updateGroup() {
    const group = $('#grupo').value;
    $('#candidate_id').closest('div').hidden = group !== 'A';
    $('#localizado').closest('div').hidden = group !== 'A';
    $('#localizado').required = group === 'A';
    $('#tree_id').required = group !== 'A';
    $('#candidate_id').required = group === 'A';
    window.SIGMAD_CAMPO_MAP?.updateGroup(group);
  }
  function updateConnection() {
    const p = $('#connection'); if (!p) return;
    p.textContent = navigator.onLine ? 'Conexión disponible (sin comprobar)' : 'Sin conexión';
    p.className = 'pill ' + (navigator.onLine ? '' : 'warn');
    updateSyncUI();
  }
  function updateGPS() {
    const p = $('#gps-status'); if (!p) return;
    if (!currentGPS || currentGPS.gps_metodo === 'sin_gps' || currentGPS.latitud==null || currentGPS.longitud==null) {
      p.textContent = 'Sin GPS. Si registras mediciones, documenta el motivo.';
    } else {
      p.textContent = `Latitud ${currentGPS.latitud.toFixed(7)} · Longitud ${currentGPS.longitud.toFixed(7)} · Precisión reportada ±${Math.round(currentGPS.gps_precision_m)} m · ${new Date(currentGPS.gps_fecha).toLocaleString()}`;
    }
  }
  function captureGPS() {
    if (!navigator.geolocation) { message('Este navegador no permite obtener geolocalización.', true); return; }
    $('#capture-gps').disabled = true;
    const token=++gpsToken;currentGPS=null;updateGPS();queueDraft();
    navigator.geolocation.getCurrentPosition(pos => {
      if(token!==gpsToken)return;
      currentGPS = {
        gps_metodo: 'telefono', latitud: pos.coords.latitude,
        longitud: pos.coords.longitude, gps_precision_m: pos.coords.accuracy,
        gps_fecha: new Date(pos.timestamp).toISOString()
      };
      $('#capture-gps').disabled = false; updateGPS();
      message('GPS registrado. Confirma que el dispositivo esté junto al fuste.');queueDraft();
    }, err => {
      if(token!==gpsToken)return;
      $('#capture-gps').disabled = false;
      message('No se pudo obtener GPS: ' + err.message + '. Puedes guardar con motivo documentado.', true);queueDraft();
    }, {enableHighAccuracy: true, maximumAge: 0, timeout: 20000});
  }
  function readPayload() {
    const form = $('#tree-form'); const fd = new FormData(form);
    const p = {
      tree_id: String(fd.get('tree_id') || '').trim() || null,
      candidate_id: fd.get('grupo') === 'A' ? String(fd.get('candidate_id') || '').trim() || null : null,
      localizado: fd.get('grupo') === 'A' ? (fd.get('localizado') || null) : null,
      especie: fd.get('especie') || null, estado: fd.get('estado') || null,
      dap_cm: numberOrNull(fd.get('dap_cm')), altura_m: numberOrNull(fd.get('altura_m')),
      conf_altura: fd.get('conf_altura') || null,
      r_n_m: numberOrNull(fd.get('r_n_m')), r_s_m: numberOrNull(fd.get('r_s_m')),
      r_e_m: numberOrNull(fd.get('r_e_m')), r_o_m: numberOrNull(fd.get('r_o_m')),
      dominancia: fd.get('dominancia') || null, solapamiento: numberOrNull(fd.get('solapamiento')),
      visibilidad: fd.get('visibilidad') || null,
      latitud: currentGPS?.latitud ?? null, longitud: currentGPS?.longitud ?? null,
      gps_precision_m: currentGPS?.gps_precision_m ?? null,
      gps_fecha: currentGPS?.gps_fecha ?? null,
      gps_metodo: currentGPS?.gps_metodo || 'sin_gps',
      motivo_sin_medicion: String(fd.get('motivo_sin_medicion') || '').trim() || null,
      observaciones: String(fd.get('observaciones') || '').trim() || null,
      mission_uuid: window.SIGMAD_CAMPO_MAP?.association()?.mission_uuid || null,
      detection_ref: fd.get('grupo') === 'A' ? (window.SIGMAD_CAMPO_MAP?.association()?.detection_ref || null) : null,
      manual_target_uuid: fd.get('grupo') === 'H' ? (window.SIGMAD_CAMPO_MAP?.association()?.manual_target_uuid || null) : null,
    };
    return p;
  }
  async function save(e) {
    e.preventDefault();
    if(saving||draftPaused||syncing&&editId)return;
    saving=true;$('#save-record').disabled=true;updateSyncUI();
    try {
    if (!$('#tree-form').reportValidity()) return;
    const group = $('#grupo').value, parcela = Number($('#parcela').value);
    if (!parcela) return message('Debes tener una parcela asignada para guardar.', true);
    const payload = readPayload();
    $('#tree-form').inert=true;
    if (group === 'A' && Array.isArray(context.missions) && context.missions.length) {
      const link = window.SIGMAD_CAMPO_MAP?.association();
      if (!link?.mission_uuid || !link?.detection_ref) {
        return message('Grupo A: descarga una misión y selecciona una copa directamente en el mapa.', true);
      }
    }
    if (group === 'A' && !payload.candidate_id) return message('Grupo A requiere ID de candidato.', true);
    if (group !== 'A' && !payload.tree_id) return message('Grupo B/C/H requiere Tree ID.', true);
    if (group === 'A' && !payload.localizado) return message('Indica si localizaste al candidato.', true);
    if (!(group === 'A' && payload.localizado === 'no') && (!payload.especie || !payload.estado)) return message('Selecciona especie y estado, o registra que no se pudieron determinar.', true);
    if (group === 'B' && payload.especie !== 'PL') {
      if (!confirm('El censo principal B es de Pinus lawsonii. ¿Registrar este individuo igualmente como observación acompañante?')) return;
    }
    if (payload.dap_cm != null && (payload.dap_cm > 150 || payload.dap_cm < 7.5)) {
      if (!confirm('DAP fuera del rango operativo habitual: confirma el valor antes de guardarlo.')) return;
    }
    if (payload.altura_m != null && payload.altura_m > 50) {
      if (!confirm('Altura inusual: ¿confirmas el valor medido?')) return;
    }
    if (!payload.dap_cm || !payload.altura_m || [payload.r_n_m,payload.r_s_m,payload.r_e_m,payload.r_o_m].some(v=>v===null)) {
      if (!payload.motivo_sin_medicion && !(group === 'A' && payload.localizado === 'no')) {
        return message('Indica el motivo de los valores no medidos; nunca los sustituyas por cero.', true);
      }
    }
    if (payload.latitud == null && !payload.motivo_sin_medicion) {
      if (!confirm('No registraste GPS. El árbol quedará pendiente de georreferenciación. ¿Guardar?')) return;
    }
    // Control local de duplicados. NO compara registros de otros dispositivos.
    const existing=(await myRecords()).find(r=>r.uuid!==editId && r.id_parcela===parcela && r.grupo===group &&
      ((group==='A' && r.payload?.mission_uuid===payload.mission_uuid &&
          r.payload?.candidate_id && r.payload.candidate_id===payload.candidate_id) ||
       (group==='H' && payload.manual_target_uuid && r.payload?.mission_uuid===payload.mission_uuid &&
          r.payload?.manual_target_uuid===payload.manual_target_uuid) ||
       (group!=='A' && payload.tree_id && r.payload?.tree_id===payload.tree_id)));
    if(existing && !confirm('Ya existe una ficha para este objetivo en este dispositivo. ¿Confirmas que NO estás duplicando la medición?'))return;
    const old = editId ? await reqPromise(store('records').get(editId)) : null;
    if(editId&&!old)throw new Error('El registro original no está disponible.');
    if (old?.status === 'synced') return message('No se permite editar un registro ya sincronizado en esta versión.', true);
    const rec = {
      uuid: old?.uuid || draftUuid || crypto.randomUUID(), user_id: context.user_id,
      id_parcela: parcela, grupo: group,
      client_created_at: old?.client_created_at || new Date().toISOString(),
      payload, status: 'pending', server_id: null,
    };
    // Do not mark success until IndexedDB commits. Do not discard draft on failure.
    await commitRecord(rec,old);
    rejected.delete(rec.uuid);
    await clearDraft();draftUuid=null;draft=null;
    message('Árbol guardado en este dispositivo. Se enviará automáticamente cuando sea posible.');
    resetForm(false); await refreshRecords();
    scheduleSync(0);
    } catch(err){message('No se pudo completar el guardado: '+err.message+'. No cierres la página; revisa o descarga un respaldo.',true);}
    finally{saving=false;$('#tree-form').inert=draftPaused;$('#save-record').disabled=false;updateSyncUI();}
  }
  function resetForm(clearMessage = true) {
    const parcelaActual = $('#parcela').value, grupoActual=$('#grupo').value;
    $('#tree-form').reset();
    $('#parcela').value = parcelaActual;$('#grupo').value=grupoActual;
    editId = null; currentGPS = null;gpsToken++;$('#capture-gps').disabled=false;
    updateGroup(); updateGPS(); window.SIGMAD_CAMPO_MAP?.onReset(); $('#save-record').textContent = 'Guardar en este dispositivo';
    if (clearMessage) $('#campo-msg').hidden = true;
  }
  async function refreshRecords() {
    const records = await myRecords();
    window.SIGMAD_CAMPO_MAP?.setRecords(records);
    $('#local-count').textContent = records.length;
    const pending = records.filter(r => r.status !== 'synced');
    pendingCount=pending.length;syncedCount=records.length-pending.length;countsReady=true;updateSyncUI();
    $('#pending-count').textContent = `${pending.length} pendientes`;
    const list = $('#records-list'); list.replaceChildren();
    if (!records.length) { const p = document.createElement('p'); p.className='empty'; p.textContent='Todavía no hay árboles registrados.'; list.append(p); return; }
    records.slice(0,80).forEach(rec => {
      const div = document.createElement('div'); div.className='item';
      const title = document.createElement('div'); title.className='item-title';
      title.textContent = `${rec.grupo} · ${rec.payload.tree_id || rec.payload.candidate_id || 'Sin ID'}`;
      const meta = document.createElement('div'); meta.className='item-meta';
      meta.textContent = `Parcela ${rec.id_parcela} · ${new Date(rec.client_created_at).toLocaleString()} · ${rec.status === 'synced' ? 'En servidor' : 'Pendiente'}`;
      div.append(title,meta);
      if(rejected.has(rec.uuid)){const note=document.createElement('p');note.className='help';note.textContent=rejected.get(rec.uuid);div.append(note);}
      if (rec.status !== 'synced') {
        const b = document.createElement('button'); b.type='button'; b.className='secondary'; b.textContent='Editar pendiente';
        b.disabled=syncing||saving||draftPaused;
        b.addEventListener('click', () => loadRecord(rec)); div.append(b);
      }
      list.append(div);
    });
  }
  async function loadRecord(rec) {
    if(syncing||saving||draftPaused)return;
    if(draft && !confirm('¿Descartar el borrador actual para editar este registro?'))return;
    if(!await clearDraft())return;
    const latest=await reqPromise(store('records').get(rec.uuid));
    if(!latest||latest.status!=='pending'||String(latest.user_id)!==String(context.user_id))return;
    draftPaused=true;
    try{
      await restoreRecord(latest);queueDraft(true);
    }catch(e){message('No se pudo abrir el registro: '+e.message,true);}
    finally{draftPaused=false;}
  }
  async function restoreRecord(rec, raw=null){
    $('#tree-form').reset();currentGPS=null;gpsToken++;$('#capture-gps').disabled=false;window.SIGMAD_CAMPO_MAP?.onReset();
    editId=rec.editId===undefined?rec.uuid:rec.editId;
    draftUuid=rec.uuid;
    $('#grupo').value=rec.grupo;$('#parcela').value=String(rec.id_parcela);
    if(!$('#parcela').value)throw new Error('La parcela del registro ya no está asignada. Conserva el respaldo.');
    updateGroup();
    await mapReady;
    const restored=await window.SIGMAD_CAMPO_MAP?.onEdit(rec);
    if(rec.payload.mission_uuid&&restored===false)throw new Error('La misión del borrador no está descargada o asignada.');
    Object.entries(raw||rec.payload).forEach(([key,value])=>{
      const el=$('#'+CSS.escape(key));if(el && el.matches('input,select,textarea'))el.value=value==null?'':String(value);
    });
    const {latitud,longitud,gps_precision_m,gps_fecha,gps_metodo}=rec.payload;
    currentGPS=latitud!=null&&longitud!=null?{latitud,longitud,gps_precision_m,gps_fecha,gps_metodo}:null;
    updateGPS();$('#save-record').textContent=editId?'Actualizar registro pendiente':'Guardar en este dispositivo';
    root.scrollIntoView({behavior:'smooth',block:'start'});
  }
  function beforeLeave(e){e.preventDefault();e.returnValue='';}
  function updateSyncUI(){
    const bubble=$('#sync-bubble');if(!bubble)return;
    const pending=pendingCount;
    const online=navigator.onLine&&Boolean(window.SIGMAD_FIELD_BOOT);
    const state=draftError?'error':!countsReady?'idle':!pending?(draft?'draft':'ok'):authBlocked?'auth':syncing?'sync':!online?'offline':syncState==='error'||rejected.size?'error':'pending';
    const labels={idle:'Comprobando registros…',draft:'Borrador sin finalizar',ok:'Todo sincronizado',auth:'Sesión por renovar',sync:`Enviando · ${pending} pendientes`,offline:`${pending} pendientes · sin conexión`,error:`Revisar · ${pending} pendientes`,pending:`${pending} pendientes`};
    const label=labels[state]+(draft&&state!=='draft'?' · borrador':'');
    bubble.dataset.state=state;bubble.textContent=label;
    if($('#sync-live').textContent!==label)$('#sync-live').textContent=label;
    $('#sync-summary').textContent=`Guardados: ${pending+syncedCount} · Confirmados: ${syncedCount} · Pendientes: ${pending}${draft?' · 1 borrador':''}`;
    const advice=!countsReady?'Leyendo almacenamiento local…':draftError?'No se pudo guardar el borrador local. Conserva la página y exporta un respaldo.':authBlocked?'Inicia sesión nuevamente con la misma cuenta. Los registros se conservan.':pending?(online?'Mantén SIGMAD abierto hasta ver «Todo sincronizado». Si necesitas salir, descarga un respaldo.':(navigator.onLine?'Reabre SIGMAD conectado con la misma cuenta para renovar la sesión y enviar tus registros.':'Sin conexión al servidor: conserva los registros en este teléfono, no borres los datos del navegador y descarga un respaldo antes de salir.')):(draft?'Tienes un formulario sin terminar; no se enviará hasta que lo guardes.':'No quedan observaciones pendientes de envío.');
    $('#sync-advice').textContent=advice+(syncDetail&&pending?' '+syncDetail:'');
    const hint=$('#sync-hint');hint.hidden=!pending&&!draftError;hint.textContent=draftError?'Revisa el almacenamiento antes de salir.':online?'No cierres hasta confirmar el envío.':'Sin conexión: respalda antes de salir.';
    for(const id of ['sync-records','sync-float-now'])$('#'+id).disabled=!online||syncing||authBlocked||!pending;
    const warn=Boolean(pending||draft||draftError||saving);
    if(warn&&!leaveBound){window.addEventListener('beforeunload',beforeLeave);leaveBound=true;}
    if(!warn&&leaveBound){window.removeEventListener('beforeunload',beforeLeave);leaveBound=false;}
  }
  function queueDraft(force=false){
    if((draftPaused&&force!==true)||saving||!context)return;
    const form=$('#tree-form');if(!form)return;
    const raw=Object.fromEntries(new FormData(form));
    const payload=readPayload();
    const meaningful=editId||Object.entries(raw).some(([k,v])=>!['grupo','parcela'].includes(k)&&String(v).trim()!=='')||currentGPS||payload.manual_target_uuid;
    if(!meaningful&&!draft)return;
    draftUuid=draftUuid||editId||crypto.randomUUID();
    const snapshot={uuid:draftUuid,editId,user_id:context.user_id,grupo:raw.grupo,id_parcela:Number(raw.parcela),raw,payload,updated_at:new Date().toISOString()};
    draft=snapshot;updateSyncUI();
    draftQueue=draftQueue.then(()=>setSetting(draftKey(),snapshot)).then(()=>{draftError=false;updateSyncUI();}).catch(err=>{draftError=true;updateSyncUI();message('No se pudo guardar el borrador: '+err.message,true);});
  }
  async function clearDraft(){
    await draftQueue;
    // A committed record is safe even if removing its redundant draft fails.
    try{await write('settings',s=>s.delete(draftKey()));draft=null;draftUuid=null;draftError=false;updateSyncUI();return true;}
    catch(e){draftError=true;updateSyncUI();message('No se pudo retirar el borrador local: '+e.message,true);return false;}
  }
  async function checkDraft(){
    draft=(await setting(draftKey()))?.value||null;
    if(!draft||String(draft.user_id)!==String(context.user_id)){draft=null;return;}
    const existing=await reqPromise(store('records').get(draft.uuid));
    if(existing&&!draft.editId){await clearDraft();if(!draft)return;}
    draftPaused=true;$('#tree-form').inert=true;
    $('#draft-description').textContent=`${draft.payload.tree_id||draft.payload.candidate_id||'Árbol sin ID'} · ${new Date(draft.updated_at).toLocaleString()}`;
    $('#draft-banner').hidden=false;updateSyncUI();
  }
  async function resumeDraft(){
    if(!draft)return;
    try{if(draft.editId&&(await reqPromise(store('records').get(draft.editId)))?.status==='synced')throw new Error('La ficha original ya fue sincronizada. Exporta el borrador para revisión; no se enviará automáticamente.');await restoreRecord(draft,draft.raw);$('#draft-banner').hidden=true;$('#tree-form').inert=false;draftPaused=false;queueDraft();}
    catch(e){message('No se pudo recuperar el borrador: '+e.message+'. Descarga un respaldo.',true);}
  }
  function scheduleSync(delay=0){
    if(!context||syncTimer!==null)return;
    syncTimer=setTimeout(()=>{syncTimer=null;void synchronize();},delay);
  }
  function syncRequest(rec,csrf){
    const controller=new AbortController();const timeout=setTimeout(()=>controller.abort(),20000);
    return fetch(context.sync_url,{method:'POST',credentials:'same-origin',redirect:'manual',signal:controller.signal,
      headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrf},
      body:JSON.stringify({uuid:rec.uuid,id_parcela:rec.id_parcela,grupo:rec.grupo,client_created_at:rec.client_created_at,payload:rec.payload})
    }).then(async res=>({res,body:await res.json().catch(()=>({}))})).finally(()=>clearTimeout(timeout));
  }
  async function syncBatch(csrf){
    const records=(await myRecords()).filter(r=>r.status==='pending'&&r.uuid!==editId&&r.uuid!==draft?.editId&&!rejected.has(r.uuid));
    let good=0;
    for(const rec of records){
      if(!navigator.onLine)break;
      const {res,body}=await syncRequest(rec,csrf);
      if([401,419].includes(res.status)||res.type==='opaqueredirect'||res.redirected){authBlocked=true;syncDetail='Renueva tu sesión con internet.';break;}
      if([400,403,404,409,422].includes(res.status)){
        rejected.set(rec.uuid,`HTTP ${res.status}: ${body.message||'Revisión necesaria'}`);continue;
      }
      if(!res.ok||body.ok!==true||body.uuid!==rec.uuid||body.id==null)throw new Error(`Respuesta no confirmada (HTTP ${res.status}).`);
      // Never overwrite newer changes made in another tab while a request was in flight.
      const latest=await reqPromise(store('records').get(rec.uuid));
      if(!latest||JSON.stringify(latest.payload)!==JSON.stringify(rec.payload)||latest.grupo!==rec.grupo||latest.id_parcela!==rec.id_parcela){rejected.set(rec.uuid,'El contenido local cambió durante el envío; revisar conflicto.');continue;}
      try{await commitRecord({...latest,status:'synced',server_id:body.id,synced_at:new Date().toISOString()},latest);good++;}
      catch(e){rejected.set(rec.uuid,'Confirmación recibida, pero no se pudo actualizar la copia local: '+e.message);}
    }
    if(rejected.size){syncState='error';syncDetail=`${rejected.size} registros requieren revisión. ${[...rejected.values()][0]}`;}
    else if(!authBlocked){syncState='idle';syncDetail='';}
    if(good)message(`${good} registros confirmados por SIGMAD.`,false);
  }
  async function synchronize(manual=false){
    if(syncing||saving||!context||!window.SIGMAD_FIELD_BOOT||!navigator.onLine||authBlocked)return;
    if(!manual&&Date.now()<nextRetry)return;
    const csrf=document.querySelector('meta[name="csrf-token"]')?.content;
    if(!csrf){authBlocked=true;syncDetail='Falta el token de sesión. Reabre SIGMAD conectado.';updateSyncUI();return;}
    if(manual){rejected.clear();nextRetry=0;}
    syncing=true;syncState='sync';updateSyncUI();
    try{
      await refreshRecords();
      const run=()=>syncBatch(csrf);
      // Same-origin tabs use a shared lock where supported. Server UUID remains the fallback.
      if(navigator.locks?.request)await navigator.locks.request(`sigmad-sync:${context.user_id}`,{ifAvailable:true},async lock=>{if(lock)await run();});
      else await run();
      failures=0;nextRetry=0;
    }catch(err){failures++;nextRetry=Date.now()+Math.min(120000,5000*2**Math.min(failures-1,5));syncState='error';syncDetail='Envío pendiente: '+err.message+' Se reintentará automáticamente.';}
    finally{syncing=false;try{await refreshRecords();}catch(err){syncState='error';syncDetail='No se pudo leer el almacenamiento: '+err.message;}updateSyncUI();}
  }
  async function exportBackup() {
    const records = await myRecords();
    await draftQueue;
    const data = JSON.stringify({schema:'SIGMAD-CAMPO-0.1',exported_at:new Date().toISOString(),user_id:context.user_id,records,draft:draft||null},null,2);
    const url = URL.createObjectURL(new Blob([data],{type:'application/json'}));
    const a = document.createElement('a'); a.href=url; a.download=`SIGMAD_Campo_respaldo_${new Date().toISOString().slice(0,10)}.json`;
    a.click(); setTimeout(()=>URL.revokeObjectURL(url),5000);
    message('Respaldo local preparado. Guárdalo en un lugar seguro.');
  }
  async function init() {
    try {
      db = await dbOpen();
      if (window.SIGMAD_FIELD_BOOT) {
        context = window.SIGMAD_FIELD_BOOT;
        await setSetting('last_context', {user_id:context.user_id,user_name:context.user_name,
          parcelas:context.parcelas,sync_url:context.sync_url,missions:context.missions,
          mission_url_template:context.mission_url_template,is_admin:context.is_admin,
          mission_admin_url:context.mission_admin_url});
      } else {
        const cached = await setting('last_context'); context = cached?.value;
      }
      if (!context) {
        root.textContent='Primero debes iniciar sesión y abrir /campo con internet para preparar el modo sin conexión.';
        return;
      }
      render();draftPaused=true;$('#tree-form').inert=true;await checkDraft();if(!draft){draftPaused=false;$('#tree-form').inert=false;}await refreshRecords();
      window.addEventListener('online',()=>{updateConnection();nextRetry=0;scheduleSync(0);});
      window.addEventListener('offline',updateConnection);
      window.addEventListener('pageshow',()=>{void refreshRecords();scheduleSync(0);});
      document.addEventListener('visibilitychange',()=>{
        if(document.visibilityState==='hidden'){if(!draftPaused)queueDraft();}
        else{void refreshRecords();scheduleSync(0);}
      });
      window.addEventListener('focus',()=>{void refreshRecords();scheduleSync(0);});
      setInterval(()=>{if(document.visibilityState==='visible')scheduleSync(0);},30000);
      root.addEventListener('pointerdown',()=>{navigator.storage?.persist?.().catch(()=>false);},{once:true});
      scheduleSync(0);
      if ('serviceWorker' in navigator && window.isSecureContext) {
        navigator.serviceWorker.register('/sigmad-campo-sw.js',{scope:'/campo'}).catch(()=>{});
      }
    } catch(err) {
      root.textContent=`No fue posible abrir el almacenamiento local: ${err.message}. No continúes capturando en este dispositivo.`;
    }
  }
  init();
})();
