/* SIGMAD V0.12.9 · funciones puras para borradores locales y verificación.
 * No envía información a servidores ni utiliza APIs de navegador.
 */
(function (root, factory) {
  const api=factory();
  if (typeof module==='object'&&module.exports)module.exports=api;
  else root.SigmadMasterSafetyCore=api;
})(typeof globalThis!=='undefined'?globalThis:this,function () {
  'use strict';
  const VERSION=1;
  const MAX_BYTES=1250000;
  function safeString(value){return typeof value==='string'?value:'';}
  function scope(config){
    if(!config||!config.analysisUuid||!config.baseSha||!config.userId)throw new Error('Falta contexto de usuario o análisis.');
    return 'sigmad129:'+config.analysisUuid+':'+config.baseSha.slice(0,16)+':'+config.userId+':';
  }
  function draftKey(config,id){return scope(config)+(safeString(id)||'__new__');}
  function checkDraft(d, config){
    if(!d||typeof d!=='object'||d.schema!==VERSION)return {ok:false,reason:'Esquema de respaldo incompatible'};
    if(d.analysisUuid!==config.analysisUuid||d.baseSha!==config.baseSha||d.userId!==String(config.userId))
      return {ok:false,reason:'El respaldo pertenece a otro usuario, análisis o capa base'};
    if(!d.isNew&&!d.annotationUuid)return {ok:false,reason:'Falta identidad de copa'};
    if(!Number.isInteger(d.expectedRevision)||d.expectedRevision<0)return {ok:false,reason:'Revisión inválida'};
    if(!d.fields||typeof d.fields!=='object'||typeof d.reason!=='string')return {ok:false,reason:'Formulario incompleto'};
    if(d.geometryChanged){
      const g=d.geometry;
      if(!g||!['Polygon','MultiPolygon'].includes(g.type)||!Array.isArray(g.coordinates))
        return {ok:false,reason:'Geometría de respaldo no compatible'};
    }
    return {ok:true,reason:''};
  }
  function revisionCheck(d,actual){
    const revision=Number(actual);
    if(!Number.isInteger(revision)||revision<0)return {ok:false,reason:'Revisión del servidor desconocida'};
    if(d.expectedRevision!==revision)return {ok:false,reason:'La copa cambió de versión: respaldo v'+d.expectedRevision+', servidor v'+revision};
    return {ok:true,reason:''};
  }
  function receiptMatches(receipt, state,config){
    return !!(receipt&&state&&state.exists===true&&
      receipt.annotation_uuid===state.annotation_uuid &&
      Number(receipt.revision_no)===Number(state.revision_no) &&
      receipt.feature_sha256 && state.feature_sha256===receipt.feature_sha256 &&
      state.base_sha256===config.baseSha);
  }
  function bytes(json){return typeof TextEncoder!=='undefined'?new TextEncoder().encode(json).length:encodeURIComponent(json).replace(/%[A-F0-9]{2}/g,'U').length;}
  return Object.freeze({VERSION,MAX_BYTES,scope,draftKey,checkDraft,revisionCheck,receiptMatches,bytes});
});
