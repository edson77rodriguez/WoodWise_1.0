from pathlib import Path
import re
p=Path(__file__).resolve().parents[2]
blade=(p/'resources/views/campo/master-editor.blade.php').read_text()
ctrl=(p/'app/Http/Controllers/SigmadMasterEditorController.php').read_text()
field=(p/'app/Http/Controllers/SigmadMasterFieldDatasetController.php').read_text()
routes=(p/'routes/sigmad_review_ia.php').read_text()
ui=(p/'public/sigmad-master-editor-assets/master-scientific-dataset.js').read_text()
assert blade.count('id="me-sd-panel"')==1
assert blade.count('master-sectors.js')==1
assert blade.count('master-scientific-dataset.js')==1
assert blade.count('master-safety.js')==1
assert blade.count('master-brush.js')==1
assert blade.count('id="me-safe-pill"')==1
assert 'me-tool-split' in blade and 'me-tool-brush-erase' in blade and 'me-zoom-detail' in blade
assert 'SIGMAD V0.13.1' in blade
assert 'scientificSnapshot' in field and 'DB::transaction' in field
for key in ['scientificDatasetAuditUrl','scientificDatasetCsvUrl','scientificDatasetManifestUrl']:
    assert key in ctrl and key in ui
for key in ['campo.master.scientific.audit','campo.master.scientific.csv','campo.master.scientific.manifest']:
    assert key in routes
for name in re.findall(r'id="(me-sd-[\w-]+)"',blade):
    assert name in ui or name=='me-sd-panel',name
assert 'Route::post' in routes # rutas preexistentes conservadas
for name in ['sigmad_master_v012','field_crown_links','sigmad_master_geometry_review_heads']:
    assert name in (field+ctrl),name
assert 'Route::get' in routes and 'scientific-dataset/matrix.csv' in routes
print('PASS: integración V0.13.1; preserva pincel, división, zoom, seguridad y sectores')
