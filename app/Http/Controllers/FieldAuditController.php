<?php
namespace App\Http\Controllers;
use App\Models\FieldObservation;
use App\Models\FieldMission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FieldAuditController extends Controller
{
    private const FIELDS = ['tree_id','localizado','especie','estado','dap_cm','altura_m','conf_altura','r_n_m','r_s_m','r_e_m','r_o_m','dominancia','solapamiento','visibilidad','latitud','longitud','gps_precision_m','gps_fecha','gps_metodo','motivo_sin_medicion','observaciones'];
    private const STATUS = ['en_revision','validado','excluido'];
    private function admin(Request $r): void { abort_unless($r->user()?->loadMissing('persona.rol')->persona?->rol?->nom_rol === 'Administrador',403); }
    private function same($a,$b): bool { if ($a===null || $b===null) return $a===$b; return (string)$a===(string)$b; }
    private function latest($id) { return DB::table('field_observation_corrections')->where('field_observation_id',$id)->orderByDesc('id')->first(); }
    private function original(FieldObservation $r): array { return array_replace($r->payload ?? [], ['tree_id'=>$r->tree_id]); }
    private function effective(FieldObservation $r, $v): array { return $v ? json_decode($v->effective_payload,true,512,JSON_THROW_ON_ERROR) : $this->original($r); }
    private function query(Request $r) {
        $f=$r->validate(['brigada'=>['nullable',Rule::in(['01','02','03','04','05'])],'scope'=>['nullable',Rule::in(['brigadas','todos'])],'estado'=>['nullable',Rule::in(['sin_auditar',...self::STATUS])],'buscar'=>['nullable','string','max:80']]);
        $last=DB::table('field_observation_corrections')->selectRaw('field_observation_id, MAX(id) as last_id')->groupBy('field_observation_id');
        $q=FieldObservation::query()->join('users as u','u.id','=','field_observations.user_id')->leftJoinSub($last,'lc',fn($j)=>$j->on('lc.field_observation_id','=','field_observations.id'))->leftJoin('field_observation_corrections as c','c.id','=','lc.last_id')->select('field_observations.*','u.name as brigada','u.email as email','c.id as correction_id','c.effective_payload as corrected','c.status as audit_status','c.location_source as location_source');
        if (($f['scope']??'brigadas')!=='todos') $q->whereIn('u.email',array_map(fn($i)=>sprintf('brigada%02d@woodwise.test',$i),range(1,5)));
        if (!empty($f['brigada'])) $q->where('u.email','brigada'.$f['brigada'].'@woodwise.test');
        if (($f['estado']??null)==='sin_auditar') $q->whereNull('c.id'); elseif (!empty($f['estado'])) $q->where('c.status',$f['estado']);
        if (!empty($f['buscar'])) { $s='%'.$f['buscar'].'%'; $q->where(fn($x)=>$x->where('field_observations.tree_id','like',$s)->orWhere('field_observations.candidate_id','like',$s)->orWhereRaw("JSON_UNQUOTE(JSON_EXTRACT(c.effective_payload, '$.tree_id')) LIKE ?",[$s])); }
        return $q;
    }
    public function index(Request $r) { $this->admin($r); return view('campo.registros.audit_index',['rows'=>$this->query($r)->orderBy('field_observations.id')->paginate(30)->withQueryString()]); }
    public function edit(Request $r, FieldObservation $record) {
        $this->admin($r); $latest=$this->latest($record->id); $p=$this->effective($record,$latest); $original=$this->original($record);
        $missions=FieldMission::where('id_parcela',$record->id_parcela)->where('status','active')->orderBy('id')->get(['uuid','title']);
        $history=DB::table('field_observation_corrections as c')->join('users as u','u.id','=','c.reviewer_id')->where('c.field_observation_id',$record->id)->orderByDesc('c.id')->get(['c.*','u.name as reviewer']);
        return view('campo.registros.audit_edit',compact('record','latest','p','original','missions','history'));
    }
    public function save(Request $r, FieldObservation $record) {
        $this->admin($r);
        $rules=['version'=>['required','integer','min:0'],'action_type'=>['required',Rule::in(['save','restore'])],'status'=>['required',Rule::in(self::STATUS)],'reason'=>['required','string','min:8','max:2000'],'location_source'=>['nullable',Rule::in(['gnss_remedicion','ortomosaico','documental','aproximada','original'])],'data'=>['required','array:'.implode(',',self::FIELDS)]];
        foreach(self::FIELDS as $k) $rules['data.'.$k]=['present','nullable','string','max:3000'];
        foreach(['dap_cm'=>1000,'altura_m'=>150,'r_n_m'=>100,'r_s_m'=>100,'r_e_m'=>100,'r_o_m'=>100,'gps_precision_m'=>100000] as $k=>$max) $rules['data.'.$k]=['present','nullable','numeric','min:0','max:'.$max];
        $rules['data.dap_cm'][]='gt:0'; $rules['data.altura_m'][]='gt:0';
        $rules['data.latitud']=['present','nullable','numeric','between:-90,90']; $rules['data.longitud']=['present','nullable','numeric','between:-180,180'];
        foreach(['localizado'=>['si','no','dudoso'],'especie'=>['PL','QR','O','ND'],'estado'=>['vivo','muerto','ND'],'conf_altura'=>['alta','media','baja'],'dominancia'=>['D','CD','I','S'],'visibilidad'=>['F','M','D','MD'],'solapamiento'=>['0','1','2','3'],'gps_metodo'=>['telefono','sin_gps']] as $k=>$opts) $rules['data.'.$k]=['present','nullable',Rule::in($opts)];
        $rules['data.tree_id']=['present','nullable','string','max:80']; $rules['data.gps_fecha']=['present','nullable','date']; $rules['data.motivo_sin_medicion']=['present','nullable','string','max:300'];
        $v=$r->validate($rules);
        DB::transaction(function() use($r,$record,$v){
            $current=FieldObservation::whereKey($record->id)->lockForUpdate()->firstOrFail(); $prev=$this->latest($current->id);
            if ((int)($prev->id??0)!==(int)$v['version']) throw ValidationException::withMessages(['version'=>'El registro cambió. Recarga la página antes de guardar.']);
            $original=$this->original($current); $before=$this->effective($current,$prev); $after=$v['action_type']==='restore'?$original:array_replace($before,$v['data']);
            $source=$v['action_type']==='restore'?'original':($v['location_source']??'original');
            if ($v['action_type']!=='restore' && ((($after['latitud']??null)===null) !== (($after['longitud']??null)===null))) throw ValidationException::withMessages(['data.latitud'=>'Latitud y longitud deben estar ambas presentes o ambas vacías.']);
            $changedLocation=false; foreach(['latitud','longitud','gps_precision_m','gps_fecha','gps_metodo'] as $k) if (!$this->same($after[$k]??null,$before[$k]??null)) $changedLocation=true;
            if ($v['action_type']!=='restore' && $source==='original') { foreach(['latitud','longitud','gps_precision_m','gps_fecha','gps_metodo'] as $k) { if (!$this->same($after[$k]??null,$original[$k]??null)) throw ValidationException::withMessages(['location_source'=>'Los datos de posición difieren de la captura: indica su procedencia real.']); } }
            if ($changedLocation && $source==='gnss_remedicion' && ($after['latitud']??null)!==null && empty($after['gps_fecha'])) throw ValidationException::withMessages(['data.gps_fecha'=>'Indica la fecha de la remedición GNSS.']);
            if (in_array($source,['ortomosaico','documental','aproximada'],true)) { $after['gps_precision_m']=null; $after['gps_fecha']=null; $after['gps_metodo']=null; }
            $changed=false; foreach(self::FIELDS as $k) if (!$this->same($before[$k]??null,$after[$k]??null)) $changed=true;
            if ($source!==($prev->location_source??'original')) $changed=true;
            $status=$changed||$v['action_type']==='restore'?'en_revision':$v['status']; if($v['status']==='excluido' && $v['action_type']!=='restore') $status='excluido';
            if ($status==='validado') {
                if (($current->grupo!=='A'||($after['localizado']??null)!=='no') && (empty($after['tree_id'])||empty($after['especie']))) throw ValidationException::withMessages(['status'=>'Falta ID o especie; no puede validarse.']);
            }
            DB::table('field_observation_corrections')->insert(['field_observation_id'=>$current->id,'reviewer_id'=>$r->user()->id,'effective_payload'=>json_encode($after,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),'location_source'=>$source,'status'=>$status,'reason'=>$v['reason'],'created_at'=>now()]);
        });
        return redirect()->route('campo.audit.edit',$record->id)->with('status','Versión registrada. Los datos originales permanecen intactos.');
    }
    private function cell($v): string { if($v===null)return ''; if(is_int($v)||is_float($v)|| (is_string($v)&&preg_match('/^-?\d+(?:\.\d+)?$/D',$v)))return (string)$v; $s=(string)$v; return preg_match('/^[\x00-\x20]*[=+@\-]/u',$s)?"'".$s:$s; }
    public function export(Request $r) {
        $this->admin($r); $mode=$r->validate(['mode'=>['nullable',Rule::in(['original','corregido','validado'])]])['mode']??'corregido'; $q=$this->query($r)->orderBy('field_observations.id'); if($mode==='validado')$q->where('c.status','validado');
        return response()->streamDownload(function()use($q,$mode){ $out=fopen('php://output','w'); fwrite($out,"\xEF\xBB\xBF"); fputcsv($out,['registro_id','uuid','brigada','parcela_id','grupo','candidate_id','mission_uuid','detection_ref',...self::FIELDS,'estado_auditoria','version','origen_ubicacion','hash_original','fecha_campo']); foreach($q->cursor() as $row){ $p=$mode!=='original'&&$row->corrected?json_decode($row->corrected,true):$this->original($row); $vals=[$row->id,$row->uuid,$row->brigada,$row->id_parcela,$row->grupo,$row->candidate_id,$p['mission_uuid']??null,$p['detection_ref']??null]; foreach(self::FIELDS as $k)$vals[]=$p[$k]??null; array_push($vals,$mode==='original'?'original':($row->audit_status??'sin_auditar'),$mode==='original'?null:$row->correction_id,$mode==='original'?'original':($row->location_source??'original'),$row->payload_sha256,$row->client_created_at?->toIso8601String()); fputcsv($out,array_map(fn($x)=>$this->cell($x),$vals)); } fclose($out); },'sigmad_'.$mode.'_'.now()->format('Ymd_His').'.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
    }
}
