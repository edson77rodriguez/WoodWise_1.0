from pathlib import Path
import re
r=Path(__file__).resolve().parents[2]
v=(r/'resources/views/campo/master-editor.blade.php').read_text()
c=(r/'app/Http/Controllers/SigmadMasterEditorController.php').read_text()
route=(r/'routes/sigmad_review_ia.php').read_text()
js=(r/'public/sigmad-master-editor-assets/master-field-dataset.js').read_text()
ids=re.findall(r'\bid="([^"]+)"',v)
assert len(ids)==len(set(ids)),[k for k in ids if ids.count(k)>1]
for id in re.findall(r"\$\('([^']+)'\)",js): assert id in ids,id
for k in ('fieldDatasetAuditUrl','fieldDatasetCsvUrl','fieldDatasetCandidatesUrl'):
 assert k in js and k in c,k
for key in ('SigmadMasterFieldDatasetController','campo.master.dataset.audit','campo.master.dataset.audit.csv','campo.master.dataset.candidates'):
 assert key in route,key
for asset in ['master-editor-studio.js','master-editor-zoom.css','master-brush.js','master-split.js','master-quality.js','master-geometry-review.js','master-field-dataset.js']:
 assert asset in v,asset
for link in ('sigmad:master:selection-changed','sigmad:master:brush-bridge','sigmad:master:feature-replaced'):
 assert link in js,link
print('OK V0.12.8: Blade/JS/Routes/Config, V0.12.7 y módulos previos conservados')
