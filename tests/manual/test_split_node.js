const assert=require('node:assert/strict');
const C=require('../../public/sigmad-master-editor-assets/master-split-core.js');
const poly=[[[0,0],[10,0],[10,10],[0,10],[0,0]]];
const out=C.split(poly,[[-2,5],[12,5]]);
assert.equal(out.geometries.length,2);
assert(Math.abs(out.parentArea-100)<1e-7);
assert(Math.abs(out.areas[0]+out.areas[1]-100)<1e-7);
assert.throws(()=>C.split([poly[0],poly[0]],[[-2,5],[12,5]]));
assert.throws(()=>C.split(poly,[[-2,20],[12,20]]));
assert.throws(()=>C.split(poly,[[0,0],[10,10]]));
console.log('OK: split core JS, áreas, huecos, exterior y tangencia');

const concave=[[[0,0],[6,0],[6,1],[2,1],[2,4],[6,4],[6,5],[0,5],[0,0]]];
assert.equal(C.split(concave,[[-1,2],[3,2]]).crossings,2);
assert.throws(()=>C.split(concave,[[4,-1],[4,6]]));
console.log('OK: corte cóncavo 2 cruces; rechazo 4 cruces');
