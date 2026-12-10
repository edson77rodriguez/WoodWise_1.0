const assert=require('node:assert/strict');
const lib=require('../../public/sigmad-master-editor-assets/master-safety-core.js');
const cfg={analysisUuid:'c04eb1ca-15b2-45d0-a7ea-871344dd1c93',baseSha:'a'.repeat(64),userId:'42'};
const other={...cfg,userId:'43'};
assert.notEqual(lib.scope(cfg),lib.scope(other),'Storage separated by user');
assert.notEqual(lib.draftKey(cfg,'master:A'),lib.draftKey(cfg,'master:B'),'Storage separated by crown');
const draft={schema:1,analysisUuid:cfg.analysisUuid,baseSha:cfg.baseSha,userId:cfg.userId,isNew:false,annotationUuid:'master:A',expectedRevision:2,
  fields:{note:'Observación de campo'},reason:'Contorno ajustado',geometryChanged:true,
  geometry:{type:'Polygon',coordinates:[[[1,2],[3,2],[1,2]]]},updatedAt:1};
assert.equal(lib.checkDraft(draft,cfg).ok,true);
assert.equal(lib.checkDraft(draft,other).ok,false);
assert.equal(lib.revisionCheck(draft,2).ok,true);
assert.equal(lib.revisionCheck(draft,3).ok,false,'Blocks stale draft from replacing newer version');
assert.equal(lib.revisionCheck(draft,1).ok,false);
assert.equal(lib.checkDraft({...draft,geometry:{type:'Point',coordinates:[1,2]}},cfg).ok,false);
const receipt={annotation_uuid:'master:A',revision_no:3,feature_sha256:'4'.repeat(64)};
const server={...receipt,exists:true,base_sha256:cfg.baseSha};
assert.equal(lib.receiptMatches(receipt,server,cfg),true);
assert.equal(lib.receiptMatches(receipt,{...server,feature_sha256:'5'.repeat(64)},cfg),false);
assert.equal(lib.receiptMatches(receipt,{...server,revision_no:4},cfg),false);
assert.equal(lib.receiptMatches(receipt,{...server,base_sha256:'b'.repeat(64)},cfg),false);
assert.ok(lib.bytes(JSON.stringify({emoji:'🌲'}))>JSON.stringify({emoji:'🌲'}).length);
console.log('OK: 12 controles de protección local, concurrencia y huella remota');
