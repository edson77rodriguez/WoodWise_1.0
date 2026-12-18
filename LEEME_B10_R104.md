# SIGMAD B10 R104 — Acceso directo a estimaciones
Base: R103 + B08 R101. Solo interfaz; reutiliza `analysis.b08.request`, sus controles y el trabajador existente.

1. Subir solo B10_R104_BASE_SHA256.txt a woodwise_src y ejecutar `sha256sum -c B10_R104_BASE_SHA256.txt` antes de instalar. Detener si hay diferencias.
2. Respaldar map.blade.php y partials/b08-requests.blade.php en storage/app/backups (no bajo public).
3. Copiar los cinco archivos listados en SHA256SUMS_B10_R104.txt respetando rutas. No reemplazar directorios completos.
4. Ejecutar `sha256sum -c SHA256SUMS_B10_R104.txt`, `php tests/sigmad/b08-contract-check.php`, `php tests/sigmad/b09-inventory-check.php`, `php artisan view:clear`, `php artisan view:cache`. Con Node opcional: `node tests/sigmad/b10-estimates-check.cjs`.
5. Abrir un análisis B07 completado, Ctrl+F5, botón Estimaciones en cabecera o pestaña Estimaciones. Para un mapa sin escenario, aceptar explícitamente la hipótesis y pulsar Generar estimaciones exploratorias. La ruta POST existente solicita al trabajador; no inicia otra segmentación. Actualizar estado después de que el trabajador procese la solicitud. Si no hay Cron confirmado, ejecutar manualmente el comando con flock indicado en el chat.
6. Verificar mapa histórico con dos resultados guardados (no debe mostrar formularios para esos modos), mapa nuevo compatible, estados pendiente/procesando/reintento, rechazo sin autorización, mapa antiguo sin controles B07 y vista móvil. Si la cola indica completed pero no hay resultado verificado, investigar; no forzar duplicados.

Pruebas locales: B08 16/16, B09 27/27, B10 tema 21/21, dashboard 17/17, zona 17/17, R104 11/11 (contrato de plantilla y JS con DOM simulado). Sintaxis del JS expandido verificada con valores Blade sustituidos. No se ejecutó Laravel completo ni la ruta autenticada en Hostinger; no se prueba Cron ni un navegador real con el mapa. No hay migraciones ni cambios Colab. El modo estricto conserva las abstenciones y el exploratorio no implica inventario confirmado.
