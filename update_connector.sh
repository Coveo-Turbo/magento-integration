#!/bin/bash

# Coveo Connector Update Script
# This script updates the Coveo connector in your Magento Docker container

set -e

SCRIPT_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" && pwd )"
CONNECTOR_SOURCE="${SCRIPT_DIR}/Coveo"

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

echo -e "${BLUE}========================================${NC}"
echo -e "${BLUE}Coveo Connector Update Script${NC}"
echo -e "${BLUE}========================================${NC}"
echo ""

# Check if Coveo directory exists
if [ ! -d "${CONNECTOR_SOURCE}" ]; then
    echo -e "${RED}Error: Coveo connector source directory not found at ${CONNECTOR_SOURCE}${NC}"
    exit 1
fi

# Detect Magento Docker setup
echo -e "${YELLOW}Detecting Magento Docker setup...${NC}"

# Try to find the Magento source directory
MAGENTO_SRC=""
POSSIBLE_PATHS=(
    "/Users/${USER}/Sites/magento247/src"
    "/Users/${USER}/Sites/magento/src"
    "${HOME}/Sites/magento247/src"
    "${HOME}/Sites/magento/src"
)

for path in "${POSSIBLE_PATHS[@]}"; do
    if [ -d "$path" ]; then
        MAGENTO_SRC="$path"
        break
    fi
done

# If not found, prompt user
if [ -z "$MAGENTO_SRC" ]; then
    echo -e "${YELLOW}Could not auto-detect Magento source directory.${NC}"
    read -p "Enter path to Magento source directory (e.g., /Users/username/Sites/magento247/src): " MAGENTO_SRC
    
    if [ ! -d "$MAGENTO_SRC" ]; then
        echo -e "${RED}Error: Directory does not exist: ${MAGENTO_SRC}${NC}"
        exit 1
    fi
fi

MAGENTO_CODE_DIR="${MAGENTO_SRC}/app/code"

if [ ! -d "$MAGENTO_CODE_DIR" ]; then
    echo -e "${RED}Error: app/code directory not found at ${MAGENTO_CODE_DIR}${NC}"
    exit 1
fi

echo -e "${GREEN}Found Magento source: ${MAGENTO_SRC}${NC}"

# Detect PHP-FPM container
echo -e "${YELLOW}Detecting PHP-FPM container...${NC}"

CONTAINER=""
POSSIBLE_CONTAINERS=(
    "magento247-phpfpm-1"
    "magento-phpfpm-1"
    "magento_phpfpm"
    "phpfpm"
)

for name in "${POSSIBLE_CONTAINERS[@]}"; do
    if docker ps --format '{{.Names}}' | grep -q "^${name}$"; then
        CONTAINER=$name
        break
    fi
done

# If not found, try to find any container with phpfpm in the name
if [ -z "$CONTAINER" ]; then
    CONTAINER=$(docker ps --format '{{.Names}}' | grep -i "phpfpm" | head -n 1)
fi

if [ -z "$CONTAINER" ]; then
    echo -e "${RED}Error: Could not find PHP-FPM Docker container.${NC}"
    echo ""
    echo "Available containers:"
    docker ps --format 'table {{.Names}}\t{{.Image}}'
    echo ""
    read -p "Enter container name: " CONTAINER
    
    if ! docker ps --format '{{.Names}}' | grep -q "^${CONTAINER}$"; then
        echo -e "${RED}Error: Container '${CONTAINER}' not found or not running${NC}"
        exit 1
    fi
fi

echo -e "${GREEN}Found container: ${CONTAINER}${NC}"
echo ""

# Confirm before proceeding
echo -e "${YELLOW}Ready to update Coveo connector:${NC}"
echo "  Source: ${CONNECTOR_SOURCE}"
echo "  Destination: ${MAGENTO_CODE_DIR}/Coveo"
echo "  Container: ${CONTAINER}"
echo ""
# Automatically continue without prompting
# read -p "Continue? (y/n): " confirm

# if [ "$confirm" != "y" ] && [ "$confirm" != "Y" ]; then
#     echo -e "${YELLOW}Update cancelled${NC}"
#     exit 0
# fi

