<?php

namespace App\Sawopt\Http\Controllers;

use App\Sawopt\Models\Analysis;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AnalysisPatternImageController extends \Illuminate\Routing\Controller
{
    public function __invoke(Analysis $analysis, int $troza, ?string $scenario = null): BinaryFileResponse|Response
    {

        $path = $analysis->payloadTrozas()
            ->first(fn (array $item) => (int) data_get($item, 'numero') === $troza);

        $patternPath = data_get($path, 'archivos.patron_png');

        if ($scenario !== null) {
            $allowedScenarios = [
                'solo_tablas',
                'solo_tablones',
                'solo_barrotes',
                'solo_polines',
                'mixto',
            ];

            abort_unless(in_array($scenario, $allowedScenarios, true), 404);

            $alternative = collect(data_get($path, 'alternativas', []))
                ->first(fn (array $item): bool => data_get($item, 'escenario') === $scenario);
            $patternPath = data_get($alternative, 'patron_png');
        }

        if (! is_string($patternPath) || $patternPath === '') {
            abort(404);
        }

        $realPath = realpath($patternPath);

        if (! $realPath || ! is_file($realPath)) {
            abort(404);
        }

        $extension = strtolower(pathinfo($realPath, PATHINFO_EXTENSION));

        if (! in_array($extension, ['png', 'jpg', 'jpeg'], true)) {
            abort(404);
        }

        $allowedRoot = config('sawopt.results_root');

        if ($allowedRoot) {
            $realRoot = realpath((string) $allowedRoot);

            if (! $realRoot || ! str_starts_with($realPath, $realRoot . DIRECTORY_SEPARATOR)) {
                abort(404);
            }
        }

        return response()->file($realPath, [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
