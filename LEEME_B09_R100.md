# SIGMAD B09 — Forest Inventory Intelligence R1.0.0

## Alcance
Actualización de solo lectura para WoodWise con B08 R101. Amplía el resumen de la pestaña Análisis en el mapa existente. No cambia rutas, controladores, cola, tablas, GeoJSON, FastAPI, modelo ni archivos históricos. No solicita nuevas predicciones. Usa la proyección `mapData` de B08, cuyo servicio ya verifica el contrato y la integridad de la respuesta persistida. B09 comprueba adicionalmente los conteos, las variables y las sumas. No mezcla modalidades. Si no puede comprobar el conjunto, no publica resultados estadísticos.

## Instalación manual
1. Subir únicamente `B09_R100_BASE_SHA256.txt` a la raíz de `woodwise_src` y ejecutar `sha256sum -c B09_R100_BASE_SHA256.txt`. Todos deben dar OK. Si alguno difiere, detenerse y revisar los archivos actuales antes de reemplazar nada.
2. Respaldar `resources/views/analysis/partials/b08-summary.blade.php`. Los otros dos archivos de instalación son nuevos. Si ya existen, verificar su versión antes de reemplazar.
3. Subir manualmente respetando rutas:
   - `app/Services/SigmadB09Inventory.php` (nuevo)
   - `resources/views/analysis/partials/b08-summary.blade.php` (reemplazo completo)
   - `tests/sigmad/b09-inventory-check.php` (nuevo)
   - `SHA256SUMS_B09.txt` (opcional, para verificar entrega)
4. Desde la raíz de WoodWise: `sha256sum -c SHA256SUMS_B09.txt`, `php -l app/Services/SigmadB09Inventory.php`, `php -l tests/sigmad/b09-inventory-check.php`, `php tests/sigmad/b08-contract-check.php`, `php tests/sigmad/b09-inventory-check.php`, `php artisan view:clear`. El test B09 reutiliza el fixture histórico ya instalado en R100. No requiere conexión ni base de datos. Opcional: `php artisan view:cache` para compilar Blade en el alojamiento; si falla, revisar el error antes de abrir el mapa. No ejecutar migraciones ni cambiar configuración o Cron.
5. Abrir `/analisis-uav/jobs/be6f566c-07ff-415a-8575-4de4c8126f79/mapa`, actualizar y abrir Análisis. Verificar que el inspector Objeto y Procesamiento dasométrico permanecen disponibles.

## Paridad histórica esperada
18 candidatos, 18 abstenciones estrictas, 10 incluidos y 8 excluidos del escenario. DAP medio 28.9252547654 cm; diámetro cuadrático 29.1683401693 cm; altura media 12.7185505588 m; volumen medio 0.4139945283 m³; volumen acumulado 4.1399452830 m³. DAP por clases [20,25), [25,30), [30,35), [35,40): 1,5,3,1. Altura por clases [10,12), [12,14), [14,16): 3,6,1. Seis exclusiones preliminares y cuatro fuera de dominio; motivos pueden coexistir. Fracción incluida 55.56%, no precisión.

## Estadística
Media aritmética, diámetro cuadrático sqrt(sum(D²)/n), desviación estándar muestral (n−1), CV, mediana, cuartiles interpolados linealmente, mínimos y máximos. Desviación/CV no disponibles para n<2. Clases fijas de 5 cm y 2 m, cerradas a izquierda y abiertas a derecha. Sumas sobre incluidos, nulo si no hay ninguno. Todas las cifras corresponden al conjunto persistido completo, no a los filtros visuales. No hay indicadores por hectárea sin superficie de referencia válida. Sin biomasa total, captura anual, incertidumbre calibrada o certificación. Los gráficos son barras HTML/CSS sin dependencias externas.

## Pruebas y límites
Pruebas aisladas en PHP 8.4: 27/27 B09, con el contrato B08 y el fixture real histórico. No se ha ejecutado el render completo de Blade ni Laravel/MySQL de Hostinger en el entorno de desarrollo. Las pruebas de solicitudes nuevas, ejecución periódica Cron y recuperación de interrupciones B08 siguen siendo independientes de esta actualización. Mapas temáticos, filtros estadísticos por selección y gráficas interactivas avanzadas quedan fuera de R100.

## Reversión
Restaurar la copia original de `b08-summary.blade.php`, ejecutar `php artisan view:clear`. Eliminar únicamente los dos archivos nuevos de B09 si se desea. No borrar tablas ni resultados. El estado de los análisis permanece intacto.
