#!/usr/bin/env bash

set -euo pipefail

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUTPUT_DIR="${PROJECT_DIR}/storage/app/private/deploy"
ZIP_NAME="sipcaller-bitrix24-deploy-$(date +%Y%m%d-%H%M%S).zip"
ZIP_PATH="${OUTPUT_DIR}/${ZIP_NAME}"

echo "==> Preparando paquete de despliegue para cPanel"
echo "==> Proyecto: ${PROJECT_DIR}"

mkdir -p "${OUTPUT_DIR}"

TMP_DIR="$(mktemp -d)"
trap 'rm -rf "${TMP_DIR}"' EXIT

echo "==> Copiando archivos necesarios a carpeta temporal"
rsync -a \
  --exclude='.env' \
  --exclude='.env.local' \
  --exclude='.git/' \
  --exclude='.gitignore' \
  --exclude='node_modules/' \
  --exclude='tests/' \
  --exclude='storage/logs/*.log' \
  --exclude='storage/framework/cache/*' \
  --exclude='storage/framework/sessions/*' \
  --exclude='storage/framework/views/*' \
  --include='storage/framework/cache/.gitignore' \
  --include='storage/framework/sessions/.gitignore' \
  --include='storage/framework/views/.gitignore' \
  "${PROJECT_DIR}/" "${TMP_DIR}/"

echo "==> Incluyendo plantillas y guía de despliegue"
if [ -f "${PROJECT_DIR}/.env.production" ]; then
  cp "${PROJECT_DIR}/.env.production" "${TMP_DIR}/.env.production"
fi

if [ -f "${PROJECT_DIR}/DEPLOY_CPANEL.md" ]; then
  cp "${PROJECT_DIR}/DEPLOY_CPANEL.md" "${TMP_DIR}/DEPLOY_CPANEL.md"
fi

if [ -f "${PROJECT_DIR}/public/deploy-migrate.php" ]; then
  mkdir -p "${TMP_DIR}/public"
  cp "${PROJECT_DIR}/public/deploy-migrate.php" "${TMP_DIR}/public/deploy-migrate.php"
fi

echo "==> Comprimiendo en ${ZIP_PATH}"
(cd "${TMP_DIR}" && zip -r "${ZIP_PATH}" . >/dev/null)

SIZE=$(du -h "${ZIP_PATH}" | cut -f1)
echo "==> Paquete generado:"
echo "     ${ZIP_PATH}"
echo "     Tamaño: ${SIZE}"

echo ""
echo "==> Siguientes pasos:"
echo "1. Subir el zip a /home/agwtbvcy/ en cPanel"
echo "2. Descomprimirlo dentro de /home/agwtbvcy/laravel-bootstrap"
echo "3. Mover contenido de laravel-bootstrap/public hacia tu public_html (o raíz de subdominio)"
echo "4. Crear laravel-bootstrap/.env copiando .env.production y rellenando APP_KEY, APP_URL y credenciales BD"
echo "5. Ajustar rutas en public_html/index.php según si usas dominio principal o subdominio"
echo "6. Dar permisos de escritura a storage/ y bootstrap/cache"
echo "7. Abrir https://tudominio.com/deploy-migrate.php, esperar 'Exit code: 0' y BORRAR deploy-migrate.php"
echo "8. Probar / y /settings/sipcaller"
