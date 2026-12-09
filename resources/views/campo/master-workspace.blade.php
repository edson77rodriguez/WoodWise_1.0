
@extends('layouts.uav')

@section('title', 'SIGMAD · Revisión maestra UAV')

@push('styles')
<link rel="stylesheet"
      href="{{ asset('sigmad-campo-assets/vendor/ol.css') }}">

<style>
.mw-wrap {
    padding: 20px;
    max-width: 1800px;
    margin: 0 auto;
}
.mw-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 16px;
    margin-bottom: 16px;
}
.mw-head h1 {
    font-size: 24px;
    font-weight: 750;
    margin: 4px 0;
}
.mw-muted {
    color: #64748b;
    font-size: 13px;
}
.mw-eyebrow {
    font-size: 11px;
    letter-spacing: .12em;
    text-transform: uppercase;
    color: #64748b;
    font-weight: 750;
}
.mw-btn {
    appearance: none;
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    background: white;
    color: #0f172a;
    padding: 10px 13px;
    font-size: 13px;
    font-weight: 650;
    text-decoration: none;
    cursor: pointer;
}
.mw-btn:hover { background: #f1f5f9; }
.mw-btn:focus-visible,
.mw-input:focus-visible,
.mw-select:focus-visible {
    outline: 3px solid #60a5fa;
    outline-offset: 2px;
}
.mw-toolbar {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 12px;
}
.mw-input, .mw-select {
    border: 1px solid #cbd5e1;
    border-radius: 10px;
    min-height: 41px;
    background: white;
    color: #0f172a;
    font-size: 13px;
    padding: 9px 11px;
}
.mw-input { min-width: 200px; flex: 1; max-width: 330px; }
.mw-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 310px;
    gap: 14px;
}
.mw-map-area {
    position: relative;
    border: 1px solid #dbe3ec;
    border-radius: 16px;
    overflow: hidden;
    background: #e2e8f0;
    min-width: 0;
}
#mw-map {
    width: 100%;
    height: min(72vh, 820px);
    min-height: 510px;
}
.mw-map-note {
    position: absolute;
    bottom: 12px;
    left: 12px;
    right: 12px;
    width: fit-content;
    max-width: calc(100% - 24px);
    padding: 9px 12px;
    border-radius: 10px;
    background: rgba(255,255,255,.94);
    font-size: 12px;
    color: #334155;
    box-shadow: 0 2px 12px #0001;
    pointer-events: none;
}
.mw-panel {
    border: 1px solid #dbe3ec;
    border-radius: 16px;
    background: white;
    padding: 16px;
    min-width: 0;
}
.mw-panel h2 {
    font-size: 15px;
    font-weight: 750;
    margin: 0 0 12px;
}
.mw-panel h3 {
    font-size: 13px;
    margin: 20px 0 10px;
}
.mw-stat {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 8px 0;
    border-bottom: 1px solid #eef2f7;
    font-size: 13px;
}
.mw-dot {
    display: inline-block;
    vertical-align: middle;
    width: 9px;
    height: 9px;
    border-radius: 50%;
    margin-right: 7px;
}
.mw-value {
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}
.mw-detail-row {
    padding: 9px 0;
    border-bottom: 1px solid #eef2f7;
    overflow-wrap: anywhere;
}
.mw-detail-row small {
    display: block;
    color: #64748b;
    margin-bottom: 3px;
}
.mw-detail-row strong {
    font-size: 13px;
    color: #0f172a;
    font-weight: 650;
}
.mw-warning {
    margin-top: 12px;
    padding: 11px;
    border-radius: 10px;
    background: #fff7ed;
    color: #9a3412;
    font-size: 12px;
}
.mw-readonly {
    border-radius: 9px;
    padding: 7px 10px;
    font-size: 12px;
    background: #f1f5f9;
    color: #475569;
    white-space: nowrap;
}
@media (max-width: 900px) {
    .mw-layout { grid-template-columns: 1fr; }
    .mw-head { flex-direction: column; }
    #mw-map { height: 57vh; min-height: 370px; }
    .mw-wrap { padding: 12px; }
    .mw-panel { padding: 13px; }
}
</style>
@endpush

