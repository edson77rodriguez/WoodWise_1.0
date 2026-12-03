
@extends('layouts.uav')

@section('title', 'SIGMAD Campo · Inventario y control de calidad')

@push('styles')
<link rel="stylesheet" href="{{ asset('sigmad-campo-assets/vendor/ol.css') }}">
<link rel="stylesheet" href="{{ asset('sigmad-campo-assets/registros.css') }}">
<link rel="stylesheet" href="{{ asset('sigmad-campo-assets/registros-mapa-integrado.css') }}?v=0320">

<style>
    /* =========================================================
       SIGMAD V0.10.1 — INVENTARIO Y CONTROL DE CALIDAD
       Complemento visual. No altera la captura móvil.
       ========================================================= */

    .si-wrap {
        --si-green: #176b4d;
        --si-dark: #143e30;
        --si-muted: #718078;
        --si-border: #e2e9e4;
        --si-surface: #f5f8f6;
        max-width: 1600px;
    }

    .si-wrap a {
        text-decoration: none;
    }

    .si-hero {
        position: relative;
        overflow: hidden;
        background: linear-gradient(125deg, #143e30, #176b4d);
        color: #fff;
        border-radius: 20px;
        padding: 30px;
        margin-bottom: 22px;
    }

    .si-hero::after {
        content: "";
        position: absolute;
        right: -90px;
        top: -160px;
        width: 360px;
        height: 360px;
        border: 55px solid rgba(255,255,255,.045);
        border-radius: 50%;
        pointer-events: none;
    }

    .si-hero-content {
        position: relative;
        z-index: 1;
    }

    .si-hero-top {
        display: flex;
        align-items: flex-start;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 20px;
    }

    .si-eyebrow {
        font-size: 11px;
        font-weight: 750;
        text-transform: uppercase;
        letter-spacing: .12em;
        color: #b9d8c9;
        margin-bottom: 12px;
    }

    .si-hero h1 {
        font-size: clamp(25px, 3vw, 38px);
        letter-spacing: -.045em;
        line-height: 1.15;
        margin: 0 0 10px;
        color: #fff;
    }

    .si-hero p {
        color: #d0e5d9;
        max-width: 750px;
        font-size: 14px;
        line-height: 1.65;
        margin: 0;
    }

    .si-version {
        padding: 7px 11px;
        border: 1px solid rgba(255,255,255,.22);
        border-radius: 8px;
        background: rgba(255,255,255,.09);
        font-size: 11px;
        font-weight: 700;
        white-space: nowrap;
    }

    .si-hero-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        margin-top: 25px;
    }

    .si-button {
        display: inline-flex;
        justify-content: center;
        align-items: center;
        gap: 8px;
        border: 1px solid transparent;
        border-radius: 10px;
        min-height: 42px;
        padding: 10px 15px;
        font-size: 13px;
        font-weight: 700;
        cursor: pointer;
        transition: background .18s, border-color .18s;
    }

    .si-button-primary {
        color: white !important;
        background: var(--si-green);
        border-color: var(--si-green);
    }

    .si-button-primary:hover {
        background: #12563e;
    }

    .si-button-white {
        background: white;
        color: var(--si-dark) !important;
    }

    .si-button-white:hover {
        background: #eaf4ed;
    }

    .si-button-ghost {
        color: white !important;
        background: rgba(255,255,255,.08);
        border-color: rgba(255,255,255,.20);
    }

    .si-button-ghost:hover {
        background: rgba(255,255,255,.16);
    }

    .si-button-light {
        background: #fff;
        color: var(--si-green) !important;
        border-color: var(--si-border);
    }

    .si-button-light:hover {
        background: #f1f7f3;
    }

    .si-metrics {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 15px;
        margin-bottom: 22px;
    }

    .si-metric {
        border: 1px solid var(--si-border);
        border-radius: 15px;
        padding: 19px;
        background: white;
        min-width: 0;
    }

    .si-metric-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
    }

    .si-metric-head span {
        color: #63736a;
        font-weight: 650;
        font-size: 12px;
    }

    .si-metric-icon {
        display: grid;
        place-items: center;
        min-width: 36px;
        height: 36px;
        border-radius: 10px;
        background: #eaf5ee;
        color: var(--si-green);
    }

    .si-metric-icon svg {
        width: 18px;
        height: 18px;
    }

    .si-metric strong {
        display: block;
        font-size: 34px;
        letter-spacing: -.055em;
        color: #193d2d;
        margin: 10px 0 5px;
    }

    .si-metric small {
        font-size: 11px;
        color: var(--si-muted);
    }

    .si-progress {
        height: 6px;
        background: #e8eee9;
        border-radius: 20px;
        overflow: hidden;
        margin-top: 12px;
    }

    .si-progress > div {
        height: 100%;
        background: var(--si-green);
        border-radius: inherit;
    }

    .si-audit-banner {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        flex-wrap: wrap;
        background: #fff;
        border: 1px solid #ccdfd3;
        border-left: 4px solid var(--si-green);
        border-radius: 13px;
        padding: 20px;
        margin-bottom: 22px;
    }

    .si-audit-banner-content {
        display: flex;
        align-items: center;
        gap: 15px;
        flex: 1;
        min-width: 240px;
    }

    .si-audit-icon {
        flex-shrink: 0;
        display: grid;
        place-items: center;
        width: 48px;
        height: 48px;
        background: #eaf5ee;
        color: var(--si-green);
        border-radius: 12px;
    }

    .si-audit-icon svg {
        width: 25px;
        height: 25px;
    }

    .si-audit-banner h2 {
        font-size: 16px;
        color: var(--si-dark);
        margin: 0 0 5px;
    }

    .si-audit-banner p {
        color: var(--si-muted);
        font-size: 12px;
        line-height: 1.6;
        margin: 0;
    }

    .si-section-subtitle {
        margin: 5px 0 0;
        color: var(--si-muted);
        font-size: 12px;
        line-height: 1.6;
    }

    .si-section-label {
        font-size: 10px;
        color: var(--si-green);
        font-weight: 800;
        letter-spacing: .1em;
        text-transform: uppercase;
        margin-bottom: 7px;
    }

    .si-section-title {
        font-size: 19px;
        font-weight: 750;
        color: var(--si-dark);
        letter-spacing: -.025em;
        margin: 0;
    }

    .si-filter-panel {
        padding: 22px;
    }

    .si-filter-title {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        margin-bottom: 20px;
    }

    .si-filter-count {
        border: 1px solid #dce6df;
        padding: 6px 9px;
        border-radius: 7px;
        background: #f5f8f6;
        font-size: 11px;
        color: #52665b;
        white-space: nowrap;
    }

    .si-wrap .cr-filters label {
        font-size: 12px;
        font-weight: 700;
    }

    .si-wrap .cr-filters input,
    .si-wrap .cr-filters select {
        min-height: 43px;
    }

    .si-table-panel {
        padding: 0 !important;
        overflow: hidden;
    }

    .si-table-heading {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        flex-wrap: wrap;
        padding: 22px;
    }

    .si-table-tools {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }

    .si-source-label {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        color: #596d60;
        border-radius: 7px;
        background: #edf3ef;
        padding: 6px 9px;
        font-size: 11px;
        font-weight: 700;
    }

    .si-source-dot {
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: #698c76;
    }

    .si-original-notice {
        background: #f5f8f6;
        color: #617268;
        border-top: 1px solid #e7eee9;
        border-bottom: 1px solid #e7eee9;
        padding: 11px 22px;
        font-size: 12px;
        line-height: 1.6;
    }

    .si-wrap .cr-table {
        min-width: 1180px;
        font-size: 12px;
    }

    .si-wrap .cr-table th {
        padding: 13px 15px;
        color: #6a7c70;
        font-size: 10px;
        background: #f8faf8;
    }

    .si-wrap .cr-table td {
        padding: 15px;
    }

    .si-id {
        color: #87948a;
        font-family: ui-monospace, monospace;
        font-size: 11px;
    }

    .si-tree-name {
        font-size: 13px;
        font-weight: 750;
        color: #193d2d;
        overflow-wrap: anywhere;
    }

    .si-tree-meta {
        margin-top: 4px;
        color: #819086;
        font-size: 10px;
        overflow-wrap: anywhere;
    }

    .si-group {
        display: inline-flex;
        justify-content: center;
        align-items: center;
        width: 30px;
        height: 30px;
        font-weight: 800;
        font-size: 12px;
        border-radius: 8px;
        background: #edf1ee;
        color: #607267;
    }

    .si-group-A {
        background: #e7f0fb;
        color: #306498;
    }

    .si-group-B {
        background: #e4f3e9;
        color: #216b45;
    }

    .si-group-C {
        background: #f0eafa;
        color: #7550a1;
    }

    .si-group-H {
        background: #fff1dc;
        color: #9a681e;
    }

    .si-person {
        color: #344b3e;
        font-size: 12px;
        font-weight: 650;
    }

    .si-person-meta {
        font-size: 10px;
        color: #839087;
        margin-top: 4px;
    }

    .si-measurement {
        font-weight: 750;
        font-size: 14px;
        font-variant-numeric: tabular-nums;
        color: #263f30;
    }

    .si-missing {
        color: #8b9690;
        font-weight: 500;
        font-size: 12px;
    }

    .si-checks {
        display: flex;
        align-items: flex-start;
        flex-direction: column;
        gap: 4px;
    }

    .si-flag {
        display: inline-flex;
        align-items: center;
        font-size: 10px;
        font-weight: 700;
        padding: 4px 7px;
        border-radius: 5px;
        line-height: 1.3;
        white-space: nowrap;
    }

    .si-flag-warning {
        background: #fff3db;
        color: #93631e;
    }

    .si-flag-neutral {
        color: #63766a;
        background: #edf2ee;
    }

    .si-flag-ok {
        background: #e8f4ec;
        color: #26714d;
    }

    .si-row-actions {
        display: flex;
        align-items: center;
        gap: 6px;
    }

    .si-action {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
        min-height: 34px;
        padding: 7px 10px;
        font-size: 11px;
        font-weight: 750;
        border: 1px solid #dce6df;
        border-radius: 8px;
        white-space: nowrap;
        color: #536b5c !important;
        background: #fff;
    }

    .si-action svg {
        width: 14px;
        height: 14px;
    }

    .si-action:hover {
        background: #eef5f0;
    }

    .si-action-edit {
        background: #edf6f0;
        border-color: #d6e8db;
        color: var(--si-green) !important;
    }

    .si-page-footer {
        padding: 5px 22px 20px;
    }

    .si-map-panel {
        margin-top: 22px;
    }

    .si-map-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 15px;
        flex-wrap: wrap;
        margin-bottom: 20px;
    }

    .si-map-count {
        color: var(--si-green);
        background: #edf6f0;
        border-radius: 8px;
        padding: 9px 12px;
        font-size: 12px;
        font-weight: 650;
    }

    .si-map-controls {
        background: #f6f9f7;
        padding: 15px;
        border: 1px solid #e4ebe6;
        border-radius: 11px;
        margin-bottom: 13px;
    }

    .si-wrap #cr-record-map {
        height: 570px;
        border-radius: 12px;
    }

    .si-map-footnote {
        display: flex;
        gap: 10px;
        align-items: flex-start;
        margin-top: 15px;
        padding: 14px;
        background: #f6f8f6;
        border-radius: 10px;
        color: #68786d;
        font-size: 12px;
        line-height: 1.6;
    }

    .si-map-footnote svg {
        flex-shrink: 0;
        width: 17px;
        height: 17px;
        color: var(--si-green);
    }

    .si-footer {
        display: flex;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        font-size: 11px;
        color: #89958d;
        padding: 8px 2px;
    }

    .si-svg {
        width: 17px;
        height: 17px;
        fill: none;
        stroke: currentColor;
        stroke-width: 1.8;
        stroke-linecap: round;
        stroke-linejoin: round;
    }

    @media(max-width: 1000px) {
        .si-metrics {
            grid-template-columns: repeat(2, minmax(0,1fr));
        }

        .si-wrap #cr-record-map {
            height: 480px;
        }
    }

    @media(max-width: 620px) {
        .si-hero {
            padding: 22px;
            border-radius: 15px;
        }

        .si-metric {
            padding: 14px;
        }

        .si-metric strong {
            font-size: 28px;
        }

        .si-metrics {
            gap: 9px;
        }

        .si-hero-actions .si-button {
            flex: 1 1 auto;
        }

        .si-audit-banner > .si-button {
            width: 100%;
        }

        .si-wrap #cr-record-map {
            height: 370px;
        }

        .si-table-heading {
            padding: 16px;
        }

        .si-original-notice {
            padding: 11px 16px;
        }
    }
