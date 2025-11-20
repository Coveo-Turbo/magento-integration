#!/bin/bash

# Magento Product Population Helper Script
# This script helps you populate products in stages for Coveo testing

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
echo -e "${BLUE}Magento Product Population Helper${NC}"
echo -e "${BLUE}========================================${NC}"
echo ""

# Check if we're inside Docker or need to use docker exec
if [ -f /.dockerenv ]; then
    # We're inside Docker
    EXEC_CMD=""
    PHP_SCRIPT="${MAGENTO_ROOT}/populate_products.php"
else
    # We're outside Docker - need to determine container name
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
    
    if [ -z "$CONTAINER" ]; then
        echo -e "${RED}Error: Could not find Magento Docker container.${NC}"
        echo "Please run this script from inside the Docker container or set CONTAINER_NAME environment variable:"
        echo "  export CONTAINER_NAME=your_container_name"
        echo "  ./populate_products.sh"
        echo ""
        echo "Available containers:"
        docker ps --format 'table {{.Names}}\t{{.Image}}'
        exit 1
    fi
    
    echo -e "${GREEN}Found container: ${CONTAINER}${NC}"
    EXEC_CMD="docker exec -it ${CONTAINER}"
    PHP_SCRIPT="${MAGENTO_ROOT}/populate_products.php"
fi

# Copy the PHP script to Magento root if needed
if [ ! -f "${MAGENTO_ROOT}/populate_products.php" ]; then
    if [ -f "${SCRIPT_DIR}/populate_products.php" ]; then
        if [ -n "$EXEC_CMD" ]; then
            echo -e "${YELLOW}Copying populate_products.php to container...${NC}"
            docker cp "${SCRIPT_DIR}/populate_products.php" "${CONTAINER}:${MAGENTO_ROOT}/"
        else
            cp "${SCRIPT_DIR}/populate_products.php" "${MAGENTO_ROOT}/"
        fi
    else
        echo -e "${RED}Error: populate_products.php not found${NC}"
        exit 1
    fi
fi

# Function to run product population
populate_to_count() {
    local target=$1
    echo ""
    echo -e "${BLUE}========================================${NC}"
    echo -e "${BLUE}Populating to ${target} total products${NC}"
    echo -e "${BLUE}========================================${NC}"
    
    if [ -n "$EXEC_CMD" ]; then
        $EXEC_CMD php "${PHP_SCRIPT}" $target
    else
        php "${PHP_SCRIPT}" $target
    fi
    
    if [ $? -eq 0 ]; then
        echo -e "${GREEN}✓ Successfully populated to ${target} products${NC}"
        
        # Reindex if bin/magento is available
        echo ""
        echo -e "${YELLOW}Reindexing catalog...${NC}"
        if [ -n "$EXEC_CMD" ]; then
            $EXEC_CMD php "${MAGENTO_ROOT}/bin/magento" indexer:reindex catalog_product_attribute catalog_product_price inventory cataloginventory_stock || true
        else
            php "${MAGENTO_ROOT}/bin/magento" indexer:reindex catalog_product_attribute catalog_product_price inventory cataloginventory_stock || true
        fi
        
        echo -e "${YELLOW}Flushing cache...${NC}"
        if [ -n "$EXEC_CMD" ]; then
            $EXEC_CMD php "${MAGENTO_ROOT}/bin/magento" cache:flush || true
        else
            php "${MAGENTO_ROOT}/bin/magento" cache:flush || true
        fi
        
        return 0
    else
        echo -e "${RED}✗ Failed to populate to ${target} products${NC}"
        return 1
    fi
}

# Main menu
if [ $# -eq 0 ]; then
    echo "Choose an option:"
    echo "  1) Populate to 100 products"
    echo "  2) Populate to 1,000 products"
    echo "  3) Populate to 10,000 products"
    echo "  4) Populate to 100,000 products"
    echo "  5) Custom count"
    echo "  6) Run all stages (100 → 1000 → 10000 → 100000)"
    echo ""
    read -p "Enter choice [1-6]: " choice
    
    case $choice in
        1)
            populate_to_count 100
            ;;
        2)
            populate_to_count 1000
            ;;
        3)
            populate_to_count 10000
            ;;
        4)
            populate_to_count 100000
            ;;
        5)
            read -p "Enter target product count: " custom_count
            populate_to_count $custom_count
            ;;
        6)
            echo -e "${YELLOW}Running all stages...${NC}"
            populate_to_count 100 && \
            populate_to_count 1000 && \
            populate_to_count 10000 && \
            populate_to_count 100000
            ;;
        *)
            echo -e "${RED}Invalid choice${NC}"
            exit 1
            ;;
    esac
else
    # Direct count provided as argument
    populate_to_count $1
fi

echo ""
echo -e "${GREEN}========================================${NC}"
echo -e "${GREEN}Complete!${NC}"
echo -e "${GREEN}========================================${NC}"
echo ""
echo -e "${YELLOW}Next steps:${NC}"
echo "1. Test Coveo sync with current product count"
echo "2. Monitor sync performance in: var/log/CoveoConnectorLog.log"
echo "3. Check Coveo admin panel for indexed products"
echo ""
