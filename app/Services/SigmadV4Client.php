<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** V4 authenticated review client. No inventory mutations. */
final class SigmadV4Client
{
    private const PREFIX = '/forest/v4/integration';
    private const LAYERS = ['candidate_catalog.geojson', 'default_review.geojson', 'advanced_review.geojson'];
    private const FILES = ['candidate_catalog.geojson', 'default_review.geojson', 'advanced_review.geojson', 'candidate_quality.json', 'review_groups.json', 'conflict_edges.json'];

    private function check(bool $condition, string $message): void
    {
        if (!$condition) { throw new RuntimeException($message); }
    }

    private function request(string $path, ?array $payload = null): array
    {
        $url = rtrim((string) config('sigmad_v4.url'), '/');
        $key = (string) config('sigmad_v4.key');
        $parts = parse_url($url);
        $this->check(is_array($parts) && ($parts['scheme'] ?? '') === 'https' && !empty($parts['host']) && !isset($parts['user'], $parts['pass']) && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['query']) && !isset($parts['fragment']) && empty($parts['path']), 'Configure SIGMAD_V4_URL as a bare HTTPS origin.');
        $this->check(preg_match('/\A[A-Za-z0-9_-]{32,128}\z/', $key) === 1, 'Configure SIGMAD_V4_API_KEY.');
        $http = Http::acceptJson()->withHeaders(['x-sigmad-ai-key' => $key, 'ngrok-skip-browser-warning' => '1'])
            ->withOptions(['allow_redirects' => false, 'verify' => true])->connectTimeout(8)->timeout($path === '/reference' ? 150 : 20);
        $response = $payload === null ? $http->get($url.self::PREFIX.$path) : $http->post($url.self::PREFIX.$path, $payload);
        $this->check($response->status() === ($payload === null ? 200 : 202), 'SIGMAD gateway HTTP '.$response->status().' at '.$path);
        $data = $response->json();
        $this->check(is_array($data), 'SIGMAD returned invalid JSON.');
        return $data;
    }

    public function health(): array
    {
        $h = $this->request('/health');
        $this->check(($h['service'] ?? null) === 'SIGMAD' && ($h['version'] ?? null) === '4.0-review-integration' && ($h['release_id'] ?? null) === config('sigmad_v4.release_id') && ($h['inventory_mutation_allowed'] ?? null) === false && ($h['production_ready'] ?? null) === false, 'Unexpected SIGMAD health contract.');
        return $h;
    }

    private function readObject(string $key, int $limit, ?int $bytes, string $sha, bool $capture): ?string
    {
        $this->check(preg_match('/\A[a-f0-9]{64}\z/', $sha) === 1, 'Invalid expected SHA-256.');
        $stream = Storage::disk(config('sigmad_v4.disk'))->readStream($key);
        $this->check(is_resource($stream), 'R2 object unavailable: '.$key);
        $hash = hash_init('sha256'); $size = 0; $raw = '';
        try {
            while (!feof($stream)) {
                $chunk = fread($stream, 1024 * 1024);
                $this->check($chunk !== false && ($chunk !== '' || feof($stream)), 'R2 read failed.');
                $size += strlen($chunk);
                $this->check($size <= $limit && ($bytes === null || $size <= $bytes), 'R2 size limit exceeded.');
                hash_update($hash, $chunk);
                if ($capture) { $raw .= $chunk; }
            }
        } finally { fclose($stream); }
        $this->check(($bytes === null || $size === $bytes) && hash_equals($sha, hash_final($hash)), 'R2 integrity failed: '.$key);
        return $capture ? $raw : null;
    }

    /** Validate a frozen development reference from Laravel itself. */
    public function verifyReference(): array
    {
        $this->health();
        $ref = $this->request('/reference');
        $job = (string) config('sigmad_v4.reference_job');
        $sha = (string) config('sigmad_v4.reference_sha256');
        $this->check(preg_match('/\A[a-f0-9]{32}\z/', $job) === 1, 'Invalid reference job.');
        $prefix = 'analyses/'.$job.'/sigmad-v4-review/';
        $this->check(($ref['job_id'] ?? null) === $job && ($ref['manifest_object_key'] ?? null) === $prefix.'manifest.json' && ($ref['manifest_sha256'] ?? null) === $sha && ($ref['scope'] ?? null) === 'DEVELOPMENT_SMOKE' && ($ref['state'] ?? null) === 'REVIEW_READY' && ($ref['inventory_mutation_allowed'] ?? null) === false && array_key_exists('tree_count', $ref) && $ref['tree_count'] === null, 'Unexpected reference contract.');
        $raw = $this->readObject($prefix.'manifest.json', 1024 * 1024, null, $sha, true);
        $m = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $this->check(is_array($m) && ($m['schema_version'] ?? null) === 'SIGMAD_V4_R2_REVIEW_1' && ($m['job_id'] ?? null) === $job && ($m['release_id'] ?? null) === config('sigmad_v4.release_id') && ($m['release_manifest_sha256'] ?? null) === config('sigmad_v4.release_sha256') && ($m['mode'] ?? null) === 'DEVELOPMENT_SMOKE' && ($m['scope'] ?? null) === 'REVIEW_ONLY' && ($m['web_crs'] ?? null) === 'EPSG:4326' && ($m['state'] ?? null) === 'REVIEW_READY' && array_key_exists('tree_count', $m) && $m['tree_count'] === null, 'Unexpected R2 manifest contract.');
        foreach (['inventory_mutation_allowed','production_ready','benchmark_ready','confidence_calibrated'] as $flag) { $this->check(($m[$flag] ?? null) === false, 'Unexpected review flag: '.$flag); }
        $this->check(is_array($m['artifacts'] ?? null) && count($m['artifacts']) === 6, 'Expected six artifacts.');
        $seen = []; $counts = [];
        foreach ($m['artifacts'] as $a) {
            $name = $a['name'] ?? '';
            $this->check(in_array($name, self::FILES, true) && !isset($seen[$name]) && ($a['object_key'] ?? null) === $prefix.$name && is_int($a['bytes'] ?? null) && $a['bytes'] > 0 && $a['bytes'] <= 64*1024*1024 && is_string($a['sha256'] ?? null), 'Invalid artifact descriptor.');
            $seen[$name] = true;
            // Stream without retaining large polygon arrays in PHP memory.
            $this->readObject($prefix.$name, 64*1024*1024, $a['bytes'], $a['sha256'], false);
            if (in_array($name, self::LAYERS, true)) {
                $this->check(is_int($a['feature_count'] ?? null) && $a['feature_count'] >= 0, 'Invalid feature count.');
                $counts[$name] = $a['feature_count'];
            }
        }
        $expected = ['candidate_catalog.geojson'=>44,'default_review.geojson'=>3,'advanced_review.geojson'=>1];
        $this->check($counts == $expected && ($ref['layer_counts'] ?? null) == $expected, 'Reference layer count mismatch.');
        return ['status'=>'WOODWISE_V4_REFERENCE_VERIFIED','release_id'=>$m['release_id'],'job_id'=>$job,'manifest_sha256'=>$sha,'verified_artifacts'=>count($seen),'layer_counts'=>$counts,'scope'=>'DEVELOPMENT_SMOKE','tree_count'=>null,'inventory_mutation_allowed'=>false,'new_inferences'=>0];
    }
    public function submitJob(array $payload): array
    {
        return $this->request('/jobs', $payload);
    }

    public function job(string $id): array
    {
        $this->check(preg_match('/\A[a-f0-9]{32}\z/', $id) === 1, 'Invalid request ID.');
        return $this->request('/jobs/'.$id);
    }

    public function reviewManifest(string $job, string $sha, ?string $mosaic = null): array
    {
        $this->check(preg_match('/\A[a-f0-9]{32}\z/', $job) === 1, 'Invalid job ID.');
        $prefix = 'analyses/'.$job.'/sigmad-v4-review/';
        $m = json_decode($this->readObject($prefix.'manifest.json', 1024*1024, null, $sha, true), true, 512, JSON_THROW_ON_ERROR);
        $this->check(is_array($m) && ($m['schema_version'] ?? null) === 'SIGMAD_V4_R2_REVIEW_1' && ($m['job_id'] ?? null) === $job && ($m['release_id'] ?? null) === config('sigmad_v4.release_id') && ($m['release_manifest_sha256'] ?? null) === config('sigmad_v4.release_sha256') && ($m['mode'] ?? null) === ($mosaic === null ? 'DEVELOPMENT_SMOKE' : 'NEW_MOSAIC') && ($m['scope'] ?? null) === 'REVIEW_ONLY' && ($m['web_crs'] ?? null) === 'EPSG:4326' && in_array($m['state'] ?? null, ['REVIEW_READY','REVIEW_READY_DEGRADED'], true) && array_key_exists('tree_count', $m) && $m['tree_count'] === null, 'Unexpected review manifest.');
        if ($mosaic !== null) { $this->check(($m['mosaic_id'] ?? null) === $mosaic, 'Manifest mosaic mismatch.'); }
        foreach (['inventory_mutation_allowed','production_ready','benchmark_ready','confidence_calibrated'] as $flag) { $this->check(($m[$flag] ?? null) === false, 'Invalid review flag.'); }
        $this->check(is_array($m['artifacts'] ?? null) && count($m['artifacts']) === 6, 'Expected six artifacts.');
        $seen = [];
        foreach ($m['artifacts'] as $a) {
            $name = $a['name'] ?? '';
            $this->check(in_array($name,self::FILES,true) && !isset($seen[$name]) && ($a['object_key'] ?? null) === $prefix.$name && is_int($a['bytes'] ?? null) && $a['bytes'] > 0 && $a['bytes'] <= 64*1024*1024 && is_string($a['sha256'] ?? null) && preg_match('/\A[a-f0-9]{64}\z/', $a['sha256']) === 1, 'Invalid artifact descriptor.');
            if (in_array($name,self::LAYERS,true)) { $this->check(is_int($a['feature_count'] ?? null) && $a['feature_count'] >= 0, 'Invalid feature count.'); }
            $seen[$name] = true;
        }
        return $m;
    }

    public function reviewArtifact(array $manifest, string $name): string
    {
        $this->check(in_array($name,self::FILES,true), 'Artifact not authorized.');
        foreach ($manifest['artifacts'] as $a) {
            if ($a['name'] !== $name) continue;
            // Limit interactive payloads separately from the 64 MiB protocol limit.
            return $this->readObject($a['object_key'], 16*1024*1024, $a['bytes'], $a['sha256'], true);
        }
        throw new RuntimeException('Artifact absent.');
    }
}