@section('content')
<main class="mw-wrap">
    <header class="mw-head">
        <div>
            <div class="mw-eyebrow">
                SIGMAD / Revisión IA / Espacio maestro
            </div>
            <h1>Revisión maestra del análisis UAV</h1>
            <p class="mw-muted">
                Análisis {{ $config['analysisUuid'] }}
                · Revisión base V{{ $config['revision'] }}
                · {{ $config['expectedCount'] }} anotaciones
            </p>
        </div>

        <a href="{{ route('campo.review.index') }}" class="mw-btn">
            Volver a Revisión IA
        </a>
    </header>

    <div class="mw-toolbar">
        <input
            id="mw-search"
            class="mw-input"
            type="search"
            placeholder="Buscar OBJ_075, E10055, MAN-0041..."
            aria-label="Buscar una copa"
        >

        <button id="mw-search-btn" class="mw-btn" type="button">
            Buscar copa
        </button>

        <select id="mw-filter" class="mw-select"
                aria-label="Filtrar por estado">
            <option value="all">Todas las máscaras</option>
            <option value="pending">Pendientes</option>
            <option value="edited">Corregidas</option>
            <option value="added">Añadidas</option>
            <option value="split">Divididas por revisar</option>
            <option value="rejected">Rechazadas</option>
            <option value="accepted">Aceptadas</option>
        </select>

        <button id="mw-fit" class="mw-btn" type="button">
            Ver todo
        </button>

        <span class="mw-readonly">Solo lectura · V0.12.1</span>
    </div>

    <div class="mw-layout">
        <section class="mw-map-area" aria-label="Ortomosaico maestro">
            <div id="mw-map"></div>
            <div id="mw-status" class="mw-map-note">
                Preparando ortomosaico y anotaciones...
            </div>
        </section>

        <aside class="mw-panel">
            <h2>Estado del inventario UAV</h2>

            <div id="mw-stats">
                <p class="mw-muted">Cargando estadísticas...</p>
            </div>

            <h3>Copa seleccionada</h3>

            <div id="mw-details">
                <p class="mw-muted">
                    Selecciona una copa en el mapa o búscala
                    por su identificador.
                </p>
            </div>

            <div class="mw-warning">
                Las máscaras importadas no están automáticamente
                aprobadas para entrenamiento. Las anotaciones
                <strong>split</strong> necesitan verificar su
                relación padre–hijo.
            </div>
        </aside>
    </div>
</main>

<script src="{{ asset('sigmad-campo-assets/vendor/ol.js') }}"></script>
<script src="https://cdn.jsdelivr.net/npm/proj4@2.22.0/dist/proj4.js"></script>

