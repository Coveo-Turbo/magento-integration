#!/bin/bash

# Coveo connector deploy/update helper for Magento Docker Compose FPM.
# Replicates the local update flow (copy connector source, clean generated/cache,
# run DI compile, flush cache) without relying on populate_products.php or zip.

set -euo pipefail

SCRIPT_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" && pwd )"
INTEGRATION_DIR="$( cd "${SCRIPT_DIR}/.." && pwd )"
COMPOSE_DIR="${COMPOSE_DIR:-/Users/acherney2/repos/ps_mitre10/mitre10}"
SERVICE_NAME="${SERVICE_NAME:-fpm}"
CONNECTOR_SOURCE="${CONNECTOR_SOURCE:-${INTEGRATION_DIR}/Coveo}"
TARGET_CODE_DIR="${TARGET_CODE_DIR:-${COMPOSE_DIR}/app/code/Coveo}"
RUN_SHARED_SYNC="${RUN_SHARED_SYNC:-1}"
SHARED_CODE_SOURCE="${SHARED_CODE_SOURCE:-${INTEGRATION_DIR}/shared/app/code}"
CUSTOMER="${CUSTOMER:-}"
RUN_CUSTOMER_SYNC="${RUN_CUSTOMER_SYNC:-1}"
CUSTOMER_CODE_SOURCE="${CUSTOMER_CODE_SOURCE:-${INTEGRATION_DIR}/customers/${CUSTOMER}/app/code}"
RUN_COMPILE="${RUN_COMPILE:-1}"
RUN_SETUP_UPGRADE="${RUN_SETUP_UPGRADE:-1}"
RUN_BACKUP="${RUN_BACKUP:-1}"
CLEAN_GENERATED="${CLEAN_GENERATED:-1}"
CACHE_ACTION="${CACHE_ACTION:-flush}"
FAST_DEV="${FAST_DEV:-0}"

if [ "${FAST_DEV}" = "1" ]; then
  RUN_BACKUP=0
  CLEAN_GENERATED=0
  RUN_SETUP_UPGRADE=0
  RUN_COMPILE=0
  CACHE_ACTION=clean
fi

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m'

echo -e "${BLUE}========================================${NC}"
echo -e "${BLUE}Coveo Connector Deploy to Docker (FPM)${NC}"
echo -e "${BLUE}========================================${NC}"
echo ""

echo -e "${YELLOW}Using compose directory: ${COMPOSE_DIR}${NC}"
echo -e "${YELLOW}Using service: ${SERVICE_NAME}${NC}"
echo -e "${YELLOW}Using connector source: ${CONNECTOR_SOURCE}${NC}"
echo -e "${YELLOW}Using target code dir: ${TARGET_CODE_DIR}${NC}"
echo -e "${YELLOW}Shared overlay enabled: ${RUN_SHARED_SYNC}${NC}"
echo -e "${YELLOW}Shared code source: ${SHARED_CODE_SOURCE}${NC}"
echo -e "${YELLOW}Customer overlay enabled: ${RUN_CUSTOMER_SYNC}${NC}"
echo -e "${YELLOW}Customer: ${CUSTOMER}${NC}"
echo -e "${YELLOW}Customer code source: ${CUSTOMER_CODE_SOURCE}${NC}"
echo -e "${YELLOW}Fast dev mode: ${FAST_DEV}${NC}"
echo ""

if [ ! -d "${COMPOSE_DIR}" ]; then
  echo -e "${RED}Error: COMPOSE_DIR not found: ${COMPOSE_DIR}${NC}"
  exit 1
fi

if [ ! -f "${COMPOSE_DIR}/docker-compose.yml" ]; then
  echo -e "${RED}Error: docker-compose.yml not found in ${COMPOSE_DIR}${NC}"
  exit 1
fi

if [ ! -d "${CONNECTOR_SOURCE}" ]; then
  echo -e "${RED}Error: Connector source directory not found: ${CONNECTOR_SOURCE}${NC}"
  exit 1
fi

if [ ! -f "${CONNECTOR_SOURCE}/CoveoConnector/etc/module.xml" ]; then
  echo -e "${RED}Error: Expected module.xml not found at ${CONNECTOR_SOURCE}/CoveoConnector/etc/module.xml${NC}"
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

echo -e "${BLUE}Step 1: Backing up existing connector...${NC}"
if [ "${RUN_BACKUP}" = "1" ] && [ -d "${TARGET_CODE_DIR}" ]; then
  BACKUP_DIR="${COMPOSE_DIR}/var/backups/Coveo.backup.$(date +%Y%m%d_%H%M%S)"
  mkdir -p "$(dirname "${BACKUP_DIR}")"
  cp -R "${TARGET_CODE_DIR}" "${BACKUP_DIR}"
  echo -e "${GREEN}✓ Backup created: ${BACKUP_DIR}${NC}"
elif [ "${RUN_BACKUP}" != "1" ]; then
  echo -e "${YELLOW}Step 1 skipped: RUN_BACKUP=${RUN_BACKUP}${NC}"
else
  echo -e "${YELLOW}No existing connector found, skipping backup${NC}"
fi

echo ""
echo -e "${BLUE}Step 2: Syncing connector source to Magento app/code...${NC}"
mkdir -p "${TARGET_CODE_DIR}"
rsync -av --delete "${CONNECTOR_SOURCE}/" "${TARGET_CODE_DIR}/"
echo -e "${GREEN}✓ Connector files synced${NC}"

