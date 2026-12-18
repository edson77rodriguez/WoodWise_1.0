# SIGMAD B08.4 R1.1 — solicitudes web y ejecución diferida

Actualización incremental sobre R100. No cambia el modelo, el contrato B08, FastAPI, R2, Forest Vision, SIGMAD V4 ni los registros históricos. Se conserva el comando Artisan anterior.

## Instalación
1. Copie solamente `B08_R101_BASE_SHA256.txt` en la raíz de WoodWise, y ejecute `sha256sum -c B08_R101_BASE_SHA256.txt` antes de reemplazar archivos. Los cinco archivos deben coincidir. Si alguno difiere, detenga la instalación y concilie cambios. La base de `routes/web.php` procede del complemento Laravel previamente enviado, no de una descarga en vivo.
2. Respalde esos cinco archivos y la base de datos. Copie manualmente los archivos de las carpetas `app`, `config`, `database`, `resources`, `routes`; no sustituya directorios enteros. No copie `.env` ni borre archivos no incluidos.
3. `php artisan config:clear`
4. `php artisan migrate --path=database/migrations/2026_12_18_060000_create_sigmad_b08_requests_table.php --force`
5. `php artisan route:clear` y `php artisan view:clear`.
6. `php artisan route:list --name=analysis.b08.request -v` (POST, web/auth/role:Administrador/throttle) y `php artisan list sigmad`.
7. `php tests/sigmad/b08-contract-check.php` (R100, 16/16); `php artisan sigmad:b08-evaluate --health`.
8. `php artisan sigmad:b08-tick` (si no hay solicitudes: B08_DISCOVERED 0 / B08_IDLE). Confirmar en el mapa histórico que se muestran los resultados guardados y que ambos modos indican resultado disponible. El inspector agrupa las restricciones en texto legible.

## Prueba funcional y automatización
La pestaña Análisis del mapa de un B07 completado sin evaluación permite solicitar estricto o escenario. Este último requiere consentimiento por análisis; no lo convierte en inventario confirmado. La petición web solo registra la solicitud. `php artisan sigmad:b08-tick` procesa una solicitud. Consultar el mapa tras actualizar. Probar sobre un análisis B07 ya completado sin evaluaciones, si existe; no es obligatorio volver a segmentar. En el análisis histórico que ya contiene ambos resultados no se crean solicitudes duplicadas.

Para ejecución automática, primero comprobar `command -v php`, `command -v flock`, `pwd`. Configurar cron en Hostinger con rutas absolutas verificadas, por ejemplo cada minuto: `cd RUTA_WOODWISE && /RUTA/flock -n storage/app/sigmad-b08-tick.lock /RUTA/php artisan sigmad:b08-tick`. Si no hay flock o no se permite un cron de esta duración, no activar hasta elegir un mecanismo de exclusión compatible. No modificar la cola mosaic-long. Usar un solo cron B08; timeout HTTP 120 s, lease 10 min; hasta 3 intentos con 5/10 minutos de espera y reintento manual tras fallo. El cron es externo a Laravel, no se instala automáticamente.

La detección automática de B07 estricta está desactivada inicialmente. Para activarla, fijar en `.env` `SIGMAD_B08_AUTO_STRICT_FROM` a un instante ISO 8601 explícito (con offset) a partir del cual se desea evaluar completados; puede obtenerse con `php artisan tinker --execute='dump(now()->toIso8601String());'`. Después `php artisan config:clear`. La detección examina hasta 10 nuevos completados por tick y solo modo estricto, sin reevaluar históricos con la misma versión ya guardada. La API actual no incorpora evidencia individual y por ello el modo estricto normalmente se abstendrá. El escenario se solicita manualmente desde el mapa por ahora; autorización previa desde el centro de análisis queda para una etapa posterior.

## Trazabilidad y límites
`sigmad_b08_requests` guarda identidad determinista, modo, estado, actor original, consentimiento, origen y número de intentos. La evaluación se revalida contra la fuente original antes de llamar a la API; `sigmad_b08_runs` sigue siendo la única fuente de resultados. Si ya existe resultado, se reutiliza. En caso de caída, una solicitud puede ser reintentada (no se garantiza una sola llamada HTTP), pero la persistencia de R100 conserva su clave única. No se modifican geometrías ni resultados históricos. Los fallos no se registran en el estado B07.

Verificado localmente: PHP lint 9/9, contrato R100 16/16, JavaScript del inspector (smoke 18 candidatos y rechazo de áreas incompatibles). No se ejecutó una instancia Laravel completa ni una base de datos MySQL de Hostinger: migración, autorización web/CSRF, persistencia de solicitudes, concurrencia, cron y navegación real requieren prueba en el alojamiento. No se ha probado en vivo la disponibilidad de cron/flock. Si falla, deshabilitar el cron y restaurar los cinco archivos respaldados, limpiar cachés; no ejecutar rollback de tablas sin respaldar solicitudes/resultados.