# Backup existing connector
echo ""
echo -e "${BLUE}Step 1: Backing up existing connector...${NC}"
if [ -d "${MAGENTO_CODE_DIR}/Coveo" ]; then
    BACKUP_DIR="${MAGENTO_SRC}/var/backups/Coveo.backup.$(date +%Y%m%d_%H%M%S)"
    mkdir -p "$(dirname "${BACKUP_DIR}")"
    echo -e "${YELLOW}Creating backup: ${BACKUP_DIR}${NC}"
    cp -r "${MAGENTO_CODE_DIR}/Coveo" "${BACKUP_DIR}"
    echo -e "${GREEN}✓ Backup created${NC}"
else
    echo -e "${YELLOW}No existing connector found, skipping backup${NC}"
fi

# Copy updated files
echo ""
echo -e "${BLUE}Step 2: Copying updated files...${NC}"
rsync -av --delete "${CONNECTOR_SOURCE}/" "${MAGENTO_CODE_DIR}/Coveo/"

if [ $? -eq 0 ]; then
    echo -e "${GREEN}✓ Files copied successfully${NC}"
else
    echo -e "${RED}✗ Failed to copy files${NC}"
    exit 1
fi

# Clean generated code
echo ""
echo -e "${BLUE}Step 3: Cleaning generated code and cache...${NC}"
# Use find with -delete to handle non-empty directories, and ignore errors
docker exec "$CONTAINER" bash -c "find /var/www/html/generated/code -type f -delete 2>/dev/null; rm -rf /var/www/html/generated/code/* 2>/dev/null; rm -rf /var/www/html/generated/metadata /var/www/html/var/cache /var/www/html/var/page_cache /var/www/html/var/view_preprocessed 2>/dev/null" || true
echo -e "${GREEN}✓ Generated code and cache cleaned${NC}"

# Skip setup:upgrade due to Commerce Cloud schema incompatibility
# The imported database has Commerce staging tables (row_id, created_in, updated_in)
# that conflict with Open Source schema expectations
echo ""
echo -e "${BLUE}Step 4: Skipping setup:upgrade (Commerce Cloud schema incompatibility)...${NC}"
echo -e "${YELLOW}Note: setup:upgrade is skipped because the database was imported from Commerce Cloud${NC}"
echo -e "${YELLOW}      and has staging tables that are incompatible with Open Source schema.${NC}"

# Run DI compile
echo ""
echo -e "${BLUE}Step 5: Compiling dependency injection...${NC}"
docker exec "$CONTAINER" bin/magento setup:di:compile

if [ $? -ne 0 ]; then
    echo -e "${RED}✗ DI compilation failed${NC}"
    exit 1
fi

echo -e "${GREEN}✓ DI compilation completed${NC}"

# Flush cache
echo ""
echo -e "${BLUE}Step 6: Flushing cache...${NC}"
docker exec "$CONTAINER" bin/magento cache:flush

if [ $? -ne 0 ]; then
    echo -e "${RED}✗ Cache flush failed${NC}"
    exit 1
fi

echo -e "${GREEN}✓ Cache flushed${NC}"

# Summary
echo ""
echo -e "${GREEN}========================================${NC}"
echo -e "${GREEN}Update Complete!${NC}"
echo -e "${GREEN}========================================${NC}"
echo ""
echo -e "${GREEN}Coveo connector has been successfully updated${NC}"
echo ""
echo -e "${YELLOW}Next steps:${NC}"
echo "1. Check Magento admin for Coveo configuration"
echo "2. Test connector functionality"
echo "3. Monitor logs: tail -f ${MAGENTO_SRC}/var/log/CoveoConnectorLog.log"
echo ""

if [ -d "${BACKUP_DIR}" ]; then
    echo -e "${BLUE}Backup location: ${BACKUP_DIR}${NC}"
    echo -e "${YELLOW}To restore from backup if needed:${NC}"
    echo "  rm -rf ${MAGENTO_CODE_DIR}/Coveo"
    echo "  mv ${BACKUP_DIR} ${MAGENTO_CODE_DIR}/Coveo"
    echo ""
fi
