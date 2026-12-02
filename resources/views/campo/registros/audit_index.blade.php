@extends('layouts.uav')
@section('title','SIGMAD · Auditoría de campo')
@push('styles')
<link rel="stylesheet" href="{{ asset('sigmad-campo-assets/registros.css') }}">
<link rel="stylesheet" href="{{ asset('sigmad-campo-assets/registros-auditoria.css') }}?v=0100">
@endpush
@section('content')
<main class="cr-wrap fa-audit">
<header class="cr-head"><div><p class="cr-eyebrow">SIGMAD / Campo / FieldAudit</p><h1>Auditoría del inventario</h1><p>Corrige y documenta la verdad de campo sin sobrescribir la captura original.</p></div><a class="cr-btn cr-light" href="{{ route('campo.records.index') }}">Inventario original</a></header>
@if($errors->any())<div class="cr-notice cr-error">{{ implode(' · ', $errors->all()) }}</div>@endif
<section class="cr-panel"><h2>Selecciona los registros</h2><form class="cr-filters" method="GET" action="{{ route('campo.audit.index') }}">
<label>Usuarios<select name="scope"><option value="brigadas" @selected(request('scope','brigadas')==='brigadas')>Solo las cinco brigadas</option><option value="todos" @selected(request('scope')==='todos')>Todos los usuarios</option></select></label>
<label>Brigada<select name="brigada"><option value="">Todas</option>@foreach(['01','02','03','04','05'] as $b)<option value="{{ $b }}" @selected(request('brigada')===$b)>Brigada {{ $b }}</option>@endforeach</select></label>
<label>Auditoría<select name="estado"><option value="">Todos</option>@foreach(['sin_auditar'=>'Sin auditar','en_revision'=>'En revisión','validado'=>'Validado','excluido'=>'Excluido'] as $k=>$v)<option value="{{ $k }}" @selected(request('estado')===$k)>{{ $v }}</option>@endforeach</select></label>
<label>ID original o corregido<input name="buscar" maxlength="80" value="{{ request('buscar') }}"></label>
<div class="cr-filter-actions"><button class="cr-btn">Filtrar</button><a class="cr-btn cr-light" href="{{ route('campo.audit.index') }}">Limpiar</a></div></form></section>
<section class="cr-panel"><div class="cr-section-head"><h2>{{ $rows->total() }} registros en la selección</h2><div class="cr-head-actions">@foreach(['original'=>'CSV original','corregido'=>'CSV auditado','validado'=>'CSV validado'] as $k=>$label)<a class="cr-btn cr-light" href="{{ route('campo.audit.export', array_merge(request()->only(['scope','brigada','estado','buscar']),['mode'=>$k])) }}">{{ $label }}</a>@endforeach</div></div>
<p class="cr-muted">Los estados de FieldAudit son independientes de la revisión del inventario original. El CSV auditado incluye los excluidos identificados como tales; el validado solo incluye aprobados en FieldAudit.</p>
<div class="cr-scroll"><table class="cr-table"><thead><tr><th>Registro</th><th>Árbol</th><th>Brigada</th><th>Grupo</th><th>DAP (cm)</th><th>Altura (m)</th><th>GPS</th><th>Auditoría</th><th></th></tr></thead><tbody>
@forelse($rows as $r)
@php
$p=$r->corrected ? json_decode($r->corrected,true) : array_replace($r->payload??[],['tree_id'=>$r->tree_id]);
$gps=is_numeric($p['latitud']??null)&&is_numeric($p['longitud']??null);
@endphp
<tr><td>#{{ $r->id }}</td><td><strong>{{ $p['tree_id']??$r->candidate_id??'Sin ID' }}</strong>@if(($p['tree_id']??null)!==$r->tree_id)<small>Original: {{ $r->tree_id??'—' }}</small>@endif</td><td>{{ $r->brigada }}</td><td>{{ $r->grupo }}</td><td>{{ $p['dap_cm']??'—' }}</td><td>{{ $p['altura_m']??'—' }}</td><td>{{ $gps?($r->location_source??'Original'):'Sin coordenadas' }}</td><td><span class="cr-pill cr-{{ $r->audit_status??'pendiente' }}">{{ str_replace('_',' ',$r->audit_status??'sin_auditar') }}</span></td><td><a class="cr-btn cr-light" href="{{ route('campo.audit.edit',$r->id) }}">Editar</a></td></tr>
@empty<tr><td colspan="9" class="cr-empty">No hay registros para los filtros elegidos.</td></tr>@endforelse
</tbody></table></div><div class="cr-page-nav"><span>Página {{ $rows->currentPage() }} de {{ $rows->lastPage() }}</span><span>@if(!$rows->onFirstPage())<a href="{{ $rows->previousPageUrl() }}">Anterior</a>@endif @if($rows->hasMorePages())<a href="{{ $rows->nextPageUrl() }}">Siguiente</a>@endif</span></div></section></main>
@endsection
