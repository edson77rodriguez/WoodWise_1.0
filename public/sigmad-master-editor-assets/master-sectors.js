/* SIGMAD V0.13.0 · Panel de revisión operativa por cuadrícula UTM.
 * Solo cliente, sin escrituras ni aprobaciones científicas. */
(() => {
  'use strict';
  const core=window.SIGMAD_SECTOR_CORE;
  const $=id=>document.getElementById(id);
  const root=$('me-sector-panel');
  if(!core||!root)return;
  const cfg=window.SIGMAD_MASTER_EDITOR_CONFIG||{};
  let bridge=null,layer=null,source=null,report=null,active=null,limit=35,refreshHandle=null;
  const $rows=$('me-sector-rows');
  const notify=(text,type='info')=>{
    if(window.SIGMAD_MASTER_UX?.notify) window.SIGMAD_MASTER_UX.notify(String(text),type);
    else {const el=$('me-sector-focused');if(el)el.textContent=String(text);}
  };
  function ready(){return !!(bridge?.state?.map&&bridge.state.source&&bridge.state.vector);}
  function dirtyGuard(){
    if(!ready())return false;
    if(bridge.state.dirty||bridge.state.busy||bridge.state.saveUncertain){
      notify('Guarda, descarta o verifica el borrador actual antes de cambiar de sector.','warning');return false;
    }
    return true;
  }
  function currentRecords(){
    if(!ready())return [];
    const s=bridge.state;
    return s.features.map(f=>{
      // El borrador aún sin guardar NO desplaza la copa a otra celda operativa.
      const extent=(s.dirty&&s.selected===f&&s.snapshot?.geometry?s.snapshot.geometry:f.getGeometry())?.getExtent();
      return {id:String(f.get('annotation_uuid')||''), extent,
        status:String(f.get('review_status')||'pending'),
        revision:Number(f.get('master_revision')||0),
        operationalId:String(f.get('source_operational_id')||f.get('operational_id')||''),
        species:String(f.get('species')||'ND')};
    });
  }
  function metric(value,label){
    const item=document.createElement('div');item.className='me-sector-metric';
    const b=document.createElement('strong');b.textContent=String(value);
    const small=document.createElement('small');small.textContent=label;
    item.append(b,small);return item;
  }
  function renderStats(){
    const box=$('me-sector-summary');box.replaceChildren();
    const c=report?.counts;
    if(!c){box.textContent='Sin datos de sectores.';return;}
    box.append(metric(report.sectors.length,'Sectores ocupados'),metric(c.pending,'Pendientes'),
      metric(c.split,'Fusiones por verificar'),metric(c.versionedActive,'Activos versionados'),
      metric(c.rejected,'Rechazadas'),metric(c.active,'Copas activas'));
    const focus=$('me-sector-focused');
    const sector=active?report.byId.get(active):null;
    focus.textContent=sector?`${sector.id} · ${sector.counts.active} activas · ${sector.counts.pending} pendientes · ${sector.counts.split} fusiones`:
      `Todo el análisis · ${c.total} registros contabilizados`;
    const toggle=$('me-sector-toggle');toggle.classList.toggle('me-sector-filter-active',!!sector);
    toggle.title=sector?`Filtro espacial activo: ${sector.id}. Abrir para ver todo.`:'Gestión operativa por cuadrícula UTM';
    $('me-sector-next').disabled=!report.sectors.some(s=>s.counts.unresolved>0);
  }
  function sectorLabel(s){return `Sector ${s.id}`;}
  function renderRows(){
    $rows.replaceChildren();
    if(!report||report.sectors.length===0){$rows.textContent='No hay máscaras UTM asignables.';return;}
    for(const sector of report.sectors.slice(0,limit)){
      const button=document.createElement('button');button.type='button';button.className='me-sector-row'+(sector.id===active?' is-active':'');
      button.setAttribute('role','listitem');button.setAttribute('aria-pressed',String(sector.id===active));
      const info=document.createElement('div');info.className='me-sector-row-main';
      const name=document.createElement('b');name.textContent=sectorLabel(sector);
      const stats=document.createElement('small');stats.textContent=`${sector.counts.pending} pendientes · ${sector.counts.split} fusiones · ${sector.counts.rejected} rechazadas · ${sector.counts.versionedActive} versionadas`;
      info.append(name,stats);
      const right=document.createElement('div');right.className='me-sector-row-count';right.textContent=String(sector.counts.active);
      const small=document.createElement('small');small.textContent='activas';right.appendChild(small);
      button.append(info,right);button.addEventListener('click',()=>selectSector(sector.id));$rows.appendChild(button);
    }
    $('me-sector-page-info').textContent=`${Math.min(limit,report.sectors.length)} de ${report.sectors.length} sectores`;
    $('me-sector-more').hidden=limit>=report.sectors.length;
  }
  function styles(){
    const base=new ol.style.Style({stroke:new ol.style.Stroke({color:'rgba(52,186,184,.68)',width:1.1,lineDash:[5,4]}),fill:new ol.style.Fill({color:'rgba(0,0,0,0)'})});
    const chosen=new ol.style.Style({stroke:new ol.style.Stroke({color:'#ffe098',width:2.8}),fill:new ol.style.Fill({color:'rgba(21,168,151,.075)'})});
    return feature=>feature.get('sector_id')===active?chosen:base;
  }
  function ensureLayer(){
    if(layer||!ready())return;
    source=new ol.source.Vector();layer=new ol.layer.Vector({source,style:styles(),updateWhileAnimating:false});
    layer.setZIndex(16);bridge.state.map.addLayer(layer);layer.setVisible(false);
  }
  function renderGrid(){
    if(!ready()||!report)return;
    ensureLayer();source.clear();
    const wanted=$('me-sector-grid').checked&&!root.hidden;
    layer.setVisible(wanted);
    if(!wanted)return;
    // Una capa a partir de CELDAS OCUPADAS: no se dibujan miles de celdas vacías.
    if(report.sectors.length>1500){notify('Más de 1500 sectores: se omite la cuadrícula para no saturar el mapa.','warning');layer.setVisible(false);return;}
    const gridFeatures=[];
    for(const sector of report.sectors){
      const feature=new ol.Feature({geometry:ol.geom.Polygon.fromExtent(sector.extent)});
      feature.set('sector_id',sector.id);gridFeatures.push(feature);
    }
    source.addFeatures(gridFeatures);layer.changed();
  }
  function refresh(){
    if(!ready()||root.hidden)return;
    report=core.group(currentRecords(),$('me-sector-size').value);
    if(active&&!report.byId.has(active)){
      active=null;bridge.state.sectorFilter=null;bridge.renderList();bridge.state.vector.changed();
    }
    renderStats();renderRows();renderGrid();
    if(report.invalid)notify(`${report.invalid} registros no pudieron asignarse. Revisa los identificadores y coordenadas.`,'warning');
  }
  function schedule(){if(root.hidden)return;clearTimeout(refreshHandle);refreshHandle=setTimeout(refresh,140);}
  function clearEditorFilters(){
    const s=bridge.state;
    s.query='';s.filterStatus='all';s.filterSpecies='all';
    for(const [id,value] of [['me-search',''],['me-status-filter','all'],['me-species-filter','all']]){
      const node=$(id);if(node)node.value=value;
    }
  }
  function selectSector(id){
    if(!dirtyGuard())return false;
    if(!report||!report.byId.has(id))return false;
    bridge.switchMode('inspect');
    bridge.selectFeature(null);
    active=id;bridge.state.sectorFilter=id;
    bridge.state.sectorSize=core.validSize($('me-sector-size').value);
    clearEditorFilters();
    bridge.renderList();bridge.state.vector.changed();
    const sector=report.byId.get(id);
    bridge.state.map.getView().fit(sector.extent,{
      size:bridge.state.map.getSize(),padding:[40,45,40,45],duration:260,
      maxZoom:Math.max(0,bridge.state.viewResolutions.length-2)
    });
    renderStats();renderRows();layer?.changed();return true;
  }
  function clearSector(){
    if(!dirtyGuard())return false;
    active=null;bridge.state.sectorFilter=null;bridge.state.sectorSize=core.validSize($('me-sector-size').value);
    bridge.renderList();bridge.state.vector.changed();renderStats();renderRows();layer?.changed();
    return true;
  }
  function nextPending(){
    if(!dirtyGuard())return;
    if(!report)refresh();
    if(!report)return;
    const sector=(active?report.byId.get(active):null)||report.sectors.find(s=>s.counts.unresolved>0);
    if(!sector){notify('No quedan pendientes ni fusiones en el conjunto visible.','info');return;}
    if(active!==sector.id&&!selectSector(sector.id))return;
    const candidates=[...sector.records.filter(r=>r.status==='pending'),...sector.records.filter(r=>r.status==='split')];
    if(!candidates.length){notify('Este sector no tiene pendientes. Selecciona otro sector.','info');return;}
    const currentId=String(bridge.state.selected?.get('annotation_uuid')||'');
    const index=candidates.findIndex(r=>r.id===currentId);
    const next=candidates[(index+1)%candidates.length];
    const feature=bridge.state.featureIndex.get(next.id);
    if(!feature){notify('No se encontró la anotación en el mapa. Vuelve a abrir el editor.','warning');return;}
    bridge.switchMode('inspect');bridge.selectFeature(feature,true);
  }
  function exportCsv(){
    if(!ready())return;
    report=core.group(currentRecords(),$('me-sector-size').value);
    const text=core.csv(report,{analysisUuid:cfg.analysisUuid,crs:bridge.state.crs});
    const blob=new Blob([text],{type:'text/csv;charset=utf-8'});
    const url=URL.createObjectURL(blob);const anchor=document.createElement('a');anchor.href=url;
    anchor.download=`SIGMAD_SECTORES_OPERATIVOS_${String(cfg.analysisUuid||'analisis').slice(0,8)}_${report.size}m.csv`;
    document.body.appendChild(anchor);anchor.click();anchor.remove();setTimeout(()=>URL.revokeObjectURL(url),1000);
  }
  function toggle(force){
    if(!ready()){notify('El ortomosaico todavía está cargando.','warning');return;}
    const open=typeof force==='boolean'?force:root.hidden;
    root.hidden=!open;$('me-sector-toggle').setAttribute('aria-expanded',String(open));
    $('me-sector-toggle').classList.toggle('is-active',open);
    if(open)refresh();else layer?.setVisible(false);
  }
  function mount(){
    const b=window.SIGMAD_MASTER_BRUSH_BRIDGE;
    if(!b?.state?.source||!b?.state?.map||!b?.renderList)return;
    if(bridge)return;
    bridge=b;ensureLayer();
    $('me-sector-toggle').addEventListener('click',()=>toggle());
    $('me-sector-close').addEventListener('click',()=>toggle(false));
    $('me-sector-clear').addEventListener('click',clearSector);
    $('me-sector-next').addEventListener('click',nextPending);
    $('me-sector-export').addEventListener('click',exportCsv);
    $('me-sector-grid').addEventListener('change',renderGrid);
    $('me-sector-size').addEventListener('change',evt=>{
      if(!dirtyGuard()){evt.target.value=String(bridge.state.sectorSize);return;}
      active=null;bridge.state.sectorFilter=null;bridge.state.sectorSize=core.validSize(evt.target.value);
      bridge.renderList();bridge.state.vector.changed();limit=35;refresh();
    });
    $('me-sector-more').addEventListener('click',()=>{limit+=35;renderRows();});
  }
  window.addEventListener('sigmad:master:brush-bridge',mount);
  window.addEventListener('sigmad:master:inventory-changed',schedule);
  window.addEventListener('sigmad:master:feature-replaced',schedule);
  window.addEventListener('sigmad:master:draft-discarded',schedule);
  window.addEventListener('sigmad:master:selection-changed',schedule);
  if(window.SIGMAD_MASTER_BRUSH_BRIDGE)mount();
})();
