/* SIGMAD Campo V0.8.0 FieldGuide + AutoSync + DataGuard: captura dasométrica offline con IndexedDB.
   Sin dependencias externas. No interpreta una predicción IA como verdad de campo. */
(() => {
  'use strict';
  const root = document.getElementById('campo-root');
  if (!root) return;
  const DATABASE = 'sigmad-campo-v01';
  let db, context, currentGPS = null, editId = null;
  let syncing=false, saving=false, authBlocked=false, syncTimer=null, nextRetry=0, failures=0;
  let syncState='idle', syncDetail='', pendingCount=0, syncedCount=0, draft=null, draftUuid=null, countsReady=false, gpsToken=0;
  let gpsInFlight=false, guidePreviousMethod='';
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
      <div class="smallhead"><div><h1>SIGMAD Campo</h1><p class="intro">Inventario digital · Protocolo de validación UAV V0.8A · FieldGuide V0.8.0</p></div><span class="pill" id="connection">Comprobando conexión</span></div>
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
            <div><label for="grupo">Grupo de muestreo</label><select id="grupo" name="grupo" required><option value="A">A · Verificar candidato IA</option><option value="B">B · Censo independiente</option><option value="H">H · Registrar hallazgo</option><option value="C">C · Volver a medir un árbol</option></select></div>
            <div><label for="parcela">Parcela</label><select id="parcela" name="parcela" required></select></div>
            <div><label for="candidate_id">ID del candidato IA</label><input id="candidate_id" name="candidate_id" maxlength="80" placeholder="Ej. A012"></div>
            <div><label for="tree_id">Tree ID de campo</label><input id="tree_id" name="tree_id" maxlength="80" placeholder="Ej. P01-023"></div>
            <div><label for="localizado">¿Encontraste físicamente el árbol?</label><select id="localizado" name="localizado"><option value="">Seleccionar…</option><option value="si">Sí, confirmé el árbol</option><option value="dudoso">Identidad dudosa</option><option value="no">No localizado</option></select></div>
            </div><p id="fg-notfound" class="fg-notice" hidden>Registra el resultado de la búsqueda y su motivo. No se guardarán mediciones ni GPS del fuste de un árbol no localizado.</p><div id="fg-measure"><div class="section"><h2>01 · Identificación forestal</h2><div class="fieldgrid"><div><label for="especie">Especie verificada</label><select id="especie" name="especie"><option value="">Seleccionar…</option><option value="PL">Pinus lawsonii</option><option value="QR">Quercus rugosa</option><option value="O">Otra</option><option value="ND">No determinada</option></select></div>
            <div><label for="estado">Estado</label><select id="estado" name="estado"><option value="">Seleccionar…</option><option value="vivo">Vivo</option><option value="muerto">Muerto</option><option value="ND">No determinado</option></select></div>
            </div></div><div class="section"><h2>02 · DAP y altura</h2><div class="fg-guide"><svg viewBox="0 0 120 100" aria-hidden="true"><path d="M55 95V24h10v71" fill="#926b45"/><path d="M60 3 22 50h18L12 70h96L80 50h18Z" fill="#5d9066"/><path d="M10 95H110" stroke="#738177"/><rect x="53" y="78" width="14" height="5" fill="#d9a22b"/><path d="M38 95V80h15" stroke="#176b4d" fill="none"/><text x="34" y="90" text-anchor="end" font-size="10" fill="#183329">1.30 m</text></svg><p>Medir sobre la corteza a 1.30 m. En pendiente, toma como referencia el lado superior. Si hay bifurcación, deformación o inclinación, documenta el procedimiento.</p></div><div class="fieldgrid"><div class="span2"><label for="fg_dap_method">Instrumento para DAP</label><select id="fg_dap_method" name="fg_dap_method"><option value="">Seleccionar…</option><option value="cinta_diametrica">Cinta diamétrica (lee diámetro)</option><option value="forcipula">Forcípula</option><option value="cinta_metrica">Cinta métrica (mide circunferencia)</option><option value="otro">Otro método (describe en observaciones)</option></select></div><div id="fg-circ-wrap" hidden><label for="fg_circ_cm">Circunferencia del tronco (cm)</label><input id="fg_circ_cm" name="fg_circ_cm" type="number" step="0.01" min="0.01" max="3141.59" inputmode="decimal" placeholder="Ej. 89.2"><p class="help">SIGMAD calcula DAP = circunferencia / π.</p></div><div><label for="dap_cm">DAP (cm)</label><input type="number" step="0.01" min="0.01" max="1000" id="dap_cm" name="dap_cm" inputmode="decimal" placeholder="Ej. 28.4"><p class="help">28.4 cm, no 0.284 m.</p></div><div class="span2"><label for="fg_height_method">Método de altura</label><select id="fg_height_method" name="fg_height_method"><option value="">Seleccionar…</option><option value="clinometro">Clinómetro / método trigonométrico</option><option value="hipsometro">Hipsómetro</option><option value="geometrico">Método geométrico</option><option value="visual">Estimación visual</option><option value="otro">Otro (describe en observaciones)</option></select><p class="help">Altura vertical desde la base hasta el ápice, no longitud del tronco inclinado.</p></div>
            <div><label for="altura_m">Altura total (m)</label><input type="number" step="0.01" min="0.01" max="150" id="altura_m" name="altura_m" inputmode="decimal" placeholder="Ej. 17.2"></div>
            <div><label for="conf_altura">Confianza de la medición</label><select id="conf_altura" name="conf_altura"><option value="">Seleccionar…</option><option value="alta">Alta · instrumental, base y ápice claros</option><option value="media">Media · dificultades de observación</option><option value="baja">Baja · estimación visual u obstáculos importantes</option></select></div>
          </div></div>
          <div class="section"><h2>03 · Dimensiones de copa</h2><p class="intro">Mide cuatro distancias horizontales desde el eje del fuste hasta el límite proyectado de la copa. Usa brújula; no introduzcas el diámetro completo ni la distancia en pendiente.</p><div class="fieldgrid"><div class="span2"><label for="fg_crown_method">Método de copa</label><select id="fg_crown_method" name="fg_crown_method"><option value="">Seleccionar…</option><option value="cinta_horizontal">Cinta / distancia horizontal</option><option value="laser_horizontal">Láser / distancia horizontal</option><option value="pendiente_corregida">Distancia de pendiente corregida</option><option value="visual">Estimación visual</option><option value="otro">Otro (describe en observaciones)</option></select></div></div><div class="fg-compass"><div class="fg-n"><label for="r_n_m">Norte (m)</label><input id="r_n_m" name="r_n_m" type="number" step="0.01" min="0" max="100" inputmode="decimal" placeholder="4.44"></div><div class="fg-o"><label for="r_o_m">Oeste (m)</label><input id="r_o_m" name="r_o_m" type="number" step="0.01" min="0" max="100" inputmode="decimal" placeholder="5.09"></div><svg class="fg-compass-svg" viewBox="0 0 160 160" aria-label="Esquema de la copa"><path d="M80 8V152M8 80H152" stroke="#9bad9f" stroke-dasharray="4 3"/><path id="fg-crown-shape" d="M80 18 Q142 18 142 80 Q142 142 80 142 Q18 142 18 80 Q18 18 80 18Z" fill="#e3f0e5" stroke="#528b65" stroke-dasharray="4 3"/><path id="fg-crown-axes" d="M80 18V142M18 80H142" stroke="#176b4d" stroke-width="2"/><circle cx="80" cy="80" r="5" fill="#926b45"/><g fill="#183329" font-size="10" text-anchor="middle"><text x="80" y="11">N</text><text x="80" y="158">S</text><text x="151" y="76">E</text><text x="9" y="76">O</text></g></svg><div class="fg-e"><label for="r_e_m">Este (m)</label><input id="r_e_m" name="r_e_m" type="number" step="0.01" min="0" max="100" inputmode="decimal" placeholder="3.30"></div><div class="fg-s"><label for="r_s_m">Sur (m)</label><input id="r_s_m" name="r_s_m" type="number" step="0.01" min="0" max="100" inputmode="decimal" placeholder="3.48"></div></div><p id="fg-crown-result" class="fg-result" aria-live="polite">Completa los cuatro radios para calcular el área elíptica aproximada.</p><p class="help">0 solo cuando se verificó que no hay extensión en esa dirección. Deja vacío si no se pudo medir. Si la copa no intersecta el eje del fuste, describe la condición y no fuerces una estimación.</p></div><div class="section"><h2>04 · Condición del dosel</h2><details class="fg-visual"><summary>Ver guía visual de clasificación</summary><svg viewBox="0 0 300 125" aria-label="Dominancia: dominante, codominante, intermedio y suprimido"><g fill="#a8b6a8"><path d="M15 28 1 85h28ZM60 28 46 85h28ZM90 28 76 85h28ZM135 28 121 85h28ZM165 28 151 85h28ZM210 28 196 85h28ZM240 28 226 85h28ZM285 28 271 85h28Z"/></g><g fill="#528b65"><path d="M37 5 17 85h40ZM112 28 92 85h40ZM187 48 172 85h30ZM262 68 252 85h20Z"/></g><path d="M37 85V100M112 85V100M187 85V100M262 85V100" stroke="#926b45" stroke-width="4"/><g fill="#183329" font-size="10" text-anchor="middle"><text x="37" y="115">Dominante</text><text x="112" y="115">Codominante</text><text x="187" y="115">Intermedio</text><text x="262" y="115">Suprimido</text></g></svg><svg viewBox="0 0 300 95" aria-label="Solapamiento creciente: ninguno, bajo, moderado, alto">${[0,1,2,3].map((n)=>`<circle cx="${22+n*75}" cy="35" r="16" fill="#79a781" stroke="#39744b"/><circle cx="${56+n*75-n*8}" cy="35" r="16" fill="#9bad9f" fill-opacity=".85"/><text x="${37+n*75}" y="75" text-anchor="middle" font-size="11" fill="#183329">${n} · ${['Nulo','Bajo','Moderado','Alto'][n]}</text>`).join('')}</svg><p class="help">Dominancia: posición vertical. Solapamiento: superposición de copas. Visibilidad: cuánto se estima que podrá reconocer un observador desde arriba; confirmar posteriormente sin mirar las predicciones IA.</p></details><div class="fieldgrid">
            <div><label for="dominancia">Dominancia</label><select id="dominancia" name="dominancia"><option value="">Seleccionar…</option><option value="D">Dominante · sobresale del dosel</option><option value="CD">Codominante · estrato superior</option><option value="I">Intermedio · debajo del estrato superior</option><option value="S">Suprimido · cubierto por otros árboles</option></select></div>
            <div><label for="solapamiento">Solapamiento</label><select id="solapamiento" name="solapamiento"><option value="">Seleccionar…</option><option value="0">0 · Ninguno</option><option value="1">1 · Bajo</option><option value="2">2 · Moderado</option><option value="3">3 · Alto</option></select></div>
            <div><label for="visibilidad">Visibilidad aérea estimada desde campo</label><select id="visibilidad" name="visibilidad"><option value="">Seleccionar…</option><option value="F">F · Copa claramente reconocible</option><option value="M">M · Parcialmente obstruida</option><option value="D">D · Solo una parte reconocible</option><option value="MD">MD · Casi o totalmente oculta</option></select></div>
          </div></div>
          <div class="section"><h2>05 · Georreferenciación del fuste</h2><p class="intro">Ubícate junto al tronco y captura la posición del teléfono. La coordenada del dispositivo no equivale necesariamente a la del fuste.</p>
            <div class="actions"><button class="secondary" type="button" id="capture-gps">◎ Capturar GPS</button><button type="button" class="ghost" id="no-gps">Guardar sin GPS</button></div>
            <p id="gps-status" class="gps-status">Sin posición registrada. Se conservará la precisión reportada.</p>
          </div>
          </div><div class="section"><h2>06 · Revisión antes de guardar</h2><div id="fg-missing" class="fg-missing"></div><div id="fg-reason-wrap" hidden><label for="motivo_sin_medicion">Explicación de la incidencia</label><input id="motivo_sin_medicion" name="motivo_sin_medicion" maxlength="300" placeholder="Describe la búsqueda u otra dificultad"></div><label for="observaciones">Observaciones</label><textarea id="observaciones" name="observaciones" maxlength="2300" placeholder="Inclinación, bifurcación, referencias vecinas, método especial…"></textarea><div id="fg-review" class="fg-result" aria-live="polite"></div></div>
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
    $('#no-gps').addEventListener('click', () => { gpsToken++;gpsInFlight=false;$('#capture-gps').disabled=false;currentGPS = {gps_metodo: 'sin_gps'}; updateGPS(); queueDraft(); });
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
    setupGuide();
    $('#tree-form').addEventListener('input',queueDraft);
    $('#tree-form').addEventListener('change',queueDraft);
    root.addEventListener('sigmad:association-change',()=>{updateGuide();queueDraft();});
    root.addEventListener('sigmad:before-target-change',e=>{if(saving||draftPaused||editId||currentGPS||['tree_id','dap_cm','altura_m','r_n_m','r_s_m','r_e_m','r_o_m','especie','estado','observaciones','localizado'].some(k=>$('#'+k).value!=='')){e.preventDefault();message('Hay datos de otro objetivo en el formulario. Guarda o selecciona Nuevo registro antes de cambiar de árbol.',true);}});
    updateGroup(); updateConnection(); updateGPS(); updateGuide();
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
    updateGuide();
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
      p.textContent = `Latitud ${currentGPS.latitud.toFixed(7)} · Longitud ${currentGPS.longitud.toFixed(7)} · Precisión reportada ${Math.round(currentGPS.gps_precision_m)} m · ${new Date(currentGPS.gps_fecha).toLocaleString()}` + (currentGPS.gps_precision_m>10?' · Baja calidad: repite o documenta.':currentGPS.gps_precision_m>3?' · Verifica referencias vecinas.':' · Lectura favorable, no garantiza identidad.');
    }
    updateGuide();
  }
  function captureGPS() {
    if (!navigator.geolocation) { message('Este navegador no permite obtener geolocalización.', true); return; }
    gpsInFlight=true;$('#capture-gps').disabled = true;
    const token=++gpsToken;currentGPS=null;updateGPS();queueDraft();
    navigator.geolocation.getCurrentPosition(pos => {
      if(token!==gpsToken)return;
      currentGPS = {
        gps_metodo: 'telefono', latitud: pos.coords.latitude,
        longitud: pos.coords.longitude, gps_precision_m: pos.coords.accuracy,
        gps_fecha: new Date(pos.timestamp).toISOString()
      };
      gpsInFlight=false;$('#capture-gps').disabled = false; updateGPS();
      message('GPS registrado. Confirma que el dispositivo esté junto al fuste.');queueDraft();
    }, err => {
      if(token!==gpsToken)return;
      gpsInFlight=false;$('#capture-gps').disabled = false;
      message('No se pudo obtener GPS: ' + err.message + '. Puedes guardar con motivo documentado.', true);queueDraft();
    }, {enableHighAccuracy: true, maximumAge: 0, timeout: 20000});
  }
  // FieldGuide: keep the existing API schema, preserve raw methods in an explicit note.
  const FG_KEYS={dap_cm:'DAP',altura_m:'Altura',r_n_m:'N',r_s_m:'S',r_e_m:'E',r_o_m:'O',dominancia:'Dominancia',solapamiento:'Solapamiento',visibilidad:'Visibilidad',gps:'GPS'};
  const FG_REASONS={obstaculo:'Obstáculo',instrumento:'Sin instrumento',inseguro:'Inaccesible / inseguro',no_visible:'No visible',sin_senal:'Sin señal / permiso',otro:'Otro (explicar)'};
  const FG_MARK='[SIGMAD-FG-080] ';
  function setupGuide(){
    const el=$('#fg-missing');
    for(const [key,label] of Object.entries(FG_KEYS)){
      const row=document.createElement('div');row.id='fg-miss-'+key;row.hidden=true;
      const lab=document.createElement('label');lab.htmlFor='fg_reason_'+key;lab.textContent=label+' sin medición: ¿por qué?';
      const sel=document.createElement('select');sel.id=lab.htmlFor;sel.name=lab.htmlFor;sel.add(new Option('Seleccionar motivo…',''));
      for(const [code,title] of Object.entries(FG_REASONS))sel.add(new Option(title,code));
      row.append(lab,sel);el.append(row);
    }
    $('#fg_dap_method').addEventListener('input',()=>{const next=$('#fg_dap_method').value;if(guidePreviousMethod==='cinta_metrica'&&next!=='cinta_metrica'){$('#dap_cm').value='';$('#fg_circ_cm').value='';}guidePreviousMethod=next;});
    $('#tree-form').addEventListener('input',updateGuide);
    $('#tree-form').addEventListener('change',updateGuide);
  }
  function absent(){return $('#grupo').value==='A'&&$('#localizado').value==='no';}
  function crownMetrics(r){if(r.some(x=>x===null||!Number.isFinite(x)||x<0))return null;const ns=r[0]+r[1],eo=r[2]+r[3];return {ns,eo,area:Math.PI*ns*eo/4};}
  function diameterFromCirc(c){return c===null||!Number.isFinite(c)||c<=0?null:Math.round(c/Math.PI*100)/100;}
  function updateGuide(){
    if(!$('#fg-review'))return;
    const no=absent(), method=$('#fg_dap_method').value, circ=method==='cinta_metrica';
    $('#fg-measure').hidden=no;$('#fg-notfound').hidden=!no;
    // Disable hidden controls so browser validity does not obstruct the no-location workflow.
    for(const el of $('#fg-measure').querySelectorAll('input,select,button'))el.disabled=no;
    $('#capture-gps').disabled=no||gpsInFlight;
    guidePreviousMethod=method;$('#fg-circ-wrap').hidden=!circ;$('#fg_circ_cm').disabled=no||!circ;$('#dap_cm').readOnly=circ;
    if(circ){const d=diameterFromCirc(numberOrNull($('#fg_circ_cm').value));$('#dap_cm').value=d===null?'':String(d);}
    const r=['r_n_m','r_s_m','r_e_m','r_o_m'].map(k=>numberOrNull($('#'+k).value)),m=crownMetrics(r);
    $('#fg-crown-result').textContent=m?`N–S ${m.ns.toFixed(2)} m · E–O ${m.eo.toFixed(2)} m · Área elíptica ≈ ${m.area.toFixed(2)} m²`:'Completa los cuatro radios para calcular el área elíptica aproximada.';
    const shape=$('#fg-crown-shape'),axes=$('#fg-crown-axes');
    if(m){const scale=60/Math.max(1,...r);const [n,s,e,o]=r.map(x=>x*scale);shape.setAttribute('d',`M80 ${80-n} Q${80+e} ${80-n} ${80+e} 80 Q${80+e} ${80+s} 80 ${80+s} Q${80-o} ${80+s} ${80-o} 80 Q${80-o} ${80-n} 80 ${80-n}Z`);shape.removeAttribute('stroke-dasharray');axes.setAttribute('d',`M80 ${80-n}V${80+s}M${80-o} 80H${80+e}`);}else{shape.setAttribute('d','M80 18 Q142 18 142 80 Q142 142 80 142 Q18 142 18 80 Q18 18 80 18Z');shape.setAttribute('stroke-dasharray','4 3');axes.setAttribute('d','M80 18V142M18 80H142');}
    let missing=[],other=false;
    for(const [key,label] of Object.entries(FG_KEYS)){const isMissing=!no&&(key==='gps'?currentGPS?.latitud==null:$('#'+key).value==='');const sel=$('#fg_reason_'+key);$('#fg-miss-'+key).hidden=!isMissing;sel.disabled=!isMissing;if(isMissing){missing.push(label);other ||=sel.value==='otro';}}
    const reason=$('#motivo_sin_medicion');$('#fg-reason-wrap').hidden=!(no||other||reason.value.trim());reason.disabled=false;
    const warnings=guideWarnings({r_n_m:r[0],r_s_m:r[1],r_e_m:r[2],r_o_m:r[3],gps_precision_m:currentGPS?.gps_precision_m});
    $('#fg-review').textContent=no?'Resultado de búsqueda: falta documentar el motivo si todavía está vacío.':(missing.length?'Sin medición: '+missing.join(', ')+'. Indica los motivos.':'Mediciones y clasificación registradas. Revisa los métodos.')+(warnings.length?' '+warnings.join(' '):'');
  }
  function guidePayload(p,fd){
    const no=fd.get('grupo')==='A'&&p.localizado==='no';
    if(no){for(const k of ['especie','estado','dap_cm','altura_m','conf_altura','r_n_m','r_s_m','r_e_m','r_o_m','dominancia','solapamiento','visibilidad','latitud','longitud','gps_precision_m','gps_fecha'])p[k]=null;p.gps_metodo='sin_gps';return p;}
    const reasons={};for(const k of Object.keys(FG_KEYS)){const missing=k==='gps'?p.latitud==null:p[k]==null;const code=fd.get('fg_reason_'+k);if(missing&&code)reasons[k]=code;}
    const note=p.observaciones||'', explain=p.motivo_sin_medicion||'';
    const method=fd.get('fg_dap_method')||null;
    const meta={dap_metodo:p.dap_cm==null?null:method,circ_cm:method==='cinta_metrica'&&p.dap_cm!=null?numberOrNull(fd.get('fg_circ_cm')):null,altura_metodo:p.altura_m==null?null:fd.get('fg_height_method')||null,copa_metodo:[p.r_n_m,p.r_s_m,p.r_e_m,p.r_o_m].some(v=>v!=null)?fd.get('fg_crown_method')||null:null,visibilidad_fuente:'estimacion_campo',motivos:reasons};
    p.observaciones=(note?note+'\n':'')+FG_MARK+JSON.stringify(meta);
    p.motivo_sin_medicion=Object.entries(reasons).map(([k,code])=>FG_KEYS[k]+': '+code).join('; ')+(explain?'; '+explain:'')||null;
    if(p.motivo_sin_medicion?.startsWith('; '))p.motivo_sin_medicion=p.motivo_sin_medicion.slice(2);
    return p;
  }
  function restoreGuide(p){
    const note=p.observaciones||'',i=note.lastIndexOf(FG_MARK);if(i<0)return;
    try{const meta=JSON.parse(note.slice(i+FG_MARK.length));$('#observaciones').value=note.slice(0,i).trimEnd();$('#fg_dap_method').value=meta.dap_metodo||'';$('#fg_circ_cm').value=meta.circ_cm??'';$('#fg_height_method').value=meta.altura_metodo||'';$('#fg_crown_method').value=meta.copa_metodo||'';let reason=p.motivo_sin_medicion||'';const prefix=Object.entries(meta.motivos||{}).map(([k,code])=>FG_KEYS[k]+': '+code).join('; ');if(prefix&&reason.startsWith(prefix))reason=reason.slice(prefix.length).replace(/^; /,'');$('#motivo_sin_medicion').value=reason;for(const [k,code] of Object.entries(meta.motivos||{})){const el=$('#fg_reason_'+k);if(el)el.value=code;}}catch(e){/* keep legacy note intact */}
  }
  function guideWarnings(p){const warnings=[],r=[p.r_n_m,p.r_s_m,p.r_e_m,p.r_o_m];if(r.some(v=>v!=null&&v>=10))warnings.push('Radio ≥ 10 m: confirma que es un radio horizontal, no diámetro.');if(r.every(v=>v!=null&&v===r[0]))warnings.push('Cuatro radios iguales: confirma que fueron medidos individualmente.');if(p.gps_precision_m>10)warnings.push('GPS de baja calidad: no confirma correspondencia por sí solo.');return warnings;}
  function guideError(p,g){
    const no=g==='A'&&p.localizado==='no';const text=$('#motivo_sin_medicion').value.trim();
    const generic=/^(todo correcto|medido con [eé]xito|medici[oó]n con [eé]xito|ok|correcto)[.! ]*$/i;
    if(no){if(!text||generic.test(text))return 'Describe por qué no se localizó el candidato.';return null;}
    if(!p.tree_id)return 'Asigna un Tree ID al árbol medido.';
    if(p.dap_cm!=null&&!$('#fg_dap_method').value)return 'Selecciona el instrumento del DAP.';
    if(p.altura_m!=null&&(!$('#fg_height_method').value||!p.conf_altura))return 'Selecciona método y confianza de altura.';
    if($('#fg_height_method').value==='visual'&&p.altura_m!=null&&p.conf_altura!=='baja')return 'Una altura estimada visualmente requiere confianza baja en este protocolo piloto.';
    if([p.r_n_m,p.r_s_m,p.r_e_m,p.r_o_m].some(v=>v!=null)&&!$('#fg_crown_method').value)return 'Selecciona cómo mediste la copa.';
    for(const [key,label] of Object.entries(FG_KEYS)){if(key==='gps'?p.latitud==null:p[key]==null){const code=$('#fg_reason_'+key).value;if(!code)return 'Selecciona el motivo de ausencia de '+label+'.';if(code==='otro'&&(!text||generic.test(text)))return 'Explica el motivo «Otro» para '+label+'.';}}
    if(text&&generic.test(text))return 'El motivo sin medición debe describir una dificultad real, no confirmar el éxito.';
    if(text&&Object.keys(FG_KEYS).every(k=>k==='gps'?p.latitud!=null:p[k]!=null))return 'Todas las variables están registradas. Traslada cualquier incidencia a Observaciones y deja vacía la explicación de ausencia.';
    if(['fg_dap_method','fg_height_method','fg_crown_method'].some(k=>$('#'+k).value==='otro')&&!$('#observaciones').value.trim())return 'Describe el método alternativo en observaciones.';
    if(p.motivo_sin_medicion?.length>300)return 'Reduce la explicación de incidencias: máximo 300 caracteres incluyendo los motivos.';
    if(p.observaciones?.length>3000)return 'Reduce las observaciones: máximo 3000 caracteres incluyendo metadatos.';
    return null;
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
    return guidePayload(p,fd);
  }
  async function save(e) {
    e.preventDefault();
    if(saving||draftPaused||syncing&&editId)return;
    saving=true;$('#save-record').disabled=true;updateSyncUI();
    try {
    updateGuide();
    if (!$('#tree-form').reportValidity()) return;
    const group = $('#grupo').value, parcela = Number($('#parcela').value);
    if (!parcela) return message('Debes tener una parcela asignada para guardar.', true);
    const payload = readPayload();
    const problem=guideError(payload,group);if(problem)return message(problem,true);
    if(absent()&&([...$('#fg-measure').querySelectorAll('input,select')].some(el=>el.value!=='')||currentGPS?.latitud!=null)&&!confirm('No localizado: se guardará únicamente el resultado de búsqueda, sin mediciones ni GPS del fuste. ¿Continuar?'))return;
    const warnings=guideWarnings(payload);if(warnings.length&&!confirm(warnings.join('\n')+'\n¿Confirmas que revisaste estas mediciones?'))return;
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
    editId = null; currentGPS = null;gpsToken++;gpsInFlight=false;$('#capture-gps').disabled=false;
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
    $('#tree-form').reset();currentGPS=null;gpsToken++;gpsInFlight=false;$('#capture-gps').disabled=false;window.SIGMAD_CAMPO_MAP?.onReset();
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
    if(!raw)restoreGuide(rec.payload);
    const {latitud,longitud,gps_precision_m,gps_fecha,gps_metodo}=rec.payload;
    currentGPS=raw&&rec.rawGPS?rec.rawGPS:latitud!=null&&longitud!=null?{latitud,longitud,gps_precision_m,gps_fecha,gps_metodo}:null;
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
    const raw=Object.fromEntries([...form.querySelectorAll('input[name],select[name],textarea[name]')].map(el=>[el.name,el.value]));
    const payload=readPayload();
    const meaningful=editId||Object.entries(raw).some(([k,v])=>!['grupo','parcela'].includes(k)&&String(v).trim()!=='')||currentGPS||payload.manual_target_uuid;
    if(!meaningful&&!draft)return;
    draftUuid=draftUuid||editId||crypto.randomUUID();
    const snapshot={uuid:draftUuid,editId,user_id:context.user_id,grupo:raw.grupo,id_parcela:Number(raw.parcela),raw,payload,rawGPS:currentGPS,updated_at:new Date().toISOString()};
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
