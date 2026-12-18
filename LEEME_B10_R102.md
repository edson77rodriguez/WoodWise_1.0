# SIGMAD B10 R102 — Selección espacial

Instalación manual sobre R101. Antes de reemplazar archivos, copiar B10_R102_BASE_SHA256.txt a la raíz y ejecutar `sha256sum -c B10_R102_BASE_SHA256.txt`. Respaldar map.blade.php y los parciales b10-theme-controls y b10-dashboard-ui. Copiar archivos del ZIP respetando rutas, luego `sha256sum -c SHA256SUMS_B10_R102.txt`, `php artisan view:clear` y `php artisan view:cache`. No necesita Node en producción, migraciones ni cambios en Colab.

Uso: Dibujar zona, marcar vértices y doble clic para cerrar. Esc o Cancelar aborta conservando la zona anterior. Quitar zona restaura los demás filtros; Restablecer limpia también la zona. Se incluyen copas por punto interior de su componente mayor, incluyendo borde. No se recortan copas ni se recalcula regresión. La zona es temporal; no se guarda. Área plana UTM, no superficie efectiva de muestreo. No genera indicadores por hectárea. Exportación PNG conserva segmentación original y filtros, no incorpora contorno de zona ni leyendas temáticas.

Pruebas locales: B08 16/16, B09 27/27, tema 21/21, dashboard 17/17, zona 17/17. Sintaxis JS expandida comprobada sustituyendo expresiones Blade por valores de prueba. No se ha ejecutado en Laravel completo ni en un navegador OpenLayers real; validar dibujo, cancelación, selección, filtros, pantalla completa y estadísticas tras instalar.
