@if (in_array($analysis->status, [\App\Sawopt\Enums\AnalysisStatus::Pending, \App\Sawopt\Enums\AnalysisStatus::Completed, \App\Sawopt\Enums\AnalysisStatus::Failed], true))
    <form method="POST" action="{{ route('sawopt.destroy', $analysis) }}"
          onsubmit="return window.confirm('¿Eliminar el análisis #{{ $analysis->displayNumber() }} del historial?');">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-outline-danger btn-sm">
            <i class="bi bi-trash me-1" aria-hidden="true"></i>Eliminar análisis
        </button>
    </form>
@endif