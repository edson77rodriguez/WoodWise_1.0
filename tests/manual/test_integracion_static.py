"""Pruebas estáticas de integración sin Laravel ni base de datos."""
from pathlib import Path
import re
r=Path(__file__).resolve().parents[2]
view=(r/'resources/views/campo/master-editor.blade.php').read_text()
controller=(r/'app/Http/Controllers/SigmadMasterEditorController.php').read_text()
router=(r/'routes/sigmad_review_ia.php').read_text()
js=(r/'public/sigmad-master-editor-assets/master-geometry-review.js').read_text()
editor=(r/'public/sigmad-master-editor-assets/master-editor.js').read_text()
ids=set(re.findall(r'\bid="([^"]+)"',view))
for target in re.findall(r"\$\('([^']+)'\)",js):
    assert target in ids,f'Falta ID de Blade: {target}'
for key in ('geometryReviewStatusUrl','geometryReviewDecisionUrl','geometryReviewCsvUrl','geometryReviewGeojsonUrl'):
    assert key in controller and key in js or key in ('geometryReviewCsvUrl','geometryReviewGeojsonUrl') and key in controller and key in js,key
for method in ('show','decide','exportCsv','exportGeojson'):
    assert "'"+method+"'" in router
for old in ('master-quality.js','master-split.js','master-brush.js','master-editor-studio.js','master-split-core.js'):
    assert old in view, f'Falta dependencia anterior: {old}'
for old in ('viewResolutions','me-zoom-detail','SIGMAD_MASTER_BRUSH_BRIDGE','applySplitResult','sigmad:workspace:resize'):
    assert old in editor,f'Se perdió función anterior: {old}'
for expected in ('sigmad:master:selection-changed','sigmad:master:feature-replaced'):
    assert expected in editor
print('OK integración V0.12.7: rutas, IDs, dependencias Studio/Zoom/Brush/Split/QA, eventos')
