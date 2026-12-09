/* SIGMAD · Master Workspace V0.12.1 PRO
 * VISOR DE CONSULTA: no POST / PATCH / DELETE, no escrituras en DB ni R2.
 * Compatible with existing SigmadMasterWorkspaceController::index/annotations,
 * original manifest and HD tiles routes in SigmadReviewController.
 */
(() => {
    'use strict';

    const config = window.SIGMAD_MASTER_V0121_CONFIG;
    const $ = id => document.getElementById(id);
    const statusNames = {
        pending: 'Pendiente', edited: 'Corregida', added: 'Añadida',
        split: 'División', rejected: 'Rechazada', accepted: 'Aceptada',
        superseded: 'Sustituida'
    };
    const statusColors = {
        pending: '#8494a3', edited: '#0c947d', added: '#7c65cd',
        split: '#e2a341', rejected: '#d9676b', accepted: '#3489c3',
        superseded: '#ae9f9d'
    };
    const svgNs = 'http://www.w3.org/2000/svg';
    const state = {
        status: 'all', query: '', species: 'all', source: 'all',
        linked: false, qa: false, sort: 'id', pageSize: 60,
        imagery: true, crowns: true, labels: false, opacity: 30
    };

    let map = null;
    let vectorLayer = null;
    let imageryLayer = null;
    let geoExtent = null;
    let records = [];
    let selected = null;
    let currentMatches = [];
    let crs = '';
    let resolutionLevels = [];
    let visibilityErrors = 0;
    let tileErrors = 0;
    let initialCount = 0;
    let cachedProjectionSetup = null;
    const byFeature = new WeakMap();
    const styleCache = new Map();
    const geojsonFormat = () => new ol.format.GeoJSON();

    function setStatus(message, type = 'info') {
        const box = $('smw-status');
        if (!box) return;
        box.textContent = '';
        const dot = document.createElement('span');
        dot.className = 'smw-status-light';
        dot.style.background = type === 'error' ? '#d05f62' : type === 'warning' ? '#d59c39' : '#0f9b80';
        box.append(dot, document.createTextNode(message));
    }

    function doneLoading(error) {
        const box = $('smw-map-loader');
        if (!box) return;
        if (!error) { box.hidden = true; return; }
        box.classList.add('is-error');
        box.replaceChildren();
        const icon = document.createElement('div');
        icon.className = 'smw-loader-ring';
        const headline = document.createElement('strong');
        headline.textContent = 'No fue posible cargar el laboratorio';
        const details = document.createElement('span');
        details.textContent = error.message || String(error);
        box.append(icon, headline, details);
    }

    async function fetchJson(url) {
        const response = await fetch(url, {
            method: 'GET', credentials: 'same-origin', cache: 'no-store',
            headers: { Accept: 'application/json' }
        });
        if (!response.ok) {
            throw new Error(`HTTP ${response.status} al leer datos protegidos.`);
        }
        return response.json();
    }

    function firstCoordinate(geometry) {
        if (!geometry || !Array.isArray(geometry.coordinates)) return null;
        let c = geometry.coordinates;
        while (Array.isArray(c) && Array.isArray(c[0])) c = c[0];
        if (!Array.isArray(c) || c.length < 2) return null;
        const x = Number(c[0]);
        const y = Number(c[1]);
        return Number.isFinite(x) && Number.isFinite(y) ? [x, y] : null;
    }

    function sourceFamily(p) {
        const name = String(p.primary_model || '').toLowerCase();
        if (name.includes('mask') || name.includes('mrcnn') || name.includes('rcnn')) return 'mask';
        if (name.includes('yolo')) return 'yolo';
        return 'other';
    }

    function trueFlag(value) {
        return value === true || value === 1 || String(value).toLowerCase() === 'true' || value === '1';
    }

    function asNumber(value) {
        if (value === null || value === undefined || value === '') return null;
        const n = Number(value);
        return Number.isFinite(n) ? n : null;
    }

    function number(value, digits = 2) {
        if (!Number.isFinite(value)) return '—';
        return new Intl.NumberFormat('es-MX', {
            minimumFractionDigits: digits, maximumFractionDigits: digits
        }).format(value);
    }

    function eqDiameter(area) {
        return area > 0 ? Math.sqrt(4 * area / Math.PI) : null;
    }

    function identifier(p) {
        const id = String(p.source_operational_id || p.operational_id || '').trim();
        if (id) return id;
        const ann = String(p.annotation_uuid || '').trim();
        return ann ? 'NUEVA · ' + ann.slice(-8) : 'NUEVA · SIN ID';
    }

    function statusFor(p) {
        const s = String(p.review_status || 'pending').toLowerCase();
        return s in statusNames ? s : 'pending';
    }

    function matches(r) {
        if (state.status !== 'all' && r.status !== state.status) return false;
        if (state.species !== 'all' && String(r.props.species || 'ND').toUpperCase() !== state.species) return false;
        if (state.source !== 'all' && r.modelFamily !== state.source) return false;
        if (state.linked && !r.fieldLabel) return false;
        if (state.qa && !r.qa) return false;
        if (state.query) {
            const q = state.query.toLocaleLowerCase('es');
            if (!r.searchable.includes(q)) return false;
        }
        return true;
    }

    function element(tag, className, text) {
        const e = document.createElement(tag);
        if (className) e.className = className;
        if (text !== undefined && text !== null) e.textContent = String(text);
        return e;
    }

    function inspectorField(container, label, value) {
        const row = element('div', 'smw-inspect-field');
        const left = element('span', 'smw-inspect-field__label', label);
        const right = element('strong', 'smw-inspect-field__value', value ?? '—');
        row.append(left, right);
        container.appendChild(row);
    }

    function inspectSection(container, heading) {
        const block = element('div', 'smw-inspect-section');
        block.appendChild(element('div', 'smw-inspect-section__title', heading));
        container.appendChild(block);
        return block;
    }

    function metricBox(container, label, value, footnote) {
        const box = element('div', 'smw-metric-box');
        const top = element('div', 'smw-metric-box__label', label);
        const result = element('strong', '', value);
        const hint = element('small', '', footnote);
        box.append(top, result, hint);
        container.appendChild(box);
    }

    function qualityCard(container, title, description, type = '') {
        const box = element('div', 'smw-qa-card' + (type ? ' smw-qa-card--' + type : ''));
        const head = element('strong', '', title);
        const paragraph = element('div', '', description);
        box.append(head, paragraph);
        container.appendChild(box);
    }

    function showInspector(record) {
        $('smw-inspector-empty').hidden = !!record;
        $('smw-inspector-data').hidden = !record;
        if (!record) return;
        $('smw-selected-id').textContent = record.id;
        const badge = $('smw-selected-status');
        badge.textContent = statusNames[record.status];
        badge.dataset.state = record.status;

        const p = record.props;
        const general = $('smw-details-general');
        const quality = $('smw-details-quality');
        general.replaceChildren();
        quality.replaceChildren();

        metricBox(general, 'ÁREA GEOMÉTRICA DE COPA', `${number(record.area)} m²`,
            'Medición planimétrica de la máscara representada, en UTM. No es un área de verdad de campo.');
        const structural = inspectSection(general, 'ESTRUCTURA Y DELIMITACIÓN');
        inspectorField(structural, 'Diámetro circular equivalente', `${number(eqDiameter(record.area))} m`);
        inspectorField(structural, 'Especie declarada', p.species === 'PL' ? 'Pinus lawsonii' : p.species === 'QR' ? 'Quercus rugosa' : (p.species || 'ND'));
        inspectorField(structural, 'Visibilidad', p.visibility || 'ND');
        inspectorField(structural, 'Confianza de borde (cualitativa)', p.boundary_confidence || 'ND');
        inspectorField(structural, 'Método de edición', p.edit_method || 'original');
        const baseline = asNumber(p.v09u_area_copa_m2 ?? p.area_m2);
        if (baseline !== null) {
            inspectorField(structural, 'Área de referencia del modelo', `${number(baseline)} m²`);
            if (baseline > 0) {
                inspectorField(structural, 'Diferencia respecto a referencia', `${number(100 * (record.area - baseline) / baseline, 1)} %`);
            }
        }
        const trace = inspectSection(general, 'IDENTIDAD Y TRAZABILIDAD');
        inspectorField(trace, 'Etiqueta de campo (declarada)', record.fieldLabel || 'Sin etiqueta');
        inspectorField(trace, 'Modelo principal', p.primary_model || 'No indicado');
        inspectorField(trace, 'ID de anotación', p.annotation_uuid || 'Sin ID');
        inspectorField(trace, 'ID de origen', p.source_operational_id || p.operational_id || 'Copa creada manualmente');
        inspectorField(trace, 'Observaciones', p.note || 'Sin observaciones');

        qualityCard(quality, 'Elegibilidad de entrenamiento',
            'NO APROBADA AUTOMÁTICAMENTE. Esta pantalla solo consulta el estado de revisión; requiere aceptación científica y control de calidad independiente.', 'alert');
        if (record.status === 'split') qualityCard(quality, 'División por verificar',
            'La V67 contiene una marca de división sin sustitución padre–hijo verificada. Revisar relación y geometría antes de exportar.', 'alert');
        if (record.status === 'rejected') qualityCard(quality, 'Instancia rechazada',
            'Se conserva para auditoría. No debe usarse como copa válida en las etiquetas positivas.', 'alert');
        if (record.status === 'pending') qualityCard(quality, 'Revisión pendiente',
            'Esta máscara todavía no cuenta con una decisión de calidad concluida.', 'alert');
        if (record.outside) qualityCard(quality, 'Fuera de la extensión HD',
            'La geometría no intersecta la extensión publicada del ortomosaico. Comprobar CRS y ubicación.', 'alert');
        if (!(record.area > 0)) qualityCard(quality, 'Área geométrica nula',
            'La máscara no genera un área planimétrica positiva.', 'alert');
        if (trueFlag(p.v09u_needs_review) || trueFlag(p.requires_review)) {
            qualityCard(quality, 'Bandera de control del análisis V09U',
                'La salida original del modelo marca esta instancia para revisión.', 'alert');
        }
        if (p.v09u_qa_reason) qualityCard(quality, 'Motivo de QA de V09U', String(p.v09u_qa_reason));
        if (record.fieldLabel) qualityCard(quality, 'Etiqueta de campo conservada',
            `Se preservó "${record.fieldLabel}" exactamente como fue registrada. Aún no constituye una vinculación a árbol de campo verificada.`);
        qualityCard(quality, 'Sistema de coordenadas para visualización',
            `Fuente interpretada como ${record.originalCrs}; geometría transformada a ${crs}. La interpretación del CRS debe confirmarse con los metadatos de origen.`, 'ok');
        qualityCard(quality, 'Versión y procedencia',
            `Candidato maestro de V67, derivado del archivo híbrido V09U. Integridad SHA-256 verificada por el controlador al servir los datos.`, 'ok');
    }

    function highlightQueue() {
        document.querySelectorAll('.smw-queue-item').forEach(btn => {
            btn.classList.toggle('is-selected', !!selected && btn.dataset.annotationKey === selected.key);
            btn.setAttribute('aria-current', !!selected && btn.dataset.annotationKey === selected.key ? 'true' : 'false');
        });
    }

    function focusRecord(record, zoom = true) {
        if (!record) return;
        selected = record;
        showInspector(record);
        highlightQueue();
        if (vectorLayer) vectorLayer.changed();
        if (zoom && map) {
            const geometryExtent = record.feature.getGeometry().getExtent();
            if (geometryExtent && geometryExtent.every(Number.isFinite)) {
                map.getView().fit(geometryExtent, {
                    size: map.getSize(), padding: [95, 95, 95, 95],
                    duration: 260, maxZoom: Math.max(0, resolutionLevels.length - 1)
                });
            }
        }
        setStatus(`Copa ${record.id} seleccionada · área geométrica ${number(record.area)} m².`);
        if (window.innerWidth <= 950) closeDrawer();
    }

    function makeQueueItem(r) {
        const button = element('button', 'smw-queue-item');
        button.type = 'button';
        button.setAttribute('role', 'listitem');
        button.dataset.annotationKey = r.key;
        button.title = `Inspeccionar ${r.id}`;
        const top = element('div', 'smw-queue-item__top');
        const label = element('strong', 'smw-queue-item__id', r.id);
        const badge = element('span', 'smw-queue-item__state', statusNames[r.status]);
        badge.dataset.state = r.status;
        top.append(label, badge);
        const bottom = element('div', 'smw-queue-item__bottom');
        const linked = element('span', 'smw-queue-item__field', r.fieldLabel ? `Campo: ${r.fieldLabel}` : (r.props.primary_model || 'Sin vínculo de campo'));
        const area = element('span', 'smw-queue-item__area', `${number(r.area, 1)} m²`);
        bottom.append(linked, area);
        button.append(top, bottom);
        button.addEventListener('click', () => focusRecord(r, true));
        return button;
    }

    function renderQueue() {
        const queue = $('smw-queue');
        queue.replaceChildren();
        $('smw-visible-count').textContent = number(currentMatches.length, 0);
        $('smw-rendered').textContent = `${currentMatches.length} máscaras filtradas`;
        const shown = currentMatches.slice(0, state.pageSize);
        const frag = document.createDocumentFragment();
        for (const r of shown) frag.appendChild(makeQueueItem(r));
        if (!shown.length) {
            frag.appendChild(element('p', 'smw-empty', 'No hay anotaciones para esta combinación de filtros. Prueba con otro estado o borra la búsqueda.'));
        }
        queue.appendChild(frag);
        $('smw-more').hidden = state.pageSize >= currentMatches.length;
        if (!$('smw-more').hidden) {
            $('smw-more').textContent = `Mostrar más (${currentMatches.length - state.pageSize} restantes)`;
        }
        highlightQueue();
    }

    function updateMatches() {
        currentMatches = records.filter(matches);
        const sorter = state.sort;
        currentMatches.sort((a, b) => {
            if (sorter === 'area-desc') return b.area - a.area;
            if (sorter === 'area-asc') return a.area - b.area;
            return a.id.localeCompare(b.id, 'es', { numeric: true });
        });
        if (selected && !matches(selected)) {
            selected = null;
            showInspector(null);
        }
        state.pageSize = 60;
        renderQueue();
        if (vectorLayer) vectorLayer.changed();
    }

    function initializeStats() {
        const totals = {};
        let labeled = 0;
        for (const record of records) {
            totals[record.status] = (totals[record.status] || 0) + 1;
            if (record.fieldLabel) labeled++;
        }
        const pending = totals.pending || 0;
        const actioned = records.length - pending;
        const pct = records.length ? actioned / records.length * 100 : 0;
        $('smw-kpi-total').textContent = number(records.length, 0);
        $('smw-sidebar-total').textContent = number(records.length, 0);
        $('smw-kpi-reviewed').textContent = number(actioned, 0);
        $('smw-kpi-pending').textContent = number(pending, 0);
        $('smw-kpi-percent').textContent = `${number(pct, 1)}%`;
        $('smw-progress-fill').style.width = `${pct}%`;
        document.querySelectorAll('[data-count]').forEach(e => {
            e.textContent = number(e.dataset.count === 'all' ? records.length : totals[e.dataset.count] || 0, 0);
        });
        return { pending, actioned, labeled };
    }

    function setStatusFilter(next) {
        state.status = next;
        document.querySelectorAll('[data-status]').forEach(button => {
            if (!button.classList.contains('smw-status-item')) return;
            const active = button.dataset.status === next;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        updateMatches();
    }

    function resetFilters() {
        state.query = '';
        state.species = 'all';
        state.source = 'all';
        state.linked = false;
        state.qa = false;
        state.sort = 'id';
        $('smw-search').value = '';
        $('smw-species').value = 'all';
        $('smw-source').value = 'all';
        $('smw-linked').checked = false;
        $('smw-qa').checked = false;
        $('smw-sort').value = 'id';
        setStatusFilter('all');
        setStatus('Filtros restablecidos. Consulta todas las anotaciones.');
    }

    function rgba(hex, alpha) {
        const h = hex.replace('#', '');
        const r = parseInt(h.slice(0, 2), 16);
        const g = parseInt(h.slice(2, 4), 16);
        const b = parseInt(h.slice(4, 6), 16);
        return `rgba(${r},${g},${b},${alpha})`;
    }

    function featureStyle(feature, resolution) {
        if (!state.crowns) return null;
        const r = byFeature.get(feature);
        if (!r || !matches(r)) return null;
        const key = `${r.status}:${state.opacity}:${r === selected ? 'selected' : 'normal'}`;
        let style = styleCache.get(key);
        if (!style) {
            const color = r === selected ? '#fce269' : (statusColors[r.status] || statusColors.pending);
            style = new ol.style.Style({
                stroke: new ol.style.Stroke({
                    color: r === selected ? '#f3c536' : color,
                    width: r === selected ? 3.7 : 1.65
                }),
                fill: new ol.style.Fill({
                    color: rgba(color, r === selected ? Math.max(.21, state.opacity / 100) : state.opacity / 100)
                })
            });
            styleCache.set(key, style);
        }
        if (state.labels && resolution <= 0.45) {
            if (!r.labelStyle) {
                r.labelStyle = new ol.style.Style({
                    text: new ol.style.Text({
                        font: '700 11px system-ui, sans-serif',
                        text: r.fieldLabel || r.id,
                        fill: new ol.style.Fill({ color: '#143944' }),
                        backgroundFill: new ol.style.Fill({ color: 'rgba(255,255,255,.93)' }),
                        backgroundStroke: new ol.style.Stroke({ color: 'rgba(148,174,181,.7)', width: 1 }),
                        padding: [4, 6, 4, 6], overflow: false
                    })
                });
            }
            return [style, r.labelStyle];
        }
        return style;
    }

    function closeDrawer() {
        $('smw-root').classList.remove('smw--drawer-open');
        $('smw-menu-toggle').setAttribute('aria-expanded', 'false');
        $('smw-mobile-scrim').hidden = true;
    }

    function setInspectorTab(name) {
        document.querySelectorAll('#smw-inspector-tabs [data-tab]').forEach(btn => {
            const active = btn.dataset.tab === name;
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
        });
        $('smw-panel-general').hidden = name !== 'general';
        $('smw-panel-quality').hidden = name !== 'quality';
    }

    function exportCsv() {
        if (!records.length) return;
        const headers = [
            'analysis_uuid', 'revision_base', 'annotation_uuid', 'source_operational_id',
            'field_tree_id_declarado', 'review_status', 'species', 'visibility',
            'boundary_confidence', 'primary_model', 'area_geometrica_utm_m2',
            'diametro_circular_equivalente_m', 'fuente_crs_interpretada',
            'fuera_extension_hd', 'alerta_revision', 'aprobado_para_entrenamiento'
        ];
        const clean = value => {
            let cell = String(value ?? '').replace(/\r?\n/g, ' ');
            // Prevent formulas from executing in spreadsheet CSV consumers.
            if (/^\s*[=+@-]/.test(cell)) cell = '\'' + cell;
            return `"${cell.replace(/"/g, '""')}"`;
        };
        const lines = [headers.map(clean).join(',')];
        for (const r of currentMatches) {
            const row = [
                config.analysisUuid, config.revision, r.props.annotation_uuid || '',
                r.props.source_operational_id || r.props.operational_id || '',
                r.fieldLabel, r.status, r.props.species || 'ND',
                r.props.visibility || 'ND', r.props.boundary_confidence || 'ND',
                r.props.primary_model || '', r.area.toFixed(4),
                (eqDiameter(r.area) || 0).toFixed(4), r.originalCrs,
                r.outside ? 'SI' : 'NO', r.qa ? 'SI' : 'NO', 'NO_VERIFICADO'
            ];
            lines.push(row.map(clean).join(','));
        }
        const content = '\uFEFF' + lines.join('\r\n');
        const blob = new Blob([content], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = `SIGMAD_inspeccion_UAV26_V${config.revision}_${currentMatches.length}.csv`;
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1500);
        setStatus(`Reporte de inspección CSV generado (${currentMatches.length} registros). No es un dataset de entrenamiento.`);
    }

    function setupInteractions() {
        $('smw-status-filters').addEventListener('click', event => {
            const button = event.target.closest('[data-status]');
            if (button) setStatusFilter(button.dataset.status);
        });
        $('smw-clear').addEventListener('click', resetFilters);
        $('smw-search').addEventListener('input', e => {
            state.query = e.target.value.trim();
            updateMatches();
        });
        $('smw-search').addEventListener('keydown', e => {
            if (e.key === 'Enter') {
                e.preventDefault();
                const q = state.query.toLowerCase();
                if (!q) return;
                const exact = currentMatches.find(r =>
                    r.id.toLowerCase() === q || r.fieldLabel.toLowerCase() === q ||
                    String(r.props.annotation_uuid || '').toLowerCase() === q
                );
                if (exact || currentMatches.length === 1) focusRecord(exact || currentMatches[0]);
                else if (currentMatches.length === 0) setStatus('No se encontraron máscaras con ese identificador.', 'warning');
                else setStatus(`${currentMatches.length} coincidencias. Selecciona una de la lista.`);
            }
        });
        $('smw-species').addEventListener('change', e => { state.species = e.target.value; updateMatches(); });
        $('smw-source').addEventListener('change', e => { state.source = e.target.value; updateMatches(); });
        $('smw-linked').addEventListener('change', e => { state.linked = e.target.checked; updateMatches(); });
        $('smw-qa').addEventListener('change', e => { state.qa = e.target.checked; updateMatches(); });
        $('smw-sort').addEventListener('change', e => { state.sort = e.target.value; updateMatches(); });
        $('smw-more').addEventListener('click', () => { state.pageSize += 60; renderQueue(); });
        $('smw-export').addEventListener('click', exportCsv);
        $('smw-menu-toggle').addEventListener('click', () => {
            const opened = $('smw-root').classList.toggle('smw--drawer-open');
            $('smw-menu-toggle').setAttribute('aria-expanded', String(opened));
            $('smw-mobile-scrim').hidden = !opened;
        });
        $('smw-menu-close').addEventListener('click', closeDrawer);
        $('smw-mobile-scrim').addEventListener('click', closeDrawer);
        $('smw-inspector-tabs').addEventListener('click', event => {
            const tab = event.target.closest('[data-tab]');
            if (tab) setInspectorTab(tab.dataset.tab);
        });
        $('smw-focus-selected').addEventListener('click', () => {
            if (selected) focusRecord(selected, true);
        });
        $('smw-copy-id').addEventListener('click', async () => {
            if (!selected) return;
            try {
                await navigator.clipboard.writeText(String(selected.props.annotation_uuid || selected.id));
                setStatus('ID de anotación copiado al portapapeles.');
            } catch (_) {
                setStatus('No se pudo copiar el ID automáticamente. Puedes seleccionarlo en la ficha.', 'warning');
            }
        });
        $('smw-fit').addEventListener('click', fitAll);
        $('smw-center').addEventListener('click', fitAll);
        $('smw-zoom-in').addEventListener('click', () => map && map.getView().animate({ zoom: Math.min(map.getView().getZoom() + 1, resolutionLevels.length - 1), duration: 150 }));
        $('smw-zoom-out').addEventListener('click', () => map && map.getView().animate({ zoom: Math.max(map.getView().getZoom() - 1, 0), duration: 150 }));
        $('smw-fullscreen').addEventListener('click', async () => {
            const surface = $('smw-map-surface');
            try {
                if (document.fullscreenElement) await document.exitFullscreen();
                else if (surface.requestFullscreen) await surface.requestFullscreen();
                else setStatus('Este navegador no permite pantalla completa.', 'warning');
            } catch (_) { setStatus('El navegador no permitió pantalla completa.', 'warning'); }
        });
        document.addEventListener('fullscreenchange', () => setTimeout(() => map && map.updateSize(), 120));
        $('smw-layer-imagery').addEventListener('change', e => {
            state.imagery = e.target.checked;
            if (imageryLayer) imageryLayer.setVisible(state.imagery);
        });
        $('smw-layer-crowns').addEventListener('change', e => {
            state.crowns = e.target.checked;
            if (vectorLayer) vectorLayer.changed();
        });
        $('smw-layer-labels').addEventListener('change', e => {
            state.labels = e.target.checked;
            if (vectorLayer) vectorLayer.changed();
        });
        $('smw-opacity').addEventListener('input', e => {
            state.opacity = Number(e.target.value);
            $('smw-opacity-value').textContent = `${state.opacity}%`;
            styleCache.clear();
            if (vectorLayer) vectorLayer.changed();
        });
        document.addEventListener('keydown', event => {
            const tag = event.target && event.target.tagName;
            const editing = tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || event.target?.isContentEditable;
            if (event.key === '/' && !editing && !event.metaKey && !event.ctrlKey) {
                event.preventDefault();
                $('smw-search').focus();
                if (window.innerWidth <= 950) {
                    $('smw-root').classList.add('smw--drawer-open');
                    $('smw-mobile-scrim').hidden = false;
                    $('smw-menu-toggle').setAttribute('aria-expanded', 'true');
                }
            }
            if (event.key === 'Escape') closeDrawer();
        });
    }

    function fitAll() {
        if (!map || !geoExtent) return;
        map.updateSize();
        map.getView().fit(geoExtent, {
            size: map.getSize(), padding: [22, 22, 22, 22], duration: 200
        });
    }

    function configureProjection(manifest) {
        crs = String(manifest.crs || '');
        if (!/^EPSG:(326|327)\d{2}$/.test(crs)) {
            throw new Error('El manifiesto HD no declara un CRS UTM válido.');
        }
        if (!Array.isArray(manifest.extent) || manifest.extent.length !== 4 ||
            !Array.isArray(manifest.origin) || manifest.origin.length !== 2 ||
            !Array.isArray(manifest.resolutions) || !manifest.resolutions.length) {
            throw new Error('La cuadrícula HD no contiene extensión, origen o resoluciones válidas.');
        }
        geoExtent = manifest.extent.map(Number);
        const origin = manifest.origin.map(Number);
        resolutionLevels = manifest.resolutions.map(Number);
        if (geoExtent.some(n => !Number.isFinite(n)) || origin.some(n => !Number.isFinite(n)) ||
            geoExtent[2] <= geoExtent[0] || geoExtent[3] <= geoExtent[1] ||
            resolutionLevels.some((n, i) => n <= 0 || !Number.isFinite(n) || (i > 0 && resolutionLevels[i - 1] <= n))) {
            throw new Error('Extensión o resoluciones HD incorrectas.');
        }
        const epsg = Number(crs.slice(5));
        const zone = epsg % 100;
        if (zone < 1 || zone > 60) throw new Error('Zona UTM inválida.');
        const south = epsg >= 32700;
        proj4.defs(crs, `+proj=utm +zone=${zone}${south ? ' +south' : ''} +datum=WGS84 +units=m +no_defs`);
        const projection = new ol.proj.Projection({ code: crs, units: 'm', extent: geoExtent });
        ol.proj.addProjection(projection);
        ol.proj.addCoordinateTransforms('EPSG:4326', projection,
            coordinates => proj4('EPSG:4326', crs, coordinates),
            coordinates => proj4(crs, 'EPSG:4326', coordinates));
        $('smw-crs-label').textContent = `${crs} · Mosaico HD · 256 px/tile`;
        return {
            projection,
            tileGrid: new ol.tilegrid.TileGrid({ extent: geoExtent, origin, resolutions: resolutionLevels, tileSize: Number(manifest.tile_size || 256) })
        };
    }

    function buildRecords(collection) {
        const format = geojsonFormat();
        let invalid = 0;
        let outside = 0;
        const items = [];
        const seen = new Set();
        for (const raw of collection.features) {
            try {
                const p = raw.properties && typeof raw.properties === 'object' ? raw.properties : {};
                const key = String(p.annotation_uuid || '').trim();
                if (!key || seen.has(key)) throw new Error('ID de anotación vacío o duplicado');
                const pos = firstCoordinate(raw.geometry);
                if (!pos || !['Polygon', 'MultiPolygon'].includes(raw.geometry.type)) throw new Error('Geometría no poligonal');
                const isGeographic = Math.abs(pos[0]) <= 180 && Math.abs(pos[1]) <= 90;
                const originCrs = isGeographic ? 'EPSG:4326 (WGS84)' : `${crs} (UTM)`;
                const feature = format.readFeature(raw, {
                    dataProjection: isGeographic ? 'EPSG:4326' : crs,
                    featureProjection: crs
                });
                const geom = feature.getGeometry();
                if (!geom || !['Polygon', 'MultiPolygon'].includes(geom.getType())) throw new Error('Geometría ausente');
                const bounds = geom.getExtent();
                if (!bounds.every(Number.isFinite)) throw new Error('Extensión de geometría inválida');
                const area = Math.abs(geom.getArea());
                if (!Number.isFinite(area)) throw new Error('Área no finita');
                const notInMosaic = !ol.extent.intersects(bounds, geoExtent);
                if (notInMosaic) outside++;
                const fieldLabel = String(p.field_tree_id || '').trim();
                const status = statusFor(p);
                const record = {
                    key, feature, props: p, status, fieldLabel,
                    id: identifier(p), area, outside: notInMosaic, originalCrs: originCrs,
                    modelFamily: sourceFamily(p), labelStyle: null,
                    qa: status === 'split' || status === 'rejected' || notInMosaic ||
                        area <= 0 || trueFlag(p.v09u_needs_review) || trueFlag(p.requires_review)
                };
                record.searchable = [record.id, key, fieldLabel, p.operational_id, p.source_operational_id,
                    p.primary_model, p.candidate_id].filter(Boolean).join(' ').toLocaleLowerCase('es');
                items.push(record);
                byFeature.set(feature, record);
                feature.setId(key);
                seen.add(key);
            } catch (error) {
                invalid++;
                console.warn('[SIGMAD Master] Anotación no representable', raw?.properties?.annotation_uuid, error);
            }
        }
        visibilityErrors = invalid + outside;
        return { items, invalid, outside };
    }

    function createMap(manifest, recordsLoaded) {
        const { projection, tileGrid } = cachedProjectionSetup;
        const tileSource = new ol.source.XYZ({
            url: config.tileTemplate, projection, tileGrid, wrapX: false, transition: 0
        });
        tileSource.on('tileloaderror', () => {
            tileErrors++;
            if (tileErrors === 1) setStatus('Advertencia: no se cargaron algunas teselas HD. Revisa la ruta/manifest.', 'warning');
        });
        imageryLayer = new ol.layer.Tile({ source: tileSource });
        const vectorSource = new ol.source.Vector({ features: recordsLoaded.map(r => r.feature) });
        vectorLayer = new ol.layer.Vector({ source: vectorSource, style: featureStyle, declutter: true });
        map = new ol.Map({
            target: 'smw-map', layers: [imageryLayer, vectorLayer],
            view: new ol.View({
                projection, center: ol.extent.getCenter(geoExtent),
                resolutions: resolutionLevels, zoom: 0, extent: geoExtent,
                constrainOnlyCenter: true
            })
        });
        map.on('singleclick', event => {
            if (!state.crowns) return;
            const found = map.forEachFeatureAtPixel(event.pixel, f => f, { hitTolerance: 5 });
            if (found && byFeature.has(found)) focusRecord(byFeature.get(found), false);
        });
        map.on('pointermove', event => {
            if (event.dragging) return;
            const hit = state.crowns && map.hasFeatureAtPixel(event.pixel, { hitTolerance: 3 });
            map.getTargetElement().style.cursor = hit ? 'pointer' : '';
        });
        map.on('moveend', () => {
            const res = map.getView().getResolution();
            if (Number.isFinite(res)) $('smw-resolution').textContent = `${number(res, 3)} m/px`;
        });
        // The map is created after its container is visible; retry sizing after layout.
        requestAnimationFrame(() => { map.updateSize(); fitAll(); });
        window.addEventListener('resize', () => map.updateSize());
    }

    async function init() {
        if (!config || !config.annotationsUrl || !config.hdManifestUrl || !config.tileTemplate) {
            throw new Error('Falta la configuración de rutas del controlador maestro.');
        }
        if (!window.ol || !window.proj4) {
            throw new Error('Falta OpenLayers o Proj4; verifica su carga antes del script maestro.');
        }
        setupInteractions();
        const [manifestResult, collection] = await Promise.all([
            fetchJson(config.hdManifestUrl), fetchJson(config.annotationsUrl)
        ]);
        const manifest = manifestResult.manifest || manifestResult;
        if (!collection || collection.type !== 'FeatureCollection' || !Array.isArray(collection.features)) {
            throw new Error('El servidor no entregó un FeatureCollection válido.');
        }
        if (collection.features.length !== Number(config.expectedCount)) {
            throw new Error(`Conteo inesperado: ${collection.features.length}, manifiesto ${config.expectedCount}.`);
        }
        // Register UTM transforms before parsing individual feature geometries.
        cachedProjectionSetup = configureProjection(manifest);
        const validation = buildRecords(collection);
        records = validation.items;
        initialCount = collection.features.length;
        if (!records.length) throw new Error('No hay geometrías representables para mostrar.');
        createMap(manifest, records);
        initializeStats();
        updateMatches();
        doneLoading();
        if (validation.invalid || validation.outside) {
            setStatus(`Cargadas ${records.length}/${initialCount} · ${validation.invalid} inválidas · ${validation.outside} fuera del ortomosaico. Revisión espacial necesaria.`, 'warning');
        } else {
            setStatus(`${records.length} máscaras cargadas · revisión V${config.revision} · selecciona una copa para inspeccionarla.`);
        }
        console.info('[SIGMAD Master V0.12.1 PRO]', {
            expected: config.expectedCount, displayed: records.length,
            invalid: validation.invalid, outside: validation.outside, crs
        });
    }

    function boot() {
        init().catch(error => {
            console.error('[SIGMAD Master V0.12.1 PRO]', error);
            doneLoading(error);
            setStatus('No se pudo cargar la revisión maestra: ' + error.message, 'error');
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot, { once: true });
    else boot();
})();
