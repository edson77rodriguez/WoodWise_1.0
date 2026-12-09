/* SIGMAD V0.12.5 — partición geométrica preliminar para Polygon de 1 anillo.
 * API pura y comprobable en Node. NO sustituye el recálculo independiente PHP.
 */
(function(root,factory){
 const api=factory();
 if(typeof module==='object' && module.exports)module.exports=api;
 if(root)root.SigmadSplitCore=api;
})(typeof window!=='undefined'?window:null,function(){
 'use strict';
 function area(ring){let a=0;for(let i=0;i<ring.length-1;i++)a+=ring[i][0]*ring[i+1][1]-ring[i+1][0]*ring[i][1];return Math.abs(a/2);}
 function split(coords,cut){
  if(!Array.isArray(coords)||coords.length!==1||!Array.isArray(coords[0]))throw new Error('Solo Polygon simple, sin huecos. Las geometrías MultiPolygon se revisan por separado.');
  const ring=coords[0];
  if(ring.length<4||ring.length>12000)throw new Error('Anillo geométrico inválido.');
  if(!Array.isArray(cut)||cut.length!==2)throw new Error('Marca dos extremos de una línea de corte.');
  const equal=(a,b)=>Math.hypot(a[0]-b[0],a[1]-b[1])<0.000001;
  if(!equal(ring[0],ring[ring.length-1]))throw new Error('El contorno original no está cerrado.');
  const a=cut[0],b=cut[1],dx=b[0]-a[0],dy=b[1]-a[1],len=Math.hypot(dx,dy);
  if(len<.5)throw new Error('Dibuja una línea de al menos 0.5 metros.');
  const pts=ring.slice(0,-1);
  if(pts.some(p=>p.length<2||!Number.isFinite(p[0])||!Number.isFinite(p[1])))throw new Error('La máscara contiene coordenadas inválidas.');
  const dist=p=>(dx*(p[1]-a[1])-dy*(p[0]-a[0]))/len;
  const distances=pts.map(dist),n=pts.length;
  if(distances.some(d=>Math.abs(d)<.02))throw new Error('La línea pasa demasiado cerca de un vértice; desplázala ligeramente.');
  let crosses=0;
  for(let i=0;i<n;i++){
   const j=(i+1)%n,d1=distances[i],d2=distances[j];
   if((d1>0)===(d2>0))continue;
   const t=d1/(d1-d2),p=[pts[i][0]+t*(pts[j][0]-pts[i][0]),pts[i][1]+t*(pts[j][1]-pts[i][1])];
   const along=((p[0]-a[0])*dx+(p[1]-a[1])*dy)/(len*len);
   if(along<=.00001||along>=.99999)throw new Error('El segmento debe atravesar la copa completamente.');
   crosses++;
  }
  if(crosses!==2)throw new Error('La línea debe cruzar el contorno exactamente dos veces. Cruces: '+crosses+'.');
  function clip(positive){
   const out=[];
   for(let i=0;i<n;i++){
    const j=(i+1)%n,p=pts[i],q=pts[j],d1=distances[i],d2=distances[j];
    const inside=positive?d1>0:d1<0, next=positive?d2>0:d2<0;
    if(inside)out.push(p.slice());
    if(inside!==next){const t=d1/(d1-d2);out.push([p[0]+t*(q[0]-p[0]),p[1]+t*(q[1]-p[1])]);}
   }
   const clean=[];for(const p of out)if(!clean.length||!equal(clean[clean.length-1],p))clean.push(p);
   if(clean.length>2&&equal(clean[0],clean[clean.length-1]))clean.pop();
   if(clean.length<3)throw new Error('La línea produce un contorno degenerado.');
   clean.push(clean[0].slice());return clean;
  }
  const one=clip(true),two=clip(false),parentArea=area(ring),areas=[area(one),area(two)];
  if(parentArea<.4||Math.min(...areas)<.2||Math.min(...areas)/parentArea<.01)throw new Error('Se generarían fragmentos demasiado pequeños.');
  const relativeError=Math.abs(areas[0]+areas[1]-parentArea)/parentArea;
  if(relativeError>.001)throw new Error('La propuesta no conserva el área.');
  return {geometries:[{type:'Polygon',coordinates:[one]},{type:'Polygon',coordinates:[two]}],areas,parentArea,relativeError,crossings:crosses};
 }
 return Object.freeze({split,area});
});
