/* SIGMAD V0.11.5 · Revisión prioritaria Campo↔UAV.
 * Lectura/filtro de estado y navegación. NO modifica campo, máscaras ni aprobaciones. */
(() => {
  'use strict';
  const boot=window.SIGMAD_REVIEW_BOOT;
  const host=()=>window.SIGMAD_FIELD_PRIORITY_HOST;
  const $=id=>document.getElementById(id);
  if(!boot?.field_priority_url||!$('fp-panel'))return;

  let dataset=null, missionUuid=null, generation=0, selectedIndex=0, filtered=[];
  let sidebarParent=null, sidebarNext=null;
  const labels={
    confirmada:'Correspondencia confirmada',candidata:'Candidato UAV por ID',
    dudosa:'Correspondencia dudosa',conflicto:'Conflicto: revisar',
    sin_vinculo:'Sin correspondencia',referencia_inconsistente:'Referencia inconsistente',
    fuera_de_capa_maestra:'Fuera de capa maestra',no_localizado:'No localizado en campo'
  };
  const statusText=r=>labels[r.match_status]||'Pendiente de revisión';
  const severity=r=>r.match_status==='confirmada'?'ok':r.match_status==='candidata'?'candidate':
      r.match_status==='conflicto'||r.match_status==='referencia_inconsistente'?'danger':'pending';
  const pureText = v => String(v??'');
  const status=(message,error=false)=>{
    $('fp-status').textContent=message;$('fp-status').dataset.error=error?'yes':'no';
  };
  const visibleLabels = {
    accepted:'Aceptada',edited:'Corregida',pending:'Pendiente',rejected:'Rechazada',
    added:'Nueva',split:'Dividida',superseded:'Sustituida'
  };
  const summaryStats=d=>{
    const c=d?.totals||{};
    $('fp-total').textContent=pureText(c.total??'—');
    $('fp-candidates').textContent=pureText(c.candidata??'—');
    $('fp-confirmed').textContent=pureText(c.confirmada??'—');
    $('fp-pending').textContent=pureText(Math.max(0,(c.total??0)-(c.candidata??0)-(c.confirmada??0)));
  };
  function fillBrigades(){
    const select=$('fp-brigade'),value=select.value;
    select.replaceChildren(new Option('Todas las brigadas',''));
    for(const b of dataset?.brigades||[])select.add(new Option(b.label,String(b.id)));
    select.value=[...select.options].some(o=>o.value===value)?value:'';
  }
  function passed(r){
    const term=$('fp-search').value.trim().toLowerCase();
    const brigade=$('fp-brigade').value,match=$('fp-match').value,species=$('fp-species').value;
    if(brigade && String(r.brigade_id)!==brigade)return false;
    if(species && r.species!==species)return false;
    if(match==='otros'){
      if(['candidata','confirmada','dudosa','conflicto','sin_vinculo'].includes(r.match_status))return false;
    } else if(match && r.match_status!==match)return false;
    if(term && ![r.field_tree_id,r.field_tree_uuid,r.candidate_id,r.source_operational_id]
      .some(v=>pureText(v).toLowerCase().includes(term)))return false;
    return true;
  }
  function applyMapFilter(){
    const adapter=host();if(!adapter||!dataset||adapter.snapshot().mission_uuid!==dataset.mission_uuid)return;
    if(!$('fp-only-map').checked){adapter.showOnlyOriginalIds(null);return;}
    const ids=filtered.map(r=>r.source_operational_id).filter(Boolean);
    adapter.showOnlyOriginalIds([...new Set(ids)]);
  }
  function focusSelected(){
    const r=filtered[selectedIndex];if(!r)return;
    const adapter=host();if(!adapter)return;
    const snap=adapter.snapshot();
    if(snap.mode!=='select')return status('Termina el pincel, dibujo o SAM antes de navegar a otro árbol.',true);
    if(r.source_operational_id && adapter.focusOriginal(r.source_operational_id)){
      status(`${r.field_tree_id||r.candidate_id||r.field_tree_uuid.slice(0,8)} · copa ${r.source_operational_id} localizada. ${statusText(r)}.`);
    }else if(Number.isFinite(r.longitude)&&Number.isFinite(r.latitude)&&adapter.focusGps(r.longitude,r.latitude)){
      status('Ubicación GNSS orientativa. No atribuyas una copa por proximidad sin comprobar su identidad y la precisión del GPS.');
    }else status('No se encontró una copa única o coordenadas fiables. Revisa el caso manualmente.',true);
  }
  function updatePager(){
    const n=filtered.length;
    $('fp-prev').disabled=n<=1;
    $('fp-next').disabled=n<=1;
    $('fp-current').textContent=n?`${selectedIndex+1} / ${n}`:'0 / 0';
  }
  function createRow(r,index){
    const card=document.createElement('button');card.type='button';card.className='fp-record';
    card.dataset.current=index===selectedIndex?'yes':'no';
    const title=document.createElement('strong');
    title.textContent=r.field_tree_id||r.candidate_id||`Registro ${r.field_tree_uuid.slice(0,8)}`;
    const subtitle=document.createElement('span');subtitle.className='fp-record-sub';
    subtitle.textContent=`${r.species||'ND'} · Grupo ${r.record_group} · Brigada ${r.brigade_id} · ${r.source_operational_id||'sin copa'}`;
    const match=document.createElement('span');match.className='fp-match';
    match.dataset.kind=severity(r);match.textContent=statusText(r);
    card.append(title,subtitle,match);
    const state=r.annotations?.length===1?r.annotations[0].review_status:
      r.annotations?.length>1?'varias anotaciones':null;
    if(state){const meta=document.createElement('small');meta.textContent=`Máscara: ${visibleLabels[state]||state}`;
      if(r.scientific_approval_status==='approved_current_revision')meta.textContent+=' · Aprobación vigente';
      card.append(meta);}
    card.addEventListener('click',()=>{
      selectedIndex=index;focusSelected();renderList();
    });
    return card;
  }
  function renderList(){
    const box=$('fp-list');box.replaceChildren();
    if(!dataset){updatePager();return;}
    if(!filtered.length){const empty=document.createElement('p');empty.className='fp-empty';
      empty.textContent='No hay árboles con estos filtros. Los datos originales no se modificaron.';
      box.append(empty);updatePager();return;}
    // Centrar ventana de 60 registros alrededor del seleccionado, sin listas enormes.
    const start=Math.max(0,Math.min(selectedIndex-8,filtered.length-60));
    for(let i=start;i<Math.min(filtered.length,start+60);i++)box.append(createRow(filtered[i],i));
    if(filtered.length>60){const info=document.createElement('p');info.className='fp-empty';
      info.textContent=`Mostrando hasta 60 registros de ${filtered.length}. Usa Anterior y Siguiente para navegar.`;
      box.append(info);}
    updatePager();
  }
  function refreshFilter(resetIndex=true){
    filtered=(dataset?.records||[]).filter(passed);
    if(resetIndex)selectedIndex=0;
    selectedIndex=Math.max(0,Math.min(filtered.length-1,selectedIndex));
    renderList();applyMapFilter();
    if(dataset)status(`${filtered.length} de ${dataset.records.length} registros de campo visibles en la lista. La vinculación candidata no implica aprobación.`);
  }
  async function load(){
    const snapshot=host()?.snapshot();
    if(!snapshot?.mission_uuid){dataset=null;missionUuid=null;summaryStats(null);status('Abre una misión para consultar el inventario.');renderList();return;}
    const uuid=snapshot.mission_uuid;
    missionUuid=uuid;dataset=null;summaryStats(null);renderList();
    const token=++generation;
    status('Consultando registros de campo y decisiones humanas del análisis UAV…');
    const endpoint=boot.field_priority_url.replace('__UUID__',encodeURIComponent(uuid));
    try{
      const response=await fetch(endpoint,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});
      const data=await response.json().catch(()=>({}));
      if(!response.ok)throw new Error(data.message||Object.values(data.errors||{})[0]?.[0]||`HTTP ${response.status}`);
      if(token!==generation || host()?.snapshot().mission_uuid!==uuid)return;
      if(data.schema!=='sigmad-campo-uav-prioridad-v1'||!Array.isArray(data.records))throw new Error('Respuesta de prioridad incompatible.');
      dataset=data;summaryStats(data);fillBrigades();refreshFilter(true);
    }catch(e){if(token!==generation)return;dataset=null;status('No se pudo cargar la lista: '+e.message,true);}
  }
  const move=(delta)=>{
    if(!filtered.length)return;
    selectedIndex=(selectedIndex+delta+filtered.length)%filtered.length;
    focusSelected();renderList();
  };
  function toggleFloating(){
    const panel=$('fp-panel'),mapShell=$('rv-map-shell');if(!mapShell)return;
    const floating=panel.classList.contains('fp-floating');
    if(floating){
      panel.classList.remove('fp-floating');
      if(sidebarParent){if(sidebarNext?.parentNode===sidebarParent)sidebarParent.insertBefore(panel,sidebarNext);
        else sidebarParent.appendChild(panel);}
    }else{
      sidebarParent=panel.parentNode;sidebarNext=panel.nextSibling;
      mapShell.appendChild(panel);panel.classList.add('fp-floating');panel.open=true;
    }
    const button=$('fp-toggle');if(button)button.setAttribute('aria-pressed',String(!floating));
  }
  for(const id of ['fp-search','fp-brigade','fp-match','fp-species'])
    $(id).addEventListener(id==='fp-search'?'input':'change',()=>refreshFilter(true));
  $('fp-only-map').addEventListener('change',applyMapFilter);
  $('fp-prev').addEventListener('click',()=>move(-1));
  $('fp-next').addEventListener('click',()=>move(1));
  $('fp-refresh').addEventListener('click',()=>void load());
  $('fp-toggle')?.addEventListener('click',toggleFloating);
  document.addEventListener('sigmad:mission-loaded',()=>void load());
  document.addEventListener('sigmad:review-saved',()=>void load());
  document.addEventListener('sigmad:dirty-changed',()=>{
    if(dataset && host()?.snapshot().dirty)status('Hay cambios locales SIN GUARDAR. La lista de estados usa la última revisión almacenada.');
  });
  if(host()?.snapshot().mission_uuid)void load();
})();
