/* B10 R103 — compact GIS workspace; no change to layers or filter semantics. */
.b103-layers {position:relative;flex:0 1 auto;min-width:0;max-width:100%;padding:4px!important;z-index:2;}
.b103-layer-head{display:flex;align-items:center;gap:4px;min-width:0;}
.b103-layer-toggle,.b103-quick{display:flex;align-items:center;gap:8px;min-height:40px;border:1px solid transparent;border-radius:9px;background:transparent;color:#f0faf5;font:inherit;font-size:11px;font-weight:750;cursor:pointer;text-align:left;padding:5px 9px;}
.b103-layer-toggle{flex:1;min-width:0;}
.b103-layer-toggle>span{min-width:0;line-height:1.35;}
.b103-layer-toggle small{display:block;color:#c8e4d7;font-weight:500;font-size:10px;max-width:220px;overflow-wrap:anywhere;}
.b103-layer-toggle svg,.b103-quick svg{width:18px;height:18px;flex:none;}
.b103-layer-toggle .b103-chevron{width:14px;height:14px;margin-left:auto;}
.b103-layer-toggle[aria-expanded=true] .b103-chevron{transform:rotate(180deg);}
.b103-layer-toggle:hover,.b103-quick:hover{background:#225844;}
.b103-layer-toggle:focus-visible,.b103-quick:focus-visible,.b103-wide:focus-visible,.b103-tree-details summary:focus-visible{outline:2px solid #64c9a0;outline-offset:2px;}
.b103-quick{border-color:#547d6b;padding:5px 8px;justify-content:center;}
.b103-layer-body{position:absolute;top:calc(100% + 6px);left:0;width: min(330px, calc(100vw - 32px));max-height:min(56dvh,460px);overflow:auto;overscroll-behavior:contain;padding:10px;box-sizing:border-box;background:#10392c;color:#f0faf5;border:1px solid #527b69;border-radius:12px;box-shadow:0 14px 36px #082a2350;scrollbar-color:#729987 transparent;}
.b103-layer-body[hidden],.b103-quick[hidden]{display:none!important;}
.b103-layer-body .b10-control{width:auto;max-width:100%;margin:8px 0 0;}
.b103-layer-body .tool-group{display:flex;flex-wrap:wrap;width:100%;}
.b103-layer-body .map-tool{min-width:0;flex:1 1 auto;}
.b103-layer-body .tool-label{display:none;}.b103-layer-body .tool-label-short{display:inline;}
/* Empty toolbar space must not consume pan/zoom events. */
.map-toolbar .toolbar-left,.map-toolbar .toolbar-right{pointer-events:none;}
.map-toolbar .toolbar-left>* ,.map-toolbar .toolbar-right>*{pointer-events:auto;}
.map-toolbar .toolbar-left{min-width:0;max-width:100%;flex-wrap:wrap;}
.view-switch .view-option{min-height:36px;}
.view-switch .view-option small{display:none;}
.view-switch .toolbar-caption{margin-bottom:2px;}
.b103-wide{display:none;align-items:center;justify-content:center;min-height:32px;padding:5px 9px;background:#f4faf6;color:#126144;border:1px solid #d0e4d8;border-radius:8px;font:inherit;font-size:11px;font-weight:750;cursor:pointer;}
.b103-wide[aria-pressed=true]{background:#e2f4e9;border-color:#86bda2;}
.b103-tree-kpis{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:7px;margin:9px 0;}
.b103-tree-kpis>div{background:#f3f9f5;border:1px solid #dce9e1;border-radius:11px;padding:10px;min-width:0;}
.b103-tree-kpis span{display:block;font-size:10px;line-height:1.4;color:#527264;}
.b103-tree-kpis strong{display:block;font-size:17px;line-height:1.3;margin-top:4px;overflow-wrap:anywhere;font-variant-numeric:tabular-nums;color:#123e30;}
.b103-tree-details{padding:8px 0;font-size:11px;color:#244c3d;}
.b103-tree-details summary{cursor:pointer;font-weight:750;margin-bottom:6px;}
.panel-heading .panel-title{font-size:19px;}
.panel-heading .panel-description{line-height:1.5;}
@media(min-width:1280px){
 .b103-wide{display:inline-flex;}
 .workspace.b103-wide-inspector{--right-w:clamp(365px,29vw,490px);}
 .toolbar-right .desktop-panel-tools{display:inline-flex;}
 .workspace.b103-wide-inspector .b10d-card strong{font-size:20px;}
 .workspace.b103-wide-inspector .b10d-chart{max-height:360px;}
}
@media(max-width:760px){
 .map-toolbar .toolbar-left{display:flex;flex-direction:row;flex-wrap:wrap;align-items:flex-start;gap:5px;width:100%;}
 .map-toolbar .view-switch{width:auto;max-width:100%;}
 .map-toolbar .view-option{min-height:34px;padding:4px 6px;white-space:nowrap;}
 .map-toolbar .b103-layers{width:auto;max-width:100%;}
 .b103-layer-body{width:min(310px,calc(100vw - 26px));max-height:min(49dvh,360px);}
 .b103-layer-toggle small{max-width:145px;}
 .map-toolbar .toolbar-right{position:static;align-self:flex-end;max-width:100%;}
 .b103-tree-kpis strong{font-size:16px;}
}
