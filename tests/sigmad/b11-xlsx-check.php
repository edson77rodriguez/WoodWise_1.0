<?php
require __DIR__.'/../../app/Services/SigmadB11ZipWriter.php';
require __DIR__.'/../../app/Services/SigmadB11XlsxWriter.php';

use App\Services\SigmadB11XlsxWriter as X;

$checks = 0;
$ok = function (bool $value, string $name) use (&$checks): void {
    if (!$value) {
        fwrite(STDERR, "FAIL {$name}\n");
        exit(1);
    }
    echo "OK {$name}\n";
    $checks++;
};

$tmp = sys_get_temp_dir().'/sigmad_b11_r102_'.bin2hex(random_bytes(4)).'.xlsx';
$w = new X();
$w->addSheet('Resumen', [
    ['cells' => [['v' => 'SIGMAD B11 R102', 's' => X::STYLE_TITLE]], 'height' => 30],
    ['Campo', 'Valor'],
    ['Candidatos', 18],
], ['widths' => [24, 42], 'merges' => ['A1:B1']]);
$w->addSheet('Inventario dasometrico', [
    [['v' => 'ID', 's' => X::STYLE_HEADER], ['v' => 'DAP', 's' => X::STYLE_HEADER]],
    ['OBJ_001', ['v' => 28.8174, 's' => X::STYLE_DEC2]],
    ['OBJ_002', null],
], ['freeze_rows' => 1, 'autofilter' => 'A1:B3', 'widths' => [22, 14]]);
foreach (['Estadistica', 'Confiabilidad', 'Trazabilidad', 'Diccionario'] as $name) {
    $w->addSheet($name, [[$name], ['OK']], ['widths' => [40]]);
}
$w->save($tmp, ['title' => 'SIGMAD B11 R102 test']);

$ok(is_file($tmp), 'archivo creado');
$ok(filesize($tmp) > 5000, 'tamaño XLSX razonable');
$h = fopen($tmp, 'rb');
$magic = fread($h, 4);
fclose($h);
$ok($magic === "PK\x03\x04", 'firma ZIP OpenXML');

$meta = X::validateFile($tmp, 6);
$ok($meta['sheets'] === 6, 'seis hojas verificadas');
$ok($meta['entries'] >= 13, 'componentes OpenXML presentes');
$ok($meta['size'] === filesize($tmp), 'longitud exacta verificada');
$ok(strlen($meta['sha256']) === 64, 'SHA-256 del XLSX');
$ok(str_contains(file_get_contents($tmp), '<sheet name="Resumen"'), 'workbook legible en bytes validados');

@unlink($tmp);
echo "B11_XLSX_R102_OK {$checks}/{$checks}\n";
