<?php

namespace App\Sawopt\Http\Controllers;

use App\Sawopt\Models\Analysis;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AnalysisImageController extends \Illuminate\Routing\Controller
{
    public function __invoke(Analysis $analysis, string $image): BinaryFileResponse|Response
    {

        $relativePath = match ($image) {
            'original' => $analysis->face_a_image_path ?: $analysis->original_image_path,
            'face-a' => $analysis->face_a_image_path,
            'face-b' => $analysis->face_b_image_path,
            default => null,
        };

        if (! is_string($relativePath) || $relativePath === '') {
            abort(404);
        }

        $disk = Storage::disk('local');
        $root = realpath($disk->path(''));
        $path = realpath($disk->path($relativePath));

        if (! $root || ! $path || ! is_file($path)) {
            abort(404);
        }

        if (! str_starts_with($path, $root . DIRECTORY_SEPARATOR)) {
            abort(404);
        }

        $mimeType = mime_content_type($path);

        if (! in_array($mimeType, ['image/jpeg', 'image/png'], true)) {
            abort(404);
        }

        $response = response()->file($path);
        $response->setPrivate();
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
