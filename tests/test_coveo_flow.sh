#!/bin/bash

# Test Coveo flow: deploy connector, update/delete products, process changelog
# Usage: ./test_coveo_flow.sh [mode] [--deploy] [--limit N] [--disable-limit N]
# Modes:
#   simple     - Update simple products only
#   configurable - Update configurable products only
#   mixed      - Update and disable products [DEFAULT]
#   fullsync   - Use full sync instead of changelog/delta
#   disable    - Disable products only and test deletion
#
# Flags:
#   --deploy           - Deploy connector (default: skip deployment)
#   --limit N          - Number of products to update (default: 50)
#   --disable-limit N  - Number of products to disable (default: 20)

set -e

MODE="mixed"
SKIP_DEPLOY=1
UPDATE_LIMIT=50
DISABLE_LIMIT=20

# Parse arguments
while [[ $# -gt 0 ]]; do
    case "$1" in
        --deploy)
            SKIP_DEPLOY=0
            shift
            ;;
        --limit)
            UPDATE_LIMIT="$2"
            shift 2
            ;;
        --disable-limit)
            DISABLE_LIMIT="$2"
            shift 2
            ;;
        simple|configurable|mixed|fullsync|disable)
            MODE="$1"
            shift
            ;;
        *)
            echo "Unknown argument: $1"
            exit 1
            ;;
    esac
done 

# Colors for output
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m'

echo -e "${BLUE}=========================================${NC}"
echo -e "${BLUE}Coveo Connector Test Flow (Mode: ${MODE})${NC}"
echo -e "${BLUE}Modes: simple|configurable|mixed|fullsync|disable${NC}"
echo -e "${BLUE}=========================================${NC}"

if [ $SKIP_DEPLOY -eq 0 ]; then
    echo ""
    echo -e "${YELLOW}1. Deploying connector...${NC}"
    ./update_connector.sh
    echo -e "${GREEN}✓ Connector deployed${NC}"
else
    echo ""
    echo -e "${YELLOW}1. Skipping connector deployment${NC}"
fi

echo ""
if [ "$MODE" = "disable" ]; then
    echo -e "${YELLOW}2. Disabling products (attribute_id=97, status=2)...${NC}"
elif [ "$MODE" = "mixed" ]; then
    echo -e "${YELLOW}2. Updating and disabling products...${NC}"
else
    echo -e "${YELLOW}2. Updating products (attribute_id=77, value += 5)...${NC}"
fi

case "$MODE" in
    simple)
        echo "   Updating ${UPDATE_LIMIT} simple products..."
        docker exec magento247-db-1 sh -c "mysql -h localhost -u root -pmagento magento << 'EOSQL'
UPDATE catalog_product_entity_decimal SET value = value + 5 
WHERE attribute_id = 77 
AND entity_id IN (
    SELECT entity_id FROM (
        SELECT entity_id FROM catalog_product_entity 
        WHERE type_id = 'simple' LIMIT ${UPDATE_LIMIT}
    ) AS subq
);
SELECT ROW_COUNT() as updated_rows;
EOSQL" 2>&1 | grep -v Warning
        ;;
    configurable)
        echo "   Updating ${UPDATE_LIMIT} configurable products..."
        docker exec magento247-db-1 sh -c "mysql -h localhost -u root -pmagento magento << 'EOSQL'
UPDATE catalog_product_entity_decimal SET value = value + 5 
WHERE attribute_id = 77 
AND entity_id IN (
    SELECT entity_id FROM (
        SELECT entity_id FROM catalog_product_entity 
        WHERE type_id = 'configurable' LIMIT ${UPDATE_LIMIT}
    ) AS subq
);
SELECT ROW_COUNT() as updated_rows;
EOSQL" 2>&1 | grep -v Warning
        ;;
    mixed)
        echo "   Updating ${UPDATE_LIMIT} enabled products..."
        # Get the IDs of products to update
        UPDATED_IDS=$(docker exec magento247-db-1 mysql -h localhost -u root -pmagento magento -N -e "
        SELECT GROUP_CONCAT(entity_id) FROM (
            SELECT cpe.entity_id FROM catalog_product_entity cpe
            LEFT JOIN catalog_product_entity_int cpei ON cpe.entity_id = cpei.entity_id AND cpei.attribute_id = 96
            WHERE cpe.type_id IN ('simple', 'configurable') 
            AND (cpei.value IS NULL OR cpei.value = 1)
            LIMIT ${UPDATE_LIMIT}
        ) AS subq;" 2>&1 | grep -v Warning | tail -1)
        
        docker exec magento247-db-1 sh -c "mysql -h localhost -u root -pmagento magento << 'EOSQL'
UPDATE catalog_product_entity_decimal SET value = value + 5 
WHERE attribute_id = 77 
AND entity_id IN (${UPDATED_IDS});
SELECT ROW_COUNT() as updated_rows;
EOSQL" 2>&1 | grep -v Warning
        
        echo "   Disabling ${DISABLE_LIMIT} different enabled products..."
        docker exec magento247-db-1 sh -c "mysql -h localhost -u root -pmagento magento << 'EOSQL'
UPDATE catalog_product_entity_int SET value = 2 
WHERE attribute_id = 97 
AND entity_id IN (
    SELECT entity_id FROM (
        SELECT cpe.entity_id FROM catalog_product_entity cpe
        LEFT JOIN catalog_product_entity_int status_attr ON cpe.entity_id = status_attr.entity_id AND status_attr.attribute_id = 97
        LEFT JOIN catalog_product_entity_int enable_attr ON cpe.entity_id = enable_attr.entity_id AND enable_attr.attribute_id = 96
        WHERE cpe.type_id IN ('simple', 'configurable') 
        AND (enable_attr.value IS NULL OR enable_attr.value = 1)
        AND (status_attr.value IS NULL OR status_attr.value != 2)
        AND cpe.entity_id NOT IN (${UPDATED_IDS})
        LIMIT ${DISABLE_LIMIT}
    ) AS subq
);
SELECT ROW_COUNT() as disabled_rows;
EOSQL" 2>&1 | grep -v Warning
        ;;
    fullsync)
        # fullsync is just a flag, update mixed products
        echo "   Updating ${UPDATE_LIMIT} simple and configurable products..."
        docker exec magento247-db-1 sh -c "mysql -h localhost -u root -pmagento magento << 'EOSQL'