if [ "${RUN_SHARED_SYNC}" = "1" ]; then
  echo ""
  echo -e "${BLUE}Step 2a: Syncing shared modules to Magento app/code...${NC}"
  if [ -d "${SHARED_CODE_SOURCE}" ]; then
    rsync -av --delete "${SHARED_CODE_SOURCE}/" "${COMPOSE_DIR}/app/code/"
    echo -e "${GREEN}✓ Shared modules synced from ${SHARED_CODE_SOURCE}${NC}"
  else
    echo -e "${YELLOW}No shared source found at ${SHARED_CODE_SOURCE}, skipping${NC}"
  fi
else
  echo -e "${YELLOW}Step 2a skipped: RUN_SHARED_SYNC=${RUN_SHARED_SYNC}${NC}"
fi

if [ "${RUN_CUSTOMER_SYNC}" = "1" ]; then
  echo ""
  echo -e "${BLUE}Step 2b: Syncing customer overlay modules to Magento app/code...${NC}"
  if [ -z "${CUSTOMER}" ]; then
    echo -e "${YELLOW}CUSTOMER is empty, skipping customer overlay sync${NC}"
  elif [ -d "${CUSTOMER_CODE_SOURCE}" ]; then
    rsync -av --delete "${CUSTOMER_CODE_SOURCE}/" "${COMPOSE_DIR}/app/code/"
    echo -e "${GREEN}✓ Customer overlay modules synced from ${CUSTOMER_CODE_SOURCE}${NC}"
  else
    echo -e "${YELLOW}No customer overlay source found at ${CUSTOMER_CODE_SOURCE}, skipping${NC}"
  fi
else
  echo -e "${YELLOW}Step 2b skipped: RUN_CUSTOMER_SYNC=${RUN_CUSTOMER_SYNC}${NC}"
fi

echo ""
echo -e "${BLUE}Step 3: Cleaning generated code and caches...${NC}"
if [ "${CLEAN_GENERATED}" = "1" ]; then
  (cd "${COMPOSE_DIR}" && docker compose exec -T "${SERVICE_NAME}" sh -lc "rm -rf /app/generated/code/* /app/generated/metadata/* /app/var/cache/* /app/var/page_cache/* /app/var/view_preprocessed/*")
  echo -e "${GREEN}✓ Generated code and cache cleaned${NC}"
else
  echo -e "${YELLOW}Step 3 skipped: CLEAN_GENERATED=${CLEAN_GENERATED}${NC}"
fi

if [ "${RUN_SETUP_UPGRADE}" = "1" ]; then
  echo ""
  echo -e "${BLUE}Step 4: Running setup:upgrade...${NC}"
  (cd "${COMPOSE_DIR}" && docker compose exec -T "${SERVICE_NAME}" php -d memory_limit=-1 /app/bin/magento setup:upgrade)
  echo -e "${GREEN}✓ setup:upgrade completed${NC}"
else
  echo -e "${YELLOW}Step 4 skipped: RUN_SETUP_UPGRADE=${RUN_SETUP_UPGRADE}${NC}"
fi

if [ "${RUN_COMPILE}" = "1" ]; then
  echo ""
  echo -e "${BLUE}Step 5: Running setup:di:compile...${NC}"
  (cd "${COMPOSE_DIR}" && docker compose exec -T "${SERVICE_NAME}" php -d memory_limit=-1 /app/bin/magento setup:di:compile)
  echo -e "${GREEN}✓ DI compile completed${NC}"
else
  echo -e "${YELLOW}Step 5 skipped: RUN_COMPILE=${RUN_COMPILE}${NC}"
fi

echo ""
echo -e "${BLUE}Step 6: Running cache:${CACHE_ACTION}...${NC}"
(cd "${COMPOSE_DIR}" && docker compose exec -T "${SERVICE_NAME}" php /app/bin/magento "cache:${CACHE_ACTION}")
echo -e "${GREEN}✓ Cache ${CACHE_ACTION} completed${NC}"

CONNECTOR_VERSION=$(sed -n "s/.*setup_version='\([^']*\)'.*/\1/p" "${CONNECTOR_SOURCE}/CoveoConnector/etc/module.xml" | head -1)

echo ""
echo -e "${GREEN}✓ Connector files deployed to: ${TARGET_CODE_DIR}${NC}"
if [ -n "${CONNECTOR_VERSION}" ]; then
  echo -e "${GREEN}✓ Connector source version: ${CONNECTOR_VERSION}${NC}"
fi

echo ""
echo -e "${GREEN}========================================${NC}"
echo -e "${GREEN}Deployment Complete!${NC}"
echo -e "${GREEN}========================================${NC}"
echo ""
echo -e "${YELLOW}Usage:${NC}"
echo "  # Default (expects ../Coveo as source):"
echo "  ./deploy_to_docker_fpm.sh"
echo ""
echo "  # Override source/compose path:"
echo "  CONNECTOR_SOURCE=/path/to/Coveo COMPOSE_DIR=/Users/acherney2/repos/ps_mitre10/mitre10 ./deploy_to_docker_fpm.sh"
echo ""
echo "  # Skip DI compile if needed:"
echo "  RUN_COMPILE=0 ./deploy_to_docker_fpm.sh"
echo ""
echo "  # Skip setup:upgrade if needed:"
echo "  RUN_SETUP_UPGRADE=0 ./deploy_to_docker_fpm.sh"
echo ""
echo "  # Fast dev update (few PHP changes, no version bump):"
echo "  FAST_DEV=1 ./deploy_to_docker_fpm.sh"
echo ""
echo "  # Deploy shared modules only (no customer overlay):"
echo "  RUN_CUSTOMER_SYNC=0 ./deploy_to_docker_fpm.sh"
echo ""
echo "  # Deploy with a different customer overlay:"
echo "  CUSTOMER=customerA ./deploy_to_docker_fpm.sh"
echo ""
echo "  # Disable shared overlays entirely:"
echo "  RUN_SHARED_SYNC=0 ./deploy_to_docker_fpm.sh"
echo ""
