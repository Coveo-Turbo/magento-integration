#!/bin/bash

# Test Coveo flow: deploy connector, update/delete products, process changelog
# Usage: ./test_coveo_flow.sh [mode] [--deploy] [--limit N] [--disable-limit N] [--enable-limit N]
# Modes:
#   simple     - Update simple products only
#   configurable - Update configurable products only
#   mixed      - Update, disable, and enable products [DEFAULT]
#   fullsync   - Use full sync instead of changelog/delta
#   disable    - Disable products only and test deletion
#   enable     - Enable disabled products only (set status=1 where status=2)
#
# Flags:
#   --deploy           - Deploy connector (default: skip deployment)
#   --limit N          - Number of products to update (default: 50)
#   --disable-limit N  - Number of products to disable (default: 20)
#   --enable-limit N   - Number of products to enable (default: 20)

set -euo pipefail

MODE="mixed"
SKIP_DEPLOY=1
UPDATE_LIMIT=50
DISABLE_LIMIT=20
ENABLE_LIMIT=20

DB_CONTAINER="magento247-db-1"
PHP_CONTAINER="magento247-phpfpm-1"
DB_HOST="localhost"
DB_USER="root"
DB_PASS="magento"
DB_NAME="magento"

# Magento EAV attribute codes (resolved directly in SQL queries)
PRICE_ATTRIBUTE_CODE="price"
STATUS_ATTRIBUTE_CODE="status"

PRODUCT_ENTITY_TYPE_CODE="catalog_product"

# Resolved at runtime
LINK_FIELD=""
PRODUCT_ENTITY_TYPE_ID=""
PRICE_ATTRIBUTE_ID=""
STATUS_ATTRIBUTE_ID=""

mysql_exec() {
    # Reads SQL from stdin.
    # Using sed (not grep) avoids pipefail issues when output is empty.
    docker exec -i "${DB_CONTAINER}" mysql -h "${DB_HOST}" -u "${DB_USER}" -p"${DB_PASS}" "${DB_NAME}" 2>&1 | sed '/Warning/d'
}

mysql_query() {
    # Runs a single query and prints raw output.
    docker exec "${DB_CONTAINER}" mysql -h "${DB_HOST}" -u "${DB_USER}" -p"${DB_PASS}" "${DB_NAME}" -N -B -e "$1" 2>&1 | sed '/Warning/d'
}

# Colors for output
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
RED='\033[0;31m'
NC='\033[0m'

# Detect link field used for product EAV joins.
# Magento 2.4+ typically uses row_id; some local migrations backfill entity_id too.
if mysql_query "SHOW COLUMNS FROM catalog_product_entity_int LIKE 'row_id';" | grep -q "^row_id"; then
    LINK_FIELD="row_id"
else
    LINK_FIELD="entity_id"
fi

PRODUCT_ENTITY_TYPE_ID=$(mysql_query "SELECT entity_type_id FROM eav_entity_type WHERE entity_type_code='${PRODUCT_ENTITY_TYPE_CODE}' LIMIT 1;" | tail -1)
STATUS_ATTRIBUTE_ID=$(mysql_query "SELECT attribute_id FROM eav_attribute WHERE entity_type_id=${PRODUCT_ENTITY_TYPE_ID} AND attribute_code='${STATUS_ATTRIBUTE_CODE}' LIMIT 1;" | tail -1)
PRICE_ATTRIBUTE_ID=$(mysql_query "SELECT attribute_id FROM eav_attribute WHERE entity_type_id=${PRODUCT_ENTITY_TYPE_ID} AND attribute_code='${PRICE_ATTRIBUTE_CODE}' LIMIT 1;" | tail -1)

echo "Detected link field: ${LINK_FIELD}"
echo "Resolved ${PRODUCT_ENTITY_TYPE_CODE}.${STATUS_ATTRIBUTE_CODE} attribute_id: ${STATUS_ATTRIBUTE_ID}"
echo "Resolved ${PRODUCT_ENTITY_TYPE_CODE}.${PRICE_ATTRIBUTE_CODE} attribute_id: ${PRICE_ATTRIBUTE_ID}"

