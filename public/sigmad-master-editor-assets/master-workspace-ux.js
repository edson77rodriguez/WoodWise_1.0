/* SIGMAD V0.12.8.3 · Notificaciones no bloqueantes y confirmaciones internas.
 * El dialogo se encuentra DENTRO de #me-app: funciona con Fullscreen API.
 * No modifica estados, geometrías ni datos; todas las operaciones requieren backend.
 */
(() => {
  'use strict';
  const app=document.getElementById('me-app');
  if(!app)return;
  const tray=document.createElement('div');
  tray.id='me-ux-toasts';
  tray.className='me-ux-toasts';
  tray.setAttribute('aria-label','Notificaciones SIGMAD');
  app.appendChild(tray);
  const dialog=document.createElement('dialog');
  dialog.id='me-ux-confirm';
  dialog.className='me-ux-confirm';
  dialog.setAttribute('aria-labelledby','me-ux-confirm-title');
  dialog.setAttribute('aria-describedby','me-ux-confirm-description');
  dialog.innerHTML=`<div class="me-ux-confirm-head"><span class="me-ux-confirm-icon" aria-hidden="true">?</span><div><span class="me-ux-eyebrow">SIGMAD / CONFIRMACIÓN</span><h2 id="me-ux-confirm-title">Confirmar operación</h2></div></div>
  <p id="me-ux-confirm-description"></p>
  <div class="me-ux-confirm-actions"><button type="button" id="me-ux-cancel">Cancelar</button><button type="button" id="me-ux-accept">Continuar</button></div>`;
  app.appendChild(dialog);
  const title=dialog.querySelector('#me-ux-confirm-title');
  const desc=dialog.querySelector('#me-ux-confirm-description');
  const accept=dialog.querySelector('#me-ux-accept');
  const cancel=dialog.querySelector('#me-ux-cancel');
  let pending=null;

  function notify(message,kind='info',duration){
    const type=['error','warning','success','info'].includes(kind)?kind:'info';
    const item=document.createElement('div');
    item.className='me-ux-toast me-ux-toast-'+type;
    item.setAttribute('role',type==='error'?'alert':'status');
    const symbol=document.createElement('span');symbol.className='me-ux-toast-symbol';
    symbol.textContent={error:'!',warning:'!',success:'✓',info:'i'}[type];
    const text=document.createElement('p');text.textContent=String(message??'').slice(0,1400);
    const close=document.createElement('button');close.type='button';close.textContent='×';
    close.setAttribute('aria-label','Cerrar notificación');
    const clear=()=>{if(item.isConnected)item.remove();};
    close.addEventListener('click',clear);
    item.append(symbol,text,close);tray.prepend(item);
    while(tray.children.length>3)tray.lastElementChild.remove();
    const ms=duration===undefined?(type==='error'?12000:6500):duration;
    if(ms>0)setTimeout(clear,ms);
    return clear;
  }
  function finish(accepted){
    if(!pending)return;
    const current=pending;pending=null;
    if(dialog.open){
      if(typeof dialog.close==='function')dialog.close();
      else dialog.removeAttribute('open');
    }
    if(current.focus?.isConnected){try{current.focus.focus({preventScroll:true});}catch{}}
    current.resolve(!!accepted);
  }
  function confirm(message,opts={}){
    if(pending){notify('Cierra primero la confirmación abierta.','warning');return Promise.resolve(false);}
    title.textContent=String(opts.title||'Confirmar operación');
    desc.textContent=String(message||'');
    accept.textContent=String(opts.confirmText||'Continuar');
    accept.classList.toggle('me-ux-danger',opts.danger===true);
    cancel.textContent=String(opts.cancelText||'Cancelar');
    return new Promise(resolve=>{
      pending={resolve,focus:document.activeElement};
      try{
        if(typeof dialog.showModal==='function')dialog.showModal();
        else {dialog.classList.add('me-ux-fallback');dialog.setAttribute('open','');}
        cancel.focus({preventScroll:true});
      }catch(error){
        pending=null;resolve(false);
        notify('No se pudo abrir la confirmación interna: '+error.message,'error');
      }
    });
  }
  cancel.addEventListener('click',()=>finish(false));
  accept.addEventListener('click',()=>finish(true));
  dialog.addEventListener('cancel',event=>{event.preventDefault();finish(false);});
  dialog.addEventListener('click',event=>{if(event.target===dialog)finish(false);});
  window.SIGMAD_MASTER_UX=Object.freeze({notify,confirm});
})();
