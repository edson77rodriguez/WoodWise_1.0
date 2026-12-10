"""Prueba real de interacción con Chromium; es opcional en Hostinger.
Requiere: pip install playwright y Chromium disponible.
"""
from pathlib import Path
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parents[2]
ASSETS=ROOT/'public/sigmad-master-editor-assets'
ids='me-sector-toggle me-sector-close me-sector-clear me-sector-next me-sector-export me-sector-grid me-sector-size me-sector-summary me-sector-focused me-sector-rows me-sector-page-info me-sector-more me-search me-status-filter me-species-filter'
parts=['<html><body><button id="me-sector-toggle" aria-expanded="false">Sectores</button>',
 '<section id="me-sector-panel" hidden>']
for id in ids.split():
 if id=='me-sector-toggle':continue
 if id=='me-sector-grid':parts.append(f'<input type="checkbox" id="{id}" checked>')
 elif id=='me-sector-size':parts.append(f'<select id="{id}"><option value="25">25</option><option value="50" selected>50</option><option value="100">100</option></select>')
 elif id in ('me-search',):parts.append(f'<input id="{id}">')
 elif id in ('me-status-filter','me-species-filter'):parts.append(f'<select id="{id}"><option value="all">Todos</option></select>')
 elif id in ('me-sector-rows','me-sector-summary','me-sector-focused','me-sector-page-info'):parts.append(f'<div id="{id}"></div>')
 else:parts.append(f'<button id="{id}">{id}</button>')
parts.append('</section></body></html>')
setup=r'''
window.SIGMAD_MASTER_EDITOR_CONFIG={analysisUuid:'test-v130'};
window.notifications=[];window.SIGMAD_MASTER_UX={notify:(text)=>window.notifications.push(text)};
class FakeSource {constructor(){this.items=[];}clear(){this.items=[];}addFeatures(features){this.items.push(...features);}}
class FakeLayer {constructor(config){this.config=config;this.visible=true;}setZIndex(){}setVisible(flag){this.visible=flag;}changed(){}}
class FakeFeature {constructor(props){this.props=props;}get(key){return this.props[key];}set(k,v){this.props[k]=v;}getGeometry(){return {getExtent:()=>this.props.extent};}}
window.ol={source:{Vector:FakeSource},layer:{Vector:FakeLayer},Feature:FakeFeature,
 geom:{Polygon:{fromExtent:x=>({extent:x})}},style:{Style:class{constructor(s){this.s=s;}},Stroke:class{constructor(s){this.s=s;}},Fill:class{constructor(s){this.s=s;}}}};
const data=[
 {annotation_uuid:'A',extent:[500,500,510,510],review_status:'pending',master_revision:0},
 {annotation_uuid:'B',extent:[511,511,520,520],review_status:'pending',master_revision:0},
 {annotation_uuid:'C',extent:[560,560,571,571],review_status:'split',master_revision:1},
 {annotation_uuid:'D',extent:[511,510,521,521],review_status:'rejected',master_revision:3},
 {annotation_uuid:'E',extent:[565,565,575,575],review_status:'edited',master_revision:2}];
window.features=data.map(d=>new FakeFeature(d));
window.fitCalls=[];window.renderCalls=0;window.selectionCalls=[];window.view={fit:(extent,settings)=>window.fitCalls.push(extent)};
const state={features:window.features,featureIndex:new Map(window.features.map(x=>[x.get('annotation_uuid'),x])),
 map:{addLayer(){},getView:()=>window.view,getSize:()=>[1100,700]},source:new FakeSource(),vector:{changed(){}},
 selected:null,dirty:false,busy:false,saveUncertain:false,sectorFilter:null,sectorSize:50,viewResolutions:[16,8,4,2,1],
 query:'',filterStatus:'all',filterSpecies:'all',crs:'EPSG:32614'};
window.fakeState=state;
window.SIGMAD_MASTER_BRUSH_BRIDGE={state,renderList(){window.renderCalls++;},
 switchMode(mode){state.mode=mode;}, selectFeature(f){state.selected=f;window.selectionCalls.push(f?.get('annotation_uuid')||null);}};
'''
with sync_playwright() as p:
    browser=p.chromium.launch(executable_path='/usr/bin/chromium',headless=True,args=['--no-sandbox'])
    page=browser.new_page(viewport={'width':1280,'height':850})
    page.set_content(''.join(parts))
    page.evaluate(setup)
    page.add_style_tag(path=str(ASSETS/'master-sectors.css'))
    page.add_script_tag(path=str(ASSETS/'master-sectors-core.js'))
    page.add_script_tag(path=str(ASSETS/'master-sectors.js'))
    page.click('#me-sector-toggle')
    assert page.locator('#me-sector-panel').is_visible()
    assert page.locator('#me-sector-rows button').count()==2
    assert '2 de 2' in page.locator('#me-sector-page-info').inner_text()
    page.locator('#me-sector-rows button').first.click()
    assert page.evaluate('window.fakeState.sectorFilter')=='E10_N10'
    assert page.evaluate('window.fitCalls.length')==1
    page.click('#me-sector-next')
    assert page.evaluate('window.fakeState.selected.get("annotation_uuid")')=='A'
    page.click('#me-sector-next')
    assert page.evaluate('window.fakeState.selected.get("annotation_uuid")')=='B','Siguiente pendiente debe avanzar, no repetir siempre la primera'
    page.evaluate('window.fakeState.dirty=true')
    page.click('#me-sector-clear')
    assert page.evaluate('window.fakeState.sectorFilter')=='E10_N10','No perder borrador al cambiar sector'
    page.evaluate('window.fakeState.dirty=false')
    page.click('#me-sector-clear')
    assert page.evaluate('window.fakeState.sectorFilter') is None
    page.select_option('#me-sector-size','25')
    assert page.evaluate('window.fakeState.sectorSize')==25
    page.click('#me-sector-close')
    assert not page.locator('#me-sector-panel').is_visible()
    assert page.locator('#me-sector-toggle').get_attribute('aria-expanded')=='false'
    browser.close()
print('OK navegador: sectores, zoom sectorial, pendientes sucesivas, protección de borradores y cierre')
