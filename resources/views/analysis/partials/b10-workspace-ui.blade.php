    // R103: presentation only. Existing layer, zone and statistics controls remain authoritative.
    (() => {
        const $=id=>document.getElementById(id);
        const toggle=$('b103-layers-toggle'), body=$('b103-layer-body'), summary=$('b103-layer-summary');
        const quickStats=$('b103-stats'), quickCancel=$('b103-cancel-draw'), wide=$('b103-inspector-wide');
        if(!toggle||!body||!summary)return;
        function fitPanel(){
            if(body.hidden)return;
            const pane=toggle.closest('.map-pane');if(!pane)return;
            const bounds=pane.getBoundingClientRect(), parent=body.parentElement.getBoundingClientRect();
            const width=Math.max(1,Math.min(330,bounds.width-24));
            body.style.width=width+'px';
            body.style.left=Math.min(0,bounds.right-12-parent.left-width)+'px';
            body.style.maxHeight=Math.max(60,Math.min(460,bounds.bottom-48-body.getBoundingClientRect().top))+'px';
        }
        function setOpen(open,focus=false){
            const restore=focus || (!open && body.contains(document.activeElement));
            body.hidden=!open;toggle.setAttribute('aria-expanded',String(open));if(open)fitPanel();
            if(restore)toggle.focus({preventScroll:true});
        }
        function sync(){
            const label=b10Select?.selectedOptions[0]?.textContent?.trim()||'Segmentación original';
            const tags=[];
            if(b10Mode!=='original')tags.push(b10Model.scenario?'Escenario hipotético':'Modo estricto');
            if(b10Drawing)tags.push('Dibujo: doble clic para cerrar');else if(b10Zone)tags.push('Zona activa');
            if(b10DashClass)tags.push('Clase activa');
            summary.textContent=[label,...tags].join(' · ');
            if(quickCancel)quickCancel.hidden=!b10Drawing;
        }
        toggle.addEventListener('click',()=>setOpen(body.hidden));
        document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!body.hidden)setOpen(false);});
        document.addEventListener('pointerdown',e=>{if(!body.hidden&&!toggle.closest('.b103-layers').contains(e.target))setOpen(false);});
        $('b10d-open')?.addEventListener('click',()=>{
            if(window.innerWidth>=1280 && els.workspace.classList.contains('inspector-collapsed')){els.collapseInspector?.click();$('b10d-panel')?.scrollIntoView({block:'nearest',inline:'nearest'});}
        });
        // Closing the panel does not reset any active selection or layer.
        quickStats?.addEventListener('click',()=>{
            if(window.innerWidth>=1280 && els.workspace.classList.contains('inspector-collapsed'))els.collapseInspector?.click();
            $('b10d-open')?.click();setOpen(false);
        });
        quickCancel?.addEventListener('click',()=>{$('b10z-cancel')?.click();toggle.focus({preventScroll:true});sync();});
        $('b10z-start')?.addEventListener('click',()=>{if(b10Drawing)setOpen(false);sync();});
        b10Select?.addEventListener('change',sync);
        // Also reflects changes from histogram selections, reset, drawend and asynchronous loading.
        if(window.MutationObserver){
            const observer=new MutationObserver(sync);
            for(const id of ['b10-legend','b10z-status','b10d-status']){
                const node=$(id);if(node)observer.observe(node,{childList:true,subtree:true,characterData:true});
            }
        }
        wide?.addEventListener('click',()=>{
            const active=els.workspace.classList.toggle('b103-wide-inspector');
            wide.setAttribute('aria-pressed',String(active));wide.textContent=active?'Reducir':'Ampliar';
            updateMapViewport();
        });
        if(window.ResizeObserver){const pane=toggle.closest('.map-pane');if(pane)new ResizeObserver(fitPanel).observe(pane);}
        window.addEventListener('resize',fitPanel);
        setOpen(false);sync();
    })();
