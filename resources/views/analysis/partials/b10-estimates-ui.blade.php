    // R104 — reuse existing inspector, authenticated POST forms and queue.
    (()=>{
        const panel=els.inspectorEstimates;
        if(!panel)return;
        function openTab(tab){
            if(window.innerWidth<=1279)openDrawer(els.rightPanel);
            else if(els.workspace.classList.contains('inspector-collapsed'))els.collapseInspector?.click();
            activateInspectorTab(tab);
        }
        document.getElementById('b104-estimate-open')?.addEventListener('click',()=>openTab('estimates'));
        document.querySelectorAll('[data-b104-open]').forEach(button=>button.addEventListener('click',()=>openTab('estimates')));
        panel.querySelectorAll('[data-b104-analysis]').forEach(button=>button.addEventListener('click',()=>openTab('analysis')));
        document.getElementById('b104-refresh')?.addEventListener('click',()=>{
            window.history.replaceState(null,'','#estimaciones');
            window.location.reload();
        });
        const refresh=window.location.hash==='#estimaciones';
        if(refresh)window.history.replaceState(null,'',window.location.pathname+window.location.search);
        if(refresh||panel.dataset.openOnLoad==='1')openTab('estimates');
    })();
