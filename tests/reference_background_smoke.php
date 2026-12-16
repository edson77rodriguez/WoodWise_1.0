<?php
namespace Illuminate\Support\Facades {
    class Storage { public static function disk($name) {return new class { public function readStream($key) {global $objects; if (!isset($objects[$key])) return false; $s=fopen('php://temp','w+'); fwrite($s,$objects[$key]); rewind($s); return $s;}};}}
}
namespace Illuminate\Http {
    class Request {public function __construct(private array $query=[]){ } public function query($key){return $this->query[$key]??null;}}
}
namespace App\Http\Controllers { class Controller {} }
namespace {
    class FakeResponse {public function __construct(public $body=null,public $status=200,public $headers=[]){ } public function json($data,$status=200){return new self($data,$status,['Content-Type'=>'application/json']);} public function header($k,$v){$this->headers[$k]=$v;return $this;}}
    function response($body=null,$status=200,$headers=[]){return new FakeResponse($body,$status,$headers);}
    function abort_unless($ok,$code){if(!$ok)throw new \Exception('HTTP '.$code);}
    function config($k) {global $cfg; return $cfg[$k]??null;}
    require __DIR__.'/../app/Http/Controllers/SigmadV4ReferenceBackgroundController.php';
    $class=new \App\Http\Controllers\SigmadV4ReferenceBackgroundController();
    $method=new \ReflectionMethod($class,'verifiedManifest');
    $read=new \ReflectionMethod($class,'readVerified');
    $prefix='analyses/fd16eb1abdba48ceb09475c549445250/sigmad-v4-review/reference-background-v1/';
    $cfg=['sigmad_v4.disk'=>'r2','sigmad_v4.release_id'=>'RLS_20261215_231024_592592','sigmad_v4.reference_sha256'=>'ba4ef0af759e575d315badb0eaa70ca86585c65cf31ba3f8140e47ee23979b66'];
    $m=['schema'=>'SIGMAD_V4_REFERENCE_BACKGROUND_1','job_id'=>'fd16eb1abdba48ceb09475c549445250','release_id'=>$cfg['sigmad_v4.release_id'],'reference_sha256'=>$cfg['sigmad_v4.reference_sha256'],'source_sha256'=>'03f9722f33d88a31c24cdec15aeb26e0b4dccbfbffb8e8273aba276f976ae8bb','report_sha256'=>'3e3de2d82ee0343abe15f65b78a2b81a8194499d42f2231c7c5ee7555085f680','crs'=>'EPSG:3857','scope'=>'DEVELOPMENT_WINDOWS_ONLY','tiles'=>[]];
    $data=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAADCAYAAAC56t6BAAAAFklEQVR4nGOUS9H4z8DAwMDEAAVwBgAn5QGvNiCZigAAAABJRU5ErkJggg==');
    for($i=1;$i<=8;$i++){$n=sprintf('window-%02d.png',$i);$m['tiles'][]=['name'=>$n,'extent'=>[-100,-100,-50,-50],'width'=>2,'height'=>3,'bytes'=>strlen($data),'sha256'=>hash('sha256',$data)];$objects[$prefix.$n]=$data;}
    $update=function() use (&$m,&$objects,&$cfg,$prefix){$objects[$prefix.'manifest.json']=json_encode($m);$cfg['sigmad_v4.background_sha256']=hash('sha256',$objects[$prefix.'manifest.json']);};$update();
    if(count($method->invoke($class)['tiles'])!==8) throw new \Exception('Manifest check failed');
    if($read->invoke($class,'window-01.png',hash('sha256',$data),100,strlen($data))!==$data) throw new \Exception('Read failed');
    echo "PASS: pinned manifest and tile checksum\n";
    $response=$class->tileById('01');
    if($response->status!==200||$response->body!==$data||$response->headers['Content-Type']!=='image/png'||$response->headers['X-Sigmad-Image-SHA256']!==hash('sha256',$data))throw new \Exception('Invalid image response');
    echo "PASS: extensionless controller returns real PNG with checksum\n";
    $manifest=$class->manifest(new \Illuminate\Http\Request());
    if($manifest->status!==200||$manifest->body['delivery']!=='manifest-json-base64-v5'||count($manifest->body['tiles'])!==8)throw new \Exception('Manifest query mode missing');
    for($i=1;$i<=8;$i++){
        $name=sprintf('window-%02d.png',$i);
        $response=$class->manifest(new \Illuminate\Http\Request(['tile'=>$name]));
        if($response->status!==200||$response->body!==$data||$response->headers['Content-Type']!=='image/png'||$response->headers['X-Sigmad-Image-SHA256']!==hash('sha256',$data))throw new \Exception('Invalid query image response');
    }
    for($i=1;$i<=8;$i++){
        $name=sprintf('window-%02d.png',$i);
        $response=$class->manifest(new \Illuminate\Http\Request(['tile'=>$name,'format'=>'base64']));
        $d=$response->body;
        if($response->status!==200||$response->headers['Content-Type']!=='application/json'||$d['schema']!=='SIGMAD_V4_PNG_BASE64_1'||$d['name']!==$name||$d['bytes']!==strlen($data)||$d['sha256']!==hash('sha256',$data)||base64_decode($d['data'],true)!==$data||$d['width']!==2||$d['height']!==3)throw new \Exception('Invalid Base64 image');
    }
    $response=$class->manifest(new \Illuminate\Http\Request(['tile'=>'window-01.png','format'=>['base64']]));
    if($response->status!==400||$response->body['code']!=='INVALID_FORMAT')throw new \Exception('Invalid format accepted');
    echo "PASS: all 8 PNGs transported as exact Base64 JSON and format validated\n";
    foreach(['../private.png','window-09.png',['window-01.png'],''] as $invalid){
        $response=$class->manifest(new \Illuminate\Http\Request(['tile'=>$invalid]));
        if($response->status!==400||$response->body['code']!=='INVALID_TILE')throw new \Exception('Invalid query accepted');
    }
    echo "PASS: manifest query returns all 8 PNGs and rejects invalid parameters\n";
    $objects[$prefix.'window-01.png']='tampered';
    $response=$class->tileById('01'); if($response->status!==502||$response->body['code']!=='SIZE_MISMATCH')throw new \Exception('Invalid diagnostic');
    echo "PASS: image corruption returns controlled 502 diagnostic\n";
    $response=$class->manifest(new \Illuminate\Http\Request(['tile'=>'window-01.png'])); if($response->status!==502||$response->body['code']!=='SIZE_MISMATCH')throw new \Exception('Invalid query diagnostic');
    $response=$class->manifest(new \Illuminate\Http\Request(['tile'=>'window-01.png','format'=>'base64'])); if($response->status!==502||$response->body['code']!=='SIZE_MISMATCH')throw new \Exception('Invalid Base64 corruption diagnostic');
    try{$read->invoke($class,'window-01.png',hash('sha256',$data),100,strlen($data));throw new \LogicException('Tampering accepted');}catch(\RuntimeException $e){}
    $m['tiles'][0]['name']='../private.png';$update();
    try{$method->invoke($class);throw new \LogicException('Traversal accepted');}catch(\RuntimeException $e){}
    echo "PASS: tampering and invalid filename rejected\n";
}
