/* B10 R101 · panel compacto, accesible, sin dependencias externas. */
.b10d-toolbar {display:flex;gap:5px;flex-wrap:wrap}
.b10d-toolbar button {background:#234e40;color:#e9f9ef;border:1px solid #628f7e;border-radius:6px;padding:4px 7px;font:inherit;font-size:10px;font-weight:750;cursor:pointer}
.b10d-toolbar button[hidden],.b10d-panel [hidden]{display:none!important}
.b10d-panel {color:#153c30;--d-line:#dce8e0;--d-muted:#526e62}
.b10d-head{background:#103e32;border-radius:13px;padding:14px;color:white;margin-bottom:9px}
.b10d-head span{font-size:9px;letter-spacing:.09em;color:#a4e1c5;font-weight:800}
.b10d-head h3{font-size:17px;line-height:1.3;margin:5px 0 2px;color:white}
.b10d-head p{margin:0;font-size:11px;color:#d3eae0}
.b10d-note,.b10d-caption{font-size:11px;line-height:1.5;color:var(--d-muted);margin:8px 0;overflow-wrap:anywhere}
.b10d-scope{background:#fff7e3;border:1px solid #ebd7a4;color:#775317;border-radius:8px;padding:7px 9px;font-size:11px;font-weight:750}
.b10d-kpis{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px;margin:10px 0}
.b10d-card{background:#f4faf6;border:1px solid var(--d-line);border-radius:10px;padding:9px;min-width:0}
.b10d-card span{font-size:10px;color:var(--d-muted);display:block;line-height:1.4}
.b10d-card strong{font-size:17px;line-height:1.3;display:block;margin-top:4px;font-variant-numeric:tabular-nums;overflow-wrap:anywhere}
.b10d-chart-head{display:flex;align-items:center;justify-content:space-between;gap:5px;margin:13px 0 6px;font-size:12px}
.b10d-chart-head button{border:1px solid #a6c8b8;background:#fff;color:#136044;border-radius:6px;padding:5px 7px;font:inherit;cursor:pointer}
.b10d-label{font-size:10px;color:var(--d-muted);display:block;margin-bottom:4px}
#b10d-metric{width:100%;min-height:32px;border:1px solid #c5d9cf;border-radius:7px;color:#163e30;background:#fff;font:inherit;font-size:11px;padding:5px}
.b10d-chart{display:grid;gap:5px;max-height:300px;overflow:auto}
.b10d-bin{display:grid;grid-template-columns:62px minmax(0,1fr) 24px;align-items:center;gap:6px;text-align:left;border:1px solid var(--d-line);border-radius:7px;padding:6px;background:#fff;color:#183c31;font:inherit;font-size:10px;cursor:pointer;font-variant-numeric:tabular-nums}
.b10d-bin[aria-pressed=true]{border-color:#087b58;background:#e1f5e9;box-shadow:inset 3px 0 #087b58}
.b10d-bin:disabled{cursor:default;opacity:.6}
.b10d-track{display:block;position:relative;height:14px;border-radius:4px;background:#edf3ef;overflow:hidden}
.b10d-track i,.b10d-track b{position:absolute;inset:0 auto 0 0;border-radius:4px}
.b10d-track i{background:#c8dfd2}.b10d-track b{background:#168365}
.b10d-bin strong{text-align:right}
.b10d-panel button:focus-visible,.b10d-toolbar button:focus-visible{outline:2px solid #0b9b72;outline-offset:2px}
.b10d-scatter svg{display:block;width:100%;height:auto;border:1px solid var(--d-line);border-radius:9px;background:#f8fcf9}
.b10d-scatter text{font:10px system-ui,sans-serif;fill:#456458}
