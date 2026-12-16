(()=>{'use strict';
const $=id=>document.getElementById('sv4-'+id), root=document.getElementById('sv4');
if(!root)return;
const base=root.dataset.base.replace(/\/$/,'');const csrf=document.querySelector('meta[name="csrf-token"]').content;
const done=new Set(['REVIEW_READY','REVIEW_READY_DEGRADED']), stop=new Set([...done,'FAILED','PUBLISH_FAILED','INTERRUPTED','SOURCE_MISMATCH','LOCAL_CREATED','SUBMISSION_UNCERTAIN']);
let current=null,timer=null,generation=0,reviewGeneration=0,reviewId=null,map=null,raster=null,referenceLayers=[],referenceUrls=[],layers={},loaded=new Set();
const files=['candidate_catalog.geojson','default_review.geojson','advanced_review.geojson'];
const colors=['#f0b640','#21d1ba','#a78bfa'], fills=['rgba(240,182,64,.09)','rgba(33,209,186,.14)','rgba(167,139,250,.20)'];
const labels={LOCAL_CREATED:'Solicitud guardada',SUBMISSION_UNCERTAIN:'Envío sin confirmar',QUEUED:'En cola',REGISTERING:'Validando ortomosaico',SUBMITTING:'Enviando al motor',PROCESSING:'Procesando',PUBLISHING:'Publicando evidencias',REVIEW_READY:'Revisión disponible',REVIEW_READY_DEGRADED:'Revisión disponible con limitaciones',FAILED:'Fallo de integración',PUBLISH_FAILED:'Fallo de publicación',INTERRUPTED:'Interrumpido',SOURCE_MISMATCH:'Origen no coincide'};
async function req(path,body){const opt={credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json','X-CSRF-TOKEN':csrf}};if(body!==undefined){opt.method='POST';opt.headers['Content-Type']='application/json';opt.body=JSON.stringify(body);}const res=await fetch(base+path,opt);let data;try{data=await res.json();}catch{throw Error('Respuesta no JSON; verifica sesión y rutas.');}if(!res.ok){const err=Error(data.message||'HTTP '+res.status);err.data=data;throw err;}return data;}
function msg(t){$('message').textContent=t||'';}
function clearBackground(){if(map){for(const l of referenceLayers)map.removeLayer(l);if(raster)map.removeLayer(raster);}referenceLayers=[];for(const u of referenceUrls)URL.revokeObjectURL(u);referenceUrls=[];raster=null;}
function clearReview(){reviewGeneration++;reviewId=null;loaded.clear();if(map){clearBackground();files.forEach(f=>layers[f].getSource().clear());}$('downloads').replaceChildren();$('properties').replaceChildren();$('selection').textContent='Selecciona una geometría.';$('raster').textContent='Fondo no asociado';$('map-status').textContent='Esperando resultados de la ejecución seleccionada.';['a','b','c'].forEach(k=>$('count-'+k).textContent='—');$('models').textContent='Validación de campo pendiente.';}
function selectRun(id){clearTimeout(timer);clearReview();current=id;generation++;$('id').textContent=id;$('refresh').disabled=false;$('retry').hidden=true;return generation;}
function render(d){$('state').textContent=labels[d.state]||d.state;$('stage').textContent=(d.mosaic_name?d.mosaic_name+' · ':'')+(d.stage||'');$('id').textContent=d.request_id||'Referencia';$('retry').hidden=!['LOCAL_CREATED','SUBMISSION_UNCERTAIN'].includes(d.state);let stages=['LOCAL_CREATED','QUEUED','REGISTERING','SUBMITTING','PROCESSING','PUBLISHING','REVIEW_READY'];let ix=stages.indexOf(d.state);$('track').style.width=(done.has(d.state)?100:ix<0?0:Math.round(ix/6*100))+'%';msg(d.message||d.error_code||'');}
async function poll(g=generation){if(!current||g!==generation)return;clearTimeout(timer);const id=current;try{const d=await req('/runs/'+id);if(g!==generation)return;render(d);if(done.has(d.state)){if(reviewId!==id)await openReview(id);return;}if(!stop.has(d.state))timer=setTimeout(()=>poll(g),4500);}catch(e){if(g!==generation)return;msg(e.message);if(e.data&&e.data.state&&!stop.has(e.data.state))timer=setTimeout(()=>poll(g),10000);}}
async function submit(g){const id=current;try{const d=await req('/runs/'+id+'/submit',{});if(g!==generation)return;render(d);await poll(g);}catch(e){if(g===generation)msg(e.message);}}
$('health').onclick=async()=>{const b=$('health');b.disabled=true;try{const h=await req('/health');$('online').textContent='V4 conectado · '+h.release_id;$('online').dataset.ok='true';}catch(e){$('online').textContent='No disponible';$('online').dataset.ok='false';msg(e.message);}finally{b.disabled=false;}};
$('form').onsubmit=async e=>{e.preventDefault();const b=$('start');b.disabled=true;try{const d=await req('/runs',{mosaic_uuid:$('mosaic').value,max_sam_contexts:Number($('sam').value),enable_dino:$('dino').checked});const g=selectRun(d.request_id);let o=Array.from($('history').options).find(x=>x.value===d.request_id);if(!o){o=new Option((d.mosaic_name||'Mosaico')+' · '+d.request_id.slice(0,8),d.request_id);$('history').add(o,1);}$('history').value=d.request_id;render(d);if(d.state==='LOCAL_CREATED')await submit(g);else await poll(g);}catch(e){msg(e.message);}finally{b.disabled=false;}};
$('resume').onclick=()=>{const id=$('history').value;if(id)poll(selectRun(id));};$('refresh').onclick=()=>poll();$('retry').onclick=async()=>{const b=$('retry');b.disabled=true;try{await submit(generation);}finally{b.disabled=false;}};
$('reference').onclick=()=>{clearTimeout(timer);generation++;current=null;$('refresh').disabled=true;$('retry').hidden=true;$('state').textContent='Referencia de desarrollo';$('stage').textContent='Evidencia histórica · sin nuevas inferencias';$('id').textContent='Referencia congelada';$('track').style.width='100%';msg('');openReview('reference');};
function initMap(){if(map)return true;if(!window.ol){$('map-status').textContent='No se encontró la biblioteca OpenLayers existente. Puedes descargar las evidencias.';return false;}const ol=window.ol;files.forEach((f,i)=>{layers[f]=new ol.layer.Vector({source:new ol.source.Vector(),style:new ol.style.Style({stroke:new ol.style.Stroke({color:colors[i],width:1.8}),fill:new ol.style.Fill({color:fills[i]})})});});map=new ol.Map({target:$('map'),layers:files.map(f=>layers[f]),view:new ol.View({center:[0,0],zoom:2,maxZoom:28})});map.on('singleclick',e=>{const feature=map.forEachFeatureAtPixel(e.pixel,x=>x,{hitTolerance:4});$('properties').replaceChildren();$('selection').textContent=feature?'Geometría seleccionada':'Selecciona una geometría.';if(!feature)return;const p=feature.getProperties();const keys=['candidate_id','parent_id','group_id','review_state','kind','source','area_m2','diameter_equivalent_m','raw_detector_score','sam_predicted_iou','mean_probability','polygon_parts','geometry_approved'];for(const k of keys){if(p[k]===undefined||p[k]===null)continue;const dt=document.createElement('dt'),dd=document.createElement('dd');dt.textContent=k;dd.textContent=typeof p[k]==='number'?Number(p[k].toFixed(5)).toString():String(p[k]);$('properties').append(dt,dd);}});return true;}
function fit(){if(!map)return;let extent=window.ol.extent.createEmpty();for(const f of files){if(layers[f].getVisible()&&layers[f].getSource().getFeatures().length)window.ol.extent.extend(extent,layers[f].getSource().getExtent());}if(!window.ol.extent.isEmpty(extent))map.getView().fit(extent,{padding:[45,45,45,45],maxZoom:25,duration:250});}
async function loadLayer(f,g){if(!map||g!==reviewGeneration||loaded.has(f)||!reviewId)return;const id=reviewId;const data=await req('/review/'+id+'/artifact/'+f);if(g!==reviewGeneration)return;if(data.type!=='FeatureCollection'||!Array.isArray(data.features))throw Error('GeoJSON no válido.');const features=new window.ol.format.GeoJSON().readFeatures(data,{dataProjection:'EPSG:4326',featureProjection:map.getView().getProjection()});layers[f].getSource().clear();layers[f].getSource().addFeatures(features);loaded.add(f);}
async function openReview(id){const g=++reviewGeneration;reviewId=id;loaded.clear();$('map-status').textContent='Verificando manifiesto…';$('downloads').replaceChildren();$('properties').replaceChildren();$('selection').textContent='Selecciona una geometría.';['a','b','c'].forEach(k=>$('count-'+k).textContent='—');$('models').textContent='Validación de campo pendiente.';$('raster').textContent='Fondo no asociado';const ok=initMap();if(ok){clearBackground();files.forEach(f=>layers[f].getSource().clear());}try{const m=await req('/review/'+id+'/manifest');if(g!==reviewGeneration)return;const a=new Map(m.artifacts.map(x=>[x.name,x]));files.forEach((f,i)=>$('count-'+['a','b','c'][i]).textContent=a.get(f).feature_count);$('models').textContent='SAM: '+(m.model_status?.sam_status||'—')+' · DINO: '+(m.model_status?.dino_status||'—')+' · Sin calibración de confianza.';for(const x of m.artifacts){const link=document.createElement('a');link.href=base+'/review/'+id+'/artifact/'+x.name;link.download=x.name;link.textContent=x.name; $('downloads').append(link);}if(!ok)return;for(const c of root.querySelectorAll('[data-layer]')){const f=c.dataset.layer;layers[f].setVisible(c.checked);if(c.checked)await loadLayer(f,g);}if(g!==reviewGeneration)return;fit();$('map-status').textContent='Manifiesto y capas visibles verificados. Las demás capas se descargan al activarlas.';if(id==='reference'){await loadReferenceBackground(g);}else if(window.ol.source.GeoTIFF&&window.ol.layer.WebGLTile){try{const c=await req('/review/'+id+'/cog');if(g!==reviewGeneration)return;if(c.available){const src=new window.ol.source.GeoTIFF({sources:[{url:c.url}],convertToRGB:true});raster=new window.ol.layer.WebGLTile({source:src});map.getLayers().insertAt(0,raster);$('raster').textContent='COG solicitado · verificar carga';src.on('change',()=>{if(g!==reviewGeneration)return;const st=src.getState();if(st==='ready')$('raster').textContent='COG disponible';if(st==='error')$('raster').textContent='COG no pudo cargarse';});}}catch{$('raster').textContent='COG no disponible';}}}catch(e){if(g===reviewGeneration){$('map-status').textContent=e.message;reviewId=null;}}}
// Transport as JSON, then verify the exact PNG bytes before decoding.
async function verifiedBackground(t){
    if(!/^window-0[1-8]\.png$/.test(t.name)||!Number.isSafeInteger(t.bytes)||t.bytes<1||t.bytes>8*1024*1024||!/^([a-f0-9]{64})$/.test(t.sha256))throw Error('Metadatos de imagen inválidos');
    const endpoint=new URL(base+'/reference-background',location.href);
    endpoint.searchParams.set('tile',t.name);endpoint.searchParams.set('format','base64');
    if(endpoint.origin!==location.origin)throw Error('Ruta de imagen fuera del origen');
    const ctl=new AbortController(), timeout=setTimeout(()=>ctl.abort(),60000);
    try{
        const res=await fetch(endpoint.href,{credentials:'same-origin',cache:'no-store',redirect:'error',headers:{Accept:'application/json'},signal:ctl.signal});
        const type=(res.headers.get('Content-Type')||'').split(';')[0].trim().toLowerCase();
        if(!res.ok){let code='';if(type==='application/json'){try{code=(await res.json()).code||'';}catch{}}throw Error('HTTP '+res.status+(code?' · '+code:''));}
        if(type!=='application/json')throw Error('Se esperaba JSON; recibido '+(type||'sin Content-Type'));
        let d;try{d=await res.json();}catch{throw Error('Respuesta JSON de imagen inválida');}
        if(d.schema!=='SIGMAD_V4_PNG_BASE64_1'||d.name!==t.name||d.encoding!=='base64'||d.mime!=='image/png'||d.bytes!==t.bytes||d.sha256!==t.sha256||d.width!==t.width||d.height!==t.height)throw Error('Metadatos de respuesta no coinciden con manifiesto');
        const expectedLength=4*Math.ceil(t.bytes/3);
        if(typeof d.data!=='string'||d.data.length!==expectedLength)throw Error('Longitud Base64: esperada '+expectedLength+', recibida '+(typeof d.data==='string'?d.data.length:'inválida'));
        let decoded;try{decoded=atob(d.data);}catch{throw Error('Base64 inválido');}
        if(decoded.length!==t.bytes)throw Error('Bytes PNG: esperados '+t.bytes+', recibidos '+decoded.length);
        const raw=Uint8Array.from(decoded,c=>c.charCodeAt(0));
        if(raw.length<8||![137,80,78,71,13,10,26,10].every((v,i)=>raw[i]===v))throw Error('Firma PNG inválida');
        if(!globalThis.crypto?.subtle)throw Error('Se requiere HTTPS con Web Crypto para verificar la imagen');
        const hash=Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',raw)),v=>v.toString(16).padStart(2,'0')).join('');
        if(hash!==t.sha256)throw Error('SHA-256 incorrecto después de decodificar');
        return {url:URL.createObjectURL(new Blob([raw],{type:'image/png'})),dataUrl:'data:image/png;base64,'+d.data};
    }catch(e){if(e.name==='AbortError')throw Error('Tiempo de descarga agotado');throw e;}finally{clearTimeout(timeout);}
}
function checkImage(url,t){return new Promise((resolve,reject)=>{const img=new Image();let timer=setTimeout(()=>finish(false,'Tiempo de decodificación agotado'),15000);function finish(ok,reason){clearTimeout(timer);img.onload=img.onerror=null;ok?resolve():reject(Error(reason));}img.onload=()=>finish(img.naturalWidth===t.width&&img.naturalHeight===t.height,'Dimensiones PNG incorrectas');img.onerror=()=>finish(false,'El navegador no pudo decodificar la imagen');img.src=url;});}
async function loadReferenceBackground(g){
    try{
        $('raster').textContent='Verificando ortomosaico de referencia…';
        const m=await req('/reference-background');if(g!==reviewGeneration)return;
        if(!m.available){$('raster').textContent=m.message||'Fondo pendiente';return;}
        if(m.delivery!=='manifest-json-base64-v5')throw Error('Controlador anterior activo. Actualiza el controlador V5 y verifica OPcache.');
        if(m.crs!=='EPSG:3857'||m.scope!=='DEVELOPMENT_WINDOWS_ONLY'||!Array.isArray(m.tiles)||m.tiles.length!==8)throw Error('Fondo incompatible');
        if(!window.ol.source.ImageStatic||!window.ol.layer.Image)throw Error('OpenLayers sin soporte de imagen estática');
        let ok=0;const errors=new Map(),total=m.tiles.length;
        const update=()=>{if(g!==reviewGeneration)return;const fail=errors.size;$('raster').textContent=fail?'Fondo · '+ok+'/'+total+' · '+fail+' error(es)':ok===total?'Ortomosaico · 8 ventanas verificadas':'Verificando fondo · '+ok+'/'+total;$('map-status').textContent=fail?Array.from(errors,([n,e])=>n+': '+e).join(' | '):ok===total?'Imágenes de desarrollo verificadas. Las zonas no procesadas permanecen vacías.':'Verificando imágenes del ortomosaico…';};
        // Sequential reads avoid saturating shared hosting and keep peak memory bounded.
        for(const t of m.tiles){
            if(g!==reviewGeneration)return;let u=null;
            try{
                const v=await verifiedBackground(t);u=v.url;
                if(g!==reviewGeneration){URL.revokeObjectURL(u);return;}
                let imageUrl=u;
                try{await checkImage(u,t);}catch(e){ // Use the same verified bytes, never the unverified binary HTTP response.
                    try{await checkImage(v.dataUrl,t);}catch{throw Error("PNG verificado pero no decodificado; comprueba CSP img-src para blob: o data: y la consola");}
                    URL.revokeObjectURL(u);u=null;imageUrl=v.dataUrl;
                }
                if(g!==reviewGeneration){if(u)URL.revokeObjectURL(u);return;}
                const src=new window.ol.source.ImageStatic({url:imageUrl,projection:m.crs,imageExtent:t.extent,interpolate:false});
                const l=new window.ol.layer.Image({source:src});
                if(u){referenceUrls.push(u);u=null;}
                src.on('imageloaderror',()=>{if(g!==reviewGeneration||errors.has(t.name))return;ok--;errors.set(t.name,'OpenLayers no pudo dibujar la imagen verificada');update();});
                referenceLayers.push(l);ok++;map.getLayers().insertAt(0,l);
            }catch(e){if(u)URL.revokeObjectURL(u);if(g!==reviewGeneration)return;errors.set(t.name,e.message);console.warn('[SIGMAD background]',t.name,e.message);}
            update();
        }
        if(g===reviewGeneration){map.updateSize();map.render();update();}
    }catch(e){if(g===reviewGeneration){$('raster').textContent='Fondo: '+e.message;$('map-status').textContent=e.message;}}
}
for(const c of root.querySelectorAll('[data-layer]'))c.onchange=async()=>{if(!map)return;const f=c.dataset.layer;layers[f].setVisible(c.checked);if(c.checked&&reviewId){try{await loadLayer(f,reviewGeneration);fit();}catch(e){$('map-status').textContent=e.message;}}};$('fit').onclick=fit;$('full').onclick=async()=>{try{if(document.fullscreenElement)await document.exitFullscreen();else await root.querySelector('.sv4-explorer').requestFullscreen();}catch(e){$('map-status').textContent='Pantalla completa no disponible.';}};document.addEventListener('fullscreenchange',()=>{if(map)setTimeout(()=>{map.updateSize();fit();},100);});
})();
