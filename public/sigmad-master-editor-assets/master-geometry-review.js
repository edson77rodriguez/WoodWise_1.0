/* SIGMAD V0.12.7 — Dictamen geométrico independiente, sin entrenamiento implícito.
 * No escribe la geometría ni los atributos de las máscaras; usa rutas específicas.
 */
(() => {
  'use strict';
  const $=id=>document.getElementById(id);
  const panel=$('me-geometry-review');
  const cfg=window.SIGMAD_MASTER_EDITOR_CONFIG;
  if(!panel||!cfg?.geometryReviewStatusUrl||!cfg?.geometryReviewDecisionUrl)return;
  let selectedId='',record=null,loading=false,sequence=0;
  const clearText=()=>$('me-gr-reason').value='';
  const bridge=()=>window.SIGMAD_MASTER_BRUSH_BRIDGE||null;
  function say(value,error=false){
    const el=$('me-gr-message');el.textContent=value;el.classList.toggle('is-error',!!error);
  }
  function setStatus(label,kind='neutral'){
    const el=$('me-gr-state');el.textContent=label;el.dataset.kind=kind;
  }
  function selected(){
    const b=bridge();
    if(!b||!b.state?.selected||b.state.selectedIsNew)return null;
    const f=b.state.selected;
    const id=String(f.get('annotation_uuid')||'');
    if(!id)return null;
    return {b,f,id,rev:Number(f.get('master_revision')||0)};
  }
  function buttons(){
    const s=selected();
    const safe=!!s&&!!record&&record.annotation_uuid===s.id&&!loading
      &&!s.b.state.dirty&&!s.b.state.busy&&s.b.state.mode==='inspect'&&record.saved
      &&s.rev===Number(record.status?.annotation_revision);
    $('me-gr-approve').disabled=!safe||record.status?.approved_geometry||(record.blockers||[]).length>0;
    $('me-gr-revoke').disabled=!safe||!record.status||!['approved_geometry','stale'].includes(record.status.decision);
  }
  async function api(url,options={}){
    const r=await fetch(url,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json',...(options.body?{'Content-Type':'application/json','X-CSRF-TOKEN':cfg.csrf}:{})},...options});
    const body=await r.json().catch(()=>({}));
    if(!r.ok){
      const entry=Object.values(body.errors||{})[0];
      throw new Error((Array.isArray(entry)?entry[0]:null)||body.message||`Error HTTP ${r.status}`);
    }
    return body;
  }
  function drawHistory(events=[]){
    const div=$('me-gr-history');div.replaceChildren();
    if(!events.length){div.textContent='No hay dictámenes anteriores.';return;}
    for(const v of events){
      const row=document.createElement('div');row.className='me-gr-event';
      const title=document.createElement('strong');title.textContent=(v.decision==='approved_geometry'?'Aprobación visual':'Revocación')+' · revisión '+v.annotation_revision;
      const desc=document.createElement('span');desc.textContent=String(v.created_at||'')+' · '+String(v.evidence_type||'');
      const reason=document.createElement('p');reason.textContent=String(v.reason||'');
      row.append(title,desc,reason);div.appendChild(row);
    }
  }
  function render(){
    const s=selected();
    const same=!!s&&record?.annotation_uuid===s.id;
    if(!same){
      setStatus('Sin dictamen');$('me-gr-details').textContent='Selecciona una copa guardada para consultar su dictamen.';
      drawHistory([]);buttons();return;
    }
    const st=record.status;
    const current=st.annotation_revision;
    const reviewed=st.reviewed_revision;
    const text={not_reviewed:'Sin revisión geométrica',approved_geometry:'Geometría revisada',revoked:'Dictamen revocado',stale:'Revisión desactualizada'};
    setStatus(text[st.decision]||st.decision,st.decision==='approved_geometry'?'approved':st.decision==='stale'?'warning':'neutral');
    $('me-gr-details').textContent='Versión guardada: '+current+(reviewed!==null?' · Dictamen de versión '+reviewed:'')+'. '+
      (st.stale?'La geometría o metadatos cambiaron: hay que revisar de nuevo.':st.approved_geometry?'Solo contorno revisado; identidad de campo no verificada.':'No existe aprobación geométrica vigente.');
    const blockers=record.blockers||[];
    if(blockers.length){
      $('me-gr-details').textContent+=' Impedimentos para aprobar: '+blockers.slice(0,3).join(' · ')+(blockers.length>3?' · y '+(blockers.length-3)+' más.':'');
    }
    drawHistory(record.events||[]);
    buttons();
  }
  async function refresh(){
    const thisSeq=++sequence;
    const s=selected();
    selectedId=s?.id||'';
    record=null;buttons();
    if(!s){render();say('Selecciona y guarda una copa antes de emitir un dictamen.');return;}
    loading=true;buttons();
    setStatus('Consultando…');
    try{
      const url=new URL(cfg.geometryReviewStatusUrl,location.origin);
      url.searchParams.set('annotation_uuid',s.id);
      const result=await api(url.toString());
      if(thisSeq!==sequence||selected()?.id!==s.id)return;
      record=result;
      render();
      say(result.saved?'Revisa visualmente el contorno, documenta la evidencia y justifica tu decisión.':'Guarda primero la copa para registrar una revisión versionada.');
    }catch(e){if(thisSeq===sequence){setStatus('Error de consulta','error');say('No fue posible consultar la revisión: '+e.message,true);}}
    finally{if(thisSeq===sequence){loading=false;buttons();}}
  }
  async function decide(action){
    const s=selected();
    if(!s||!record||loading||s.id!==record.annotation_uuid||s.b.state.dirty||s.b.state.busy||s.b.state.mode!=='inspect'){
      say('Guarda/descarta cambios y vuelve al modo Seleccionar antes de emitir dictamen.',true);return;
    }
    const reason=$('me-gr-reason').value.trim();
    if(reason.length<20){say('Escribe una justificación de al menos 20 caracteres.',true);return;}
    const evidence=$('me-gr-evidence').value;
    const actionLabel=action==='approve'?'aprobar visualmente la geometría':'revocar el dictamen de la geometría';
    if(!await window.SIGMAD_MASTER_UX.confirm('¿Confirmar '+actionLabel+' de esta versión? No es verificación de campo ni aprobación para entrenamiento.',{title:'Dictamen científico de geometría',confirmText:action==='approve'?'Aprobar geometría':'Revocar dictamen',danger:action!=='approve'}))return;
    if(selected()?.id!==s.id||selected()?.rev!==s.rev||s.b.state.dirty)return;
    const originalId=s.id,origSeq=++sequence;
    loading=true;buttons();say('Registrando dictamen…');
    try{
      const body={annotation_uuid:originalId,expected_revision:s.rev,base_sha256:cfg.baseSha,
        decision:action,evidence_type:evidence,reason};
      await api(cfg.geometryReviewDecisionUrl,{method:'POST',body:JSON.stringify(body)});
      window.dispatchEvent(new CustomEvent('sigmad:master:geometry-reviewed',{detail:{annotation_uuid:originalId}}));
      if(origSeq!==sequence)return;
      clearText();
      await refresh();
      if(selected()?.id===originalId)say(action==='approve'?'Geometría revisada y registrada para esta versión. No habilitada para entrenamiento.':'Dictamen revocado y registrado en historial.');
    }catch(e){if(origSeq===sequence)say('No se guardó el dictamen: '+e.message,true);}
    finally{loading=false;buttons();}
  }
  $('me-gr-approve').addEventListener('click',()=>decide('approve'));
  $('me-gr-revoke').addEventListener('click',()=>decide('revoke'));
  $('me-gr-reason').addEventListener('input',buttons);
  $('me-gr-evidence').addEventListener('change',buttons);
  $('me-gr-export-csv').href=cfg.geometryReviewCsvUrl;
  $('me-gr-export-geojson').href=cfg.geometryReviewGeojsonUrl;
  window.addEventListener('sigmad:master:selection-changed',()=>{clearText();refresh();});
  window.addEventListener('sigmad:master:feature-replaced',event=>{
    if(selected()?.id===event.detail?.annotation_uuid)refresh();
  });
  window.addEventListener('sigmad:master:draft-discarded',()=>{buttons();refresh();});
  window.addEventListener('sigmad:master:mode',buttons);
  window.addEventListener('sigmad:master:brush-bridge',refresh);
  // Los cambios locales pueden venir del pincel, de vértices o del formulario.
  setInterval(buttons,700);
})();
