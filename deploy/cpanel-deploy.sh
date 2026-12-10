#!/bin/bash
# Deploy de SipCaller Bitrix24 en cPanel (lo ejecuta .cpanel.yml desde la raíz del repo).
# Copia laravel-bootstrap/ a una carpeta fuera del repo, conservando .env, vendor y storage,
# y después actualiza el autoload, corre migraciones y regenera cachés.
set -euo pipefail

REPO_DIR="$(cd "$(dirname "$0")/.." && pwd)"
SRC="$REPO_DIR/laravel-bootstrap"
DEST="${1:-/home/agwtbvcy/sipcaller-app}"
LOG="$HOME/sipcaller-deploy.log"

exec > >(tee -a "$LOG") 2>&1
echo "=== Deploy $(date '+%Y-%m-%d %H:%M:%S') -> $DEST ==="

# --- PHP >= 8.3 ---
PHP_BIN=""
for c in /opt/alt/php85/usr/bin/php /opt/alt/php84/usr/bin/php /opt/alt/php83/usr/bin/php /usr/local/bin/php "$(command -v php || true)"; do
  if [ -n "$c" ] && [ -x "$c" ] && "$c" -r 'exit(version_compare(PHP_VERSION,"8.3.0",">=")?0:1);' 2>/dev/null; then
    PHP_BIN="$c"; break
  fi
done
[ -n "$PHP_BIN" ] || { echo "ERROR: no encontré PHP >= 8.3"; exit 1; }
echo "PHP: $PHP_BIN ($("$PHP_BIN" -r 'echo PHP_VERSION;'))"

# --- Composer ---
COMPOSER=""
for c in "$(command -v composer || true)" /opt/cpanel/composer/bin/composer /usr/local/bin/composer; do
  if [ -n "$c" ] && [ -f "$c" ]; then COMPOSER="$c"; break; fi
done

mkdir -p "$DEST"

# --- Primer deploy: tomar .env y vendor de la instalación actual (raíz del repo) ---
if [ ! -f "$DEST/.env" ] && [ -f "$REPO_DIR/.env" ]; then
  echo "Copiando .env existente"
  cp "$REPO_DIR/.env" "$DEST/.env"
fi
if [ ! -d "$DEST/vendor" ] && [ -d "$REPO_DIR/vendor" ]; then
  echo "Copiando vendor/ existente"
  cp -a "$REPO_DIR/vendor" "$DEST/vendor"
fi
if [ ! -d "$DEST/storage" ] && [ -d "$REPO_DIR/storage" ]; then
  echo "Copiando storage/ existente"
  cp -a "$REPO_DIR/storage" "$DEST/storage"
fi

# --- Sincronizar código ---
echo "Sincronizando código"
rsync -a --delete \
  --exclude='.env' --exclude='.env.*' \
  --exclude='/vendor/' --exclude='/storage/' --exclude='/node_modules/' \
  --exclude='/tests/' --exclude='/scripts/' --exclude='error_log' \
  --exclude='/public/deploy-migrate.php' --exclude='/public/_*.php' \
  --exclude='/public/.well-known/' \
  "$SRC/" "$DEST/"

# --- Carpetas que Laravel necesita escribibles ---
mkdir -p "$DEST"/storage/{app/public,framework/{cache/data,sessions,views},logs} "$DEST/bootstrap/cache"
chmod -R u+rwX "$DEST/storage" "$DEST/bootstrap/cache"

cd "$DEST"

# --- Dependencias / autoload (composer.json ahora carga app/helpers.php) ---
if [ -n "$COMPOSER" ]; then
  echo "Composer: $COMPOSER"
  "$PHP_BIN" "$COMPOSER" install --no-dev --no-interaction --prefer-dist --optimize-autoloader
else
  echo "AVISO: composer no disponible; el autoload puede quedar desactualizado"
fi

# --- Laravel ---
"$PHP_BIN" artisan migrate --force
"$PHP_BIN" artisan optimize:clear
"$PHP_BIN" artisan config:cache
"$PHP_BIN" artisan route:cache || echo "AVISO: route:cache falló (¿rutas con closures?), sigo sin caché de rutas"
"$PHP_BIN" artisan view:cache

echo "=== Deploy OK ==="
