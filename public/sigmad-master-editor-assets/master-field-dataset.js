/* SIGMAD V0.12.8 — panel exploratorio de correspondencia Campo–UAV.
 * Solo GET, sin escritura ni aprobación de entrenamiento.
 */
(() => {
  'use strict';
  const $ = id => document.getElementById(id);
  const panel = $('me-fd-panel');
  const cfg = window.SIGMAD_MASTER_EDITOR_CONFIG;
  if (!panel || !cfg?.fieldDatasetAuditUrl) return;
  let data = null;
  let active = '', loading = false, ticket = 0;
  const bridge = () => window.SIGMAD_MASTER_BRUSH_BRIDGE || null;
  const selected = () => {
    const state = bridge()?.state;
    if (!state?.selected || state.selectedIsNew) return '';
    return String(state.selected.get('annotation_uuid') || '');
  };
  const say = (message, error = false) => {
    const el = $('me-fd-message');
    el.textContent = message;
    el.dataset.error = error ? '1' : '0';
  };
  const tag = (text, kind) => {
    const el = $('me-fd-state');
    el.textContent = text;
    el.dataset.kind = kind;
  };
  const friendly = {
    geometry_review_missing_or_stale: 'La geometría no tiene dictamen visual vigente.',
    no_original_operational_id: 'Esta copa no tiene identificador operativo original; requiere enlace maestro específico.',
    duplicated_master_source_id: 'El mismo identificador operativo aparece en más de una copa maestra.',
    ambiguous_mission_links: 'Existen varias decisiones de misión para el mismo identificador: revisar manualmente.',
    inactive_or_split_mask: 'La copa está rechazada, archivada o marcada como fusión histórica.',
    split_requires_independent_reconciliation: 'Esta división no tiene reconciliación padre–hijas.',
    mask_not_pinus_lawsonii: 'La especie declarada en la máscara no es Pinus lawsonii.',
    field_link_not_confirmed: 'No existe un enlace confirmado en SIGMAD Campo para esta copa.',
    field_link_without_observation: 'La decisión no especifica el registro de campo.',
    field_link_evidence_unknown: 'El enlace usa una categoría de evidencia no reconocida.',
    field_link_evidence_incomplete: 'Falta justificación suficiente del enlace.',
    observation_used_by_multiple_crowns: 'El mismo registro de campo se asignó a varias copas distintas.',
    field_tree_id_used_by_multiple_crowns: 'El mismo ID físico de árbol aparece enlazado a más de una copa.',
    field_observation_missing: 'No se encontró el registro de campo vinculado.',
    field_tree_identity_missing: 'El registro de campo no tiene identidad de árbol asignada.',
    field_record_not_validated: 'El registro forestal todavía no está validado por el responsable.',
    field_group_not_independent: 'El grupo de campo no corresponde a un individuo A, B o H.',
    field_species_not_pinus_lawsonii: 'La especie del registro de campo no es Pinus lawsonii.',
    field_tree_not_confirmed_located: 'El árbol no tiene localización confirmada en campo.',
    field_tree_not_confirmed_alive: 'El árbol no está registrado como vivo.',
    parcel_mismatch: 'La parcela del registro no coincide con la misión.',
    field_dap_cm_missing: 'No existe un DAP válido.',
    field_altura_m_missing: 'No existe una altura válida.',
    field_r_n_m_missing: 'Falta el radio de copa Norte.',
    field_r_s_m_missing: 'Falta el radio de copa Sur.',
    field_r_e_m_missing: 'Falta el radio de copa Este.',
    field_r_o_m_missing: 'Falta el radio de copa Oeste.',
    declared_tree_id_disagrees: 'La identificación declarada en la máscara contradice la ficha de campo.',
    field_gps_absent: 'No hay coordenadas GPS registradas.',
    gps_precision_over_15m: 'La precisión GNSS reportada supera 15 m: comprobar la identidad con otra evidencia.',
    link_only_non_independent_evidence: 'La vinculación se apoya en evidencia no independiente.',
    low_height_confidence: 'La altura de campo tiene confianza baja.'
  };
  function notices(id, codes, cssClass) {
    const parent = $(id); parent.replaceChildren();
    parent.hidden = !codes?.length;
    if (!codes?.length) return;
    const title = document.createElement('strong');
    title.textContent = cssClass === 'blockers' ? 'Impedimentos de elegibilidad' : 'Alertas de incertidumbre';
    parent.appendChild(title);
    const ul = document.createElement('ul');
    for (const code of codes) {
      const li = document.createElement('li'); li.textContent = friendly[code] || code; ul.append(li);
    }
    parent.appendChild(ul);
  }
  function render() {
    const stats = data?.stats || {};
    $('me-fd-approved').textContent = stats.current_geometry_reviews ?? '—';
    $('me-fd-linked').textContent = stats.confirmed_links ?? '—';
    $('me-fd-ready').textContent = stats.candidate_ready ?? '—';
    const chosen = selected();
    let record = null;
    if (data?.rows && chosen) record = data.rows.find(v => v.annotation_uuid === chosen) || null;
    if (!chosen) {
      $('me-fd-field-links').hidden=!cfg.fieldLinksIndexUrl;
      tag('Sin selección','neutral');
      $('me-fd-details').textContent = 'Selecciona una copa para consultar el vínculo Campo–UAV.';
      notices('me-fd-blockers', [], 'blockers'); notices('me-fd-warnings', [], 'warnings'); return;
    }
    if (!record) {
      $('me-fd-field-links').hidden=!cfg.fieldLinksIndexUrl;
      tag('Sin revisión guardada','neutral');
      $('me-fd-details').textContent = 'Guarda primero una revisión de esta copa y solicita el dictamen geométrico correspondiente.';
      notices('me-fd-blockers', [], 'blockers'); notices('me-fd-warnings', [], 'warnings'); return;
    }
    tag(record.candidate_ready ? 'Candidato documental' : 'No elegible todavía', record.candidate_ready ? 'ready' : 'blocked');
    const source = record.source_operational_id || 'Sin ID original';
    $('me-fd-details').textContent = 'Copa: ' + source + ' · Campo: ' + (record.tree_id || 'sin árbol confirmado') +
      ' · Parcela: ' + (record.id_parcela ?? '—') +
      ' · Dictamen geométrico: ' + (record.geometry_approved_current ? 'vigente' : 'no vigente') +
      ' · Enlace: ' + (record.link_decision || 'sin evaluar') + '.';
    notices('me-fd-blockers',record.blockers,'blockers');
    notices('me-fd-warnings',record.warnings,'warnings');
    const fieldLink = $('me-fd-field-links');
    if(cfg.fieldLinksIndexUrl){
      const target = new URL(cfg.fieldLinksIndexUrl,location.origin);
      if(record.mission_uuid)target.searchParams.set('mission',record.mission_uuid);
      if(record.source_operational_id)target.searchParams.set('crown',record.source_operational_id);
      fieldLink.href=target.toString();fieldLink.hidden=false;
    }else fieldLink.hidden=true;
  }
  async function reload() {
    if (loading) return;
    const thisTicket=++ticket; loading=true;
    $('me-fd-refresh').disabled=true;
    say('Comprobando vínculos de las misiones y la revisión vigente de cada copa…');
    try {
      const response=await fetch(cfg.fieldDatasetAuditUrl,{cache:'no-store',credentials:'same-origin',headers:{Accept:'application/json'}});
      const body=await response.json().catch(()=>({}));
      if (!response.ok) throw new Error(body.message || `Error HTTP ${response.status}`);
      if (thisTicket!==ticket) return;
      data=body;render();
      say((body.stats?.candidate_ready||0)+' candidatos documentales, de '+(body.stats?.versioned_crowns||0)+
        ' copas versionadas. La exportación NO autoriza entrenamiento.');
    } catch(e) {
      if(thisTicket===ticket) say('No se pudo consultar SIGMAD Campo: '+e.message,true);
    } finally { loading=false;$('me-fd-refresh').disabled=false; }
  }
  $('me-fd-refresh').addEventListener('click',reload);
  $('me-fd-export-csv').href=cfg.fieldDatasetCsvUrl;
  $('me-fd-export-geojson').href=cfg.fieldDatasetCandidatesUrl;
  window.addEventListener('sigmad:master:selection-changed',render);
  window.addEventListener('sigmad:master:feature-replaced',reload);
  window.addEventListener('sigmad:master:geometry-reviewed',reload);
  document.addEventListener('visibilitychange',()=>{if(!document.hidden)reload();});
  window.addEventListener('sigmad:master:draft-discarded',render);
  window.addEventListener('sigmad:master:brush-bridge',reload);
  if (bridge()) reload();
})();
