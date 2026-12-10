# Prueba local con ngrok (SipCaller + Bitrix24)

Este proyecto está preparado para ser probado localmente mediante un túnel HTTPS público.
Usamos ngrok para exponer `127.0.0.1:8000` de forma pública y así simular el hosting real.

## Requisitos locales comprobados
- PHP 8.4 o superior (recomendado 8.5)
- Extensiones PHP: pdo_sqlite o pdo_mysql, curl, mbstring, xml, openssl
- `composer` instalado
- `ngrok` instalado y en PATH (tienes que estar logueado o configurar token)
- Navegador web con acceso a:
  - un portal Bitrix24 real (de pruebas o desarrollo)
  - una cuenta SipCaller real con API Key, ID de cuenta e ID de campaña

---

## 1) Preparar el entorno local en 3 pasos

### Paso 1: Crea tu `.env` de pruebas ngrok

Copia la plantilla:
```bash
cd laravel-bootstrap
cp .env.ngrok.example .env
```

Abre `.env` y rellena **al menos** estas líneas:
- `APP_KEY`: genera una con `php artisan key:generate` si está vacía.
- `APP_URL`: déjala así temporalmente:
  ```env
  APP_URL=https://CAMBIAR_POR_TU_NGROK.ngrok-free.app
  ```
  luego la reemplazaremos por la URL real de ngrok.

### Paso 2: Inicializa SQLite y migraciones

```bash
bash scripts/start-local-stack.sh
```

Este script:
- crea `database/database.sqlite` si no existe
- limpia caches locales
- corre migraciones locales con `--force`

### Paso 3: Opcional – usa MySQL local en vez de SQLite
Si prefieres MySQL, cambia `.env` a:
```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sipcaller_bitrix24
DB_USERNAME=root
DB_PASSWORD=
```
y corre:
```bash
php artisan migrate --force
```

---

## 2) Levantar la pila local

Necesitas **dos terminales abiertas** en la carpeta `laravel-bootstrap`.

### Terminal 1: servidor web Laravel
```bash
php artisan serve --host=127.0.0.1 --port=8000
```

### Terminal 2: túnel ngrok hacia 8000
```bash
ngrok http 127.0.0.1:8000
```

Cuando ngrok arranque, te mostrará algo parecido a:
```text
Forwarding  https://abc123-def456.ngrok-free.app -> http://127.0.0.1:8000
```

Copia esa URL **HTTPS** completa (sin barra final). Ahora actualiza tu `.env`:

```env
APP_URL=https://abc123-def456.ngrok-free.app
```

Y limpia cache de configuración **en una tercera terminal**:
```bash
php artisan config:clear
php artisan cache:clear
php artisan route:clear
```

> Importante: si reinicias ngrok, la URL cambia y debes repetir este paso (actualizar `.env` + limpiar caches).

### Helper: ver todas las URLs de prueba
En cualquier terminal:
```bash
php scripts/print-test-urls.php
```

Te muestra todas las rutas que usa la integración apuntando a tu `APP_URL` actual.

---

## 3) URLs que DEBES probar primero (sanidad)

Abre en navegador **con la URL ngrok** (no con localhost):

```text
https://TU_NGROK.ngrok-free.app/
https://TU_NGROK.ngrok-free.app/settings/sipcaller
https://TU_NGROK.ngrok-free.app/bitrix24/placement/robot
```

Si estas 3 responden bien, el stack Laravel + ngrok ya está OK.

También puedes comprobar con `curl` las rutas POST (sin payload válido deben dar error controlado, no 404):

```bash
curl -X POST https://TU_NGROK.ngrok-free.app/api/bitrix24/install
curl -X POST https://TU_NGROK.ngrok-free.app/api/webhooks/sipcaller
```

---

## 4) Prueba del flujo Bitrix24 -> la app (instalación + robot)

### 4.1 Registro inicial en Bitrix24
Tienes 2 opciones.

#### Opción A: Instalación manual tipo aplicación local (más simple para probar)
Bitrix24 Cloud permite crear una aplicación local/estándar desde el menú de desarrollador:
- Ir a:
  - Bitrix24 → Aplicaciones → Desarrollador → Integrar (o “Aplicación local”)
- Usa esta URL pública para el **handler principal / callback de instalación**:
  - `POST https://TU_NGROK.ngrok-free.app/api/bitrix24/install`
- Desinstala / reinstala la app desde Bitrix24.
- Comprueba en tu base local (`portals` y `sipcaller_accounts`) que exista el portal.

