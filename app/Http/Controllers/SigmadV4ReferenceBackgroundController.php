<?php
namespace App\Http\Controllers;

use Illuminate\Support\Facades\Storage;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

/** Immutable, read-only imagery for the frozen development reference. */
class SigmadV4ReferenceBackgroundController extends Controller
{
    private const JOB = 'fd16eb1abdba48ceb09475c549445250';
    private const PREFIX = 'analyses/'.self::JOB.'/sigmad-v4-review/reference-background-v1/';
    private const SOURCE = '03f9722f33d88a31c24cdec15aeb26e0b4dccbfbffb8e8273aba276f976ae8bb';
    private const REPORT = '3e3de2d82ee0343abe15f65b78a2b81a8194499d42f2231c7c5ee7555085f680';
    private function check(bool $ok, string $code='INVALID_MANIFEST'): void { if (!$ok) throw new RuntimeException($code); }
    private function readVerified(string $name, string $sha, int $limit, ?int $size=null): string
    {
        $this->check(preg_match('/\A[a-f0-9]{64}\z/', $sha)===1);
        $stream=Storage::disk(config('sigmad_v4.disk'))->readStream(self::PREFIX.$name);
        $this->check(is_resource($stream), 'OBJECT_UNAVAILABLE');
        $raw='';
        try {
            while (!feof($stream)) {
                $chunk=fread($stream, 262144);
                $this->check($chunk!==false && ($chunk!=='' || feof($stream)), 'OBJECT_READ_FAILED');
                $raw.=$chunk; $this->check(strlen($raw)<=$limit, 'OBJECT_TOO_LARGE');
            }
        } finally { fclose($stream); }
        $this->check($size===null || strlen($raw)===$size, 'SIZE_MISMATCH');
        $this->check(hash_equals($sha,hash('sha256',$raw)), 'SHA256_MISMATCH');
        return $raw;
    }
    private function verifiedManifest(): array
    {
        $sha=(string)config('sigmad_v4.background_sha256');
        $m=json_decode($this->readVerified('manifest.json',$sha,65536),true,32,JSON_THROW_ON_ERROR);
        $this->check(is_array($m) && ($m['schema']??null)==='SIGMAD_V4_REFERENCE_BACKGROUND_1' && ($m['job_id']??null)===self::JOB && ($m['release_id']??null)===config('sigmad_v4.release_id') && ($m['reference_sha256']??null)===config('sigmad_v4.reference_sha256') && ($m['source_sha256']??null)===self::SOURCE && ($m['report_sha256']??null)===self::REPORT && ($m['crs']??null)==='EPSG:3857' && ($m['scope']??null)==='DEVELOPMENT_WINDOWS_ONLY' && is_array($m['tiles']??null) && count($m['tiles'])===8);
        $seen=[];
        foreach ($m['tiles'] as $t) {
            $n=$t['name']??''; $e=$t['extent']??null;
            $this->check(is_string($n) && preg_match('/\Awindow-0[1-8]\.png\z/',$n)===1 && !isset($seen[$n]) && is_array($e) && array_is_list($e) && count($e)===4 && is_int($t['bytes']??null) && $t['bytes']>0 && $t['bytes']<=8*1024*1024 && is_string($t['sha256']??null) && preg_match('/\A[a-f0-9]{64}\z/',$t['sha256'])===1);
            foreach ($e as $v) $this->check((is_int($v)||is_float($v)) && is_finite((float)$v) && abs($v)<20037509);
            $this->check($e[2]>$e[0] && $e[3]>$e[1]); $seen[$n]=true;
            foreach (['width','height'] as $k) $this->check(is_int($t[$k]??null) && $t[$k]>0 && $t[$k]<=2048);
        }
        return $m;
    }
    public function manifest(Request $request)
    {
        // Deliver images through the very same authenticated path as the manifest.
        // Never accept an arbitrary object key or a filesystem path.
        $tile = $request->query('tile');
        if ($tile !== null) {
            if (!is_string($tile) || preg_match('/\Awindow-0[1-8]\.png\z/', $tile) !== 1) {
                return response()->json(['code'=>'INVALID_TILE','message'=>'Identificador de imagen inválido.'],400)->header('Cache-Control','private, no-store');
            }
            $format = $request->query('format');
            if ($format !== null && $format !== 'base64') {
                return response()->json(['code'=>'INVALID_FORMAT','message'=>'Formato de entrega inválido.'],400)->header('Cache-Control','private, no-store');
            }
            return $this->tile($tile, $format === 'base64');
        }
        if (!config('sigmad_v4.background_sha256')) return response()->json(['available'=>false,'message'=>'Fondo de referencia pendiente de publicación.'],200)->header('Cache-Control','private, no-store');
        try { return response()->json(['available'=>true,'delivery'=>'manifest-json-base64-v5']+$this->verifiedManifest())->header('Cache-Control','private, no-store'); }
        catch(Throwable $e) { return response()->json(['available'=>false,'message'=>'No se pudo verificar el fondo de referencia.'],502)->header('Cache-Control','private, no-store'); }
    }
    public function tileById(string $id)
    {
        abort_unless(preg_match('/\A0[1-8]\z/',$id)===1,404);
        return $this->tile('window-'.$id.'.png');
    }
    public function tile(string $name, bool $encoded = false)
    {
        abort_unless(preg_match('/\Awindow-0[1-8]\.png\z/',$name)===1,404);
        try {
            $m=$this->verifiedManifest();
            foreach ($m['tiles'] as $t) if ($t['name']===$name) {
                $raw=$this->readVerified($name,$t['sha256'],8*1024*1024,$t['bytes']);
                $this->check(str_starts_with($raw,"\x89PNG\r\n\x1a\n"), 'INVALID_PNG');
                $info=@getimagesizefromstring($raw);
                $this->check(is_array($info) && $info[2]===IMAGETYPE_PNG && $info[0]===$t['width'] && $info[1]===$t['height'], 'INVALID_PNG_DIMENSIONS');
                // JSON transport prevents image-specific transformations by intermediary servers.
                // The browser reconstructs the exact original PNG, never a resampled copy.
                if ($encoded) {
                    return response()->json([
                        'schema'=>'SIGMAD_V4_PNG_BASE64_1', 'name'=>$name,
                        'encoding'=>'base64', 'mime'=>'image/png',
                        'bytes'=>$t['bytes'], 'sha256'=>$t['sha256'],
                        'width'=>$t['width'], 'height'=>$t['height'],
                        'data'=>base64_encode($raw),
                    ])->header('Cache-Control','private, no-store, no-transform')->header('X-Content-Type-Options','nosniff');
                }
                return response($raw,200,['Content-Type'=>'image/png','Cache-Control'=>'private, no-store, no-transform','X-Content-Type-Options'=>'nosniff','X-Sigmad-Image-SHA256'=>$t['sha256'],'X-Sigmad-Image-Bytes'=>(string)$t['bytes']]);
            }
        } catch(Throwable $e) {
            $known=['INVALID_MANIFEST','OBJECT_UNAVAILABLE','OBJECT_READ_FAILED','OBJECT_TOO_LARGE','SIZE_MISMATCH','SHA256_MISMATCH','INVALID_PNG','INVALID_PNG_DIMENSIONS'];
            $code=in_array($e->getMessage(),$known,true)?$e->getMessage():'STORAGE_OR_RESPONSE_ERROR';
            return response()->json(['message'=>'Imagen no disponible o integridad incorrecta.','code'=>$code],502)->header('Cache-Control','private, no-store');
        }
        abort(404);
    }
}
