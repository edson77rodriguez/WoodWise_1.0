# SIGMAD B10 R106 — Forest Data Explorer

Base: R104 map + R105 monitor + B09/B10. Solo sustituye map.blade.php; agrega cuatro parciales y una prueba. No modifica rutas, BD, configuración, API ni modelos.

1. Copia solo B10_R106_BASE_SHA256.txt a la raíz de woodwise_src. Ejecuta `sha256sum -c B10_R106_BASE_SHA256.txt`. Detente si hay diferencias.
2. Respalda resources/views/analysis/map.blade.php. Copia manualmente los archivos con sus rutas.
3. Ejecuta `sha256sum -c SHA256SUMS_B10_R106.txt`, `php tests/sigmad/b08-contract-check.php`, `php tests/sigmad/b09-inventory-check.php`, `php tests/sigmad/b105-monitor-check.php`, `php artisan view:clear` y `php artisan view:cache`.
4. Opcional en equipo con Node: `node tests/sigmad/b106-table-check.cjs` (requiere los parciales y fixture de versiones previas).
5. Abre el mapa, pulsa el icono de tabla junto a capas y estadísticas. Consulta todos o visibles, busca ID, filtra estado, ordena por variable, cambia columnas y localiza una copa visible. Para una copa oculta, ajusta los filtros del mapa manualmente.

Pruebas locales: suites anteriores 131/131, tabla 18/18, sintaxis JS expandida con sustituciones Blade de prueba, DOM aislado Chromium 1440 y 390. No se ha ejecutado Laravel completo ni OpenLayers real en Hostinger.

El escenario es hipotético; faltantes no equivalen a cero. Los valores proceden de filas compatibles B10; se comprueban las nueve variables. La tabla no realiza inferencias, no persiste selecciones ni exporta archivos. No estima por hectárea. Localizar usa la selección existente, conserva los filtros. 
