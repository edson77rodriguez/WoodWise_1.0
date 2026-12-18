<?php
namespace App\Http\Controllers;
use App\Models\AnalysisJob;
use App\Services\SigmadB08Contract as Contract;
use App\Services\SigmadB08Requests;
use App\Services\SigmadB08Monitor;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
final class SigmadB08RequestController extends Controller
{
    public function status(Request $request,string $analysisUuid,SigmadB08Monitor $monitor) {
        abort_unless($request->user() && data_get($request->user(),'persona.rol.nom_rol')==='Administrador',403);
        abort_unless(Str::isUuid($analysisUuid),404);
        $job=AnalysisJob::query()->where('uuid',$analysisUuid)->firstOrFail();
        try { $data=$monitor->snapshot($job,$request->boolean('probe')); }
        catch (\Throwable) { $data=['available'=>false,'checked_at'=>now()->toIso8601String()]; }
        return response()->json($data)->header('Cache-Control','no-store, private');
    }

    public function store(Request $request,string $analysisUuid,SigmadB08Requests $requests) {
        abort_unless($request->user() && data_get($request->user(),'persona.rol.nom_rol')==='Administrador',403);
        abort_unless(Str::isUuid($analysisUuid),404);
        $job=AnalysisJob::query()->where('uuid',$analysisUuid)->firstOrFail();
        $data=$request->validate(['mode'=>'required|in:ESTRICTO,ESCENARIO_HIPOTETICO','consent'=>'nullable|in:1']);
        $mode=$data['mode'];
        $auth=null;
        if ($mode===Contract::SCENARIO) {
            if (($data['consent']??null)!=='1') return back()->with('b08_notice','Debe aceptar explícitamente la hipótesis de especie y copa-individuo.');
            $auth=Contract::AUTH;
        }
        try {
            $status=$requests->enqueue($job,$mode,$auth,(int)$request->user()->id,'WEB_ADMIN_EXPLICIT',true);
            $notice=$status==='completed'?'Evaluación B08 ya disponible.':'Solicitud B08 registrada. Actualice el mapa para consultar su estado.';
        } catch (\Throwable) { $notice='No se pudo registrar B08. Compruebe los artefactos y la instalación; B07 no se modifica.'; }
        return redirect()->route('analysis.map',['analysisUuid'=>$analysisUuid])->with('b08_notice',$notice);
    }
}