UPDATE catalog_product_entity_decimal SET value = value + 5 
WHERE attribute_id = 77 
AND entity_id IN (
    SELECT entity_id FROM (
        SELECT entity_id FROM catalog_product_entity 
        WHERE type_id IN ('simple', 'configurable') LIMIT ${UPDATE_LIMIT}
    ) AS subq
);
SELECT ROW_COUNT() as updated_rows;
EOSQL" 2>&1 | grep -v Warning
        ;;
    disable)
        echo "   Disabling ${DISABLE_LIMIT} enabled products (setting status=2)..."
        docker exec magento247-db-1 sh -c "mysql -h localhost -u root -pmagento magento << 'EOSQL'
UPDATE catalog_product_entity_int SET value = 2 
WHERE attribute_id = 97 
AND entity_id IN (
    SELECT entity_id FROM (
        SELECT cpe.entity_id FROM catalog_product_entity cpe
        LEFT JOIN catalog_product_entity_int status_attr ON cpe.entity_id = status_attr.entity_id AND status_attr.attribute_id = 97
        LEFT JOIN catalog_product_entity_int enable_attr ON cpe.entity_id = enable_attr.entity_id AND enable_attr.attribute_id = 96
        WHERE cpe.type_id IN ('simple', 'configurable') 
        AND (enable_attr.value IS NULL OR enable_attr.value = 1)
        AND (status_attr.value IS NULL OR status_attr.value != 2)
        LIMIT ${DISABLE_LIMIT}
    ) AS subq
);
SELECT ROW_COUNT() as disabled_rows;
EOSQL" 2>&1 | grep -v Warning
        ;;
    *)
        echo -e "${RED}Invalid mode: $MODE${NC}"
        echo "Valid modes: simple, configurable, mixed, fullsync, disable"
        exit 1
        ;;
esac

echo -e "${GREEN}✓ Products updated${NC}"

# Check sync mode
if [ "$MODE" = "fullsync" ]; then
    echo ""
    echo -e "${YELLOW}3. Running full sync...${NC}"
    docker exec magento247-phpfpm-1 bin/magento coveo:sync:full
else
    echo ""
    echo -e "${YELLOW}3. Processing changelog...${NC}"
    docker exec magento247-phpfpm-1 bin/magento coveo:sync:changelog
    
    echo ""
    echo -e "${YELLOW}4. Running delta sync...${NC}"
    docker exec magento247-phpfpm-1 bin/magento coveo:sync:delta
fi
echo ""
echo -e "${YELLOW}5. Checking sync table...${NC}"
docker exec magento247-db-1 sh -c "mysql -h localhost -u root -pmagento magento -e \"SELECT COUNT(*) as remaining_rows FROM coveo_record_sync;\"" 2>&1 | grep -v Warning

echo ""
echo -e "${YELLOW}6. Checking product counts...${NC}"
docker exec magento247-db-1 sh -c "mysql -h localhost -u root -pmagento magento -e \"SELECT COUNT(*) as product_count, type_id FROM catalog_product_entity GROUP BY type_id;\"" 2>&1 | grep -v Warning

echo ""
echo -e "${BLUE}=========================================${NC}"
echo -e "${GREEN}✓ Test flow completed successfully!${NC}"
echo -e "${BLUE}=========================================${NC}"

echo ""
echo -e "${YELLOW}Usage examples:${NC}"
echo "  ./test_coveo_flow.sh              - Test updates and deletions (default, no deploy)"
echo "  ./test_coveo_flow.sh simple       - Update simple products only"
echo "  ./test_coveo_flow.sh configurable - Update configurable products only"
echo "  ./test_coveo_flow.sh disable      - Disable products only"
echo "  ./test_coveo_flow.sh fullsync     - Use full sync instead of changelog/delta"
echo ""
echo -e "${YELLOW}Advanced options:${NC}"
echo "  --deploy           - Deploy connector before testing"
echo "  --limit N          - Set update limit for products (default: 50)"
echo "  --disable-limit N  - Set disable limit for products (default: 20)"
echo ""
echo -e "${YELLOW}Examples with limits:${NC}"
echo "  ./test_coveo_flow.sh simple --limit 100                    - Update 100 simple products"
echo "  ./test_coveo_flow.sh mixed --limit 75 --disable-limit 15   - Update 75 and disable 15"
echo "  ./test_coveo_flow.sh disable --disable-limit 50            - Disable 50 products"
echo "  ./test_coveo_flow.sh simple --deploy                       - Deploy and update simple products"
echo ""