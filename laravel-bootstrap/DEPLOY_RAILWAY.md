# Despliegue en Railway

Un proyecto con tres servicios, todos desde este repositorio con **Root Directory = `laravel-bootstrap`**:

| Servicio | Origen | Start command | Dominio público |
|---|---|---|---|
| `web` | GitHub (rama `main`) | el de Railpack (FrankenPHP; migra y cachea al arrancar) | sí |
| `worker` | GitHub (rama `main`) | `php artisan queue:work --tries=3 --backoff=30,120 --max-time=3600` | no |
| `MySQL` | Base de datos de Railway | — | no |

No hace falta servicio cron: la app no tiene tareas programadas.

## Variables (web y worker)

| Variable | Valor |
|---|---|
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_KEY` | **La misma en web y worker.** Si migras datos desde otro servidor, usa su `APP_KEY`: los tokens guardados están cifrados con ella. |
| `APP_URL` | `https://${{web.RAILWAY_PUBLIC_DOMAIN}}` |
| `TRUSTED_PROXIES` | `*` (Laravel está detrás del proxy de Railway: URLs https e IP real del cliente) |
| `DB_CONNECTION` | `mysql` |
| `DB_HOST` `DB_PORT` `DB_DATABASE` `DB_USERNAME` `DB_PASSWORD` | referencias a `${{MySQL.MYSQLHOST}}`, `${{MySQL.MYSQLPORT}}`, `${{MySQL.MYSQLDATABASE}}`, `${{MySQL.MYSQLUSER}}`, `${{MySQL.MYSQLPASSWORD}}` |
| `QUEUE_CONNECTION` / `CACHE_STORE` / `SESSION_DRIVER` | `database` (el disco del contenedor se borra en cada deploy) |
| `LOG_CHANNEL` / `LOG_LEVEL` | `stderr` / `info` |
| `BITRIX24_CLIENT_ID` / `BITRIX24_CLIENT_SECRET` | los de la app en Bitrix24 |
| `SIPCALLER_WEBHOOK_SECRET` | secreto aleatorio; el mismo en SipCaller |

En `worker` además: `RAILPACK_SKIP_MIGRATIONS=true` (las migraciones las hace `web`).

## Después del primer deploy

1. En la app de Bitrix24 (Desarrolladores → aplicación local), poner **la misma URL** como handler y como ruta de instalación: `https://<dominio>/api/bitrix24/install` (instala y luego abre el panel).
2. Reinstalar la app en cada portal y ejecutar `railway ssh --service web -- php artisan bitrix24:robot:refresh`.
3. En SipCaller, URL del webhook `https://<dominio>/api/webhooks/sipcaller` con el secreto.
