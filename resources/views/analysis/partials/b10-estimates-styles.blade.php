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
/* R105 – truthful processing signals, compact cards and scientific scope. */
.b105-monitor{padding:12px;border:1px solid #bdd9ce;border-radius:13px;background:#f0f7f3;display:grid;gap:8px;min-width:0;}
.b105-title{display:flex;align-items:center;justify-content:space-between;gap:6px;flex-wrap:wrap;font-size:12px;}
.b105-live{font-size:10px;color:#426c5c;background:#e0eee6;border-radius:999px;padding:4px 7px;}
.b105-diagnostic{display:grid;gap:3px;border-top:1px solid #d7e7df;padding-top:7px;font-size:11px;}
.b105-diagnostic>span,.b105-diagnostic small,.b105-mode-detail small{color:#52695e;font-size:10px;line-height:1.45;overflow-wrap:anywhere;}
.b105-diagnostic strong{font-size:12px;overflow-wrap:anywhere;}
.b105-actions{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:5px;}
.b105-actions button:disabled{opacity:.6;cursor:wait;}
#b105-message{font-size:11px;color:#476658;margin:0;line-height:1.5;}
.b105-mode-detail:not([hidden]){display:grid;gap:4px;margin:8px 0;padding:8px;background:#eaf2ed;border-radius:8px;font-size:11px;}
.b105-mode-detail[hidden],.b104-panel [hidden]{display:none!important;}
.b105-science{padding:11px;border:1px solid #d5e4dc;background:#f7faf8;border-radius:12px;font-size:11px;line-height:1.5;}
.b105-science summary{font-weight:750;cursor:pointer;font-size:12px;}
.b105-metrics{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px;}
.b105-metrics>div{display:grid;gap:3px;background:white;border:1px solid #dce8df;padding:7px;border-radius:8px;}
.b105-metrics span{font-size:10px;color:#51675b;overflow-wrap:anywhere;}.b105-metrics strong{font-size:14px;}
