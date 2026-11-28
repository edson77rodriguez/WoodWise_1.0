"""Verificaciones estáticas. NO simulan una instancia Laravel en Hostinger."""
from pathlib import Path
import re
root = Path(__file__).resolve().parents[1]
blade = (root/'resources/views/campo/revision-ia.blade.php').read_text()
js = (root/'public/sigmad-revision-assets/sectors-manager.js').read_text()
editor = (root/'public/sigmad-revision-assets/revision-ia.js').read_text()
routes = (root/'routes/sigmad_review_sectors.php').read_text()
controller = (root/'app/Http/Controllers/SigmadApprovalController.php').read_text()
assert "SIGMAD_SAM_HOST" in editor and "SIGMAD_SECTORS_HOST" in editor
assert "function rasterBrush" in editor and "applyCandidate(geometry, metadata)" in editor
assert "human_approved_at" not in js # aprobación de máscara nunca se finge como score SAM
assert "training_eligible' => false" in controller
assert "geometry_sha256" in controller and "lockForUpdate()" in controller
assert "['accepted', 'edited', 'added', 'split']" in controller
assert "Route::middleware(['auth'])" in routes
assert all("campo.review."+e in routes for e in ['sectors.index','approvals.index'])
for ident in set(re.findall(r"\$\('((?:sv-)[\w-]+)'\)", js)):
    assert f'id="{ident}"' in blade, f"Falta control {ident} en Blade"
assert "@json(route('campo.review.sectors.index'" in blade
assert "@json(route('campo.review.approvals.index'" in blade
assert "species:'ND'" in editor
assert "selected.set('boundary_confidence','media')" not in editor
print("OK: integración estática de UI, rutas, autorización y bloqueos de entrenamiento.")
