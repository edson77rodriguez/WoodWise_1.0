<?php

namespace App\Http\Controllers;

use App\Models\AnalysisJob;
use App\Services\SigmadB11ExcelExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class SigmadB11ExportController extends Controller
{
    public function xlsx(Request $request, string $analysisUuid, SigmadB11ExcelExport $exporter)
    {
        abort_unless($request->user() && data_get($request->user(), 'persona.rol.nom_rol') === 'Administrador', 403);
        abort_unless(Str::isUuid($analysisUuid), 404);

        $job = AnalysisJob::query()->where('uuid', $analysisUuid)->firstOrFail();

        try {
            $file = $exporter->make($job, (int) $request->user()->id);
            clearstatcache(true, $file['path']);
            $size = filesize($file['path']);
            if ($size === false || $size !== (int) $file['size']) {
                throw new \RuntimeException('B11: el archivo cambió después de validarse');
            }

            Log::info('SIGMAD_B11_XLSX_READY', [
                'analysis_uuid' => $analysisUuid,
                'filename' => $file['filename'],
                'bytes' => $size,
                'sha256' => $file['sha256'],
                'rows' => $file['rows'],
                'mode' => $file['mode'],
                'exporter' => SigmadB11ExcelExport::VERSION,
            ]);
        } catch (\Throwable $e) {
            report($e);
            return redirect()
                ->route('analysis.map', ['analysisUuid' => $analysisUuid])
                ->with('b08_notice', 'No fue posible generar un XLSX íntegro. B11 bloqueó la descarga para evitar entregar un archivo dañado.');
        }

        $response = response()->download($file['path'], $file['filename'], [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Length' => (string) $size,
            'Content-Transfer-Encoding' => 'binary',
            'Content-Encoding' => 'identity',
            'Cache-Control' => 'no-store, private, max-age=0, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '0',
            'X-Content-Type-Options' => 'nosniff',
            'X-SIGMAD-XLSX-SHA256' => $file['sha256'],
            'X-SIGMAD-Exporter' => SigmadB11ExcelExport::VERSION,
        ]);

        return $response->deleteFileAfterSend(true);
    }
}
