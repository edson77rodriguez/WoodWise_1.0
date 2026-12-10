/* SIGMAD V0.13.1 — Auditoría biométrica exploratoria. Sin escrituras, sin ventanas bloqueantes. */
(() => {
  'use strict';
  const el = id => document.getElementById(id);
  const root = el('me-sd-panel');
  const cfg = window.SIGMAD_MASTER_EDITOR_CONFIG || {};
  if (!root || !cfg.scientificDatasetAuditUrl) return;
  let report = null, loading = false, queued = false, req = 0;
  const bridge = () => window.SIGMAD_MASTER_BRUSH_BRIDGE || null;
  const current = () => {
    const state = bridge()?.state;
    if (!state?.selected || state.selectedIsNew) return '';
    return String(state.selected.get('annotation_uuid') || '');
  };
  const friendly = {
    candidate_documentation_incomplete: 'Falta cumplir la elegibilidad documental Campo–UAV de V0.12.8.',
    uav_geometry_metrics_invalid: 'Geometría no compatible con el cálculo métrico aproximado.',
    independent_field_link_evidence_unverified: 'El vínculo todavía no presenta evidencia registrada como campo_independiente.',
    visibility_unclassified: 'Falta clasificación de visibilidad F/M/D/MD.',
    boundary_confidence_unverified: 'Falta confianza del borde alta/media.',
    missing_version_fingerprints: 'No se pudieron identificar versiones de geometría y campo.',
    field_crown_dimensions_unusable: 'Los diámetros de copa medidos en campo no permiten calcular un área positiva.',
    field_crown_ellipse_unavailable: 'No es posible estimar el área elíptica de campo con los cuatro radios.',
    large_uav_field_ellipse_difference_exploratory: 'Diferencia grande con la elipse de campo: revisar ambos métodos; no implica error de IA.',
    link_only_non_independent_evidence: 'La evidencia del enlace no es independiente de la interpretación del ortomosaico.',
    gps_precision_over_15m: 'Precisión GPS de campo declarada mayor a 15 metros.',
    field_gps_absent: 'No consta la ubicación GPS del árbol de campo.',
    low_height_confidence: 'El registro de campo declara poca confianza en la altura.'
  };
  const value = v => v === null || v === undefined || v === '' ? '—' : String(v);
  const metres = v => v === null || v === undefined ? '—' : (Number(v).toLocaleString('es-MX',{maximumFractionDigits:3}) + ' m');
  const area = v => v === null || v === undefined ? '—' : (Number(v).toLocaleString('es-MX',{maximumFractionDigits:3}) + ' m²');
  function state(label,kind){const n=el('me-sd-status');n.textContent=label;n.dataset.kind=kind;}
  function message(text,error=false){const n=el('me-sd-message');n.textContent=text;n.dataset.error=error?'1':'0';}
  function reasons(data) {
    const target=el('me-sd-reasons');target.replaceChildren();
    const groups=[
      ['Bloqueos de preselección',data?.blockers_preseleccion||[]],
      ['Bloqueos documentales',data?.blockers_documentales||[]],
      ['Advertencias (no excluyentes)',data?.advertencias||[]]
    ];
    for(const [title,codes] of groups){
      if(!codes.length)continue;
      const h=document.createElement('strong');h.textContent=title;target.appendChild(h);
      const ul=document.createElement('ul');
      for(const code of codes){const li=document.createElement('li');li.textContent=friendly[code]||String(code).replaceAll('_',' ');ul.appendChild(li);}
      target.appendChild(ul);
    }
    target.hidden=!target.childNodes.length;
  }
  function render() {
    const stats=report?.stats||{};
    el('me-sd-versioned').textContent=value(stats.versioned_annotations);
    el('me-sd-docs').textContent=value(stats.documentary_candidates);
    el('me-sd-preselected').textContent=value(stats.exploratory_preselected);
    const id=current();
    if(!id){
      state('Sin selección','idle');el('me-sd-selected').textContent='Selecciona una copa guardada para consultar su registro biométrico.';
      reasons(null);return;
    }
    const r=report?.rows?.find(item=>item.annotation_uuid===id);
    if(!r){
      state('Sin versión','idle');el('me-sd-selected').textContent='Esta copa todavía no tiene una revisión guardada en el maestro.';
      reasons(null);return;
    }
    state(r.preseleccion_exploratoria?'Preselección exploratoria':r.candidate_documental?'Documental solamente':'No preseleccionada',
      r.preseleccion_exploratoria?'candidate':'excluded');
    const detail=[
      `Área UAV: ${area(r.area_uav_m2)}`,
      `Diámetro equivalente UAV: ${metres(r.diametro_equivalente_uav_m)}`,
      `Área elíptica campo: ${area(r.area_elipse_campo_m2)}`,
      `Diferencia de áreas (exploratoria): ${r.diferencia_area_pct_exploratoria===null?'—':Number(r.diferencia_area_pct_exploratoria).toFixed(1)+' %'}`,
      `Visibilidad: ${value(r.visibility)} · Parcela: ${value(r.id_parcela)}`,
      'Autorización de entrenamiento: NO.'
    ];
    const target=el('me-sd-selected');target.replaceChildren();
    for(const text of detail){const p=document.createElement('p');p.textContent=text;target.appendChild(p);}
    reasons(r);
  }
  async function reload(){
    if(loading){queued=true;return;}
    loading=true;queued=false;const id=++req;
    el('me-sd-refresh').disabled=true;
    message('Evaluando correspondencias, geometrías y versiones de campo…');
    try{
      const response=await fetch(cfg.scientificDatasetAuditUrl,{cache:'no-store',credentials:'same-origin',headers:{Accept:'application/json'}});
      const result=await response.json().catch(()=>({}));
      if(!response.ok)throw Error(result.message||`HTTP ${response.status}`);
      if(id!==req)return;
      report=result;render();
      message(`Se evaluaron ${value(result.stats?.versioned_annotations)} anotaciones versionadas; ${value(result.stats?.exploratory_preselected)} en preselección. No se ha autorizado ningún dato para entrenamiento.`);
    }catch(err){message('No fue posible elaborar la matriz: '+err.message,true);state('Error de consulta','excluded');}
    finally{loading=false;el('me-sd-refresh').disabled=false;if(queued)reload();}
  }
  el('me-sd-refresh').addEventListener('click',reload);
  el('me-sd-csv').href=cfg.scientificDatasetCsvUrl;
  el('me-sd-manifest').href=cfg.scientificDatasetManifestUrl;
  window.addEventListener('sigmad:master:selection-changed',render);
  window.addEventListener('sigmad:master:feature-replaced',reload);
  window.addEventListener('sigmad:master:geometry-reviewed',reload);
  window.addEventListener('sigmad:master:inventory-changed',reload);
  window.addEventListener('sigmad:master:brush-bridge',reload);
  window.addEventListener('sigmad:master:draft-discarded',render);
  if(bridge())reload();
})();
