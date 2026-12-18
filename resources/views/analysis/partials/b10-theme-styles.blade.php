        /* B10 · controles cartográficos compactos, sin dependencias nuevas */
        .b10-control { margin:6px 3px 2px; width: min(250px,100%); max-width:100%; display:grid; gap:4px; color:#e5f4ec; }
        .b10-label { display:flex; align-items:center; justify-content:space-between; font-size:9px; font-weight:850; letter-spacing:.055em; }
        .b10-label span { border:1px solid #679c87; color:#d1fae5; padding:1px 5px; border-radius:5px; font-size:9px; }
        #b10-mode { width:100%; min-width:0; min-height:30px; border:1px solid #79a391; border-radius:7px; padding:4px 7px; background:#f7fcf9; color:#123c2d; font:inherit; font-size:11px; font-weight:750; cursor:pointer; }
        #b10-mode:disabled { opacity:.7; cursor:default; }
        #b10-mode:focus-visible { outline:2px solid #a7f3d0; outline-offset:2px; }
        .b10-legend { display:grid; gap:4px; line-height:1.35; font-size:10px; color:#e5f4ec; overflow-wrap:anywhere; }
        .b10-legend .b10-tag { color:#ffe9b0; font-weight:800; }
        .b10-legend .b10-scale { display:flex; height:9px; gap:2px; border-radius:3px; overflow:hidden; }
        .b10-legend .b10-scale span { flex:1; min-width:0; }
        .b10-legend .b10-range { display:flex; justify-content:space-between; gap:6px; font-variant-numeric:tabular-nums; }
        .b10-legend .b10-swatch { display:inline-block; width:10px; height:10px; margin-right:4px; border-radius:2px; vertical-align:-1px; border:1px solid #dce8e2; }
        .b10-legend .b10-classes { margin:0; font-size:9px; }
        .b10-legend .b10-classes summary { cursor:pointer; color:#e5f4ec; }
        .b10-legend .b10-classes div { margin-top:2px; }
        @media(max-width:760px) {
            .b10-enabled .toolbar-right { position:static; align-self:flex-end; margin-left:auto; max-width:100%; flex-wrap:wrap; justify-content:flex-end; }
            .b10-enabled .b10-control { width:auto; margin:3px; }
            .b10-enabled .b10-label { font-size:9px; }
            .b10-enabled .b10-legend { font-size:9px; }
            .b10-enabled .b10-classes[open] { max-height:80px; overflow:auto; }
        }
