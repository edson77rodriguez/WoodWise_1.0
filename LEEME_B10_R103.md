# SIGMAD B10 R103 — GIS Workspace

Base: mapa R102 (selección espacial). Actualización visual sin cambios en datos, cálculos, filtros, rutas ni backend.

1. Antes de copiar las vistas, suba solo `B10_R103_BASE_SHA256.txt` a woodwise_src y ejecute `sha256sum -c B10_R103_BASE_SHA256.txt`. Si hay un FAILED, deténgase y conserve la versión actual.
2. Respalde `resources/views/analysis/map.blade.php` fuera del directorio público. Copie manualmente los tres archivos de `resources/` a sus rutas correspondientes. No sustituya directorios completos.
3. `sha256sum -c SHA256SUMS_B10_R103.txt`; `php tests/sigmad/b08-contract-check.php`; `php tests/sigmad/b09-inventory-check.php`; `php artisan view:clear`; `php artisan view:cache`.
4. Ctrl+F5 en el visor. Capas cartográficas inicia plegado; pulse para abrir o cerrar. También se cierra con Escape o al pulsar fuera. La variable temática y zona/clase se conservan. Durante dibujo se pliega y deja visible Cancelar. El acceso directo de estadísticas abre el inspector. En escritorio (>=1280 px) Ampliar/Reducir permite ajustar el inspector. Las nueve variables permanecen en la ficha, con cuatro indicadores principales y detalle desplegable.
5. Pruebe cambiar DAP, ocultar capas, abrir estadísticas, dibujar una zona, cancelar y quitar zona, seleccionar una copa, ampliar/reducir inspector, alternar pantalla completa y probar móvil. No se modifican los resultados de R102 ni las exportaciones.

Pruebas locales: 16/16 B08, 27/27 B09, 21/21 B10 theme, 17/17 dashboard, 17/17 zona; sintaxis JS expandida con valores Blade sustituidos; prueba Chromium aislada de los controles de R103 a 1440x900 y 390x844, con estado simulado. No se ha probado el visor completo en Hostinger ni la integración OpenLayers real de R103. No hay migraciones ni cambios en Colab.

Reversión: restaure únicamente el mapa respaldado y ejecute `php artisan view:clear` y `php artisan view:cache`. Los dos parciales nuevos pueden permanecer sin uso o retirarse después.
