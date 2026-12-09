/* SIGMAD V0.12.3 — ergonomía de un laboratorio cartográfico.
 * No accede a APIs de edición ni modifica geometrías ni revisiones.
 */
(() => {
  'use strict';
  const app = document.getElementById('me-app');
  const shell = app?.querySelector('.me-shell');
  const mapWrap = document.getElementById('me-map-wrap');
  if (!app || !shell || !mapWrap) return;
  const $ = id => document.getElementById(id);
  const config = window.SIGMAD_MASTER_EDITOR_CONFIG || {};
  const STORAGE_KEY = 'sigmad.master.workspace.layout.v0123.' + String(config.analysisUuid || 'default');
  const defaults = { explorer: 286, inspector: 350, explorerHidden: false, inspectorHidden: false };
  const limits = { explorer: [230, 440], inspector: [290, 510], map: 430 };
  const clamp = (n, lo, hi) => Math.max(lo, Math.min(hi, n));
  const parseNum = (x, fallback) => Number.isFinite(Number(x)) ? Number(x) : fallback;
  let layout = { ...defaults };
  let studio = false;
  let preStudio = null;
  let drag = null;
  let raf = 0;

  try {
    const saved = JSON.parse(localStorage.getItem(STORAGE_KEY) || '{}');
    layout.explorer = clamp(parseNum(saved.explorer, defaults.explorer), ...limits.explorer);
    layout.inspector = clamp(parseNum(saved.inspector, defaults.inspector), ...limits.inspector);
    layout.explorerHidden = saved.explorerHidden === true;
    layout.inspectorHidden = saved.inspectorHidden === true;
  } catch { /* Navegador con almacenamiento restringido. */ }

  function savePrefs() {
    if (studio) return;
    try { localStorage.setItem(STORAGE_KEY, JSON.stringify(layout)); } catch { /* No es esencial. */ }
  }
  function scheduleMapResize() {
    if (raf) cancelAnimationFrame(raf);
    raf = requestAnimationFrame(() => {
      raf = 0;
      window.dispatchEvent(new Event('sigmad:workspace:resize'));
    });
  }
  function delayedResize() {
    scheduleMapResize();
    requestAnimationFrame(() => requestAnimationFrame(scheduleMapResize));
    setTimeout(scheduleMapResize, 240);
  }
  function applyLayout(persist = true) {
    shell.style.setProperty('--me-explorer-width', layout.explorer + 'px');
    shell.style.setProperty('--me-inspector-width', layout.inspector + 'px');
    app.classList.toggle('me-explorer-hidden', layout.explorerHidden);
    app.classList.toggle('me-inspector-hidden', layout.inspectorHidden);
    const explorer = $('me-layout-explorer');
    const inspector = $('me-layout-inspector');
    if (explorer) {
      explorer.setAttribute('aria-pressed', String(!layout.explorerHidden));
      explorer.classList.toggle('is-active', !layout.explorerHidden);
      explorer.title = layout.explorerHidden ? 'Mostrar explorador (Alt + 1)' : 'Ocultar explorador (Alt + 1)';
    }
    if (inspector) {
      inspector.setAttribute('aria-pressed', String(!layout.inspectorHidden));
      inspector.classList.toggle('is-active', !layout.inspectorHidden);
      inspector.title = layout.inspectorHidden ? 'Mostrar inspector (Alt + 2)' : 'Ocultar inspector (Alt + 2)';
    }
    if (persist) savePrefs();
    delayedResize();
  }
  function togglePanel(which, visible) {
    if (which === 'explorer') layout.explorerHidden = visible === undefined ? !layout.explorerHidden : !visible;
    else layout.inspectorHidden = visible === undefined ? !layout.inspectorHidden : !visible;
    applyLayout();
  }
  function showInspector() {
    if (window.matchMedia('(max-width: 720px)').matches && studio) {
      // En móvil el inspector solo se muestra al salir del modo de mapa completo.
      exitStudio();
    }
    layout.inspectorHidden = false;
    applyLayout();
  }
  function enterStudio() {
    if (studio) return;
    preStudio = { explorerHidden: layout.explorerHidden, inspectorHidden: layout.inspectorHidden };
    studio = true;
    app.classList.add('me-studio');
    layout.explorerHidden = true;
    layout.inspectorHidden = false;
    document.documentElement.dataset.sigmadOverflow = document.documentElement.style.overflow || '';
    document.documentElement.style.overflow = 'hidden';
    applyLayout(false);
    syncStudioButton();
  }
  function exitStudio() {
    if (!studio) return;
    studio = false;
    app.classList.remove('me-studio');
    if (preStudio) {
      layout.explorerHidden = preStudio.explorerHidden;
      layout.inspectorHidden = preStudio.inspectorHidden;
    }
    preStudio = null;
    document.documentElement.style.overflow = document.documentElement.dataset.sigmadOverflow || '';
    delete document.documentElement.dataset.sigmadOverflow;
    applyLayout();
    syncStudioButton();
  }
  function syncStudioButton() {
    const btn = $('me-layout-studio');
    if (!btn) return;
    btn.setAttribute('aria-pressed', String(studio));
    const t = btn.querySelector('span');
    if (t) t.textContent = studio ? 'Volver al escritorio' : 'Mapa grande';
  }
  function syncFullButton() {
    const btn = $('me-layout-fullscreen');
    if (!btn) return;
    const full = document.fullscreenElement === app;
    btn.setAttribute('aria-pressed', String(full));
    const t = btn.querySelector('span');
    if (t) t.textContent = full ? 'Salir de pantalla completa' : 'Pantalla completa';
    delayedResize();
  }
  async function toggleFullscreen() {
    try {
      if (document.fullscreenElement === app) await document.exitFullscreen();
      else if (document.fullscreenElement) return;
      else if (app.requestFullscreen) await app.requestFullscreen();
      else if (!studio) enterStudio();
      else exitStudio();
    } catch {
      // Navegadores que no permiten fullscreen usan modo estudio sin romper el editor.
      if (!studio) enterStudio();
    }
    syncFullButton();
  }
  function widthLimit(side) {
    const box = shell.getBoundingClientRect();
    const paddings = window.getComputedStyle(shell);
    const horizontalPadding = parseFloat(paddings.paddingLeft) + parseFloat(paddings.paddingRight);
    const gap = 20; // Dos separaciones de 10 px.
    const otherWidth = side === 'explorer' ? (layout.inspectorHidden ? 0 : layout.inspector) : (layout.explorerHidden ? 0 : layout.explorer);
    const maxBasedOnViewport = box.width - horizontalPadding - gap - otherWidth - limits.map;
    return [limits[side][0], Math.max(limits[side][0], Math.min(limits[side][1], maxBasedOnViewport))];
  }
  function setWidth(side, next, persist = true) {
    const [min, max] = widthLimit(side);
    layout[side] = clamp(Math.round(next), min, max);
    applyLayout(persist);
  }
  function initResize(handleId, side) {
    const element = $(handleId);
    if (!element) return;
    element.addEventListener('pointerdown', event => {
      if (event.button !== 0 || window.matchMedia('(max-width: 1179px)').matches) return;
      if ((side === 'explorer' && layout.explorerHidden) || (side === 'inspector' && layout.inspectorHidden)) return;
      event.preventDefault();
      drag = { side, pointer: event.pointerId, startX: event.clientX, startWidth: layout[side] };
      element.setPointerCapture?.(event.pointerId);
      app.classList.add('me-resizing');
    });
    element.addEventListener('pointermove', event => {
      if (!drag || drag.side !== side || event.pointerId !== drag.pointer) return;
      const movement = event.clientX - drag.startX;
      const next = drag.startWidth + (side === 'explorer' ? movement : -movement);
      setWidth(side, next, false);
    });
    const finish = () => {
      if (!drag || drag.side !== side) return;
      drag = null;
      app.classList.remove('me-resizing');
      savePrefs();
      delayedResize();
    };
    element.addEventListener('pointerup', finish);
    element.addEventListener('pointercancel', finish);
    element.addEventListener('lostpointercapture', finish);
    element.addEventListener('dblclick', () => setWidth(side, defaults[side]));
    element.addEventListener('keydown', event => {
      if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
        event.preventDefault();
        const delta = event.key === 'ArrowRight' ? 20 : -20;
        setWidth(side, layout[side] + (side === 'explorer' ? delta : -delta));
      } else if (event.key === 'Home') {
        event.preventDefault(); setWidth(side, defaults[side]);
      }
    });
  }
  const help = $('me-layout-help-dialog');
  $('me-layout-explorer')?.addEventListener('click', () => togglePanel('explorer'));
  $('me-layout-inspector')?.addEventListener('click', () => togglePanel('inspector'));
  $('me-map-open-inspector')?.addEventListener('click', showInspector);
  $('me-layout-studio')?.addEventListener('click', () => studio ? exitStudio() : enterStudio());
  $('me-layout-fullscreen')?.addEventListener('click', toggleFullscreen);
  $('me-layout-help')?.addEventListener('click', () => help?.showModal?.());
  $('me-layout-help-close')?.addEventListener('click', () => help?.close?.());
  $('me-layout-reset')?.addEventListener('click', () => {
    if (studio) exitStudio();
    layout = { ...defaults };
    applyLayout();
    help?.close?.();
  });
  help?.addEventListener('click', event => {
    if (event.target === help) help.close();
  });
  initResize('me-resize-left', 'explorer');
  initResize('me-resize-right', 'inspector');
  document.addEventListener('fullscreenchange', syncFullButton);
  window.addEventListener('resize', scheduleMapResize);
  if (typeof ResizeObserver !== 'undefined') {
    const observer = new ResizeObserver(scheduleMapResize);
    observer.observe(mapWrap);
  }
  document.addEventListener('keydown', event => {
    if (!event.altKey || event.ctrlKey || event.metaKey || event.repeat) return;
    const target = event.target;
    if (target instanceof HTMLInputElement || target instanceof HTMLTextAreaElement || target instanceof HTMLSelectElement || target?.isContentEditable) return;
    const key = event.key.toLowerCase();
    const actions = {
      m: () => studio ? exitStudio() : enterStudio(),
      f: toggleFullscreen,
      '1': () => togglePanel('explorer'),
      '2': () => togglePanel('inspector'),
      b: () => { layout.explorerHidden = false; applyLayout(); $('me-search')?.focus(); }
    };
    if (actions[key]) { event.preventDefault(); actions[key](); }
  });
  applyLayout(false);
  syncStudioButton();
  syncFullButton();
})();