</style>
@endpush

@section('content')

@php
    $totalRecords = (int) ($totals->total ?? 0);
    $pendingRecords = (int) ($totals->pendientes ?? 0);
    $validatedRecords = (int) ($totals->validados ?? 0);
    $contributors = (int) ($totals->brigadistas ?? 0);

    $validationPercentage = $totalRecords > 0
        ? round(($validatedRecords / $totalRecords) * 100, 1)
        : 0;

    $activeFilters = count(array_filter(
        $filters ?? [],
        fn ($value) => $value !== null && $value !== ''
    ));

    $auditAvailable = \Illuminate\Support\Facades\Route::has('campo.audit.index');
    $auditEditAvailable = \Illuminate\Support\Facades\Route::has('campo.audit.edit');

    $speciesNames = [
        'PL' => 'P. lawsonii',
        'QR' => 'Q. rugosa',
        'O' => 'Otra',
        'ND' => 'Sin determinar',
    ];

    $groupNames = [
        'A' => 'Candidatos IA',
        'B' => 'Censo independiente',
        'C' => 'Remediciones',
        'H' => 'Hallazgos',
    ];

    $reviewNames = [
        'pendiente' => 'Pendiente',
        'en_revision' => 'En revisión',
        'validado' => 'Validado',
        'observado' => 'Observado',
    ];
