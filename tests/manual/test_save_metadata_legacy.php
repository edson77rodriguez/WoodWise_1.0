<?php
// Prueba independiente de Laravel: no modifica BD ni archivos maestros.
declare(strict_types=1);
namespace { if (!function_exists('mb_strlen')) { function mb_strlen(string $s): int { return preg_match_all('/./us', $s) ?: 0; } } }
namespace App\Http\Controllers { class Controller {} }
namespace Illuminate\Validation {
    final class ValidationException extends \RuntimeException {
        public static function withMessages(array $messages): static { return new static(json_encode($messages, JSON_UNESCAPED_UNICODE)); }
    }
}
namespace {
    require __DIR__ . '/../../app/Http/Controllers/SigmadMasterEditorController.php';
    $obj = new \App\Http\Controllers\SigmadMasterEditorController();
    $method = new \ReflectionMethod($obj, 'metadata');
    $oldNote = str_repeat('Histórico', 160);
    $original = ['properties' => ['review_status' => 'pending','field_tree_id'=>str_repeat('X', 110), 'note'=>$oldNote, 'species'=>'PL']];
    $new = $method->invoke($obj, $original, ['review_status'=>'rejected'], false, false);
    if ($new['note'] !== $oldNote || $new['field_tree_id'] !== $original['properties']['field_tree_id'] || $new['review_status'] !== 'rejected') {
        throw new \RuntimeException('La edición de estado dañó los metadatos originales');
    }
    try {
        $method->invoke($obj, $original, ['note'=>str_repeat('N', 1001)], false, false);
        throw new \RuntimeException('No se detectó una nota nueva excesiva');
    } catch (\Illuminate\Validation\ValidationException $e) {
        if (strpos($e->getMessage(),'Observaciones')===false) throw $e;
    }
    echo "OK: cambio de estado con nota antigua larga; validación de texto nuevo precisa.\n";
}
