<?php
// Unitario sin bootstrapping Laravel: verifica transición de metadata de copa.
declare(strict_types=1);
namespace App\Http\Controllers { class Controller {} }
namespace Illuminate\Validation {
    final class ValidationException extends \RuntimeException {
        public static function withMessages(array $e): static { return new static(json_encode($e)); }
    }
}
namespace {
    require __DIR__ . '/../../app/Http/Controllers/SigmadMasterEditorController.php';
    $sut = new \App\Http\Controllers\SigmadMasterEditorController();
    $method = new \ReflectionMethod($sut, 'metadata');
    $current = ['type'=>'Feature','geometry'=>['type'=>'Polygon','coordinates'=>[]],
        'properties'=>['annotation_uuid'=>'x','source_operational_id'=>'OBJ_075',
                      'field_tree_id'=>'ARBOL-44','review_status'=>'pending']];
    $rejected = $method->invoke($sut, $current, ['review_status'=>'rejected'], false, false);
    assert($rejected['review_status'] === 'rejected');
    assert($rejected['field_tree_id'] === 'ARBOL-44');
    assert($rejected['master_training_approved'] === false);
    $historic = $current;
    $historic['properties']['review_status'] = 'accepted';
    $prevAccepted = $method->invoke($sut, $historic, ['review_status'=>'rejected'], false, false);
    assert($prevAccepted['review_status'] === 'rejected');
    echo "OK: cambio de estado a rechazado permitido, identidad de campo conservada, entrenamiento no aprobado.\n";
}
