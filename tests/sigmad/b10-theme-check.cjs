'use strict';
// Prueba aislada, sin Laravel, red, DOM, credenciales ni GPU.
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'../..');
const engine=fs.readFileSync(path.join(root,'resources/views/analysis/partials/b10-theme-engine.blade.php'),'utf8');
const t=vm.runInNewContext(engine+'\nB10Theme;');
const fixture=JSON.parse(fs.readFileSync(path.join(__dirname,'b08-historical-fixture.json'),'utf8'));
const copy=x=>JSON.parse(JSON.stringify(x));
function payload(mode) {
  const d=fixture.find(x=>x.response.mode===mode).response;
  return {strict:mode==='ESTRICTO'?{}:null,scenario:mode==='ESCENARIO_HIPOTETICO'?{}:null,error:false,rows:Object.fromEntries(d.candidatos.map(r=>['id:'+r.operational_id,{area:r.crown_area_m2,strict:r.estado_estricto,scenario:r.estado_escenario??null,values:r.estimaciones_condicionadas??null}]))};
}
const make=p=>({get:key=>p[key]});
const data=payload('ESCENARIO_HIPOTETICO'), strict=payload('ESTRICTO');
const props=process.argv[2]?JSON.parse(fs.readFileSync(process.argv[2],'utf8')).features.map(f=>f.properties):Object.entries(data.rows).map(([id,r])=>({operational_id:id.slice(3),crown_area_m2:r.area}));
const features=props.map(make), model=t.build(features,data);
const included=features.filter(f=>model.rows.get(f)?.kind==='included'), excluded=features.filter(f=>model.rows.get(f)?.kind==='excluded');
let n=0;
function ok(label,fn){fn();n++;console.log('OK '+label);}
ok('18 candidatos; 10 condicionados; 8 excluidos',()=>{assert.equal(features.length,18);assert.equal(included.length,10);assert.equal(excluded.length,8);});
ok('seis variables con dominio fijo',()=>{assert.equal(model.scales.size,6);for(const s of model.scales.values()){assert.equal(s.n,10);assert.equal(s.colors.length,5);assert.equal(s.breaks.length,6);}});
ok('mínimo y máximo DAP históricos',()=>{let s=model.scales.get('dap_cm');assert.ok(Math.abs(s.min-22.041060979214098)<1e-9);assert.ok(Math.abs(s.max-35.35)<.02);});
ok('límites y máximo incluido',()=>{let s=model.scales.get('dap_cm');assert.equal(t.classify(s,s.min),0);assert.equal(t.classify(s,s.breaks[1]),1);assert.equal(t.classify(s,s.max),4);});
ok('valores fuera de escala y no numéricos',()=>{let s=model.scales.get('dap_cm');for(const v of [s.min-1,s.max+1,null,0,NaN,Infinity,'30'])assert.equal(t.classify(s,v),-1);});
ok('excluidos nunca se pintan como valores cero',()=>{for(const f of excluded)for(const k of Object.keys(t.metrics))assert.equal(t.paint(model,f,k).key,'missing');});
ok('todos los incluidos reciben color para cada variable',()=>{for(const f of included)for(const k of Object.keys(t.metrics))assert.notEqual(t.paint(model,f,k).key,'missing');});
ok('elegibilidad separada de cuantitativas',()=>{for(const f of included)assert.equal(t.paint(model,f,'eligibility').key,'included');for(const f of excluded)assert.equal(t.paint(model,f,'eligibility').key,'excluded');});
ok('modo estricto sin valores',()=>{const m=t.build(features,strict);assert.equal(m.scales.size,0);assert.equal(m.rows.size,18);assert.ok(features.every(f=>t.paint(m,f,'eligibility').key==='strict'));});
ok('sin evaluación, o error de lectura',()=>{for(const d of [null,{rows:{}},{...data,error:true}])assert.equal(t.build(features,d).available,false);});
ok('identificador duplicado bloquea tema',()=>assert.equal(t.build([...features,features[0]],data).available,false));
ok('identificador faltante bloquea tema',()=>assert.equal(t.build(features.slice(1),data).available,false));
ok('identificador cambiado bloquea tema',()=>assert.equal(t.build([make({...props[0],operational_id:'otro'}),...features.slice(1)],data).available,false));
ok('área incompatible no recibe valor',()=>{const i=features.indexOf(included[0]);const f=make({...props[i],crown_area_m2:props[i].crown_area_m2+1});let ff=[...features];ff[i]=f;const m=t.build(ff,data);assert.equal(t.paint(m,f,'dap_cm').key,'missing');assert.equal(m.scales.get('dap_cm').n,9);});
ok('área faltante no recibe valor',()=>{const i=features.indexOf(included[0]);const f=make({...props[i],crown_area_m2:null});let ff=[...features];ff[i]=f;assert.equal(t.paint(t.build(ff,data),f,'dap_cm').key,'missing');});
ok('valor faltante no se representa',()=>{const d=copy(data);d.rows['id:'+included[0].get('operational_id')].values.dap_cm=null;assert.equal(t.paint(t.build(features,d),included[0],'dap_cm').key,'missing');});
ok('no mezcla de estados de inferencia',()=>{const d=copy(data);d.rows['id:'+included[0].get('operational_id')].strict='ESTIMACION_EXPERIMENTAL';assert.equal(t.paint(t.build(features,d),included[0],'dap_cm').key,'missing');});
ok('n=1: clase única',()=>{const f=included[0],id='id:'+f.get('operational_id');const m=t.build([f],{...data,rows:{[id]:data.rows[id]}}),s=m.scales.get('dap_cm');assert.equal(s.colors.length,1);assert.equal(t.classify(s,s.min),0);});
ok('escala no cambia al consultar subconjunto',()=>{const s=model.scales.get('dap_cm');const before=JSON.stringify(s);included.slice(0,3).forEach(f=>t.paint(model,f,'dap_cm'));assert.equal(JSON.stringify(s),before);});
ok('sin mutar datos persistidos',()=>{const before=JSON.stringify(data);t.build(features,data);assert.equal(JSON.stringify(data),before);});
ok('mapa conserva estilo original y exportación PNG original',()=>{const blade=fs.readFileSync(path.join(root,'resources/views/analysis/map.blade.php'),'utf8');assert.ok(blade.includes('return getOriginalFeatureStyle(feature)'));assert.ok(blade.includes('source: vectorSource, style: getOriginalFeatureStyle,'));assert.ok(blade.includes('b10Prepare(features);'));assert.ok(blade.includes('b10RenderLegend();'));});
console.log(`B10_THEME_OK ${n}/${n}`);
