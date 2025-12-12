#!/bin/bash

# Test Coveo flow: deploy connector, update/delete products, process changelog
# Usage: ./test_coveo_flow.sh [mode] [--skip-deploy]
# Modes:
#   simple     - Update simple products only
#   configurable - Update configurable products only
#   mixed      - Update and disable products [DEFAULT]
#   fullsync   - Use full sync instead of changelog/delta
#   disable    - Disable products only and test deletion
#
# Flags:
#   --skip-deploy - Skip connector deployment (test with current code)

set -e

MODE="mixed"
SKIP_DEPLOY=0

# Parse arguments
for arg in "$@"; do
    case "$arg" in
        --skip-deploy)
            SKIP_DEPLOY=1
            ;;
        simple|configurable|mixed|fullsync|disable)
            MODE="$arg"
            ;;
        *)
            echo "Unknown argument: $arg"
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
        echo "   Updating simple products..."
        docker exec magento247-db-1 sh -c "mysql -h localhost -u root -pmagento magento << 'EOSQL'
UPDATE catalog_product_entity_decimal SET value = value + 5 
WHERE attribute_id = 77 
AND entity_id IN (
    SELECT entity_id FROM (
        SELECT entity_id FROM catalog_product_entity 
        WHERE type_id = 'simple' LIMIT 50
    ) AS subq
);
SELECT ROW_COUNT() as updated_rows;
EOSQL" 2>&1 | grep -v Warning
        ;;
    configurable)
        echo "   Updating configurable products..."
        docker exec magento247-db-1 sh -c "mysql -h localhost -u root -pmagento magento << 'EOSQL'
UPDATE catalog_product_entity_decimal SET value = value + 5 
WHERE attribute_id = 77 
AND entity_id IN (
    SELECT entity_id FROM (
        SELECT entity_id FROM catalog_product_entity 
        WHERE type_id = 'configurable' LIMIT 50
    ) AS subq
);
SELECT ROW_COUNT() as updated_rows;
EOSQL" 2>&1 | grep -v Warning
        ;;
    mixed)
        echo "   Updating 50 products..."
        docker exec magento247-db-1 sh -c "mysql -h localhost -u root -pmagento magento << 'EOSQL'
UPDATE catalog_product_entity_decimal SET value = value + 5 
WHERE attribute_id = 77 
AND entity_id IN (
    SELECT entity_id FROM (
        SELECT entity_id FROM catalog_product_entity 
        WHERE type_id IN ('simple', 'configurable') LIMIT 50
    ) AS subq
);
SELECT ROW_COUNT() as updated_rows;
EOSQL" 2>&1 | grep -v Warning
        
        echo "   Disabling 10 products..."
        docker exec magento247-db-1 sh -c "mysql -h localhost -u root -pmagento magento << 'EOSQL'
UPDATE catalog_product_entity_int SET value = 2 
WHERE attribute_id = 97 
AND entity_id IN (
    SELECT entity_id FROM (
        SELECT entity_id FROM catalog_product_entity 
        WHERE type_id IN ('simple', 'configurable') 
        LIMIT 10
    ) AS subq
);
SELECT ROW_COUNT() as disabled_rows;
EOSQL" 2>&1 | grep -v Warning
        ;;
    fullsync)
        # fullsync is just a flag, update mixed products
        echo "   Updating simple and configurable products..."
        docker exec magento247-db-1 sh -c "mysql -h localhost -u root -pmagento magento << 'EOSQL'
UPDATE catalog_product_entity_decimal SET value = value + 5 
WHERE attribute_id = 77 
AND entity_id IN (
    SELECT entity_id FROM (
        SELECT entity_id FROM catalog_product_entity 
        WHERE type_id IN ('simple', 'configurable') LIMIT 100
    ) AS subq
);
SELECT ROW_COUNT() as updated_rows;
EOSQL" 2>&1 | grep -v Warning
        ;;
    disable)
        echo "   Disabling 20 products (setting status=2)..."
        docker exec magento247-db-1 sh -c "mysql -h localhost -u root -pmagento magento << 'EOSQL'
UPDATE catalog_product_entity_int SET value = 2 
WHERE attribute_id = 97 
AND entity_id IN (
    SELECT entity_id FROM (
        SELECT entity_id FROM catalog_product_entity 
        WHERE type_id IN ('simple', 'configurable') 
        LIMIT 20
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
echo "  ./test_coveo_flow.sh              - Test updates and deletions (default)"
echo "  ./test_coveo_flow.sh simple       - Update simple products only"
echo "  ./test_coveo_flow.sh configurable - Update configurable products only"
echo "  ./test_coveo_flow.sh disable      - Disable products only"
echo "  ./test_coveo_flow.sh fullsync     - Use full sync instead of changelog/delta"
echo ""