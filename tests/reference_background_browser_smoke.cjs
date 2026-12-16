// Tests the actual frontend transport function using Node's web APIs and synthetic PNG bytes.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const {webcrypto,createHash}=require('node:crypto');
const s=fs.readFileSync(path.join(__dirname,'../public/sigmad-v4-assets/studio.js'),'utf8');
const source=s.slice(s.indexOf('async function verifiedBackground('),s.indexOf('function checkImage('));
const png=Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAIAAAADCAYAAAC56t6BAAAAFklEQVR4nGOUS9H4z8DAwMDEAAVwBgAn5QGvNiCZigAAAABJRU5ErkJggg==','base64');
const t={name:'window-01.png',bytes:png.length,sha256:createHash('sha256').update(png).digest('hex'),width:2,height:3};
const payload={...t,schema:'SIGMAD_V4_PNG_BASE64_1',encoding:'base64',mime:'image/png',data:png.toString('base64')};
let body=payload, status=200, type='application/json';
const ctx={URL,Blob,Uint8Array,AbortController,setTimeout,clearTimeout,atob,crypto:webcrypto,base:'https://woodwise.example/analisis-uav/sigmad-v4',location:{href:'https://woodwise.example/analisis-uav/sigmad-v4',origin:'https://woodwise.example'},fetch:async (url,opt)=>{const u=new URL(url);assert.equal(u.searchParams.get('format'),'base64');assert.equal(u.searchParams.get('tile'),t.name);assert.equal(opt.credentials,'same-origin');return new Response(JSON.stringify(body),{status,headers:{'Content-Type':type}});}};
vm.createContext(ctx);vm.runInContext(source,ctx);
(async()=>{
 const result=await ctx.verifiedBackground(t);try{const blob=await fetch(result.url);assert.deepEqual(Buffer.from(await blob.arrayBuffer()),png);assert.equal(result.dataUrl,'data:image/png;base64,'+payload.data);}finally{URL.revokeObjectURL(result.url);}
 body={...payload,data:payload.data.slice(0,-4)};await assert.rejects(ctx.verifiedBackground(t),/Longitud Base64/);
 const altered=Buffer.from(png);altered[40]^=1;body={...payload,data:altered.toString('base64')};await assert.rejects(ctx.verifiedBackground(t),/SHA-256 incorrecto/);
 body={...payload,bytes:t.bytes+1};await assert.rejects(ctx.verifiedBackground(t),/Metadatos de respuesta/);
 body=payload;type='image/png';await assert.rejects(ctx.verifiedBackground(t),/Se esperaba JSON/);
 type='application/json';status=502;body={code:'SIZE_MISMATCH'};await assert.rejects(ctx.verifiedBackground(t),/HTTP 502 · SIZE_MISMATCH/);
 console.log('PASS: exact PNG reconstruction, truncated and altered data, incorrect metadata, MIME and HTTP diagnostics');
})().catch(e=>{console.error(e);process.exitCode=1;});
