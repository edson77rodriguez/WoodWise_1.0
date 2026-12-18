/* R104 — dedicated estimates panel. No new inference logic. */
.inspector-tabs.b104-three-tabs{grid-template-columns:repeat(3,minmax(0,1fr));gap:4px;}
.b104-three-tabs .inspector-tab{padding:4px 2px;overflow-wrap:anywhere;}
.top-action.b104-estimate-open{background:#137e5b;border-color:#62b99a;color:#fff;flex-shrink:0;}
.top-action.b104-estimate-open:hover{background:#16946b;}
.b104-panel{color:#183c30;display:grid;gap:10px;min-width:0;}
.b104-head{padding:15px;border-radius:13px;background:#123d31;color:white;}
.b104-head>span{font-size:10px;font-weight:750;color:#b3e5d1;letter-spacing:.06em;}
.b104-head h3{font-size:18px;line-height:1.2;margin:7px 0;}
.b104-head p,.b104-card p,.b104-footer p{font-size:11px;line-height:1.55;margin:6px 0;overflow-wrap:anywhere;}
.b104-card{border:1px solid #d9e8de;border-radius:13px;padding:12px;background:#f7faf8;min-width:0;}
.b104-card.b104-scenario{border-color:#d8bd80;background:#fffcf4;}
.b104-card-top{display:flex;justify-content:space-between;align-items:center;gap:6px;flex-wrap:wrap;}
.b104-card-top strong{font-size:13px;}
.b104-badge{font-size:10px;font-weight:750;padding:4px 7px;border-radius:7px;background:#e7eeea;color:#51675b;}
.b104-badge.is-ready{background:#dbf2e5;color:#146145;}
.b104-badge.is-wait{background:#fef0cb;color:#775013;}
.b104-badge.is-failed{background:#fbe6df;color:#8a3d2d;}
.b104-result{font-weight:750;}
.b104-consent{display:flex;align-items:flex-start;gap:8px;font-size:11px;line-height:1.5;color:#6a4c1a;padding:9px;border:1px solid #e9d6ab;border-radius:9px;margin:10px 0;background:#fff8e6;cursor:pointer;}
.b104-consent input{flex:none;accent-color:#10764f;margin:3px 0 0;}
.b104-primary,.b104-secondary{width:100%;min-height:37px;border:1px solid #bdd6c8;border-radius:9px;padding:8px 10px;background:#fff;color:#176144;font:inherit;font-size:11px;font-weight:750;cursor:pointer;}
.b104-primary{background:#117653;border-color:#117653;color:#fff;}
.b104-primary:hover{background:#0c6145;}.b104-secondary:hover{background:#e9f4ed;}
.b104-primary:focus-visible,.b104-secondary:focus-visible,.b104-consent input:focus-visible{outline:2px solid #3caa81;outline-offset:2px;}
.b104-notice{padding:11px;border:1px solid #c2d9ca;border-radius:9px;background:#edf6f0;font-size:12px;line-height:1.5;}
.b104-footer p,.b104-status-copy{color:#52695e;}.b104-analysis-link{margin-bottom:10px;}
