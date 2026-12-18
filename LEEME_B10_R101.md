# SIGMAD B10 R101 — Exploración estadística vinculada al mapa

Requiere B10 R100, B09 R100 y B08 R101. No cambia PHP, tablas, rutas, configuración, FastAPI, pesos ni datos históricos. El panel usa el payload B08 ya validado y la correspondencia espacial de B10. No crea nuevas estimaciones.

## Instalación manual
1. Copiar solo B10_R101_BASE_SHA256.txt a la raíz del proyecto y ejecutar `sha256sum -c B10_R101_BASE_SHA256.txt`. Ante cualquier fallo, no reemplazar archivos.
2. Respaldar `resources/views/analysis/map.blade.php` y `resources/views/analysis/partials/b10-theme-controls.blade.php` conservando rutas.
3. Copiar los archivos de resources/ y tests/ respetando sus rutas y SHA256SUMS_B10_R101.txt a la raíz. No borrar carpetas.
4. Ejecutar `sha256sum -c SHA256SUMS_B10_R101.txt`, `php tests/sigmad/b08-contract-check.php`, `php tests/sigmad/b09-inventory-check.php`. Si Node está disponible, `node tests/sigmad/b10-theme-check.cjs` y `node tests/sigmad/b10-dashboard-check.cjs`.
5. `php artisan view:clear` y `php artisan view:cache`. Recargar mapa con Ctrl+F5.

## Verificación en navegador
- Pulsar Estadísticas en la caja Inteligencia Forestal o abrir Análisis. En el histórico, sin filtros: 18 candidatos, 10 con valores, volumen 4.1399 m³. Histograma DAP 1, 5, 3, 1; altura 3, 6, 1.
- Pulsar 25–<30 cm: quedan cinco candidatos si no hay otros filtros; se activa la temática DAP. Los indicadores visibles se recalculan, las escalas y el resumen persistido B09 permanecen fijos.
- Quitar clase desde el mapa o el panel (o pulsar la misma clase) recupera la vista previa a la clase. Restablecer filtros también quita la clase, sin modificar controles de capas existentes. Cambiar la variable del gráfico limpia la clase. Cambiar tema del mapa no limpia la clase: la etiqueta del filtro permanece visible.
- Combinar con búsqueda y capas existentes; las barras cuentan los candidatos que pasan esos filtros ANTES de la clase. Fondo claro = conjunto compatible completo.
- Verificar selección, zoom, pantalla completa, navegación móvil, regreso a segmentación original. PNG conserva el estilo original y los filtros activos, incluida la clase; quitarla antes si se desea el conjunto completo.
- En modo estricto o ausencia de evaluación no se inventan estadísticas. Si no hay candidatos visibles incluidos, las magnitudes se muestran como no disponibles. Si la correspondencia espacial excluye un registro, los indicadores de vista se limitan a los compatibles.
- Dispersión DAP-altura: puntos hasta 500 pares; para más, cuadrícula de densidad sin muestreo. Ejes fijos al conjunto compatible; ambas magnitudes proceden del mismo predictor, no es validación independiente.

## Pruebas ejecutadas
B08 16/16, B09 27/27, B10 tema 21/21, B10 dashboard 17/17. Las dos suites JS se ejecutaron con el GeoJSON histórico real y fixture de resultados. Sintaxis del JS principal con directivas Blade sustituidas y parciales expandidos: correcta. No se ha ejecutado Laravel completo ni OpenLayers en el navegador de Hostinger; queda pendiente la verificación interactiva. No se añaden librerías externas; gráficos HTML/SVG nativos.

## Reversión
Restaurar los dos archivos respaldados y ejecutar `php artisan view:clear`. Los cuatro nuevos parciales no se cargarán desde la vista anterior. No hay migraciones ni escrituras de datos.
