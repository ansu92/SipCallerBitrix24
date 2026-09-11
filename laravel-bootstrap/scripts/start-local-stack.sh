#!/usr/bin/env bash

set -euo pipefail

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "${PROJECT_DIR}"

echo "==> Inicializando entorno local con SQLite para pruebas ngrok"

if [ ! -f "database/database.sqlite" ]; then
  echo "==> Creando database/database.sqlite"
  touch database/database.sqlite
fi

echo "==> Limpiando cache local"
php artisan config:clear || true
php artisan cache:clear || true
php artisan route:clear || true
php artisan view:clear || true

echo "==> Ejecutando migraciones locales"
php artisan migrate --force

echo ""
echo "==> Listo. Ahora en dos terminales distintas ejecuta:"
echo ""
echo "  1) Servidor web local:"
echo "     php artisan serve --host=127.0.0.1 --port=8000"
echo ""
echo "  2) Túnel ngrok:"
echo "     ngrok http 127.0.0.1:8000"
echo ""
echo "Luego actualiza tu APP_URL en .env con la URL HTTPS que ngrok te asigne."
echo "Finalmente abre:"
echo "  - /"
echo "  - /settings/sipcaller"
echo "  - /bitrix24/placement/robot"
echo "  - /api/bitrix24/install"
echo "  - /api/webhooks/sipcaller"