<script>
(function () {
    'use strict';

    const cfg = @json($config);

    const $ = (id) => document.getElementById(id);
    const statusBox = $('mw-status');
    const detailBox = $('mw-details');
    const statsBox = $('mw-stats');

    const colors = {
        pending: '#8995a7',
        edited: '#179477',
        added: '#7c5ce1',
        split: '#e39a2c',
        rejected: '#d65c67',
        accepted: '#2980b9'
    };

    const names = {
        pending: 'Pendiente',
        edited: 'Corregida',
        added: 'Añadida',
        split: 'Dividida por verificar',
        rejected: 'Rechazada',
        accepted: 'Aceptada'
    };

    function message(text) {
        statusBox.textContent = text;
    }

    async function getJson(url) {
        const response = await fetch(url, {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { 'Accept': 'application/json' }
        });

        if (!response.ok) {
            throw new Error(
                'Error HTTP ' + response.status + ' al consultar ' + url
            );
        }

        return response.json();
    }

    function firstCoordinate(geometry) {
        let coords = geometry && geometry.coordinates;

        while (Array.isArray(coords) && Array.isArray(coords[0])) {
            coords = coords[0];
        }

        if (!Array.isArray(coords) ||
            !Number.isFinite(Number(coords[0])) ||
            !Number.isFinite(Number(coords[1]))) {
            return null;
        }

        return [Number(coords[0]), Number(coords[1])];
    }

    function detailRow(label, value) {
        const row = document.createElement('div');
        row.className = 'mw-detail-row';

        const title = document.createElement('small');
        title.textContent = label;

        const content = document.createElement('strong');
        content.textContent = String(value ?? '—');

        row.append(title, content);
        detailBox.appendChild(row);
    }

    function renderDetails(feature) {
        detailBox.replaceChildren();

        if (!feature) {
            detailRow('Selección', 'Selecciona una copa en el mapa.');
            return;
        }

        const p = feature.getProperties();

        detailRow(
            'Máscara original',
            p.source_operational_id || p.operational_id || 'Copa nueva'
        );
        detailRow('ID de anotación', p.annotation_uuid);
        detailRow('ID de campo registrado', p.field_tree_id || 'Sin etiqueta');
        detailRow('Estado', names[p.review_status] || p.review_status);
        detailRow('Especie', p.species || 'ND');
        detailRow('Visibilidad', p.visibility || 'ND');
        detailRow('Confianza de delimitación',
                  p.boundary_confidence || 'ND');
        detailRow('Método de edición', p.edit_method || 'ND');
        detailRow('Observaciones', p.note || 'Sin observaciones');
    }

    function renderStats(counts, total) {
        statsBox.replaceChildren();

        const items = [
            ['Total de anotaciones', total, null],
            ...Object.keys(names).map((key) => [
                names[key],
                counts[key] || 0,
                colors[key]
            ])
        ];

        for (const [label, value, color] of items) {
            const row = document.createElement('div');
            row.className = 'mw-stat';

            const left = document.createElement('span');
            if (color) {
                const dot = document.createElement('span');
                dot.className = 'mw-dot';
                dot.style.backgroundColor = color;
                left.appendChild(dot);
            }
            left.appendChild(document.createTextNode(label));

            const right = document.createElement('span');
            right.className = 'mw-value';
            right.textContent = String(value);

            row.append(left, right);
            statsBox.appendChild(row);
        }
    }

    async function start() {
        if (!window.ol || !window.proj4) {
            throw new Error(
                'No se pudo cargar OpenLayers o Proj4. ' +
                'Comprueba los archivos JavaScript.'
            );
        }

        const [responseManifest, geojson] = await Promise.all([
            getJson(cfg.hdManifestUrl),
            getJson(cfg.annotationsUrl)
        ]);

        const m = responseManifest.manifest || responseManifest;

        if (!m || !/^EPSG:(326|327)\d{2}$/.test(m.crs || '') ||
            !Array.isArray(m.extent) || m.extent.length !== 4 ||
            !Array.isArray(m.origin) || m.origin.length !== 2 ||
            !Array.isArray(m.resolutions) ||
            !Array.isArray(geojson.features)) {
            throw new Error('Manifiesto HD o GeoJSON incompatible.');
        }

        if (geojson.features.length !== Number(cfg.expectedCount)) {
            throw new Error(
                'El total del GeoJSON no coincide con el manifiesto.'
            );
        }

        const crs = m.crs;
        const extent = m.extent.map(Number);
        const origin = m.origin.map(Number);
        const resolutions = m.resolutions.map(Number);

        if (extent.some(n => !Number.isFinite(n)) ||
            origin.some(n => !Number.isFinite(n)) ||
            resolutions.some((n, i) =>
                !(n > 0) || (i > 0 && resolutions[i - 1] <= n))) {
            throw new Error('La cuadrícula HD contiene valores inválidos.');
        }

        const epsg = Number(crs.split(':')[1]);
        const zone = epsg % 100;
        const south = epsg >= 32700;

        if (zone < 1 || zone > 60) {
            throw new Error('Zona UTM inválida.');
        }

        proj4.defs(
            crs,
            '+proj=utm +zone=' + zone +
            (south ? ' +south' : '') +
            ' +datum=WGS84 +units=m +no_defs'
        );

        const projection = new ol.proj.Projection({
            code: crs,
            units: 'm',
            extent: extent
        });

        ol.proj.addProjection(projection);

        ol.proj.addCoordinateTransforms(
            'EPSG:4326',
            projection,
            (coord) => proj4('EPSG:4326', crs, coord),
            (coord) => proj4(crs, 'EPSG:4326', coord)
        );

        const tileGrid = new ol.tilegrid.TileGrid({
            extent: extent,
            origin: origin,
            resolutions: resolutions,
            tileSize: Number(m.tile_size || 256)
        });

        const tiles = new ol.source.XYZ({
            url: cfg.tileTemplate,
            projection: projection,
            tileGrid: tileGrid,
            wrapX: false,
            transition: 0
        });

        const vectorSource = new ol.source.Vector();
        const format = new ol.format.GeoJSON();
        const features = [];

        let invalid = 0;
        let outside = 0;
        let selected = null;
        let currentFilter = 'all';

        const counts = {};

        for (const raw of geojson.features) {
            try {
                const props = raw.properties || {};
                const coord = firstCoordinate(raw.geometry);

                if (!coord) {
                    throw new Error('Coordenadas inexistentes.');
                }

                // La capa híbrida puede tener coordenadas UTM,
                // mientras las revisiones guardadas usan WGS84.
                const geographic =
                    Math.abs(coord[0]) <= 180 &&
                    Math.abs(coord[1]) <= 90;

                const feature = format.readFeature(raw, {
                    dataProjection: geographic ? 'EPSG:4326' : crs,
                    featureProjection: crs
                });

                const geometry = feature.getGeometry();

                if (!geometry ||
                    !['Polygon', 'MultiPolygon'].includes(
                        geometry.getType()
                    )) {
                    throw new Error('Geometría no poligonal.');
                }

                if (!ol.extent.intersects(
                    geometry.getExtent(), extent
                )) {
                    outside++;
                }

                const status = props.review_status || 'pending';

                counts[status] = (counts[status] || 0) + 1;
                features.push(feature);
            } catch (error) {
                invalid++;
                console.warn(
                    'Anotación no representable:',
                    raw.properties?.annotation_uuid,
                    error
                );
            }
        }

        vectorSource.addFeatures(features);

        const styles = {};

        for (const [key, color] of Object.entries(colors)) {
            styles[key] = new ol.style.Style({
                stroke: new ol.style.Stroke({
                    color: color,
                    width: 1.7
                }),
                fill: new ol.style.Fill({
                    color: key === 'rejected'
                        ? 'rgba(214,92,103,0.04)'
                        : 'rgba(90,135,175,0.07)'
                })
            });
        }

        const selectedStyle = new ol.style.Style({
            stroke: new ol.style.Stroke({
                color: '#facc15',
                width: 4
            }),
            fill: new ol.style.Fill({
                color: 'rgba(250,204,21,0.13)'
            })
        });

        const vectorLayer = new ol.layer.Vector({
            source: vectorSource,
            style: (feature) => {
                const status =
                    feature.get('review_status') || 'pending';

                if (currentFilter !== 'all' &&
                    currentFilter !== status) {
                    return null;
                }

                if (feature === selected) {
                    return selectedStyle;
                }

                return styles[status] || styles.pending;
            }
        });

        const map = new ol.Map({
            target: 'mw-map',
            layers: [
                new ol.layer.Tile({ source: tiles }),
                vectorLayer
            ],
            view: new ol.View({
                projection: projection,
                center: ol.extent.getCenter(extent),
                resolutions: resolutions,
                zoom: 0,
                extent: extent
            })
        });

        function fitAll() {
            map.getView().fit(extent, {
                size: map.getSize(),
                padding: [24, 24, 24, 24]
            });
        }

        function select(feature, zoomToFeature = false) {
            selected = feature;
            renderDetails(feature);
            vectorLayer.changed();

            if (feature && zoomToFeature) {
                map.getView().fit(
                    feature.getGeometry().getExtent(),
                    {
                        size: map.getSize(),
                        padding: [90, 90, 90, 90],
                        duration: 300,
                        maxZoom: Math.max(
                            0, resolutions.length - 2
                        )
                    }
                );
            }
        }

        function search() {
            const needle = $('mw-search').value
                .trim().toLowerCase();

            if (!needle) {
                message('Escribe el ID de una copa para buscarla.');
                return;
            }

            const found = features.find((feature) => {
                const p = feature.getProperties();

                return [
                    p.operational_id,
                    p.source_operational_id,
                    p.annotation_uuid,
                    p.field_tree_id
                ].some(value =>
                    String(value || '')
                        .toLowerCase()
                        .includes(needle)
                );
            });

            if (!found) {
                message('No se encontró una copa con ese identificador.');
                return;
            }

            currentFilter = 'all';
            $('mw-filter').value = 'all';
            select(found, true);
            message('Copa localizada. Selección en amarillo.');
        }

        map.on('singleclick', (event) => {
            const feature = map.forEachFeatureAtPixel(
                event.pixel,
                (candidate) => candidate,
                { hitTolerance: 5 }
            );

            if (feature) {
                select(feature);
            }
        });

        $('mw-fit').addEventListener('click', fitAll);
        $('mw-search-btn').addEventListener('click', search);

        $('mw-search').addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                search();
            }
        });

        $('mw-filter').addEventListener('change', (event) => {
            currentFilter = event.target.value;
            if (selected &&
                currentFilter !== 'all' &&
                selected.get('review_status') !== currentFilter) {
                selected = null;
                renderDetails(null);
            }
            vectorLayer.changed();
        });

        let tileErrors = 0;
        tiles.on('tileloaderror', () => {
            tileErrors++;
            if (tileErrors === 1) {
                message(
                    'Advertencia: algunas teselas HD no pudieron cargarse.'
                );
            }
        });

        renderStats(counts, features.length);
        fitAll();

        if (invalid || outside) {
            message(
                'Cargadas: ' + features.length +
                '. Geometrías inválidas: ' + invalid +
                '. Fuera del ortomosaico: ' + outside +
                '. Requiere comprobación espacial.'
            );
        } else {
            message(
                features.length +
                ' anotaciones cargadas · ' + crs +
                ' · Selecciona una copa para inspeccionarla.'
            );
        }
    }

    start().catch((error) => {
        console.error('SIGMAD Master Workspace:', error);
        message('No se pudo abrir el visor: ' + error.message);
    });
})();
</script>
@endsection