if [ -z "${STATUS_ATTRIBUTE_ID}" ] || [ "${STATUS_ATTRIBUTE_ID}" = "NULL" ]; then
    echo -e "${RED}Could not resolve status attribute_id for ${PRODUCT_ENTITY_TYPE_CODE}.${NC}" >&2
    exit 1
fi

if [ -z "${PRICE_ATTRIBUTE_ID}" ] || [ "${PRICE_ATTRIBUTE_ID}" = "NULL" ]; then
    echo -e "${RED}Could not resolve price attribute_id for ${PRODUCT_ENTITY_TYPE_CODE}.${NC}" >&2
    exit 1
fi

require_number() {
    local flag_name="$1"
    local value="$2"
    if ! [[ "${value}" =~ ^[0-9]+$ ]]; then
        echo "${flag_name} must be a non-negative integer (got: ${value})" >&2
        exit 1
    fi
}

show_usage() {
    echo ""
    echo -e "${YELLOW}Usage examples:${NC}"
    echo "  ./test_coveo_flow.sh              - Test updates, disables, and enables (mixed mode, default, no deploy)"
    echo "  ./test_coveo_flow.sh mixed        - Update, disable, and enable products"
    echo "  ./test_coveo_flow.sh simple       - Update simple products only"
    echo "  ./test_coveo_flow.sh configurable - Update configurable products only"
    echo "  ./test_coveo_flow.sh disable      - Disable products only"
    echo "  ./test_coveo_flow.sh enable       - Enable disabled products only"
    echo "  ./test_coveo_flow.sh fullsync     - Use full sync instead of changelog/delta"
    echo ""
    echo -e "${YELLOW}Advanced options:${NC}"
    echo "  --deploy           - Deploy connector before testing"
    echo "  --limit N          - Set update limit for products (default: 50)"
    echo "  --disable-limit N  - Set disable limit for products (default: 20)"
    echo "  --enable-limit N   - Set enable limit for products (default: 20)"
    echo ""
    echo -e "${YELLOW}Examples with limits:${NC}"
    echo "  ./test_coveo_flow.sh simple --limit 100                         - Update 100 simple products"
    echo "  ./test_coveo_flow.sh mixed --limit 75 --disable-limit 15 --enable-limit 10 - Update 75, disable 15, enable 10"
    echo "  ./test_coveo_flow.sh disable --disable-limit 50                 - Disable 50 products"
    echo "  ./test_coveo_flow.sh enable --enable-limit 50                  - Enable 50 disabled products"
    echo "  ./test_coveo_flow.sh simple --deploy                            - Deploy and update simple products"
    echo ""
}

# Parse arguments
while [[ $# -gt 0 ]]; do
    case "$1" in
        --deploy)
            SKIP_DEPLOY=0
            shift
            ;;
        --limit)
            UPDATE_LIMIT="$2"
            require_number "--limit" "${UPDATE_LIMIT}"
            shift 2
            ;;
        --disable-limit)
            DISABLE_LIMIT="$2"
            require_number "--disable-limit" "${DISABLE_LIMIT}"
            shift 2
            ;;
        --enable-limit)
            ENABLE_LIMIT="$2"
            require_number "--enable-limit" "${ENABLE_LIMIT}"
            shift 2
            ;;
        simple|configurable|mixed|fullsync|disable|enable)
            MODE="$1"
            shift
            ;;
        *)
            echo "Unknown argument: $1" >&2
            show_usage
            exit 1
            ;;
    esac
done 

echo -e "${BLUE}=========================================${NC}"
echo -e "${BLUE}Coveo Connector Test Flow (Mode: ${MODE})${NC}"
echo -e "${BLUE}Modes: simple|configurable|mixed|fullsync|disable|enable${NC}"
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
    echo -e "${YELLOW}2. Disabling products (attribute=${STATUS_ATTRIBUTE_CODE}, status=2)...${NC}"
elif [ "$MODE" = "enable" ]; then
    echo -e "${YELLOW}2. Enabling products (attribute=${STATUS_ATTRIBUTE_CODE}, status=1 where status=2)...${NC}"
elif [ "$MODE" = "mixed" ]; then
    echo -e "${YELLOW}2. Updating and disabling products...${NC}"
else
    echo -e "${YELLOW}2. Updating products (attribute=${PRICE_ATTRIBUTE_CODE}, value += 5)...${NC}"
