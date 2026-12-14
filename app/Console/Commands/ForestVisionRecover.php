<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ForestVision\ForestVisionManifestService;
use App\Services\ForestVision\ForestVisionException;
use Illuminate\Console\Command;

/** SSH operator only. No remote job submission, no R2 writes. */
final class ForestVisionRecover extends Command
{
    protected $signature = 'sigmad:vision-recover {mosaic : UUID del mosaico} {job : ID remoto} {--owner= : ID propietario} {--runtime= : Runtime esperado} {--release= : Release esperado} {--commit : Registrar en BD} {--manifest-sha= : SHA256 del diagnóstico previo}';
    protected $description = 'Verificar resultado existente R2 y, solo con --commit, registrarlo sin nueva inferencia';
    public function handle(ForestVisionManifestService $service): int
    {
        $owner = filter_var($this->option('owner'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        $commit = (bool)$this->option('commit'); $sha = $this->option('manifest-sha');
        if (!$owner || ($commit && (!is_string($sha) || !preg_match('/\A[0-9a-fA-F]{64}\z/',$sha)))) {
            $this->error('Indica --owner y, para --commit, --manifest-sha del diagnóstico previo.'); return self::FAILURE;
        }
        $this->info('SIGMAD FOREST VISION — 09D.1 / '.($commit?'REGISTRO AUTORIZADO':'AUDITORIA SIN ESCRITURAS'));
        try {
            $r = $service->recoverPublished((string)$this->argument('mosaic'),(string)$this->argument('job'),$owner,
                (string)$this->option('runtime'),(string)$this->option('release'),$commit,$sha);
            $this->info('[OK] Identidad, tamaños, SHA-256 y estructura GeoJSON comprobados');
            $this->line('Unidades: '.$r['forest_units']); $this->line('Artefactos: '.$r['artifact_count']);
            $this->line('Manifest SHA256: '.$r['manifest_sha256']);
            $this->line('Fuente: R2 / sin comparación contra endpoint FastAPI');
            $this->line('Memoria pico PHP MiB: '.round(memory_get_peak_usage(true)/1048576,2));
            if ($commit) { $this->info('[OK] Registrado o ya registrado: '.$r['local_uuid']); }
            else { $this->info('[OK] AUDITORIA COMPLETA. No se modificó la BD.'); }
            $this->line('Sin POST, sin nuevas inferencias, sin escrituras R2.'); return self::SUCCESS;
        } catch (ForestVisionException $e) { $this->error('[BLOQUEADO] '.$e->getMessage()); return self::FAILURE; }
        catch (\Throwable $e) { $this->error('[BLOQUEADO] '.class_basename($e).' (sin detalles sensibles).'); return self::FAILURE; }
    }
}