#### Opción B: Usar el handler de instalación del proyecto
La ruta `POST /api/bitrix24/install` ya está preparada para recibir:
- `auth[access_token]`
- `auth[refresh_token]`
- `auth[application_token]` (para validar robot luego)
- `auth[expires_in]`
- `member_id`
- `domain`

Si Bitrix24 instala correctamente, verás un registro en `portals`.
Además, si `BITRIX24_AUTO_REGISTER_ROBOT=true` (por defecto), el handler intentará registrar el robot `sipcaller_dispatch` usando `bizproc.robot.add`.

### 4.2 Colocar el robot en una automatización
Crea un business process o una automatización en CRM:
- sobre Lead, Deal o cualquier entidad.
- busca la actividad / robot registrada con código `sipcaller_dispatch`.
- configura los valores:
  - `campaignId`
  - `phoneNumber`
  - `contactName`
  - `entityType` = `lead` | `deal` | `smart_process`
  - `entityId`
  - `crmOwnerId`
  - `crmFields` (opcional, JSON con campos que se actualizarán luego)
  - `varNames` y `varValues` (variables SipCaller, opcional)

Lanza la automatización contra un registro real.
Esperado:
- se recibe el POST en `/api/bitrix24/robot/execute`
- se guarda un registro en la tabla `campaign_dispatches`
- se envía el contacto a la campaña de SipCaller por medio de `SipCallerClient`

---

## 5) Prueba del flujo SipCaller -> la app (webhook retorno)

1. Dentro de tu cuenta SipCaller, configura un webhook de resultados apuntando a:
   ```text
   POST https://TU_NGROK.ngrok-free.app/api/webhooks/sipcaller
   ```
   El webhook real de SipCaller puede enviar el teléfono, la campaña, el estado, etc.
   Como el formato real puede cambiar entre versiones, el servicio `ProcessSipCallerWebhookService` valida datos mínimos y persiste el payload crudo en `webhook_receipts`.

2. Realiza una llamada o dispara un contacto para que SipCaller envíe el webhook.

3. Comprueba en tu DB local:
   - tabla `webhook_receipts` debe tener un registro nuevo.
   - si hay correlación por `campaignId` + `phoneNumber`, se actualiza `campaign_dispatches`.
   - si el webhook contiene `crm_fields` (estructura que usamos temporalmente para actualizar CRM), se llamará a Bitrix24 por medio del método universal `crm.item.update`.

---

## 6) Panel embebido de configuración

Con la URL ngrok abierta en navegador, entra:
```text
https://TU_NGROK.ngrok-free.app/settings/sipcaller
```

Allí puedes guardar por portal:
- `account_id` de SipCaller
- `api_key_token`
- `default_campaign_id`
- `webhook_secret`

La configuración se guarda en `sipcaller_accounts` y marca una cuenta activa por portal.
Luego el robot usa esa cuenta activa para enviar contactos a la campaña.

---

## 7) Si algo falla: lugares para mirar

### Logs Laravel
```text
storage/logs/laravel.log
```

### Registro de cada parte
- Instalación Bitrix24: tabla `portals`
- Config SipCaller: tabla `sipcaller_accounts`
- Envío de contacto: tabla `campaign_dispatches`
- Webhook SipCaller: tabla `webhook_receipts`

### Errores típicos
1. Las rutas en Bitrix24 devuelven 302 a localhost:
   - Asegúrate de haber actualizado `APP_URL` con la URL ngrok y corrido `php artisan config:clear`.
2. El robot no llega al endpoint:
   - Comprueba `application_token` guardado en el portal.
   - Revisa los logs de Laravel para ver el detalle de la validación.
3. SipCaller no envía webhook:
   - Usa la interfaz de SipCaller para ver entregas fallidas.
   - Comprueba que la URL del webhook sea **la pública ngrok, no localhost**.

---

## 8) Checklist mínimo de “prueba de vida completa”
Marca antes de dar por válido el entorno:

- [ ] `https://TU_NGROK/` carga el dashboard embebido
- [ ] `https://TU_NGROK/settings/sipcaller` abre y permite guardar credenciales SipCaller
- [ ] Instalar desde Bitrix24 crea un registro en `portals`
- [ ] `bizproc.robot.add` / instalación del robot informa OK
- [ ] Disparar una automatización crea un registro en `campaign_dispatches` y envía el número a SipCaller
- [ ] SipCaller envía webhook a `/api/webhooks/sipcaller` y se guarda en `webhook_receipts`
- [ ] (Opcional) Si se define `crm_fields` correcto, Bitrix24 actualiza el campo/etapa

Si todas estas pruebas pasan, ya puedes justificar hacer el upgrade del servidor a PHP 8.4 o 8.5.
