<?php
// Standalone synthetic test; no network, no Laravel installation needed.
namespace Illuminate\Support\Facades {
    class Http {
        public static function acceptJson() { return new self; }
        public function __call($method,$args) { return $this; }
        public function get($url) { return new FakeResponse(str_ends_with($url,'/health') ? $GLOBALS['health'] : (str_contains($url,'/jobs/') ? $GLOBALS['remote'] : $GLOBALS['ref'])); }
        public function post($url,$payload) { if(!str_ends_with($url,'/jobs')) throw new \RuntimeException('Unexpected endpoint'); $GLOBALS['sent']=$payload; return new FakeResponse($GLOBALS['remote'],202); }
    }
    class FakeResponse {
        public function __construct(private array $data, private int $code=200) {}
        public function status() { return $this->code; }
        public function json() { return $this->data; }
    }
    class DB { public static function transaction($fn) { return $fn(); } }
    class Storage {
        public static function disk($name) { return new self; }
        public function readStream($key) {
            if (!isset($GLOBALS['objects'][$key])) return null;
            $f=fopen('php://temp','w+b'); fwrite($f,$GLOBALS['objects'][$key]); rewind($f); return $f;
        }
    }
}
namespace App\Models {
    class SigmadV4Run {
        public $source_sha256, $payload, $state, $snapshot;
        public static function where($field,$id) { if($id!==$GLOBALS['testRid']) throw new \RuntimeException('Wrong ID'); return $GLOBALS['record']; }
        public function lockForUpdate(){return $this;}
        public function firstOrFail(){return $this;}
        public function update($changes){foreach($changes as $key=>$value)$this->$key=$value;}
    }
}
namespace {
    function now() { return new class { public function toIso8601String(){return '2026-12-16T00:00:00Z';} }; }
    function config($k) { return $GLOBALS['cfg'][$k] ?? null; }
    require __DIR__.'/../app/Services/SigmadV4Client.php';
    $job=str_repeat('a',32); $release='test-release'; $releaseSha=str_repeat('b',64); $prefix="analyses/$job/sigmad-v4-review/";
    $counts=['candidate_catalog.geojson'=>44,'default_review.geojson'=>3,'advanced_review.geojson'=>1];
    $flags=['inventory_mutation_allowed'=>false,'production_ready'=>false,'benchmark_ready'=>false,'confidence_calibrated'=>false];
    $m=['schema_version'=>'SIGMAD_V4_R2_REVIEW_1','job_id'=>$job,'release_id'=>$release,'release_manifest_sha256'=>$releaseSha,'mode'=>'DEVELOPMENT_SMOKE','scope'=>'REVIEW_ONLY','web_crs'=>'EPSG:4326','state'=>'REVIEW_READY','tree_count'=>null,'artifacts'=>[]]+$flags;
    foreach (array_merge(array_keys($counts),['candidate_quality.json','review_groups.json','conflict_edges.json']) as $name) {
        $raw=isset($counts[$name]) ? json_encode(['type'=>'FeatureCollection','features'=>array_fill(0,$counts[$name],['type'=>'Feature','geometry'=>null,'properties'=>[]])]) : '[]';
        $objects[$prefix.$name]=$raw;
        $a=['name'=>$name,'object_key'=>$prefix.$name,'bytes'=>strlen($raw),'sha256'=>hash('sha256',$raw)];
        if(isset($counts[$name])) $a['feature_count']=$counts[$name];
        $m['artifacts'][]=$a;
    }
    $objects[$prefix.'manifest.json']=json_encode($m); $sha=hash('sha256',$objects[$prefix.'manifest.json']);
    $cfg=['sigmad_v4.url'=>'https://example.test','sigmad_v4.key'=>str_repeat('a',48),'sigmad_v4.disk'=>'r2','sigmad_v4.release_id'=>$release,'sigmad_v4.release_sha256'=>$releaseSha,'sigmad_v4.reference_job'=>$job,'sigmad_v4.reference_sha256'=>$sha];
    $health=['service'=>'SIGMAD','version'=>'4.0-review-integration','release_id'=>$release]+$flags;
    $ref=['job_id'=>$job,'manifest_object_key'=>$prefix.'manifest.json','manifest_sha256'=>$sha,'scope'=>'DEVELOPMENT_SMOKE','state'=>'REVIEW_READY','tree_count'=>null,'layer_counts'=>$counts]+$flags;
    $service=new \App\Services\SigmadV4Client;
    if($service->verifyReference()['verified_artifacts']!==6) throw new \RuntimeException('Happy path failed');
    echo "PASS: reference and six artifacts\n";
    $review=$service->reviewManifest($job,$sha);
    if(count($review['artifacts'])!==6 || $service->reviewArtifact($review,'default_review.geojson')!==$objects[$prefix.'default_review.geojson']) throw new \RuntimeException('Review download failed');
    echo "PASS: verified manifest and selected artifact\n";
    $rid=str_repeat('c',32); $payload=['request_id'=>$rid]; $remote=['request_id'=>$rid,'state'=>'QUEUED'];
    if($service->submitJob($payload)!==$remote || $sent!==$payload || $service->job($rid)!==$remote) throw new \RuntimeException('Remote job contract failed');
    echo "PASS: POST and GET job contract\n";
    try { $service->reviewArtifact($review,'../private'); throw new \LogicException('Unlisted file accepted'); } catch (\RuntimeException $e) { if(!str_contains($e->getMessage(),'not authorized')) throw $e; }
    echo "PASS: file allowlist\n";
    try { $service->reviewManifest($job,$sha,'mosaic'); throw new \LogicException('Wrong mode accepted'); } catch (\RuntimeException $e) { if(!str_contains($e->getMessage(),'Unexpected review manifest')) throw $e; }
    echo "PASS: development/new mosaic separation\n";
    $opJob=str_repeat('d',32); $opPrefix="analyses/$opJob/sigmad-v4-operational/"; $exposure=str_repeat('e',64);
    $op=$m; $op['schema_version']='SIGMAD_V4_R2_OPERATIONAL_1'; $op['job_id']=$opJob; $op['mode']='OPERATIONAL_FULL'; $op['scope']='OPERATIONAL_REVIEW_ONLY'; $op['mosaic_id']=$service::OP_MOSAIC; $op['source_sha256']=$service::OP_SOURCE; $op['operational_engine_sha256']=$service::OP_ENGINE; $op['exposure_sha256']=$exposure; $op['benchmark_eligible']=false; $op['holdout_footprint_intersects']=true; $op['statistics']=['reserved_geometry_exports'=>5,'automatic_inventory_mutations'=>0,'accepted_geometries'=>0];
    foreach($op['artifacts'] as &$entry) { $objects[$opPrefix.$entry['name']]=$objects[$entry['object_key']]; $entry['object_key']=$opPrefix.$entry['name']; } unset($entry);
    $objects[$opPrefix.'manifest.json']=json_encode($op); $opSha=hash('sha256',$objects[$opPrefix.'manifest.json']);
    $opReview=$service->reviewManifest($opJob,$opSha,$service::OP_MOSAIC,'OPERATIONAL_FULL',$exposure);
    if($opReview['benchmark_eligible']!==false || count($opReview['artifacts'])!==6) throw new \RuntimeException('Operational manifest failed');
    try { $service->reviewManifest($opJob,$opSha,$service::OP_MOSAIC,'OPERATIONAL_FULL',str_repeat('0',64)); throw new \LogicException('Wrong exposure accepted'); } catch (\RuntimeException $e) { if(!str_contains($e->getMessage(),'Invalid operational lineage')) throw $e; }
    echo "PASS: operational manifest, exposure identity and distinct prefix\n";
    $objects[$prefix.'candidate_catalog.geojson'][0]='!';
    try { $service->verifyReference(); throw new \LogicException('Tampering not detected'); } catch (\RuntimeException $e) { if(!str_contains($e->getMessage(),'integrity failed')) throw $e; }
    echo "PASS: artifact tampering rejected\n";
    try { $service->reviewArtifact($review,'candidate_catalog.geojson'); throw new \LogicException('Tampering not detected'); } catch (\RuntimeException $e) { if(!str_contains($e->getMessage(),'integrity failed')) throw $e; }
    echo "PASS: interactive download tampering rejected\n";
    $ref['manifest_object_key']='untrusted/path';
    try { $service->verifyReference(); throw new \LogicException('Unexpected path accepted'); } catch (\RuntimeException $e) { if(!str_contains($e->getMessage(),'reference contract')) throw $e; }
    echo "PASS: untrusted path rejected\n";
    $testRid='7d924c6a0946cd9ec7c643aee425faba';
    $health['operational_mode']='OPERATIONAL_FULL'; $health['operational_allowed_mosaic']=$service::OP_MOSAIC;
    $record=new \App\Models\SigmadV4Run;
    $record->source_sha256=$service::OP_SOURCE;
    $record->payload=['request_id'=>$testRid,'project_uuid'=>$service::OP_PROJECT,'mosaic_uuid'=>$service::OP_MOSAIC];
    $remote=['request_id'=>$testRid,'request'=>$record->payload,'release_id'=>$release,'state'=>'FAILED','stage'=>'R2_INPUT_VALIDATION','error_code'=>'INTEGRATION_STAGE_FAILED','job_id'=>null];
    $record->state='FAILED'; $record->snapshot=$remote;
    $remote['job_id']=str_repeat('a',32);
    try { $service->reconcileBlockedPreflight($testRid); throw new \LogicException('Existing job accepted'); } catch (\RuntimeException $e) { if(!str_contains($e->getMessage(),'Not a confirmed')) throw $e; }
    if($record->state!=='FAILED') throw new \RuntimeException('Unexpected write');
    $remote['job_id']=null;
    $record->payload['mode']='OPERATIONAL_FULL'; $remote['request']=$record->payload;
    try { $service->reconcileBlockedPreflight($testRid); throw new \LogicException('Operational request accepted'); } catch (\RuntimeException $e) { if(!str_contains($e->getMessage(),'Preflight identity')) throw $e; }
    unset($record->payload['mode']); $remote['request']=$record->payload;
    if($service->reconcileBlockedPreflight($testRid)['status']!=='PREFLIGHT_REJECTION_RECONCILED' || $record->state!=='PREFLIGHT_REJECTED') throw new \RuntimeException('Reconciliation failed');
    if($service->reconcileBlockedPreflight($testRid)['status']!=='ALREADY_RECONCILED') throw new \RuntimeException('Idempotency failed');
    echo "PASS: exact preflight reconciliation, existing job and operational rejection, idempotency\n";
}
