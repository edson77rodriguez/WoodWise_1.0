    // Loaded after the existing map, GPS and inspector are initialized.
    const b10ZoneStart=document.getElementById('b10z-start'),b10ZoneCancel=document.getElementById('b10z-cancel'),b10ZoneClear=document.getElementById('b10z-clear');
    const b10ZoneStatus=document.getElementById('b10z-status');
    const b10ZoneSource=new ol.source.Vector();
    const b10ZoneStyle=new ol.style.Style({stroke:new ol.style.Stroke({color:'#00e5ff',width:2.5,lineDash:[8,4]}),fill:new ol.style.Fill({color:'rgba(0,180,210,0.07)'})});
    const b10ZoneLayer=new ol.layer.Vector({source:b10ZoneSource,style:b10ZoneStyle,zIndex:9});
    let b10Draw=null, b10SelectWasActive=true;
    if(b10ZoneStart && utmMatch){
        map.addLayer(b10ZoneLayer);
        b10Draw=new ol.interaction.Draw({type:'Polygon',maxPoints:256,stopClick:true,style:b10ZoneStyle});
        b10Draw.setActive(false);map.addInteraction(b10Draw);
        b10Draw.on('drawend',e=>{
            const g=e.feature.getGeometry(), zone=B10Zone.validate(g.getCoordinates()[0]);
            b10StopDrawing(false);
            if(!zone){b10RenderZone('Polígono no válido. Evita cruzar los bordes o repetir vértices.');return;}
            b10Zone=zone;b10ZoneMembers=B10Zone.select(zone,allFeatures);
            b10ZoneSource.clear();b10ZoneSource.addFeature(new ol.Feature(g.clone()));
            applyFilters();
        });
        b10ZoneStart.addEventListener('click',()=>{
            if(b10Drawing||!allFeatures.length)return;
            b10Drawing=true;b10SelectWasActive=selectInteraction.getActive();selectInteraction.setActive(false);
            if(gpsFollow){gpsFollow=false;gpsUpdateButtons();}
            els.tooltip.classList.remove('active');map.getTargetElement().style.cursor='crosshair';
            b10Draw.setActive(true);b10RenderZone();
        });
        b10ZoneCancel.addEventListener('click',()=>{b10StopDrawing();b10RenderZone();});
        b10ZoneClear.addEventListener('click',()=>{b10ResetZone();applyFilters();});
        document.addEventListener('keydown',e=>{if(e.key==='Escape'&&b10Drawing){b10StopDrawing();b10RenderZone();}});
    }
    function b10StopDrawing(abort=true){
        if(!b10Drawing)return;
        b10Drawing=false;
        if(abort)b10Draw.abortDrawing();
        b10Draw.setActive(false);selectInteraction.setActive(b10SelectWasActive);
        map.getTargetElement().style.cursor='';
    }
    function b10ResetZone(){b10StopDrawing();b10Zone=null;b10ZoneMembers=null;b10ZoneSource.clear();}
    function b10RenderZone(message=''){
        if(!b10ZoneStart)return;
        b10ZoneStart.disabled=!b10Draw||!allFeatures.length||b10Drawing;
        b10ZoneCancel.hidden=!b10Drawing;b10ZoneClear.hidden=!b10Zone||b10Drawing;
        if(!b10Draw){b10ZoneStatus.textContent='Zona disponible únicamente en mapas UTM.';return;}
        b10ZoneStatus.textContent=message||(b10Drawing?'Marca los vértices; doble clic para cerrar. Esc cancela.':b10Zone?`${formatNumber(b10Zone.area,2)} m² dibujados · ${b10ZoneMembers.size} candidatos en zona (antes de otros filtros).`:'Dibuja una zona para filtrar copas por su punto interior representativo.');
    }
