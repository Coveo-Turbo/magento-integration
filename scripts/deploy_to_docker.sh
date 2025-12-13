#!/bin/bash

# Deploy populate_products.php to Magento Docker Container
# This script copies the PHP script to the Magento container and makes it ready to use

set -e

SCRIPT_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" && pwd )"
MAGENTO_ROOT="${MAGENTO_ROOT:-/var/www/html}"

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

echo -e "${BLUE}========================================${NC}"
echo -e "${BLUE}Deploy to Magento Docker${NC}"
echo -e "${BLUE}========================================${NC}"
echo ""

# Detect Docker container
echo -e "${YELLOW}Detecting Docker container...${NC}"

# Try common Magento Docker container names
CONTAINER_NAMES=("magento" "magento_web" "magento2" "magento-web" "web" "php" "app")
CONTAINER=""

for name in "${CONTAINER_NAMES[@]}"; do
    if docker ps --format '{{.Names}}' | grep -q "^${name}$"; then
        CONTAINER=$name
        break
    fi
done

# If not found, try to find any container with phpfpm or php in the name
if [ -z "$CONTAINER" ]; then
    CONTAINER=$(docker ps --format '{{.Names}}' | grep -i "phpfpm" | head -n 1)
fi

# If still not found, try to find any container with php image
if [ -z "$CONTAINER" ]; then
    CONTAINER=$(docker ps --format '{{.Names}}' | grep -i "php" | grep -v "phpmyadmin" | head -n 1)
fi

# Allow manual container specification
if [ -n "$CONTAINER_NAME" ]; then
    CONTAINER=$CONTAINER_NAME
fi

if [ -z "$CONTAINER" ]; then
    echo -e "${RED}Error: Could not find Magento Docker container.${NC}"
    echo "Please set CONTAINER_NAME environment variable:"
    echo "  export CONTAINER_NAME=your_container_name"
    echo "  $0"
    echo ""
    echo "Available containers:"
    docker ps --format 'table {{.Names}}\t{{.Image}}'
    exit 1
fi

echo -e "${GREEN}Found container: ${CONTAINER}${NC}"
echo ""

# Check if populate_products.php exists
if [ ! -f "${SCRIPT_DIR}/populate_products.php" ]; then
    echo -e "${RED}Error: populate_products.php not found in ${SCRIPT_DIR}${NC}"
    exit 1
fi

# Copy the script
echo -e "${YELLOW}Copying populate_products.php to container...${NC}"
docker cp "${SCRIPT_DIR}/populate_products.php" "${CONTAINER}:${MAGENTO_ROOT}/populate_products.php"

if [ $? -eq 0 ]; then
    echo -e "${GREEN}✓ Successfully copied populate_products.php${NC}"
else
    echo -e "${RED}✗ Failed to copy populate_products.php${NC}"
    exit 1
fi

# Verify the file exists in the container
echo ""
echo -e "${YELLOW}Verifying deployment...${NC}"
docker exec "${CONTAINER}" test -f "${MAGENTO_ROOT}/populate_products.php"

if [ $? -eq 0 ]; then
    echo -e "${GREEN}✓ File verified in container at ${MAGENTO_ROOT}/populate_products.php${NC}"
    
    # Get file size
    SIZE=$(docker exec "${CONTAINER}" stat -c%s "${MAGENTO_ROOT}/populate_products.php" 2>/dev/null || \
           docker exec "${CONTAINER}" stat -f%z "${MAGENTO_ROOT}/populate_products.php" 2>/dev/null)
    
    if [ -n "$SIZE" ]; then
        SIZE_KB=$(echo "scale=2; $SIZE / 1024" | bc)
        echo -e "${GREEN}  File size: ${SIZE_KB} KB${NC}"
    fi
else
    echo -e "${RED}✗ File not found in container${NC}"
    exit 1
fi

echo ""
echo -e "${GREEN}========================================${NC}"
echo -e "${GREEN}Deployment Complete!${NC}"
echo -e "${GREEN}========================================${NC}"
echo ""
echo -e "${YELLOW}Usage:${NC}"
echo "  # From host machine:"
echo "  docker exec ${CONTAINER} php ${MAGENTO_ROOT}/populate_products.php 100"
echo ""
echo "  # Or use the helper script:"
echo "  ./populate_products.sh 100"
echo ""
echo "  # Or run interactively inside container:"
echo "  docker exec -it ${CONTAINER} bash"
echo "  php ${MAGENTO_ROOT}/populate_products.php 100"
echo ""
