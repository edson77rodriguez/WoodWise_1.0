<?php

namespace App\Http\Controllers;

use App\Models\AnalysisJob;
use App\Services\SigmadB11ExcelExport;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class SigmadB11ExportController extends Controller
{
    public function xlsx(Request $request,string $analysisUuid,SigmadB11ExcelExport $exporter)
    {
        abort_unless($request->user() && data_get($request->user(),'persona.rol.nom_rol')==='Administrador',403);
        abort_unless(Str::isUuid($analysisUuid),404);
        $job=AnalysisJob::query()->where('uuid',$analysisUuid)->firstOrFail();
        try { $file=$exporter->make($job,(int)$request->user()->id); }
        catch (\Throwable $e) {
            report($e);
            return redirect()->route('analysis.map',['analysisUuid'=>$analysisUuid])->with('b08_notice','No fue posible generar el Excel profesional. Verifique que el análisis tenga una evaluación B08 persistida.');
        }
        return response()->download($file['path'],$file['filename'],[
            'Content-Type'=>'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control'=>'no-store, private, max-age=0',
            'Pragma'=>'no-cache',
            'X-Content-Type-Options'=>'nosniff',
        ])->deleteFileAfterSend(true);
    }
}
