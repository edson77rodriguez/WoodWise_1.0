from pathlib import Path
ROOT=Path(__file__).resolve().parents[2]
view=(ROOT/'resources/views/campo/master-editor.blade.php').read_text()
base=(ROOT/'public/sigmad-master-editor-assets/master-editor.js').read_text()
core=(ROOT/'public/sigmad-master-editor-assets/master-sectors-core.js').read_text()
ui=(ROOT/'public/sigmad-master-editor-assets/master-sectors.js').read_text()
checks={
 'title-v130':'V0.13.0' in view,
 'panel-map-wrap':view.index('id="me-map-wrap"')<view.index('id="me-sector-panel"')<view.index('id="me-qa-panel"'),
 'toggle':'id="me-sector-toggle"' in view,
 'script-core-before-editor':view.index('master-sectors-core.js')<view.index('master-editor.js'),
 'script-ui-after-editor':view.index('master-editor.js')<view.index('master-sectors.js'),
 'asset-css':'master-sectors.css' in view,
 'core-only-utm':'idForExtent' in core and 'Math.floor' in core,
 'no-data-modification':'.save(' not in ui and 'fetch(' not in ui and 'api(' not in ui,
 'dirty-guard':'bridge.state.dirty||bridge.state.busy||bridge.state.saveUncertain' in ui,
 'single-sector-filter':'state.sectorFilter' in base and 'window.SIGMAD_SECTOR_CORE?.idForExtent' in base,
 'exposed-list-render': 'selectFeature, renderList, setDirty' in base,
 'inventory-refresh':"sigmad:master:inventory-changed" in base,
 'safety-preserved':'master-safety.js' in view and 'master-safety-core.js' in view,
 'brush-preserved':'master-brush.js' in view and 'me-tool-brush-add' in view,
 'zoom-preserved':'me-zoom-detail' in view and 'me-zoom-native' in view,
 'split-preserved':'master-split.js' in view and 'me-tool-split' in view,
 'qa-preserved':'master-quality.js' in view and 'me-qa-launch' in view,
 'field-preserved':'master-field-dataset.js' in view and 'me-fd-panel' in view,
 'review-preserved':'master-geometry-review.js' in view and 'me-geometry-review' in view,
 'reject-preserved':'me-delete-quick' in view,
 'no-field-truth': 'NO representa parcelas de campo' in view or 'No representa parcelas de campo' in view,
}
for k,v in checks.items():print(('OK' if v else 'FALLO'),k)
assert all(checks.values())