fi

case "$MODE" in
    simple)
        echo "   Updating ${UPDATE_LIMIT} simple products..."
        mysql_exec <<EOSQL
UPDATE catalog_product_entity_decimal cped
JOIN (
    SELECT ${LINK_FIELD}
    FROM catalog_product_entity
    WHERE type_id = 'simple'
    LIMIT ${UPDATE_LIMIT}
) picked ON picked.${LINK_FIELD} = cped.${LINK_FIELD}
SET cped.value = cped.value + 5
WHERE cped.attribute_id = ${PRICE_ATTRIBUTE_ID};
SELECT ROW_COUNT() AS updated_rows;
EOSQL
        ;;
    configurable)
        echo "   Updating ${UPDATE_LIMIT} configurable products..."
        mysql_exec <<EOSQL
UPDATE catalog_product_entity_decimal cped
JOIN (
    SELECT ${LINK_FIELD}
    FROM catalog_product_entity
    WHERE type_id = 'configurable'
    LIMIT ${UPDATE_LIMIT}
) picked ON picked.${LINK_FIELD} = cped.${LINK_FIELD}
SET cped.value = cped.value + 5
WHERE cped.attribute_id = ${PRICE_ATTRIBUTE_ID};
SELECT ROW_COUNT() AS updated_rows;
EOSQL
        ;;
    mixed)
        echo "   Updating ${UPDATE_LIMIT} enabled products..."
        # Get the IDs of products to update (enabled = status != 2)
        UPDATED_IDS=$(mysql_query "
            SELECT GROUP_CONCAT(${LINK_FIELD}) FROM (
                SELECT cpe.${LINK_FIELD}
                FROM catalog_product_entity cpe
                LEFT JOIN catalog_product_entity_int status_attr
                    ON cpe.${LINK_FIELD} = status_attr.${LINK_FIELD}
                    AND status_attr.store_id = 0
                WHERE cpe.type_id IN ('simple', 'configurable')
                AND (status_attr.attribute_id = ${STATUS_ATTRIBUTE_ID} OR status_attr.attribute_id IS NULL)
                AND (status_attr.value IS NULL OR status_attr.value != 2)
                LIMIT ${UPDATE_LIMIT}
            ) AS picked;
        " | tail -1)

        if [ -z "${UPDATED_IDS}" ] || [ "${UPDATED_IDS}" = "NULL" ]; then
            echo -e "${RED}No products found to update.${NC}" >&2
            exit 1
        fi
        
        mysql_exec <<EOSQL
UPDATE catalog_product_entity_decimal cped
SET cped.value = cped.value + 5
    WHERE cped.attribute_id = ${PRICE_ATTRIBUTE_ID}
AND cped.${LINK_FIELD} IN (${UPDATED_IDS});
SELECT ROW_COUNT() AS updated_rows;
EOSQL
        
        echo "   Disabling ${DISABLE_LIMIT} different enabled products..."
        DISABLED_IDS=$(mysql_query "
            SELECT GROUP_CONCAT(${LINK_FIELD}) FROM (
                SELECT cpe.${LINK_FIELD}
                FROM catalog_product_entity cpe
                LEFT JOIN catalog_product_entity_int status_attr
                    ON cpe.${LINK_FIELD} = status_attr.${LINK_FIELD}
                    AND status_attr.store_id = 0
                WHERE cpe.type_id IN ('simple', 'configurable')
                AND (status_attr.attribute_id = ${STATUS_ATTRIBUTE_ID} OR status_attr.attribute_id IS NULL)
                AND (status_attr.value IS NULL OR status_attr.value != 2)
                AND cpe.${LINK_FIELD} NOT IN (${UPDATED_IDS})
                LIMIT ${DISABLE_LIMIT}
            ) AS picked;
        " | tail -1)

        if [ -n "${DISABLED_IDS}" ] && [ "${DISABLED_IDS}" != "NULL" ]; then
            mysql_exec <<EOSQL
INSERT INTO catalog_product_entity_int (attribute_id, store_id, ${LINK_FIELD}, value)
SELECT ${STATUS_ATTRIBUTE_ID}, 0, cpe.${LINK_FIELD}, 2
FROM catalog_product_entity cpe
WHERE FIND_IN_SET(cpe.${LINK_FIELD}, '${DISABLED_IDS}') > 0
ON DUPLICATE KEY UPDATE value = VALUES(value);
SELECT ROW_COUNT() AS disabled_rows;
EOSQL
        else
            echo -e "${YELLOW}No products to disable${NC}"
            DISABLED_IDS=""
        fi

        if [ -n "${DISABLED_IDS}" ] && [ "${DISABLED_IDS}" != "NULL" ]; then
            if [ "${ENABLE_LIMIT}" -gt 0 ]; then
                echo "   Enabling ${ENABLE_LIMIT} different already-disabled products (setting status=1 where status=2)..."
                mysql_exec <<EOSQL
INSERT INTO catalog_product_entity_int (attribute_id, store_id, ${LINK_FIELD}, value)
SELECT ${STATUS_ATTRIBUTE_ID}, 0, picked.${LINK_FIELD}, 1
FROM (
    SELECT cpe.${LINK_FIELD}
    FROM catalog_product_entity cpe
    JOIN catalog_product_entity_int status_attr
        ON cpe.${LINK_FIELD} = status_attr.${LINK_FIELD}
        AND status_attr.store_id = 0
    WHERE cpe.type_id IN ('simple', 'configurable')
    AND status_attr.attribute_id = ${STATUS_ATTRIBUTE_ID}
    AND status_attr.value = 2
    AND cpe.${LINK_FIELD} NOT IN (${DISABLED_IDS})
    LIMIT ${ENABLE_LIMIT}
) picked
ON DUPLICATE KEY UPDATE value = VALUES(value);
SELECT ROW_COUNT() AS enabled_rows;
EOSQL
            else
                echo "   Skipping enable step (enable-limit=0)"
            fi
        else
            echo -e "${YELLOW}No disabled products available to enable (other than those we just disabled)${NC}"
        fi
        ;;
    fullsync)
        # fullsync is just a flag, update mixed products
        echo "   Updating ${UPDATE_LIMIT} simple and configurable products..."
        mysql_exec <<EOSQL
UPDATE catalog_product_entity_decimal cped
JOIN (
    SELECT cpe.${LINK_FIELD}
    FROM catalog_product_entity cpe
    LEFT JOIN catalog_product_entity_int status_attr
        ON cpe.${LINK_FIELD} = status_attr.${LINK_FIELD}
        AND status_attr.store_id = 0
    WHERE cpe.type_id IN ('simple', 'configurable')
    AND (status_attr.attribute_id = ${STATUS_ATTRIBUTE_ID} OR status_attr.attribute_id IS NULL)
    AND (status_attr.value IS NULL OR status_attr.value != 2)
    LIMIT ${UPDATE_LIMIT}
) picked ON picked.${LINK_FIELD} = cped.${LINK_FIELD}
SET cped.value = cped.value + 5
WHERE cped.attribute_id = ${PRICE_ATTRIBUTE_ID};
SELECT ROW_COUNT() AS updated_rows;
EOSQL
        ;;
    disable)
        echo "   Disabling ${DISABLE_LIMIT} enabled products (setting status=2)..."
        mysql_exec <<EOSQL
