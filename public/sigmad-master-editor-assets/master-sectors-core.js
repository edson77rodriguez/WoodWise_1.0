/* SIGMAD V0.13.0 · Núcleo puro de sectores de trabajo UTM.
   No vincula árboles, no modifica geometrías, no declara validación científica. */
(function (root, factory) {
  'use strict';
  const value = factory();
  if (typeof module === 'object' && module.exports) module.exports = value;
  if (root) root.SIGMAD_SECTOR_CORE = value;
})(typeof window !== 'undefined' ? window : null, function () {
  'use strict';
  const VALID_SIZE = [25, 50, 100];
  const EXCLUDED = new Set(['rejected', 'superseded']);
  function validSize(n) { return VALID_SIZE.includes(Number(n)) ? Number(n) : 50; }
  function cellForExtent(extent, size=50) {
    const step=validSize(size);
    if (!Array.isArray(extent) || extent.length!==4 || !extent.every(n=>Number.isFinite(n)) ||
        extent[0]>extent[2] || extent[1]>extent[3]) return null;
    const x=(extent[0]+extent[2])/2, y=(extent[1]+extent[3])/2;
    const east=Math.floor(x/step), north=Math.floor(y/step);
    if (!Number.isSafeInteger(east)||!Number.isSafeInteger(north)) return null;
    return {id:'E'+east+'_N'+north, east,north, size:step,
      extent:[east*step,north*step,(east+1)*step,(north+1)*step]};
  }
  function idForExtent(extent,size=50) { return cellForExtent(extent,size)?.id ?? null; }
  function emptyCounters(){return {total:0,active:0,pending:0,edited:0,added:0,split:0,rejected:0,superseded:0,acceptedHistorical:0,versionedActive:0,unresolved:0};}
  function addCounters(c,r){
    c.total++;
    const st=String(r.status||'pending');
    if (!EXCLUDED.has(st)) c.active++;
    if(st==='pending'){c.pending++;c.unresolved++;}
    else if(st==='edited')c.edited++;
    else if(st==='added')c.added++;
    else if(st==='split'){c.split++;c.unresolved++;}
    else if(st==='rejected')c.rejected++;
    else if(st==='superseded')c.superseded++;
    else if(st==='accepted')c.acceptedHistorical++;
    if(!EXCLUDED.has(st) && Number(r.revision)>0)c.versionedActive++;
  }
  function group(records,size=50){
    const step=validSize(size), buckets=new Map();let invalid=0;
    const all=emptyCounters();const assigned=new Set();
    for (const record of records||[]) {
      if (!record || typeof record.id !== 'string' || !record.id.trim() || assigned.has(record.id)) {invalid++;continue;}
      assigned.add(record.id);
      const cell=cellForExtent(record.extent,step);
      if(!cell){invalid++;continue;}
      let bucket=buckets.get(cell.id);
      if(!bucket){bucket={...cell,counts:emptyCounters(),records:[]};buckets.set(cell.id,bucket);}
      const r={...record,sector:cell.id};bucket.records.push(r);
      addCounters(bucket.counts,r);addCounters(all,r);
    }
    const sectors=[...buckets.values()].sort((a,b)=>(b.counts.unresolved-a.counts.unresolved)||
      (b.counts.active-a.counts.active)||(a.north-b.north)||(a.east-b.east));
    return {size:step,sectors,byId:buckets,counts:all,invalid};
  }
  // Sanitizar entradas al abrir CSV en una hoja de cálculo (inyección de fórmulas).
  function safeCell(value){
    let s=String(value??'');
    if (/^[\s\u0000-\u001f]*[=+@\-]/u.test(s)) s="'"+s;
    return '"'+s.replace(/"/g,'""')+'"';
  }
  function csv(report, metadata={}){
    const rows=[['tipo','analysis_uuid','crs','tamano_celda_m','sector','utm_e_inicial','utm_n_inicial',
      'registros','activos','pendientes','corregidas_estado','anadidas','fusiones_pendientes','rechazadas',
      'padres_archivados','aceptadas_historicas','activos_versionados','nota']];
    for(const sector of report.sectors){const c=sector.counts;rows.push(['sector',metadata.analysisUuid||'',metadata.crs||'',report.size,
      sector.id,sector.extent[0],sector.extent[1],c.total,c.active,c.pending,c.edited,c.added,c.split,c.rejected,c.superseded,c.acceptedHistorical,c.versionedActive,
      'Gestión operativa; NO valida geometría, campo ni entrenamiento']);}
    const c=report.counts;
    rows.push(['total',metadata.analysisUuid||'',metadata.crs||'',report.size,'TODOS','','',c.total,c.active,c.pending,c.edited,c.added,c.split,c.rejected,c.superseded,c.acceptedHistorical,c.versionedActive,
      'Activos versionados son registros intervenidos, no aprobados']);
    return '\ufeff'+rows.map(r=>r.map(safeCell).join(',')).join('\r\n')+'\r\n';
  }
  return Object.freeze({validSize,cellForExtent,idForExtent,group,csv,emptyCounters});
});
