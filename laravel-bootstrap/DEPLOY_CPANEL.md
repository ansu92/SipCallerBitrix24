# Deploy en cPanel (sin acceso SSH/Terminal)

Esta aplicaci�n Laravel est� preparada para publicarse en cPanel sin usar terminal.

## 0) Versi�n PHP obligatoria

En cPanel configura el dominio/subdominio con:

- PHP 8.4 o PHP 8.5
- Extensiones m�nimas activadas:
  - pdo_mysql
  - mysqli
  - mbstring
  - xml
  - curl
  - openssl
  - fileinfo
  - zip
  - bcmath
  - intl
  - gd

Habilita SSL (HTTPS). Bitrix24 requiere HTTPS.

---

## 1) Estructura final recomendada en tu cuenta cPanel

```
/home/agwtbvcy/
├── laravel-bootstrap/
│   ├── app/
│   ├── bootstrap/
│   ├── config/
│   ├── database/
│   ├── lang/
│   ├── public/             (solo como respaldo, no sirve aqu�)
│   ├── resources/
│   ├── routes/
│   ├── vendor/             (IMPORTANTE: incluido desde local)
│   ├── artisan
│   ├── composer.json
│   ├── composer.lock
│   ├── .env                (crear manualmente, NO subir el de local)
│   └── ...
└── public_html/            (o carpeta raíz del dominio/subdominio)
    ├── index.php
    ├── .htaccess
    ├── favicon.ico
    └── robots.txt
```

Si usas un subdominio, reemplaza `public_html` por la carpeta raíz del subdominio, por ejemplo:
`public_html/sipcaller-bitrix24`

---

## 2) Preparar el zip en tu máquina local

Sube todo el proyecto **excepto**:

- `.env` (nunca subas el de local)
- `.git/`
- `node_modules/`
- `tests/` (opcional, se puede excluir)
- `storage/logs/*.log`
- archivos temporales de `storage/framework/cache`, `sessions`, `views` (excepto los .gitignore)

Puedes usar el script opcional:
```bash
bash scripts/prepare-deploy.sh
```
Te genera un zip listo en `storage/app/private/deploy/`.

---

## 3) Subir y descomprimir en cPanel

1. Crea en tu cuenta la carpeta:
   `/home/agwtbvcy/laravel-bootstrap`
2. Sube el zip ahí y descomprímelo.
3. Entra en `/home/agwtbvcy/laravel-bootstrap/public`
4. **Mueve** todos los archivos de esa carpeta a:
   - dominio principal: `/home/agwtbvcy/public_html`
   - subdominio: `/home/agwtbvcy/public_html/sipcaller-bitrix24`

Ahora `public_html/index.php` debe existir y `public_html/.htaccess` también.

---

## 4) Corregir rutas de public_html/index.php

Edita `public_html/index.php` y déjalo con estas rutas exactas:

```php
// ...
if (file_exists($maintenance = __DIR__.'/../laravel-bootstrap/storage/framework/maintenance.php')) {
    require $maintenance;
}

require __DIR__.'/../laravel-bootstrap/vendor/autoload.php';

/** @var Application $app */
$app = require_once __DIR__.'/../laravel-bootstrap/bootstrap/app.php';
```

Si usas subdominio con carpeta dentro de public_html, las rutas cambian. Por ejemplo, si el root fuera `public_html/sipcaller-bitrix24`:

```php
if (file_exists($maintenance = __DIR__.'/../../laravel-bootstrap/storage/framework/maintenance.php')) {
    require $maintenance;
}
require __DIR__.'/../../laravel-bootstrap/vendor/autoload.php';
$app = require_once __DIR__.'/../../laravel-bootstrap/bootstrap/app.php';
```

---

## 5) Crear el .env de producción en cPanel

En `/home/agwtbvcy/laravel-bootstrap/.env` crea un archivo nuevo copiando el contenido
de `.env.production` (incluido en este proyecto).

Cambia estos valores OBLIGATORIOS:

