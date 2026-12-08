@extends('sawopt.layout')

@section('title', 'Crear parcela | SAWOPT-AI')

@section('content')
<main class="analysis-page">
    <section class="analysis-card mx-auto" style="max-width: 44rem">
        <h1 class="h3 mb-3">Crear parcela</h1>
        @if($errors->any())
            <ul class="alert alert-danger ps-4" role="alert">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif
        <form method="POST" action="{{ route('parcelas.store') }}">
            @csrf
            <input type="hidden" name="return_to" value="sawopt">
            <div class="row g-3">
                @foreach(['nom_parcela' => 'Nombre de la parcela', 'ubicacion' => 'Ubicación', 'extension' => 'Extensión', 'direccion' => 'Dirección', 'CP' => 'Código postal'] as $field => $label)
                    <div class="col-md-6">
                        <label class="form-label" for="{{ $field }}">{{ $label }}</label>
                        <input class="form-control" id="{{ $field }}" name="{{ $field }}" value="{{ old($field) }}"
                               @if($field === 'CP') inputmode="numeric" pattern="[1-9][0-9]{4}" maxlength="5" @else maxlength="{{ $field === 'extension' ? 50 : 255 }}" @endif required>
                    </div>
                @endforeach
                <div class="col-md-6">
                    <label class="form-label" for="id_productor">Productor</label>
                    <select class="form-select" id="id_productor" name="id_productor" required>
                        <option value="">Selecciona el productor</option>
                        @foreach($productores as $productor)
                            <option value="{{ $productor->id_productor }}" @selected((int) old('id_productor') === (int) $productor->id_productor)>
                                {{ $productor->persona->nom }} {{ $productor->persona->ap }} {{ $productor->persona->am }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="d-flex gap-2 mt-4">
                <button type="submit" class="btn btn-forest">Guardar y volver al análisis</button>
                <a href="{{ route('sawopt.create') }}" class="btn btn-outline-forest">Cancelar</a>
            </div>
        </form>
    </section>
</main>
@endsection
