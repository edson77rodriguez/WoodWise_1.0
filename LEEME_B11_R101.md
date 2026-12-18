# SIGMAD B11 R101 — Exportación Excel profesional

## Objetivo
Generar un `.xlsx` real desde los resultados B08 persistidos, sin ejecutar inferencia, sin consultar R2 y sin modificar análisis históricos.

## Hojas
1. Resumen
2. Inventario dasometrico
3. Estadistica
4. Confiabilidad
5. Trazabilidad
6. Diccionario

## Propiedades científicas
- Los candidatos excluidos permanecen en el libro y las estimaciones faltantes quedan vacías, nunca en cero.
- El escenario hipotético se identifica explícitamente como no inventario confirmado.
- Biomasa corresponde a fuste + ramas.
- CO2e representa carbono almacenado equivalente, no captura anual.
- Se conservan hashes SHA-256, execution keys, modelo, manifiesto y artefactos B07.
- No se inventan intervalos de confianza ni porcentajes de precisión.

## Dependencias
No agrega PhpSpreadsheet ni paquetes Composer. El XLSX usa OpenXML y un escritor ZIP interno que requiere únicamente `zlib` (`gzdeflate`), normalmente disponible con PHP.

## Ruta
`GET /analisis-uav/jobs/{analysisUuid}/exportar/excel`
Nombre Laravel: `analysis.b11.xlsx`

## Instalación
Verificar primero `B11_R101_BASE_SHA256.txt`. Luego copiar las rutas del ZIP y ejecutar las pruebas indicadas por el asesor.

## Verificación previa
```bash
sha256sum -c B11_R101_BASE_SHA256.txt
php -r "echo function_exists('gzdeflate') ? 'ZLIB_OK'.PHP_EOL : 'ZLIB_MISSING'.PHP_EOL;"
```

## Comprobación posterior
```bash
sha256sum -c SHA256SUMS_B11_R101.txt
php -l app/Services/SigmadB11ZipWriter.php
php -l app/Services/SigmadB11XlsxWriter.php
php -l app/Services/SigmadB11ExcelExport.php
php -l app/Http/Controllers/SigmadB11ExportController.php
php -l routes/sigmad_b08.php
php tests/sigmad/b11-xlsx-check.php
php artisan route:clear
php artisan view:clear
php artisan view:cache
php artisan route:list --name=analysis.b11.xlsx -v
```

Resultado esperado del test: `B11_XLSX_OK 4/4`.
