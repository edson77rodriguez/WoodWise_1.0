<?php

namespace App\Sawopt\Http\Controllers;

use App\Sawopt\Models\Analysis;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AnalysisNumberedImageController extends \Illuminate\Routing\Controller
{
    public function __invoke(Analysis $analysis): BinaryFileResponse|Response
    {

        $path = $analysis->payloadValue('archivos.imagen_numerada');
        abort_unless(is_string($path) && $path !== '', 404);

        $realPath = realpath($path);
        abort_unless($realPath && is_file($realPath), 404);
        abort_unless(in_array(strtolower(pathinfo($realPath, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg'], true), 404);

        $allowedRoot = config('sawopt.results_root');
        if ($allowedRoot) {
            $realRoot = realpath((string) $allowedRoot);
            abort_unless($realRoot && str_starts_with($realPath, $realRoot . DIRECTORY_SEPARATOR), 404);
        }

        return response()->file($realPath, ['Cache-Control' => 'private, max-age=3600']);
    }
}
