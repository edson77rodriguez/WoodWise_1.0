#!/usr/bin/env python3
"""Verificaciones offline de integración (no equivalen a prueba en Hostinger)."""
from pathlib import Path
import re
ROOT=Path(__file__).resolve().parents[2]
view=(ROOT/'resources/views/campo/master-editor.blade.php').read_text()
js=(ROOT/'public/sigmad-master-editor-assets/master-editor.js').read_text()
backend=(ROOT/'app/Http/Controllers/SigmadMasterEditorController.php').read_text()
routes=(ROOT/'routes/sigmad_review_ia.php').read_text()
assert "'rejectUrl' => route('campo.master.editor.reject'" in backend
assert "public function reject(Request $request" in backend
assert "'reject_crown'" in backend
assert 'lockForUpdate()' in backend
assert "'master_training_approved'] = false" in backend
assert 'where(\'annotation_uuid\', $id)' in backend
assert "->name('campo.master.editor.reject')" in routes
for ref in ['me-delete-crown','me-delete-quick','me-delete-dialog','me-delete-reason','me-show-rejected']:
    assert 'id="'+ref+'"' in view, ref
assert 'me-brush-reject"' not in view, 'old reject button still interactive'
assert "filterStatus==='rejected'" in js
assert 'new CustomEvent(\'sigmad:master:feature-replaced\'' in js
assert "api(cfg.rejectUrl" in js
assert 'response.feature' in js and 'reply.feature' in js
assert "master-editor.js') }}?v=0128fix1" in view
assert "master-delete.css') }}?v=0128fix1" in view
for required in ['master-brush.js','master-split.js','master-quality.js','master-geometry-review.js','master-field-dataset.js']:
    assert required in view, required
ids=re.findall(r'\bid="([^\"]+)"',view)
assert len(ids)==len(set(ids)), 'duplicated element ids'
print('OK: front-end buttons, routes, backend, historical modules and versioned cache references')
