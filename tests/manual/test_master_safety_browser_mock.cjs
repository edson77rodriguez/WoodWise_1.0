'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const core=require('../../public/sigmad-master-editor-assets/master-safety-core.js');
const body=fs.readFileSync(path.resolve(__dirname,'../../public/sigmad-master-editor-assets/master-safety.js'),'utf8');
class Store {
  constructor(){this.entries=new Map();}
  get length(){return this.entries.size;}
  key(i){return [...this.entries.keys()][i]||null;}
  getItem(k){return this.entries.get(k)??null;}
  setItem(k,v){this.entries.set(k,String(v));}
  removeItem(k){this.entries.delete(k);}
}
class FakeEl {
  constructor(id){this.id=id;this.value='';this.textContent='';this.hidden=false;this.dataset={};this.handlers={};this.style={};this.disabled=false;}
  addEventListener(name,fn){(this.handlers[name]??=[]).push(fn);}
  click(){for(const fn of this.handlers.click||[])fn({target:this});}
  focus(){}
  setAttribute(name,value){this[name]=value;}
}
const cfg={analysisUuid:'c04eb1ca-15b2-45d0-a7ea-871344dd1c93',baseSha:'f'.repeat(64),userId:'77'};
const ids=['me-safe-pill','me-safe-box','me-safe-box-title','me-safe-box-message','me-safe-recover','me-safe-verify','me-safe-export','me-safe-forget','me-safe-hide','me-form-status','me-form-species','me-form-visibility','me-form-confidence','me-form-tree','me-form-note','me-form-reason'];
function setup(store){
  const els=Object.fromEntries(ids.map(id=>[id,new FakeEl(id)]));
  const listeners={};
  const win={SIGMAD_MASTER_EDITOR_CONFIG:cfg,SigmadMasterSafetyCore:core,
    SIGMAD_MASTER_UX:{notify:()=>{},confirm:async()=>true},
    addEventListener:(name,fn)=>(listeners[name]??=[]).push(fn),
    dispatchEvent:(evt)=>{for(const fn of listeners[evt.type]||[])fn(evt);},
  };
  const doc={hidden:false,body:{appendChild(){}},getElementById:id=>els[id]||null,
    addEventListener:()=>{},createElement:()=>new FakeEl('a')};
  const feature={get(k){return ({annotation_uuid:'master:A',master_revision:4})[k];},
    getGeometry(){return {getType:()=> 'Polygon',getCoordinates:()=>[[[1,2],[3,2],[3,4],[1,2]]]};},
    setGeometry(value){this._restoredGeometry=value;}};
  const state={map:{},selected:null,selectedIsNew:false,dirty:false,modified:false,geometryEditMethod:null,
    featureIndex:new Map([['master:A',feature]]),source:{},vector:{changed(){}},draftSource:{addFeature(){}},busy:false};
  const bridge={state,readPersistedState:async()=>{},
    selectFeature(f){state.selected=f;},updateMetrics(){},
    setDirty(v){state.dirty=v;win.dispatchEvent(new CustomEvent('sigmad:master:safety',{detail:{kind:v?'dirty':'clean'}}));}};
  win.SIGMAD_MASTER_BRUSH_BRIDGE=bridge;
  const ctx=vm.createContext({window:win,document:doc,localStorage:store,ol:{geom:{Polygon:class{constructor(coords){this.coordinates=coords;}},
    MultiPolygon:class{constructor(coords){this.coordinates=coords;}}}},
    console,setTimeout,clearTimeout,Date,JSON,Blob,URL,TextEncoder,CustomEvent,core});
  vm.runInContext(body,ctx,{filename:'master-safety.js'});
  return {win,els,state,bridge,feature,store};
}
(async()=>{
  const store=new Store();
  let s=setup(store);
  s.state.selected=s.feature;
  s.state.dirty=true;s.state.modified=true;s.state.geometryEditMethod='brush_hd';
  s.els['me-form-status'].value='edited';s.els['me-form-species'].value='PL';
  s.els['me-form-visibility'].value='D';s.els['me-form-confidence'].value='media';
  s.els['me-form-tree'].value='P2-A07';s.els['me-form-note'].value='Copa solapada';
  s.els['me-form-reason'].value='Separación visual de copa';
  s.win.dispatchEvent(new CustomEvent('sigmad:master:safety',{detail:{kind:'dirty'}}));
  await new Promise(r=>setTimeout(r,720));
  const key=core.draftKey(cfg,'master:A');
  const draft=JSON.parse(store.getItem(key));
  assert.equal(draft.expectedRevision,4);
  assert.equal(draft.fields.species,'PL');
  assert.equal(draft.geometry.type,'Polygon');
  assert.equal(draft.editMethod,'brush_hd');
  assert.equal(s.els['me-safe-pill'].dataset.status,'draft');
  // A valid but unverified response MUST block blind recovery.
  const receipt={annotation_uuid:'master:A',revision_no:5,feature_sha256:'1'.repeat(64)};
  store.setItem(key,JSON.stringify({...draft,pendingReceipt:receipt}));
  let restricted=setup(store);
  assert.equal(restricted.els['me-safe-recover'].hidden,true);
  assert.equal(restricted.els['me-safe-verify'].hidden,false);
  restricted.els['me-safe-recover'].click();
  assert.equal(restricted.state.selected,null,'Must not silently restore unverified committed data');
  // Remove pending receipt for an interrupted edit that was NEVER sent.
  store.setItem(key,JSON.stringify(draft));
  // New browser session with same device: recovery must remain only local
  s=setup(store);
  assert.equal(s.els['me-safe-box'].hidden,false);
  s.els['me-safe-recover'].click();
  assert.equal(s.state.selected,s.feature);
  assert.equal(s.state.dirty,true);
  assert.equal(s.state.modified,true);
  assert.ok(s.feature._restoredGeometry);
  assert.equal(s.els['me-form-note'].value,'Copa solapada');
  assert.equal(s.els['me-form-reason'].value,'Separación visual de copa');
  // Server confirms exactly revision 5 -> backup removed, not before.
  s.win.dispatchEvent(new CustomEvent('sigmad:master:safety',{detail:{kind:'saved',annotation_uuid:'master:A',revision_no:5}}));
  assert.equal(store.getItem(key),null);
  assert.equal(s.els['me-safe-pill'].dataset.status,'confirmed');
  await new Promise(r=>setTimeout(r,700));
  console.log('OK: respaldo en localStorage, restauración en memoria, comprobante y eliminación solo tras confirmación');
})().catch(err=>{console.error(err);process.exitCode=1});
