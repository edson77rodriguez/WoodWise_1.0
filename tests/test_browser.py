"""Comprobación de interfaz con Chromium, sin Hostinger ni datos reales."""
from pathlib import Path
from playwright.sync_api import sync_playwright
DIR=Path(__file__).resolve().parents[1]
HTML='''
<!doctype html><html lang="es"><head></head><body>
<div id="me-app"><header class="me-topbar"><button id="me-layout-studio">Mapa grande</button></header>
<div class="me-overview"><div class="me-stat">A</div></div>
<div class="me-shell">
<aside class="me-sidebar"><button class="me-crown">copa1</button></aside>
<main class="me-center">
<div class="me-map-toolbar"><div class="me-toolbar-left"><button id="me-tool-inspect">Inspeccionar</button><button id="me-tool-brush-add">Pincel</button></div>
<div class="me-toolbar-right">
<button id="me-toggle-masks" aria-pressed="true">Máscaras</button><button id="me-toggle-labels" aria-pressed="false">IDs</button>
<button id="me-fit">Fit</button><button id="me-zoom-in">+</button><button id="me-zoom-out">-</button>
<button id="me-sector-toggle">Sectores</button><button id="me-qa-launch">QA</button>
</div></div>
<div id="me-map-wrap" class="me-map-wrap"><div id="me-map" style="height:600px;width:600px"></div></div>
</main>
<aside class="me-inspector"><div class="me-inspector-head">Inspector</div>
<div id="me-empty" hidden>VACÍO</div><div id="me-selected-panel">
<div class="me-selected-identity"><h3 id="me-selected-id">OBJ_001</h3></div>
<div class="me-metrics">Área 10</div>
<div class="me-form"><textarea id="me-form-reason"></textarea><button id="me-save">Guardar original</button></div>
<section id="me-fd-panel">Campo</section><section id="me-sd-panel">Matriz</section>
<div class="me-history-head">Historial de esta copa</div><div class="me-history">v1</div></div>
</aside></div><footer id="me-save-state">Sin cambios</footer>
<button id="me-safe-pill">verificado</button>
</div></body></html>'''
with sync_playwright() as p:
 browser=p.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox'])
 page=browser.new_page(viewport={'width':1400,'height':900})
 page.on('pageerror',lambda err: print('BROWSER ERROR:',err))
 page.on('console',lambda m: print('BROWSER CONSOLE:',m.type,m.text) if m.type=='error' else None)
 page.set_content(HTML)
 page.evaluate('''() => {
 window.SIGMAD_MASTER_EDITOR_CONFIG={analysisUuid:'test-0133'};
 window.counts={save:0,masks:0,zoom:0,sect:0};
 document.getElementById('me-save').onclick=()=>window.counts.save++;
 document.getElementById('me-toggle-masks').onclick=()=>window.counts.masks++;
 document.getElementById('me-zoom-in').onclick=()=>window.counts.zoom++;
 document.getElementById('me-sector-toggle').onclick=()=>window.counts.sect++;
 window.zoomChanges=[];
 const view={adjustZoom:(dz,anchor)=>window.zoomChanges.push([dz,anchor]),getZoom:()=>3,
  getResolution:()=>0.02,getCenter:()=>[380000,2120000],setCenter:c=>window.center=c};
 window.SIGMAD_MASTER_BRUSH_BRIDGE={state:{mode:'inspect',dirty:true,busy:false,saveUncertain:false,
  map:{getView:()=>view,getCoordinateFromPixel:p=>p}}};
 }''')
 page.add_style_tag(path=str(DIR/'public/sigmad-master-editor-assets/master-premium.css'))
 page.add_script_tag(path=str(DIR/'public/sigmad-master-editor-assets/master-premium.js'))
 print('PREMIUM DATA:',page.locator('#me-app').get_attribute('data-premium-version'))
 assert page.locator('#me-app').get_attribute('data-premium-version')=='0133'
 assert page.locator('#mp-save').is_visible()
 assert page.locator('#me-toggle-masks').is_hidden()
 page.locator('#mp-save').click()
 assert page.evaluate('window.counts.save')==1
 page.locator('#mp-menu-button').click()
 assert page.locator('#mp-menu').is_visible()
 page.locator('#mp-menu button[data-action="me-toggle-masks"]').click()
 assert page.evaluate('window.counts.masks')==1
 assert not page.locator('#mp-menu').is_visible()
 page.locator('.mp-tabs button[data-tab="science"]').click()
 assert page.locator('#me-fd-panel').is_visible()
 assert page.locator('#me-sd-panel').is_visible()
 assert page.locator('.me-form').is_hidden()
 page.locator('.mp-tabs button[data-tab="history"]').click()
 assert page.locator('.me-history').is_visible()
 assert page.locator('#me-sd-panel').is_hidden()
 page.locator('.mp-tabs button[data-tab="edit"]').click()
 assert page.locator('.me-form').is_visible()
 page.locator('#mp-zoom button').first.click()
 assert page.evaluate('window.counts.zoom')==1
 # Zoom especial mientras el pincel está activado, sin cambiar de herramienta.
 page.evaluate("window.SIGMAD_MASTER_BRUSH_BRIDGE.state.mode='brush-add'")
 page.locator('#me-map').hover()
 page.mouse.wheel(0,-140)
 assert page.evaluate('window.zoomChanges.length')>=1
 assert page.evaluate('window.SIGMAD_MASTER_BRUSH_BRIDGE.state.mode')=='brush-add'
 # En caso incierto no se pulsa guardar inadvertidamente.
 page.evaluate('''() => {window.SIGMAD_MASTER_BRUSH_BRIDGE.state.saveUncertain=true;
 document.getElementById('me-safe-pill').textContent='Sin verificar';}''')
 page.wait_for_timeout(50)
 assert page.locator('#mp-save').is_disabled()
 assert page.locator('#mp-save-status').inner_text()=='Verificar servidor'
 # Diagnóstico: recuperar botón original sin recargar la vista.
 page.locator('#mp-menu-button').click()
 page.get_by_text('Restaurar controles originales').click()
 assert page.locator('#me-toggle-masks').is_visible()
 browser.close()
print('PASS: premium UX navegador, pestañas, proxies, zoom con pincel, estado incierto, reversión UI')