INSERT INTO catalog_product_entity_int (attribute_id, store_id, ${LINK_FIELD}, value)
SELECT ${STATUS_ATTRIBUTE_ID}, 0, picked.${LINK_FIELD}, 2
FROM (
    SELECT cpe.${LINK_FIELD}
    FROM catalog_product_entity cpe
    LEFT JOIN catalog_product_entity_int status_attr
        ON cpe.${LINK_FIELD} = status_attr.${LINK_FIELD}
        AND status_attr.store_id = 0
    WHERE cpe.type_id IN ('simple', 'configurable')
    AND (status_attr.attribute_id = ${STATUS_ATTRIBUTE_ID} OR status_attr.attribute_id IS NULL)
    AND (status_attr.value IS NULL OR status_attr.value != 2)
    LIMIT ${DISABLE_LIMIT}
) picked
ON DUPLICATE KEY UPDATE value = VALUES(value);
SELECT ROW_COUNT() AS disabled_rows;
EOSQL
        ;;
    enable)
        echo "   Enabling ${ENABLE_LIMIT} disabled products (setting status=1 where status=2)..."
        mysql_exec <<EOSQL
INSERT INTO catalog_product_entity_int (attribute_id, store_id, ${LINK_FIELD}, value)
SELECT ${STATUS_ATTRIBUTE_ID}, 0, picked.${LINK_FIELD}, 1
FROM (
    SELECT cpe.${LINK_FIELD}
    FROM catalog_product_entity cpe
    JOIN catalog_product_entity_int status_attr
        ON cpe.${LINK_FIELD} = status_attr.${LINK_FIELD}
        AND status_attr.store_id = 0
    WHERE cpe.type_id IN ('simple', 'configurable')
    AND status_attr.attribute_id = ${STATUS_ATTRIBUTE_ID}
    AND status_attr.value = 2
    LIMIT ${ENABLE_LIMIT}
) picked
ON DUPLICATE KEY UPDATE value = VALUES(value);
SELECT ROW_COUNT() AS enabled_rows;
EOSQL
        ;;
    *)
        echo -e "${RED}Invalid mode: $MODE${NC}"
        echo "Valid modes: simple, configurable, mixed, fullsync, disable, enable"
        exit 1
        ;;
