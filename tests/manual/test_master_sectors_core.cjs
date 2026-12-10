'use strict';
const assert=require('node:assert/strict');
const core=require('../../public/sigmad-master-editor-assets/master-sectors-core.js');
const cells=[
  {id:'a',extent:[500,500,510,510],status:'pending',revision:0},
  {id:'b',extent:[510,505,520,515],status:'edited',revision:3},
  {id:'c',extent:[563,563,575,575],status:'split',revision:2},
  {id:'d',extent:[514,513,520,520],status:'rejected',revision:5},
  {id:'e',extent:[515,517,520,521],status:'superseded',revision:1},
  {id:'f',extent:[563,564,575,576],status:'accepted',revision:0},
];
assert.equal(core.idForExtent([500,500,510,510],50),'E10_N10');
assert.equal(core.idForExtent([550,550,550,550],50),'E11_N11');
assert.equal(core.idForExtent([-25,-25,-1,-1],25),'E-1_N-1');
assert.equal(core.idForExtent([NaN,0,1,1],50),null);
assert.equal(core.idForExtent([10,10,5,4],50),null);
assert.equal(core.validSize(999),50);
let report=core.group(cells,50);
assert.equal(report.invalid,0);
assert.equal(report.sectors.length,2);
assert.equal(report.counts.total,6);
assert.equal(report.counts.active,4,'rechazadas y archivadas no son activas');
assert.equal(report.counts.pending,1);
assert.equal(report.counts.split,1);
assert.equal(report.counts.unresolved,2);
assert.equal(report.counts.versionedActive,2,'solo revisiones activas registradas');
assert.equal(report.counts.acceptedHistorical,1,'accepted histórico NO es dictamen científico');
const a=report.byId.get('E10_N10');
assert.equal(a.counts.total,4);
assert.equal(a.counts.active,2);
assert.equal(a.counts.pending,1);
const b=report.byId.get('E11_N11');
assert.equal(b.counts.total,2);
const csv=core.csv(report,{analysisUuid:'=HYPERLINK("evil")',crs:'EPSG:32614'});
assert.ok(csv.startsWith('\ufeff'));
assert.ok(csv.includes("'=HYPERLINK"),'CSV debe neutralizar fórmulas de hoja de cálculo');
assert.ok(csv.includes('NO valida geometría'));
assert.equal(csv.match(/\r\n/g).length,4);
report=core.group([...cells,cells[0],{id:'x',extent:[NaN,0,1,1],status:'pending'}],25);
assert.equal(report.counts.total,6,'duplicados e inválidos no se contabilizan dos veces');
assert.equal(report.invalid,2);
assert.ok(report.sectors.length>=2);
console.log('OK: cuadrícula métrica, agrupación única, estados, exclusiones, CSV seguro, tamaños');
