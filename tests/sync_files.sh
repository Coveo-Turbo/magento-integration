#!/bin/bash

# Quick File Sync Script
# Syncs Coveo connector files to Docker container WITHOUT compilation
# Use this for fast test iterations during development

set -euo pipefail

SCRIPT_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" && pwd )"
PARENT_DIR="$( cd "${SCRIPT_DIR}/.." && pwd )"
CONNECTOR_SOURCE="${PARENT_DIR}/Coveo"

# Colors
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
RED='\033[0;31m'
NC='\033[0m'

# Find Magento source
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

if [ -z "$MAGENTO_SRC" ]; then
    echo -e "${RED}Error: Could not find Magento source directory${NC}"
    exit 1
fi

MAGENTO_CODE_DIR="${MAGENTO_SRC}/app/code"

# Verify source exists
if [ ! -d "${CONNECTOR_SOURCE}" ]; then
    echo -e "${RED}Error: Connector source not found at ${CONNECTOR_SOURCE}${NC}"
    exit 1
fi

# Quick sync with rsync
echo -e "${YELLOW}Syncing files...${NC}"
rsync -a --delete "${CONNECTOR_SOURCE}/" "${MAGENTO_CODE_DIR}/Coveo/"
RSYNC_EXIT=$?

if [ $RSYNC_EXIT -eq 0 ]; then
    echo -e "${GREEN}✓ Files synced to ${MAGENTO_CODE_DIR}/Coveo/${NC}"
else
    echo -e "${RED}✗ Sync failed (exit code: ${RSYNC_EXIT})${NC}"
    exit 1
fi
