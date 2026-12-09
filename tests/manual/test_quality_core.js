const assert = require('node:assert/strict');
const qc = require('../../public/sigmad-master-editor-assets/master-quality-core.js');
const square = (x,y,d=1) => ({type:'Polygon',coordinates:[[[x,y],[x+d,y],[x+d,y+d],[x,y+d],[x,y]]]});
const sample = (id,g,status='pending',extra={}) => ({id,geometry:g,properties:{annotation_uuid:id,source_operational_id:id,review_status:status,species:'PL',visibility:'F',boundary_confidence:'alta',...extra}});
const valid=qc.assessGeometry(square(380000,2100000,4));
assert.equal(valid.valid,true);assert.equal(valid.area,16);assert.equal(valid.vertices,4);
const donut={type:'Polygon',coordinates:[square(0,0,10).coordinates[0],square(1,1,2).coordinates[0]]};
assert.equal(qc.assessGeometry(donut).area,96);
assert.equal(qc.assessGeometry(donut).complex,true);
const open=square(0,0,2);open.coordinates[0].pop();assert.equal(qc.assessGeometry(open).valid,false);
const bad=square(0,0,2);bad.coordinates[0][1][0]=NaN;assert.equal(qc.assessGeometry(bad).valid,false);
assert.equal(qc.boxOverlapFraction([0,0,3,3],[2,2,4,4]), .25);
let rows=[
 sample('a',square(0,0,4),'pending',{field_tree_id:'E0001'}),
 sample('b',square(3,0,4),'edited',{field_tree_id:'e0001'}),
 sample('c',square(10,10,.2),'split',{field_tree_id:''}),
 sample('parent',square(0,0,9),'superseded',{field_tree_id:'E0001'}),
 sample('rejected',square(0,0,9),'rejected',{field_tree_id:'E0001'})
];
const source=JSON.stringify(rows);
let qa=qc.scan(rows,{minArea:.25,maxArea:100,candidateRatio:.2});
assert.equal(qa.tallies.total,5);
assert.equal(qa.tallies.active,3);
assert.equal(qa.tallies.archived,2);
assert.equal(qa.tallies.fieldDuplicates,2);
assert.equal(qa.tallies.historicalSplit,1);
assert.equal(qa.tallies.bboxPairs,1); // a,b only; ignores retired parent & rejected
assert.equal(qa.results.find(x=>x.id==='c').issues.some(i=>i.type==='area_pequena'),true);
assert.equal(JSON.stringify(rows),source,'Core mutated input');
const duplicates=[sample('a',square(0,0)),sample('a',square(9,9))];
assert.equal(qc.scan(duplicates).results.every(x=>x.issues.some(z=>z.type==='uuid_duplicado')),true);
console.log('SIGMAD QA v0.12.6: 14 assertions and non-mutation: OK');