@endphp

<main class="cr-wrap si-wrap">

    {{-- ICONOS LOCALES: sin dependencias externas --}}
    <svg xmlns="http://www.w3.org/2000/svg"
         style="display:none"
         aria-hidden="true">
        <symbol id="si-icon-edit" viewBox="0 0 24 24">
            <path d="M12 20H4v-8l12-12 8 8-12 12"
                  transform="translate(2 2) scale(.83)"/>
            <path d="m13 6 5 5"/>
        </symbol>
        <symbol id="si-icon-records" viewBox="0 0 24 24">
            <rect x="5" y="4" width="14" height="17" rx="2"/>
            <path d="M9 8h6M9 12h6M9 16h6"/>
        </symbol>
        <symbol id="si-icon-clock" viewBox="0 0 24 24">
            <circle cx="12" cy="12" r="9"/>
            <path d="M12 7v5l3 2"/>
        </symbol>
        <symbol id="si-icon-check" viewBox="0 0 24 24">
            <circle cx="12" cy="12" r="9"/>
            <path d="m8 12 3 3 5-6"/>
        </symbol>
        <symbol id="si-icon-users" viewBox="0 0 24 24">
            <circle cx="9" cy="7" r="3"/>
            <path d="M3 20v-2a6 6 0 0 1 12 0v2M16 4a3 3 0 0 1 0 6M17 13a5 5 0 0 1 4 5v2"/>
        </symbol>
        <symbol id="si-icon-download" viewBox="0 0 24 24">
            <path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/>
        </symbol>
        <symbol id="si-icon-eye" viewBox="0 0 24 24">
            <path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7-10-7-10-7Z"/>
            <circle cx="12" cy="12" r="3"/>
        </symbol>
        <symbol id="si-icon-shield" viewBox="0 0 24 24">
            <path d="m12 2 9 4v6c0 5-9 10-9 10S3 17 3 12V6l9-4Z"/>
            <path d="m8 12 3 3 5-6"/>
        </symbol>
        <symbol id="si-icon-info" viewBox="0 0 24 24">
            <circle cx="12" cy="12" r="9"/>
            <path d="M12 11v6M12 7h.01"/>
        </symbol>
        <symbol id="si-icon-arrow" viewBox="0 0 24 24">
            <path d="M5 12h14m-6-6 6 6-6 6"/>
        </symbol>
    </svg>

    {{-- =====================================================
         ENCABEZADO PRINCIPAL
         ===================================================== --}}
    <header class="si-hero">
        <div class="si-hero-content">
            <div class="si-hero-top">
                <div>
                    <div class="si-eyebrow">
                        SIGMAD / Campo / Administración
                    </div>

                    <h1>Inventario forestal recibido</h1>

                    <p>
                        Centraliza las mediciones de campo, consulta los
                        registros sincronizados y supervisa la calidad
                        de la información dasométrica y espacial.
                    </p>
                </div>

                <span class="si-version">
                    SIGMAD · V0.10.1
                </span>
            </div>

            <nav class="si-hero-actions"
                 aria-label="Navegación de SIGMAD">

                @if($auditAvailable)
                    <a class="si-button si-button-white"
                       href="{{ route('campo.audit.index') }}">
                        <svg class="si-svg" aria-hidden="true">
                            <use href="#si-icon-edit"/>
                        </svg>
                        Auditar y corregir registros
                    </a>
                @endif

                <a class="si-button si-button-ghost"
                   href="{{ route('campo.index') }}">
                    Captura de campo
                </a>

                <a class="si-button si-button-ghost"
                   href="{{ route('campo.missions.create') }}">
                    Misiones y brigadas
                </a>

                <a class="si-button si-button-ghost"
                   href="{{ route('campo.links.index') }}">
                    Vinculación de copas IA
                </a>

            </nav>
        </div>
    </header>

    {{-- MENSAJES --}}
    @if(session('status'))
        <div class="cr-notice cr-ok" role="status">
            {{ session('status') }}
        </div>
    @endif

    @if($errors->any())
        <div class="cr-notice cr-error" role="alert">
            <strong>Revisa la información introducida.</strong>

            <ul>
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- =====================================================
         INDICADORES DEL INVENTARIO FILTRADO
         ===================================================== --}}
    <section class="si-metrics"
             aria-label="Indicadores del inventario filtrado">

        <article class="si-metric">
            <div class="si-metric-head">
                <span>Registros recibidos</span>

                <div class="si-metric-icon">
                    <svg class="si-svg" aria-hidden="true">
                        <use href="#si-icon-records"/>
                    </svg>
                </div>
            </div>

            <strong>{{ number_format($totalRecords) }}</strong>
            <small>Observaciones sincronizadas</small>
        </article>

        <article class="si-metric">
            <div class="si-metric-head">
                <span>Pendientes de revisión</span>

                <div class="si-metric-icon"
                     style="background:#fff3df;color:#a77529">
                    <svg class="si-svg" aria-hidden="true">
                        <use href="#si-icon-clock"/>
                    </svg>
                </div>
            </div>

            <strong>{{ number_format($pendingRecords) }}</strong>
            <small>Sin revisión inicial</small>
        </article>

        <article class="si-metric">
            <div class="si-metric-head">
                <span>Validados</span>

                <div class="si-metric-icon">
                    <svg class="si-svg" aria-hidden="true">
                        <use href="#si-icon-check"/>
                    </svg>
                </div>
            </div>

            <strong>{{ number_format($validatedRecords) }}</strong>

            <small>
                {{ number_format($validationPercentage, 1) }}%
                del inventario filtrado
            </small>

            <div class="si-progress"
                 role="progressbar"
                 aria-label="Proporción de registros validados"
                 aria-valuemin="0"
                 aria-valuemax="100"
                 aria-valuenow="{{ $validationPercentage }}">

                <div style="width:{{ min(100, max(0, $validationPercentage)) }}%">
                </div>

            </div>
        </article>

        <article class="si-metric">
            <div class="si-metric-head">
                <span>Colaboradores</span>

                <div class="si-metric-icon"
                     style="background:#eaf0fb;color:#416b9e">
                    <svg class="si-svg" aria-hidden="true">
                        <use href="#si-icon-users"/>
                    </svg>
                </div>
            </div>

            <strong>{{ number_format($contributors) }}</strong>
            <small>Usuarios con observaciones recibidas</small>
        </article>

    </section>

    {{-- =====================================================
         ACCESO PRINCIPAL A FIELDAUDIT
         ===================================================== --}}
    <section class="si-audit-banner">

        <div class="si-audit-banner-content">

            <div class="si-audit-icon">
                <svg class="si-svg" aria-hidden="true">
                    <use href="#si-icon-shield"/>
                </svg>
            </div>

            <div>
                <h2>FieldAudit · Control de calidad</h2>

                @if($auditAvailable)
                    <p>
                        Corrige identificadores, unidades, mediciones
                        y coordenadas conservando el registro original
                        y su historial científico.
                    </p>
                @else
                    <p>
                        El módulo de auditoría todavía no está habilitado.
                        Instala FieldAudit y registra sus rutas para
                        comenzar las correcciones.
                    </p>
                @endif
            </div>

        </div>

        @if($auditAvailable)
            <a class="si-button si-button-primary"
               href="{{ route('campo.audit.index') }}">

                Abrir espacio de auditoría

                <svg class="si-svg" aria-hidden="true">
                    <use href="#si-icon-arrow"/>
                </svg>

            </a>
        @endif

    </section>

    {{-- =====================================================
         FILTROS
         ===================================================== --}}
    <section class="cr-panel si-filter-panel">

        <div class="si-filter-title">
            <div>
                <div class="si-section-label">
                    Consulta del inventario
                </div>

                <h2 class="si-section-title">
                    Buscar y filtrar registros
                </h2>

                <p class="si-section-subtitle">
                    Los filtros se aplican al inventario original,
                    sus indicadores, exportación y mapa.
                </p>
            </div>

            <span class="si-filter-count">
                {{ $activeFilters }} filtros activos
            </span>
        </div>

        <form method="GET"
              action="{{ route('campo.records.index') }}"
              class="cr-filters">

            <label>
                Árbol, candidato o UUID

                <input name="buscar"
                       maxlength="80"
                       value="{{ $filters['buscar'] ?? '' }}"
                       placeholder="Ej. OBJ_065 o MAN-000010">
            </label>

            <label>
                Parcela

                <select name="parcela">
                    <option value="">Todas las parcelas</option>

                    @foreach($parcelas as $p)
                        <option value="{{ $p->id_parcela }}"
                            @selected(($filters['parcela'] ?? '') == $p->id_parcela)>
                            {{ $p->nom_parcela }}
                        </option>
                    @endforeach
                </select>
            </label>

            <label>
                Brigadista / usuario

                <select name="brigadista">
                    <option value="">Todos los colaboradores</option>

                    @foreach($brigadistas as $b)
                        <option value="{{ $b->id }}"
                            @selected(($filters['brigadista'] ?? '') == $b->id)>
                            {{ $b->name }}
                        </option>
                    @endforeach
                </select>
            </label>

            <label>
                Grupo experimental

                <select name="grupo">
                    <option value="">Todos los grupos</option>

                    @foreach($groupNames as $key => $name)
                        <option value="{{ $key }}"
                            @selected(($filters['grupo'] ?? '') === $key)>
                            {{ $key }} · {{ $name }}
                        </option>
                    @endforeach
                </select>
            </label>

            <label>
                Especie forestal

                <select name="especie">
                    <option value="">Todas las especies</option>

                    @foreach([
                        'PL' => 'Pinus lawsonii',
                        'QR' => 'Quercus rugosa',
                        'O' => 'Otra',
                        'ND' => 'No determinada'
                    ] as $key => $name)

                        <option value="{{ $key }}"
                            @selected(($filters['especie'] ?? '') === $key)>
                            {{ $name }}
                        </option>

                    @endforeach
                </select>
            </label>

            <label>
                Estado de revisión

                <select name="revision">
                    <option value="">Todos los estados</option>

                    @foreach($reviewNames as $key => $name)
                        <option value="{{ $key }}"
                            @selected(($filters['revision'] ?? '') === $key)>
                            {{ $name }}
                        </option>
                    @endforeach
                </select>
            </label>

            <label>
                Fecha de campo desde

                <input type="date"
                       name="desde"
                       value="{{ $filters['desde'] ?? '' }}">
            </label>

            <label>
                Fecha de campo hasta

                <input type="date"
                       name="hasta"
                       value="{{ $filters['hasta'] ?? '' }}">
            </label>

            <div class="cr-filter-actions">

                <button class="si-button si-button-primary"
                        type="submit">
                    Aplicar filtros
                </button>

                <a class="si-button si-button-light"
                   href="{{ route('campo.records.index') }}">
                    Limpiar filtros
                </a>

                <a class="si-button si-button-light"
                   href="{{ route('campo.records.export', $filters ?? []) }}">

                    <svg class="si-svg" aria-hidden="true">
                        <use href="#si-icon-download"/>
                    </svg>

                    Exportar CSV original
                </a>

            </div>

        </form>
    </section>

    {{-- =====================================================
         TABLA PRINCIPAL DEL INVENTARIO
         ===================================================== --}}
    <section class="cr-panel si-table-panel">

        <div class="si-table-heading">
            <div>
                <div class="si-section-label">
                    Evidencia de campo
                </div>

                <h2 class="si-section-title">
                    Observaciones sincronizadas
                </h2>

                <p class="si-section-subtitle">
                    Mostrando {{ $rows->firstItem() ?? 0 }}–{{ $rows->lastItem() ?? 0 }}
                    de {{ number_format($rows->total()) }} registros.
                </p>
            </div>

            <div class="si-table-tools">
                <span class="si-source-label">
                    <span class="si-source-dot"></span>
                    Datos originales
                </span>

                @if($auditAvailable)
                    <a class="si-button si-button-light"
                       href="{{ route('campo.audit.index') }}">
                        Inventario auditado
                        <svg class="si-svg" aria-hidden="true">
                            <use href="#si-icon-arrow"/>
                        </svg>
                    </a>
                @endif
            </div>
        </div>

        <div class="si-original-notice">
            Las mediciones mostradas aquí corresponden a los datos
            recibidos originalmente. Para consultar valores corregidos
            y realizar nuevas correcciones, utiliza FieldAudit.
            Los avisos de calidad no constituyen errores confirmados.
        </div>

        <div class="cr-scroll">

            <table class="cr-table">
                <thead>
                    <tr>
                        <th scope="col">Registro</th>
                        <th scope="col">Árbol / candidato</th>
                        <th scope="col">Grupo</th>
                        <th scope="col">Responsable</th>
                        <th scope="col">Especie</th>
                        <th scope="col">DAP (cm)</th>
                        <th scope="col">Altura (m)</th>
                        <th scope="col">Calidad inicial</th>
                        <th scope="col">Fecha de campo</th>
                        <th scope="col">Revisión</th>
                        <th scope="col">Acciones</th>
                    </tr>
                </thead>

                <tbody>

                    @forelse($rows as $r)

                        @php
                            $p = $r->payload ?? [];

                            $isNotLocated =
                                $r->grupo === 'A'
                                && ($p['localizado'] ?? null) === 'no';

                            $hasDap =
                                is_numeric($p['dap_cm'] ?? null)
                                && (float) $p['dap_cm'] > 0;

                            $hasHeight =
                                is_numeric($p['altura_m'] ?? null)
                                && (float) $p['altura_m'] > 0;

                            $hasGps =
                                is_numeric($p['latitud'] ?? null)
                                && is_numeric($p['longitud'] ?? null)
                                && (float) $p['latitud'] >= -90
                                && (float) $p['latitud'] <= 90
                                && (float) $p['longitud'] >= -180
                                && (float) $p['longitud'] <= 180;

                            $missingRadii = 0;

                            foreach (['r_n_m','r_s_m','r_e_m','r_o_m'] as $radiusKey) {
                                if (
                                    !is_numeric($p[$radiusKey] ?? null)
                                    || (float) $p[$radiusKey] < 0
                                ) {
                                    $missingRadii++;
                                }
                            }

                            $lowGpsAccuracy =
                                $hasGps
                                && is_numeric($p['gps_precision_m'] ?? null)
                                && (float) $p['gps_precision_m'] > 15;

                            $possibleDapIssue =
                                $r->grupo === 'B'
                                && ($p['especie'] ?? null) === 'PL'
                                && $hasDap
                                && (float) $p['dap_cm'] < 7.5;

                            $reviewStatus = array_key_exists(
                                $r->review_status,
                                $reviewNames
                            ) ? $r->review_status : 'pendiente';

                            $treeLabel = $r->tree_id
                                ?: ($r->candidate_id ?: 'Sin identificador');

                            $validGroup = array_key_exists(
                                $r->grupo,
                                $groupNames
                            ) ? $r->grupo : '';
                        @endphp

                        <tr>

                            <td>
                                <span class="si-id">
                                    #{{ $r->id }}
                                </span>
                            </td>

                            <td>
                                <div class="si-tree-name">
                                    {{ $treeLabel }}
                                </div>

                                <div class="si-tree-meta">
                                    @if($r->candidate_id)
                                        IA: {{ $r->candidate_id }}
                                    @else
                                        Registro de campo
                                    @endif
                                </div>
                            </td>

                            <td>
                                <span class="si-group si-group-{{ $validGroup }}"
                                      title="{{ $groupNames[$r->grupo] ?? 'Grupo no identificado' }}">

                                    {{ $r->grupo }}

                                </span>
                            </td>

                            <td>
                                <div class="si-person">
                                    {{ $r->brigadista_nombre ?? ('Usuario '.$r->user_id) }}
                                </div>

                                <div class="si-person-meta">
                                    {{ $r->parcela_nombre ?? ('Parcela '.$r->id_parcela) }}
                                </div>
                            </td>

                            <td>
                                @if(in_array($p['especie'] ?? '', ['PL','QR'], true))
                                    <em>
                                        {{ $speciesNames[$p['especie']] }}
                                    </em>
                                @else
                                    {{ $speciesNames[$p['especie'] ?? ''] ?? '—' }}
                                @endif
                            </td>

                            <td>
                                @if($hasDap)
                                    <span class="si-measurement">
                                        {{ $p['dap_cm'] }}
                                    </span>
                                @else
                                    <span class="si-missing">
                                        {{ isset($p['dap_cm']) ? $p['dap_cm'] : '—' }}
                                    </span>
                                @endif
                            </td>

                            <td>
                                @if($hasHeight)
                                    <span class="si-measurement">
                                        {{ $p['altura_m'] }}
                                    </span>
                                @else
                                    <span class="si-missing">
                                        {{ isset($p['altura_m']) ? $p['altura_m'] : '—' }}
                                    </span>
                                @endif
                            </td>

                            <td>
                                <div class="si-checks">

                                    @if($isNotLocated)

                                        <span class="si-flag si-flag-neutral">
                                            No localizado
                                        </span>

                                    @else

                                        @if(!$hasDap)
                                            <span class="si-flag si-flag-warning">
                                                Revisar DAP
                                            </span>
                                        @endif

                                        @if(!$hasHeight)
                                            <span class="si-flag si-flag-warning">
                                                Revisar altura
                                            </span>
                                        @endif

                                        @if($missingRadii > 0)
                                            <span class="si-flag si-flag-warning">
                                                {{ $missingRadii }} radios por revisar
                                            </span>
                                        @endif

                                        @if(!$hasGps)
                                            <span class="si-flag si-flag-warning">
                                                Sin GPS válido
                                            </span>
                                        @endif

                                        @if($lowGpsAccuracy)
                                            <span class="si-flag si-flag-warning">
                                                GNSS &gt; 15 m
                                            </span>
                                        @endif

                                        @if($possibleDapIssue)
                                            <span class="si-flag si-flag-warning">
                                                DAP bajo umbral
                                            </span>
                                        @endif

                                        @if(
                                            $hasDap
                                            && $hasHeight
                                            && $hasGps
                                            && $missingRadii === 0
                                            && !$lowGpsAccuracy
                                            && !$possibleDapIssue
                                        )
                                            <span class="si-flag si-flag-ok"
                                                  title="Sin avisos básicos. No equivale a validación científica.">
                                                Sin avisos básicos
                                            </span>
                                        @endif

                                    @endif

                                </div>
                            </td>

                            <td>
                                {{ $r->client_created_at?->format('d/m/Y') ?? '—' }}

                                <small>
                                    {{ $r->client_created_at?->format('H:i') ?? '' }}
                                </small>
                            </td>

                            <td>
                                <span class="cr-pill cr-{{ $reviewStatus }}">
                                    {{ $reviewNames[$reviewStatus] }}
                                </span>
                            </td>

                            <td>
                                <div class="si-row-actions">

                                    <a class="si-action"
                                       href="{{ route('campo.records.show', ['record' => $r->id]) }}"
                                       title="Consultar ficha original">

                                        <svg class="si-svg" aria-hidden="true">
                                            <use href="#si-icon-eye"/>
                                        </svg>

                                        Ver
                                    </a>

                                    @if($auditEditAvailable)
                                        <a class="si-action si-action-edit"
                                           href="{{ route('campo.audit.edit', $r->id) }}"
                                           title="Auditar y corregir este registro">

                                            <svg class="si-svg" aria-hidden="true">
                                                <use href="#si-icon-edit"/>
                                            </svg>

                                            Editar
                                        </a>
                                    @endif

                                </div>
                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td colspan="11" class="cr-empty">

                                <strong>
                                    No hay registros con estos filtros.
                                </strong>

                                <p class="si-section-subtitle">
                                    Modifica los criterios de búsqueda.
                                    Las observaciones pendientes de sincronización
                                    todavía no aparecen en este inventario.
                                </p>

                                <a class="si-button si-button-light"
                                   style="margin-top:12px"
                                   href="{{ route('campo.records.index') }}">
                                    Mostrar todos los registros
                                </a>

                            </td>
                        </tr>

                    @endforelse

                </tbody>
            </table>

        </div>

        <div class="si-page-footer">
            <div class="cr-page-nav">

                <span>
                    Página {{ $rows->currentPage() }}
                    de {{ $rows->lastPage() }}
                </span>

                <span>

                    @if($rows->onFirstPage())
                        <span class="cr-muted">
                            Anterior
                        </span>
                    @else
                        <a href="{{ $rows->previousPageUrl() }}">
                            Anterior
                        </a>
                    @endif

                    @if($rows->hasMorePages())
                        <a href="{{ $rows->nextPageUrl() }}">
                            Siguiente
                        </a>
                    @else
                        <span class="cr-muted">
                            Siguiente
                        </span>
                    @endif

                </span>

            </div>
        </div>

    </section>

    {{-- =====================================================
         MAPA CIENTÍFICO INTEGRADO
         Se conservan todos los IDs utilizados por OpenLayers.
         ===================================================== --}}
    <section class="cr-panel si-map-panel">

        <div class="si-map-header">

            <div>
                <div class="si-section-label">
                    Inteligencia geoespacial
                </div>

                <h2 class="si-section-title">
                    Distribución espacial del inventario
                </h2>

                <p class="si-section-subtitle">
                    Consulta las posiciones originales de campo y
                    compáralas con las copas asignadas a cada misión UAV.
                </p>
            </div>

            <span id="cr-map-count" class="si-map-count">
                Preparando mapa…
            </span>

        </div>

        <div class="si-map-controls">

            <div class="cr-map-toolbar">

                <label>
                    Misión UAV para superponer

                    <select id="cr-mission-select">
                        <option value="">
                            Solo puntos GPS de campo
                        </option>
                    </select>
                </label>

                <button type="button" id="cr-fit-mission">
                    Enfocar misión
                </button>

                <button type="button" id="cr-fit-gps">
                    Enfocar GPS
                </button>

            </div>

            <div class="cr-map-toggles"
                 aria-label="Control de capas cartográficas">

                <label>
                    <input type="checkbox"
                           id="cr-layer-image"
                           checked>
                    Ortomosaico / HD
                </label>

                <label>
                    <input type="checkbox"
                           id="cr-layer-ai"
                           checked>
                    Copas IA
                </label>

                <label>
                    <input type="checkbox"
                           id="cr-layer-gps"
                           checked>
                    Registros de campo
                </label>

                <label>
                    <input type="checkbox"
                           id="cr-layer-accuracy"
                           checked>
                    Precisión GNSS
                </label>

            </div>

            <div class="cr-map-legend"
                 aria-label="Simbología cartográfica">

                <span>
                    <b></b>
                    Posición GPS original
                </span>

                <span>
                    <b class="cr-ai-legend"></b>
                    Contorno de copa IA
                </span>

            </div>

        </div>

        <p class="cr-map-status"
           id="cr-map-status"
           role="status">
            Preparando visualización…
        </p>

        <div id="cr-record-map"
             role="region"
             aria-label="Mapa de observaciones forestales y copas UAV">
        </div>

        <div id="cr-selected-record"
             class="cr-map-detail"
             hidden>
        </div>

        <p class="cr-map-note" id="cr-map-note">
            La posición GPS del dispositivo no equivale necesariamente
            a la posición exacta del fuste ni al centro de la copa IA.
        </p>

        <div class="si-map-footnote">

            <svg class="si-svg" aria-hidden="true">
                <use href="#si-icon-info"/>
            </svg>

            <div>
                <strong>Control de confiabilidad espacial.</strong>

                Este mapa presenta las coordenadas originales
                disponibles. La coincidencia visual entre un punto
                GPS y una copa no demuestra que correspondan al mismo
                árbol. No se clasifican TP, FP o FN automáticamente.

                @if($auditAvailable)
                    Para corregir ubicaciones, utiliza
                    <a href="{{ route('campo.audit.index') }}"
                       style="color:#176b4d;font-weight:700">
                        FieldAudit
                    </a>.
                @endif
            </div>

        </div>

    </section>

    <footer class="si-footer">
        <span>
            SIGMAD · Sistema de Gestión y Monitoreo
            de Datos Forestales
        </span>

        <span>
            Inventario original · Control de calidad · V0.10.1
        </span>
    </footer>

</main>

{{-- CONFIGURACIÓN ORIGINAL DEL MAPA --}}

@php
    $sigmadCampoMapConfig = [
        'url' => route(
            'campo.records.map',
            $filters ?? []
        ),

        'missions_url' => route(
            'campo.records.layers.missions',
            array_filter([
                'parcela' => $filters['parcela'] ?? null
            ])
        ),

        'parcela_id' => $filters['parcela'] ?? null,
    ];
@endphp

<script>
    window.SIGMAD_FIELD_RECORD_MAP =
        @json($sigmadCampoMapConfig);
</script>

<script src="{{ asset('sigmad-campo-assets/vendor/proj4.js') }}"
        defer></script>

<script src="{{ asset('sigmad-campo-assets/vendor/ol.js') }}"
        defer></script>

<script src="{{ asset('sigmad-campo-assets/registros-mapa-integrado.js') }}?v=0320"
        defer></script>

@endsection