esac

echo -e "${GREEN}✓ Products updated${NC}"

# Check sync mode
ROWS_BEFORE_DELTA=""
if [ "$MODE" = "fullsync" ]; then
    echo ""
    echo -e "${YELLOW}3. Running full sync...${NC}"
    docker exec "${PHP_CONTAINER}" bin/magento coveo:sync:full
else
    echo ""
    echo -e "${YELLOW}3. Processing changelog...${NC}"
    docker exec "${PHP_CONTAINER}" bin/magento coveo:sync:changelog
    
    ROWS_BEFORE_DELTA=$(mysql_query "SELECT COUNT(*) FROM coveo_record_sync;")
    BREAKDOWN_BEFORE_DELTA=$(docker exec "${DB_CONTAINER}" mysql -h "${DB_HOST}" -u "${DB_USER}" -p"${DB_PASS}" "${DB_NAME}" -N -B -e "SELECT CONCAT(COALESCE(action, 'unknown'), '|', COUNT(*)) FROM coveo_record_sync GROUP BY action ORDER BY COUNT(*) DESC;" 2>&1 | sed '/Warning/d')
    
    echo ""
    echo -e "${YELLOW}4. Running delta sync...${NC}"
    docker exec "${PHP_CONTAINER}" bin/magento coveo:sync:delta
fi
echo ""
echo -e "${YELLOW}Verification:${NC}"
echo ""
echo "Sync table:"
if [ -n "${ROWS_BEFORE_DELTA}" ]; then
    echo "   Pending records before delta sync: ${ROWS_BEFORE_DELTA}"
    if [ -n "${BREAKDOWN_BEFORE_DELTA}" ]; then
        echo "   Breakdown by operation:"
        echo "${BREAKDOWN_BEFORE_DELTA}" | while IFS='|' read -r action count; do
            if [ -n "$action" ] && [ -n "$count" ]; then
                echo "      $action: $count"
            fi
        done
    fi
fi
ROWS_AFTER=$(mysql_query "SELECT COUNT(*) FROM coveo_record_sync;")
echo "   Pending records after sync: ${ROWS_AFTER}"

echo ""
echo "Product counts:"
SIMPLE_COUNT=$(mysql_query "SELECT COUNT(*) FROM catalog_product_entity WHERE type_id = 'simple';")
CONFIGURABLE_COUNT=$(mysql_query "SELECT COUNT(*) FROM catalog_product_entity WHERE type_id = 'configurable';")
TOTAL_COUNT=$(mysql_query "SELECT COUNT(*) FROM catalog_product_entity;")
echo "   Simple products: ${SIMPLE_COUNT}"
echo "   Configurable products: ${CONFIGURABLE_COUNT}"
echo "   Total products: ${TOTAL_COUNT}"

echo ""
echo -e "${BLUE}=========================================${NC}"
echo -e "${GREEN}✓ Test flow completed successfully!${NC}"
echo -e "${BLUE}=========================================${NC}"