#!/bin/bash

# Deploy populate_products.php to Magento Docker Compose FPM service
# Optimized for setups like: service=fpm, Magento root in container=/app

set -euo pipefail

SCRIPT_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" && pwd )"
MAGENTO_ROOT="${MAGENTO_ROOT:-/app}"
COMPOSE_DIR="${COMPOSE_DIR:-/Users/acherney2/repos/ps_mitre10/mitre10}"
SERVICE_NAME="${SERVICE_NAME:-fpm}"
SOURCE_FILE="${SOURCE_FILE:-${SCRIPT_DIR}/populate_products.php}"
TARGET_FILE="${MAGENTO_ROOT}/populate_products.php"

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m'

echo -e "${BLUE}========================================${NC}"
echo -e "${BLUE}Deploy to Magento Docker (FPM)${NC}"
echo -e "${BLUE}========================================${NC}"
echo ""

echo -e "${YELLOW}Using compose directory: ${COMPOSE_DIR}${NC}"
echo -e "${YELLOW}Using service: ${SERVICE_NAME}${NC}"
echo -e "${YELLOW}Using source file: ${SOURCE_FILE}${NC}"
echo ""

if [ ! -f "${SOURCE_FILE}" ]; then
  echo -e "${RED}Error: Source file not found: ${SOURCE_FILE}${NC}"
  echo "If your file is in tests/, run:"
  echo "  SOURCE_FILE=../tests/populate_products.php ./deploy_to_docker_fpm.sh"
  exit 1
fi

# Validate service exists
if ! (cd "${COMPOSE_DIR}" && docker compose ps --services | grep -qx "${SERVICE_NAME}"); then
  echo -e "${RED}Error: Service '${SERVICE_NAME}' not found in docker compose.${NC}"
  echo "Available services:"
  (cd "${COMPOSE_DIR}" && docker compose ps --services) || true
  exit 1
fi

# Validate service is running
if ! (cd "${COMPOSE_DIR}" && docker compose ps --status running --services | grep -qx "${SERVICE_NAME}"); then
  echo -e "${RED}Error: Service '${SERVICE_NAME}' is not running.${NC}"
  echo "Start containers first:"
  echo "  cd ${COMPOSE_DIR} && docker compose up -d"
  exit 1
fi

echo -e "${YELLOW}Copying script to ${SERVICE_NAME}:${TARGET_FILE} ...${NC}"
(cd "${COMPOSE_DIR}" && docker compose cp "${SOURCE_FILE}" "${SERVICE_NAME}:${TARGET_FILE}")

echo -e "${YELLOW}Verifying deployment...${NC}"
(cd "${COMPOSE_DIR}" && docker compose exec -T "${SERVICE_NAME}" test -f "${TARGET_FILE}")

SIZE=$(cd "${COMPOSE_DIR}" && docker compose exec -T "${SERVICE_NAME}" sh -lc "wc -c < '${TARGET_FILE}'" | tr -d '[:space:]')

if [[ -n "${SIZE}" && "${SIZE}" =~ ^[0-9]+$ ]]; then
  SIZE_KB=$(awk "BEGIN {printf \"%.2f\", ${SIZE}/1024}")
  echo -e "${GREEN}✓ File verified in container: ${TARGET_FILE}${NC}"
  echo -e "${GREEN}  File size: ${SIZE_KB} KB${NC}"
else
  echo -e "${GREEN}✓ File verified in container: ${TARGET_FILE}${NC}"
fi

echo ""
echo -e "${GREEN}========================================${NC}"
echo -e "${GREEN}Deployment Complete!${NC}"
echo -e "${GREEN}========================================${NC}"
echo ""
echo -e "${YELLOW}Usage:${NC}"
echo "  cd ${COMPOSE_DIR}"
echo "  docker compose exec -T ${SERVICE_NAME} php ${TARGET_FILE} 100"
echo ""