- `APP_KEY`: pega la generada en local con `php artisan key:generate` (base64:...)
- `APP_URL`: dominio real con HTTPS, p. ej. `https://sipcaller-bitrix24.tudominio.com`
- `DB_DATABASE`: base real (ya tienes `agwtbvcy_sipcaller`)
- `DB_USERNAME`: usuario real (ya tienes `agwtbvcy_bd`)
- `DB_PASSWORD`: contraseña real

Los demás valores puedes dejarlos por defecto inicialmente.

---

## 6) Permisos mínimos

Desde FileManager de cPanel, cambia permisos (Change Permissions):

- Carpetas: `755`
- Archivos: `644`

Asegúrate de que sean escribibles por el usuario:
- `laravel-bootstrap/storage/` y todas sus subcarpetas
- `laravel-bootstrap/bootstrap/cache/`

Si puedes marcar recursivamente esas carpetas con permisos de escritura, hazlo.

---

## 7) Ejecutar migraciones

No pongas scripts PHP en `public_html` para lanzar migraciones: cualquiera podría abrirlos.

Opción A, **Terminal de cPanel** (o SSH):

```bash
cd ~/laravel-bootstrap
php artisan migrate --force
```

Opción B, sin terminal: en **cPanel → Cron Jobs** crea una tarea de una sola ejecución
(por ejemplo, dentro de 2 minutos) con este comando, y bórrala cuando haya corrido:

```bash
cd /home/USUARIO_CPANEL/laravel-bootstrap && php artisan migrate --force >> storage/logs/migrate.log 2>&1
```

Revisa `storage/logs/migrate.log`. Si da error, revisa:
- credenciales de BD en `.env`
- extensión `pdo_mysql` activa
- permisos de `storage/logs`

---

## 8) Comprobación mínima

Abre estas URLs en navegador:

```text
https://tudominio.com/
https://tudominio.com/settings/sipcaller
```

Si `/settings/sipcaller` da 404, revisa que:
- el `.htaccess` correcto esté en `public_html/.htaccess` (estándar de Laravel)
- Apache tenga `mod_rewrite` activado
- el documento raíz realmente apunte al contenido correcto

---

## 9) URLs públicas de la integración

Una vez publicado, usa estas URLs para Bitrix24 y SipCaller:

- Instalaci�n / callback de Bitrix24:
  - `POST https://tudominio.com/api/bitrix24/install`

- Ejecuci�n del robot:
  - `POST https://tudominio.com/api/bitrix24/robot/execute`

- Placement del robot (UI dentro de Bitrix24):
  - `GET  https://tudominio.com/bitrix24/placement/robot`

- Webhook recibido desde SipCaller:
  - `POST https://tudominio.com/api/webhooks/sipcaller`

- Configuraci�n de SipCaller (UI embebida):
  - `https://tudominio.com/settings/sipcaller`

---

## 10) Qué hacer si ves errores típicos

### Could not find driver
- Falta `pdo_mysql` en la versión PHP del sitio web. Actívala en cPanel.

### 404 en rutas distintas a /
- Document root no apunta al contenido de `public`
- o falta `.htaccess` correcto
- o `mod_rewrite` desactivado

### Error 500 / pantalla blanca
- Revisa `laravel-bootstrap/storage/logs/laravel.log`
- Asegúrate de que APP_KEY está copiada exacta
- Asegúrate de que credenciales BD son correctas
- Revisa permisos de `storage/`

---

## 11) Checklist de seguridad

- No subas `.env` de local
- No dejes scripts de diagnóstico o de migración en `public_html`
- Usa HTTPS siempre
- `APP_DEBUG=false` en `.env` de producción
- No dejes listados de directorios activados
- SipCaller y Bitrix24 deberían siempre enviar por HTTPS

Para soporte de despliegue real, ten a mano:
- salida del `laravel-bootstrap/storage/logs/laravel.log`
- captura de la versión PHP del dominio en cPanel
- captura de las rutas que responden 404 o 500
