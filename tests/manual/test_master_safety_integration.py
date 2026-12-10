from pathlib import Path
from zipfile import ZipFile
import re,sys
ROOT=Path(__file__).resolve().parents[2]
base=(ROOT/'public/sigmad-master-editor-assets/master-editor.js').read_text()
view=(ROOT/'resources/views/campo/master-editor.blade.php').read_text()
php=(ROOT/'app/Http/Controllers/SigmadMasterEditorController.php').read_text()
routes=(ROOT/'routes/sigmad_review_ia.php').read_text()
brush=(ROOT/'public/sigmad-master-editor-assets/master-brush.js').read_text()
check={
 'read-after-write': 'readPersistedState(id)' in base and 'verifyServerReceipt(server,response,id)' in base,
 'no-silent-ack': 'Guardado comprobado en servidor' in base and 'Guardado VERIFICADO' in base,
 'revision-optimistic-lock': "'expected_revision' => ['required', 'integer', 'min:0']" in php,
 'server-persisted-hash': 'feature_sha256' in php and "hash('sha256', (string) $head->feature_json)" in php,
 'verified-save-receipt': "hash('sha256', $this->json($result['feature']))" in php,
 'persisted-route': 'campo.master.editor.persisted-state' in routes,
 'session-scope': "'userId' => (string) $request->user()->getAuthIdentifier()" in php,
 'backup-status-fullscreen': 'id="me-safe-pill"' in view and 'id="me-safe-box"' in view,
 'script-core-before-main': view.index('master-safety-core.js')<view.index('master-editor.js'),
 'script-main-before-safety': view.index('master-editor.js')<view.index('master-safety.js'),
 'studio-unchanged': 'master-editor-studio.js' in view,
 'brush-unchanged': 'master-brush.js' in view and 'me-tool-brush-add' in view,
 'zoom-unchanged': 'me-zoom-detail' in view and 'me-zoom-native' in view,
 'split-unchanged': 'master-split.js' in view,
 'QA-unchanged': 'master-quality.js' in view,
 'field-dataset-unchanged': 'master-field-dataset.js' in view,
 'reject-unchanged': 'me-delete-crown' in view,
 'locking-brush': 'state.busy||state.saveUncertain' in brush,
 'no-auto-remote-save': "setTimeout(storeDraft,600)" in (ROOT/'public/sigmad-master-editor-assets/master-safety.js').read_text(),
}
for key,v in check.items(): print(('OK' if v else 'ERROR'),key)
if not all(check.values()): sys.exit('Integración incompleta')
