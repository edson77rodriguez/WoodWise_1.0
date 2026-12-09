<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class SigmadMasterWorkspaceController extends Controller
{
    private function admin(Request $request): void
    {
        abort_unless(
            $request->user()?->loadMissing('persona.rol')
                ->persona?->rol?->nom_rol === 'Administrador',
            403,
            'La revisión maestra está restringida al Administrador.'
        );
    }

    private function files(string $analysisUuid): array
    {
        abort_unless(
            (bool) preg_match(
                '/^[a-f0-9]{8}-[a-f0-9]{4}-[1-8][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i',
                $analysisUuid
            ),
            404
        );

        abort_unless(
            DB::table('analysis_jobs')
                ->where('uuid', $analysisUuid)
                ->exists(),
            404,
            'Análisis UAV no encontrado.'
        );

        // Candidato congelado y verificado de la revisión V67.
        $directory = storage_path(
            'app/private/sigmad_master_v012/' . $analysisUuid
        );

        $geojson = $directory . '/master_candidate_r67.geojson';
        $manifestFile = $directory . '/manifest_r67.json';

        abort_unless(
            is_file($geojson) && is_readable($geojson)
            && is_file($manifestFile) && is_readable($manifestFile),
            404,
            'Todavía no existe la capa maestra preparada.'
        );

        $manifest = json_decode(
            (string) file_get_contents($manifestFile),
            true
        );

        abort_unless(
            is_array($manifest)
            && ($manifest['schema'] ?? null)
                === 'sigmad-master-preparation-v012'
            && ($manifest['analysis_uuid'] ?? null) === $analysisUuid
            && (int) ($manifest['revision_no'] ?? 0) === 67
            && (int) ($manifest['total_count'] ?? 0) > 0,
            422,
            'Manifiesto maestro inválido.'
        );

        $expectedHash = (string) ($manifest['candidate_sha256'] ?? '');
        $currentHash = hash_file('sha256', $geojson);

        abort_unless(
            strlen($expectedHash) === 64
            && is_string($currentHash)
            && hash_equals($expectedHash, $currentHash),
            409,
            'El archivo maestro no coincide con su hash registrado.'
        );

        return [$geojson, $manifest];
    }

    public function index(Request $request, string $analysisUuid)
    {
        $this->admin($request);

        [, $manifest] = $this->files($analysisUuid);

        $tileUrl = route('campo.review.master.tile', [
            'analysisUuid' => $analysisUuid,
            'z' => 0,
            'x' => 0,
            'y' => 0,
        ]);

        $tileTemplate = preg_replace(
            '~\/0\/0\/0$~',
            '/{z}/{x}/{y}',
            $tileUrl
        );

        if (!is_string($tileTemplate) || $tileTemplate === $tileUrl) {
            throw new RuntimeException(
                'No fue posible preparar la ruta de teselas HD.'
            );
        }

        $config = [
            'analysisUuid' => $analysisUuid,
            'expectedCount' => (int) $manifest['total_count'],
            'revision' => (int) $manifest['revision_no'],
            'annotationsUrl' => route(
                'campo.review.master.annotations',
                ['analysisUuid' => $analysisUuid]
            ),
            'hdManifestUrl' => route(
                'campo.review.master.manifest',
                ['analysisUuid' => $analysisUuid]
            ),
            'tileTemplate' => $tileTemplate,
        ];

        return view('campo.master-workspace', [
            'config' => $config,
            'manifest' => $manifest,
        ]);
    }

    public function annotations(
        Request $request,
        string $analysisUuid
    ) {
        $this->admin($request);

        [$geojson] = $this->files($analysisUuid);

        // Enviar el GeoJSON como archivo, sin decodificar
        // sus ~18 MB en cada solicitud HTTP.
        return response()->file($geojson, [
            'Content-Type' => 'application/geo+json; charset=utf-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
