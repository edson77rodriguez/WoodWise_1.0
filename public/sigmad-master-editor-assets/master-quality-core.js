/* SIGMAD QA V0.12.6 — auditoría geométrica exploratoria, SIN aprobaciones automáticas.
 * Pure JS / Node-compatible. All input coordinates must be EPSG:32614 (meters) or
 * the actual map's metric UTM CRS. No data is transmitted or mutated.
 */
(function(root, factory) {
  const obj = factory();
  if (typeof module === 'object' && module.exports) module.exports = obj;
  root.SigmadQualityCore = obj;
})(typeof window !== 'undefined' ? window : globalThis, function() {
  'use strict';
  const ACTIVE = new Set(['pending','edited','added','split','accepted']);
  const isNum = x => typeof x === 'number' && Number.isFinite(x);
  const finitePair = a => Array.isArray(a) && a.length >= 2 && isNum(a[0]) && isNum(a[1]);
  const near = (a,b,tol=1e-6) => Math.abs(a[0]-b[0])<=tol && Math.abs(a[1]-b[1])<=tol;
  const ROUND = v => Number.isFinite(v) ? Math.round(v*1000)/1000 : null;
  function ringArea(points) {
    if (!Array.isArray(points)||points.length<4) return NaN;
    const p0=points[0];if(!finitePair(p0)) return NaN;
    let sum=0;
    for(let i=0;i<points.length-1;i++){
      const a=points[i],b=points[i+1];
      if(!finitePair(a)||!finitePair(b))return NaN;
      sum+=(a[0]-p0[0])*(b[1]-p0[1])-(b[0]-p0[0])*(a[1]-p0[1]);
    }
    return sum/2;
  }
  function boxOf(points) {
    let xmin=Infinity,ymin=Infinity,xmax=-Infinity,ymax=-Infinity;
    for(const p of points) {
      if(!finitePair(p))return null;
      xmin=Math.min(xmin,p[0]);xmax=Math.max(xmax,p[0]);
      ymin=Math.min(ymin,p[1]);ymax=Math.max(ymax,p[1]);
    }
    return xmin<=xmax&&ymin<=ymax?[xmin,ymin,xmax,ymax]:null;
  }
  function assessGeometry(geometry) {
    const g=geometry||{}, type=g.type, coords=g.coordinates;
    const flags=[];
    let valid=true,polyCount=0,ringCount=0,vertexCount=0,area=0;
    let xmin=Infinity,ymin=Infinity,xmax=-Infinity,ymax=-Infinity;
    if(!['Polygon','MultiPolygon'].includes(type))return {valid:false,flags:['geometria_tipo'],area:null,vertices:0,box:null,complex:false};
    const polys=type==='Polygon'?[coords]:coords;
    if(!Array.isArray(polys)||!polys.length)return {valid:false,flags:['geometria_vacia'],area:null,vertices:0,box:null,complex:false};
    polyCount=polys.length;
    for(const rings of polys) {
      if(!Array.isArray(rings)||!rings.length){valid=false;continue;}
      let outer=NaN, holes=0;
      for(let ri=0;ri<rings.length;ri++) {
        const pts=rings[ri];ringCount++;
        if(!Array.isArray(pts)||pts.length<4){valid=false;continue;}
        vertexCount+=pts.length-1;
        if(vertexCount>100000){valid=false;break;}
        const b=boxOf(pts),a=ringArea(pts);
        if(!b||!Number.isFinite(a)||!near(pts[0],pts.at(-1))||Math.abs(a)<1e-8){valid=false;continue;}
        xmin=Math.min(xmin,b[0]);ymin=Math.min(ymin,b[1]);
        xmax=Math.max(xmax,b[2]);ymax=Math.max(ymax,b[3]);
        if(ri===0)outer=Math.abs(a);else holes+=Math.abs(a);
      }
      if(!Number.isFinite(outer)||holes>=outer){valid=false;continue;}
      area+=outer-holes;
    }
    if(!(area>1e-8)||!Number.isFinite(area))valid=false;
    if(!valid)flags.push('geometria_invalida_basica');
    if(polyCount>1||ringCount>polyCount)flags.push('geometria_compleja');
    if(vertexCount>3500)flags.push('vertices_muchos');
    return {valid,flags,area:valid?ROUND(area):null,vertices:vertexCount,
      box:Number.isFinite(xmin)?[xmin,ymin,xmax,ymax]:null,complex:polyCount>1||ringCount>polyCount};
  }
  function boxOverlapFraction(a,b) {
    if(!a||!b)return 0;
    const w=Math.max(0,Math.min(a[2],b[2])-Math.max(a[0],b[0]));
    const h=Math.max(0,Math.min(a[3],b[3])-Math.max(a[1],b[1]));
    const va=Math.max(0,(a[2]-a[0])*(a[3]-a[1]));
    const vb=Math.max(0,(b[2]-b[0])*(b[3]-b[1]));
    return va&&vb ? (w*h)/Math.min(va,vb) : 0;
  }
  function quantile(sorted, p) {
    if(!sorted.length)return null;
    const at=(sorted.length-1)*p,lo=Math.floor(at),hi=Math.ceil(at);
    return sorted[lo]+(sorted[hi]-sorted[lo])*(at-lo);
  }
  function scan(records,options={}) {
    if(!Array.isArray(records)||records.length>100000)throw Error('Se requiere una lista de copas válida.');
    const minArea=isNum(options.minArea)&&options.minArea>=0?options.minArea:0.25;
    const maxArea=isNum(options.maxArea)&&options.maxArea>minArea?options.maxArea:150;
    const candidateRatio=isNum(options.candidateRatio)?Math.min(.99,Math.max(.01,options.candidateRatio)):.45;
    const results=[],byId=new Map(),labels=new Map();
    for(const raw of records) {
      const p=raw.properties||{},id=String(raw.id||p.annotation_uuid||''),status=String(p.review_status||'pending');
      if(!id)continue;
      const g=assessGeometry(raw.geometry);
      const r={id,operationalId:String(p.source_operational_id||p.operational_id||id),status,
        species:String(p.species||'ND'),visibility:String(p.visibility||'ND'),
        confidence:String(p.boundary_confidence||'ND'),treeId:String(p.field_tree_id||'').trim(),
        revision:Number(p.master_revision||0),area:g.area,vertices:g.vertices,box:g.box,complex:g.complex,
        active:ACTIVE.has(status),issues:[],score:0};
      const add=(type,severity,detail)=>{r.issues.push({type,severity,detail});r.score+=severity==='alta'?5:severity==='media'?2:1;};
      if(!g.valid)add('geometria','alta','Anillos abiertos, coordenadas o áreas inválidas: revisión obligatoria.');
      if(g.complex)add('geometria_compleja','media','MultiPolygon o huecos: requiere verificación topológica especializada.');
      if(g.vertices>3500)add('muchos_vertices','baja','Más de 3 500 vértices; revisar simplificación sin pérdida métrica.');
      if(r.active) {
        if(g.valid&&g.area<minArea)add('area_pequena','media',`Área inferior al umbral exploratorio ${minArea} m².`);
        if(g.valid&&g.area>maxArea)add('area_grande','media',`Área superior al umbral exploratorio ${maxArea} m².`);
        if(r.status==='split')add('split_historico','alta','Estado split histórico: no acredita dos hijas ni evento padre-hijo.');
        if(['edited','added'].includes(status)&&r.species==='ND')add('especie_no_determinada','baja','Especie ND: no utilizar como etiqueta supervisada de especie.');
        if(['edited','added'].includes(status)&&r.visibility==='ND')add('visibilidad_no_documentada','baja','Falta categoría de visibilidad.');
        if(['edited','added'].includes(status)&&r.confidence==='ND')add('contorno_sin_confianza','baja','Falta nivel cualitativo de confianza en contorno.');
        if(r.treeId){const key=r.treeId.toLocaleLowerCase('es-MX');if(!labels.has(key))labels.set(key,[]);labels.get(key).push(r);}
      }
      results.push(r);
      if(!byId.has(id))byId.set(id,[]);byId.get(id).push(r);
    }
    for(const [id,items] of byId) {
      if(items.length>1)for(const r of items){r.issues.push({type:'uuid_duplicado',severity:'alta',detail:'UUID repetido: '+id});r.score+=5;}
    }
    for(const [label,items] of labels) {
      if(items.length>1)for(const r of items){r.issues.push({type:'campo_repetido',severity:'alta',detail:`ID de campo declarado en ${items.length} copas activas (${label}); verificar vínculo, no inferir identidad.`});r.score+=5;}
    }
    const active=results.filter(r=>r.active&&r.box&&r.area>0);
    active.sort((a,b)=>a.box[0]-b.box[0]);
    const pairs=[];
    for(let i=0;i<active.length;i++){
      const a=active[i];
      for(let j=i+1;j<active.length&&active[j].box[0]<a.box[2];j++){
        const b=active[j];
        if(b.box[1]>=a.box[3]||b.box[3]<=a.box[1])continue;
        const ratio=boxOverlapFraction(a.box,b.box);
        if(ratio>=candidateRatio){pairs.push({a:a.id,b:b.id,ratio:ROUND(ratio)});}
      }
    }
    const pairCounts=new Map();
    for(const pair of pairs){pairCounts.set(pair.a,(pairCounts.get(pair.a)||0)+1);pairCounts.set(pair.b,(pairCounts.get(pair.b)||0)+1);}
    for(const r of results){
      if(pairCounts.has(r.id)){r.issues.push({type:'bbox_candidata',severity:'media',detail:`Comparar con ${pairCounts.get(r.id)} copa(s): envolventes se superponen. NO es IoU ni confirma solapamiento de máscaras.`});r.score+=2;}
    }
    const tallies={total:results.length,active:results.filter(r=>r.active).length,archived:results.filter(r=>!r.active).length,
      invalid:results.filter(r=>r.issues.some(x=>x.type==='geometria')).length,
      historicalSplit:results.filter(r=>r.issues.some(x=>x.type==='split_historico')).length,
      fieldDuplicates:results.filter(r=>r.issues.some(x=>x.type==='campo_repetido')).length,
      bboxPairs:pairs.length,flagged:results.filter(r=>r.issues.length).length,
      edited:results.filter(r=>r.active&&r.status==='edited').length};
    return {results, pairs, tallies, settings:{minArea,maxArea,candidateRatio},
      note:'Diagnóstico exploratorio. BBOX no equivale a IoU; área no equivale a volumen ni validación de campo.'};
  }
  return Object.freeze({assessGeometry,boxOverlapFraction,scan});
});
