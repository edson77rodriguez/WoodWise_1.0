# SIGMAD B10 R105 — Monitor de procesamiento y confiabilidad

Base: paquetes B08 R101, B09 R100 y B10 R104. No modifica B07, los datos persistidos, el contrato científico, el algoritmo de inferencia, la base de datos ni `map.blade.php`. No requiere Node.js en producción ni cambios en Colab.

## Instalación manual
1. Copie solamente `B10_R105_BASE_SHA256.txt` a la raíz de `woodwise_src`, ejecute `sha256sum -c B10_R105_BASE_SHA256.txt`. Deténgase si algún archivo no coincide. Haga respaldo de las siete rutas de ese archivo antes de reemplazarlas (`cp --parents` o descarga). 
2. Copie los archivos completos de `app/`, `routes/`, `resources/`, `tests/` y `SHA256SUMS_B10_R105.txt`, respetando rutas. `SigmadB08Monitor.php` y dos pruebas son nuevos; siete archivos son sustituciones.
3. Ejecute `sha256sum -c SHA256SUMS_B10_R105.txt`. Compruebe `php -l` de los cinco PHP de implementación. Ejecute `php tests/sigmad/b08-contract-check.php`, `php tests/sigmad/b09-inventory-check.php`, `php tests/sigmad/b105-monitor-check.php`. En equipo con Node, `node tests/sigmad/b105-monitor-check.cjs` y pruebas anteriores. 
4. `php artisan route:clear`, `php artisan view:clear`, `php artisan view:cache`. Compruebe `php artisan route:list --name=analysis.b08.status -v`: GET, auth, Administrador, throttle 12/min. No ejecute migraciones.
5. `php artisan sigmad:b08-tick` genera una señal de trabajador; si existe solicitud pendiente, la procesará normalmente. Use el mismo `flock` del Cron para evitar ejecución simultánea. El monitor usa el almacén Laravel `file`, con expiración de 24 h. Si PHP CLI y web no comparten acceso de lectura/escritura al caché, la señal puede no aparecer; la cola sigue funcionando. No cambie permisos a 777.
6. Abra un mapa B07, Ctrl+F5 y pestaña Estimaciones. Confirme señal, intentos y fechas. Pulse Comprobar motor para una comprobación autenticada por el servidor (máximo 6 s de timeout HTTP); las consultas automáticas no llaman a Colab. Un estado guardado verificado permanece disponible sin Colab. Las consultas cada 15 s cuando la pestaña está seleccionada y el documento visible son GET de solo lectura de registros. Un resultado nuevo requiere pulsar «Actualizar mapa y cargar resultados» para verificar la respuesta completa e incorporar los atributos al mapa; no se recarga automáticamente para no perder el encuadre, filtros o zona dibujada sin aviso. Una recarga manual puede perder ese estado temporal.
7. Si falla algo, restaure los siete archivos respaldados y borre cachés de ruta/vistas. No elimine tablas ni resultados. Los nuevos archivos no referenciados pueden quedar inactivos.

## Interpretación
- Señal reciente: último inicio o cierre de tick hace menos de 180 s. No demuestra periodicidad, actividad continua ni que una solicitud específica esté en ejecución. Cron con intervalo mayor puede producir señales antiguas normales. El cron no se instala mediante esta versión.
- Tiempo registro → cierre: incluye espera y posibles reintentos; no es tiempo puro de inferencia. Reintentos manuales reinician intentos del ciclo, no el created_at original.
- Los errores se traducen desde códigos permitidos; no se exponen tokens, credenciales, mensajes internos ni trazas. No hay etapa de «guardando» ni porcentaje de progreso: la cola no los mide.
- Registro disponible indica presencia de metadatos para la identidad actual, no integridad de respuesta. El mapa realiza la validación original B08 al recargar. No se recalculan datos ni se envían solicitudes automáticamente desde el monitor.
- Métricas OOF copiadas del `model.json` original SHA-256 `f15738e89d70667a754b12d58c08a97ca120cd4c295856e874d48a551bc0a75d`. Descriptivas históricas de arquitectura fija M05/X6, no validación independiente ni precisión de este mapa. WAPE no es probabilidad. 

## Pruebas locales
- PHP: cinco archivos de implementación sin errores de sintaxis. B08 16/16, B09 27/27.
- Node: B10 tema 21/21, dashboard 17/17, zona 17/17, estimaciones 11/11.
- Monitor nuevo: PHP 9/9 (presentación aislada con Carbon simulado), JS 13/13 (funciones puras y controles estáticos); sintaxis de JS expandido R104+R105.
- Total 131 pruebas aisladas. Pendiente de probar Laravel completo, middleware real, caché compartido CLI/web, HTTP del monitor, polling y DOM/OpenLayers en navegador Hostinger. No se ha probado el Cron periódico de producción.
