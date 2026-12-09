<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'SAWOPT-AI | Sigma')</title>
    <link rel="stylesheet" href="{{ asset('sawopt/app-B5sPqD50.css').'?v=fonts2' }}">
    <script type="module" src="{{ asset('sawopt/app-khKdHpjB.js') }}"></script>
</head>
<body class="app-shell">
<header class="sawopt-topnav">
    <div class="container-fluid py-2 d-flex flex-wrap align-items-center justify-content-between gap-3">
        <a class="sawopt-brand" href="{{ route('sawopt.create') }}">
            <img class="sawopt-brand-logo" src="{{ asset('sawopt/sawopt-logo.png') }}" alt="">
            <strong>SAWOPT-AI</strong>
        </a>
        <nav class="sawopt-mainnav d-flex flex-wrap" aria-label="Navegación del módulo">
            <a href="{{ route('sawopt.create') }}">Nuevo análisis</a>
            <a href="{{ route('sawopt.index') }}">Historial</a>
            <a href="{{ route('dashboard1') }}">Volver a Sigma</a>
        </nav>
    </div>
</header>
<div class="container-fluid sawopt-workspace py-4" data-app-main>
    @if(session('status'))
        <p class="alert alert-info">{{ session('status') }}</p>
    @endif
    @yield('content')
</div>
</body>
</html>
