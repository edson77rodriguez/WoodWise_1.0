@extends('sawopt.layout')

@section('title', 'Marcar llanta | SAWOPT-AI')

@section('content')
<main class="analysis-page">
    <section class="analysis-card mx-auto" style="max-width: 64rem">
        <h1 class="h3">Marcar llanta del análisis #{{ $analysis->displayNumber() }}</h1>
        <p>Marca dos bordes exteriores opuestos de la llanta, pasando por el centro. Usa 1.00 m si ese es su diámetro exterior.</p>
        @if($errors->any())
            <ul class="alert alert-danger ps-4" role="alert">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif
        @if($analysis->status === \App\Sawopt\Enums\AnalysisStatus::Completed)
            <p>Al guardar, podrás recalcular este análisis con la misma foto.</p>
        @endif
        <form method="POST" action="{{ route('sawopt.reference.update', $analysis) }}">
            @csrf
            @method('PATCH')
            <label for="diameter_m" class="form-label">Diámetro exterior en metros</label>
            <input class="form-control mb-3" style="max-width: 12rem" id="diameter_m" name="diameter_m"
                   type="number" step="0.01" min="0.1" max="5" required value="{{ old('diameter_m', '1.00') }}">
            @foreach(['point_a_x', 'point_a_y', 'point_b_x', 'point_b_y'] as $point)
                <input type="hidden" id="{{ $point }}" name="{{ $point }}">
            @endforeach
            <div class="position-relative d-inline-block mw-100">
                <img id="tire-photo" class="d-block mw-100" style="cursor: crosshair"
                     src="{{ $analysis->imageUrl() }}" alt="Foto guardada del cargamento. Marca los bordes de la llanta.">
                <span id="point-a" class="position-absolute badge text-bg-success" style="pointer-events:none;transform:translate(-50%,-50%)" hidden>A</span>
                <span id="point-b" class="position-absolute badge text-bg-success" style="pointer-events:none;transform:translate(-50%,-50%)" hidden>B</span>
            </div>
            <p class="mt-3" id="tire-instructions" aria-live="polite">Marca el primer borde exterior.</p>
            <button id="save-reference" class="btn btn-forest" type="submit" disabled>Guardar referencia</button>
            <a class="btn btn-outline-forest" href="{{ route('sawopt.index') }}">Volver al historial</a>
        </form>
    </section>
</main>
<script>
    const photo = document.getElementById('tire-photo');
    const save = document.getElementById('save-reference');
    const instructions = document.getElementById('tire-instructions');
    let point = 'a';
    photo.addEventListener('click', (event) => {
        const rect = photo.getBoundingClientRect();
        const x = Math.min(1, Math.max(0, (event.clientX - rect.left) / rect.width));
        const y = Math.min(1, Math.max(0, (event.clientY - rect.top) / rect.height));
        document.getElementById('point_' + point + '_x').value = x.toFixed(8);
        document.getElementById('point_' + point + '_y').value = y.toFixed(8);
        const marker = document.getElementById('point-' + point);
        marker.style.left = (x * 100) + '%';
        marker.style.top = (y * 100) + '%';
        marker.hidden = false;

        if (point === 'a') {
            document.getElementById('point-b').hidden = true;
            save.disabled = true;
            instructions.textContent = 'Marca el borde exterior opuesto.';
            point = 'b';
        } else {
            save.disabled = false;
            instructions.textContent = 'Guarda la referencia o vuelve a hacer clic para marcar ambos puntos otra vez.';
            point = 'a';
        }
    });
</script>
@endsection
