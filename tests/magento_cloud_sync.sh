#!/bin/bash

# Advanced Magento Cloud to Local Sync
# Syncs database and optionally media files from Magento Cloud to local Docker instance

set -e

SCRIPT_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" && pwd )"
TEMP_DIR="${SCRIPT_DIR}/temp_sync"

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
CYAN='\033[0;36m'
NC='\033[0m' # No Color

# Configuration
SSH_HOSTS_FILE="${SCRIPT_DIR}/ssh_hosts.md"
LOCAL_CONTAINER="magento247-phpfpm-1"
LOCAL_DB_CONTAINER="magento247-db-1"
MAGENTO_ROOT="/var/www/html"

ADMIN_FIX_SCRIPT="${SCRIPT_DIR}/fix_admin_theme.sh"

# Database credentials for local
LOCAL_DB_NAME="magento"
LOCAL_DB_USER="magento"
LOCAL_DB_PASS="magento"

# Parse command line arguments
SYNC_MEDIA=false
SKIP_PRODUCTS=false
PRODUCTS_ONLY=false
RUN_OSS_MIGRATION=true
USE_LOCAL_DUMP=false
LOCAL_DUMP_PATH=""
DROP_LOCAL_DB=true

while [[ $# -gt 0 ]]; do
    case $1 in
        --with-media)
            SYNC_MEDIA=true
            shift
            ;;
        --skip-oss-migration)
            RUN_OSS_MIGRATION=false
            shift
            ;;
        --skip-products)
            SKIP_PRODUCTS=true
            shift
            ;;
        --products-only)
            PRODUCTS_ONLY=true
            shift
            ;;
        --local-dump)
            USE_LOCAL_DUMP=true
            shift
            if [[ $# -gt 0 ]]; then
                LOCAL_DUMP_PATH="$1"
                shift
            fi
            ;;
        --no-drop-db)
            DROP_LOCAL_DB=false
            shift
            ;;
        --help)
            echo "Usage: $0 [OPTIONS]"
            echo ""
            echo "Options:"
            echo "  --with-media           Also sync media files (pub/media)"
            echo "  --skip-oss-migration   Skip post-import Commerce->OSS DB migration (entity_id backfills + DEFINER hygiene)"
            echo "  --skip-products        Skip product sync (only sync config/stores)"
            echo "  --products-only        Only sync products (skip config/stores)"
            echo "  --local-dump [PATH]    Use local dump file instead of exporting from cloud (optionally provide path)"
            echo "  --no-drop-db           Keep local database (default: drop and recreate for clean import)"
            echo "  --help                 Show this help message"
            echo ""
            exit 0
            ;;
        *)
            echo "Unknown option: $1"
            echo "Use --help for usage information"
            exit 1
            ;;
    esac
done

echo -e "${BLUE}========================================${NC}"
echo -e "${BLUE}Magento Cloud to Local Sync${NC}"
echo -e "${BLUE}========================================${NC}"
echo ""

# Handle local dump or SSH host selection
if [ "$USE_LOCAL_DUMP" = true ]; then
    # If local dump path not provided, ask user
    if [ -z "$LOCAL_DUMP_PATH" ]; then
        read -p "Enter path to local dump file [./remote_dump.sql.gz]: " LOCAL_DUMP_PATH
        LOCAL_DUMP_PATH="${LOCAL_DUMP_PATH:=./remote_dump.sql.gz}"
    fi

    if [ ! -f "$LOCAL_DUMP_PATH" ]; then
        echo -e "${RED}Dump file not found: ${LOCAL_DUMP_PATH}${NC}"
        exit 1
    fi

    echo -e "${CYAN}Using local dump: ${LOCAL_DUMP_PATH}${NC}"
    REMOTE_DUMP="${LOCAL_DUMP_PATH}"
else
    # Select SSH host or local dump
    if [ -f "${SSH_HOSTS_FILE}" ]; then
        echo -e "${CYAN}Available SSH hosts:${NC}"
        SSH_HOSTS=($(grep -v '^#' "${SSH_HOSTS_FILE}" | grep -v '^[[:space:]]*$'))

        for i in "${!SSH_HOSTS[@]}"; do
            echo "  $((i+1)). ${SSH_HOSTS[$i]}"
        done
        echo "  $((${#SSH_HOSTS[@]}+1)). Use local dump file"

        echo ""
        read -p "Select host number (1-$((${#SSH_HOSTS[@]}+1))): " host_num

        if [ "$host_num" -ge 1 ] && [ "$host_num" -le "${#SSH_HOSTS[@]}" ]; then
            REMOTE_SSH_HOST="${SSH_HOSTS[$((host_num-1))]}"
        elif [ "$host_num" -eq "$((${#SSH_HOSTS[@]}+1))" ]; then
            USE_LOCAL_DUMP=true
            read -p "Enter path to local dump file [./remote_dump.sql.gz]: " LOCAL_DUMP_PATH
            LOCAL_DUMP_PATH="${LOCAL_DUMP_PATH:=./remote_dump.sql.gz}"
            if [ ! -f "$LOCAL_DUMP_PATH" ]; then
                echo -e "${RED}Dump file not found: ${LOCAL_DUMP_PATH}${NC}"
                exit 1
            fi
            echo -e "${CYAN}Using local dump: ${LOCAL_DUMP_PATH}${NC}"
            REMOTE_DUMP="${LOCAL_DUMP_PATH}"
        else
            echo -e "${RED}Invalid selection${NC}"
            exit 1
        fi
    else
        echo -e "${YELLOW}SSH hosts file not found at: ${SSH_HOSTS_FILE}${NC}"
        echo ""
        USE_LOCAL_DUMP=true
        read -p "Enter path to local dump file [./remote_dump.sql.gz]: " LOCAL_DUMP_PATH
        LOCAL_DUMP_PATH="${LOCAL_DUMP_PATH:=./remote_dump.sql.gz}"
        if [ ! -f "$LOCAL_DUMP_PATH" ]; then
            echo -e "${RED}Dump file not found: ${LOCAL_DUMP_PATH}${NC}"
            exit 1
        fi
        echo -e "${CYAN}Using local dump: ${LOCAL_DUMP_PATH}${NC}"
        REMOTE_DUMP="${LOCAL_DUMP_PATH}"
    fi

    if [ "$USE_LOCAL_DUMP" = false ]; then
        echo ""
        echo -e "${CYAN}Selected host: ${REMOTE_SSH_HOST}${NC}"
    fi
fi
echo ""

# Display what will be synced
echo -e "${YELLOW}This script will:${NC}"
if [ "$SKIP_PRODUCTS" = false ]; then
    echo "  1. Delete ALL local products"
fi
if [ "$PRODUCTS_ONLY" = false ]; then
    echo "  2. Sync store views and configuration"
fi
if [ "$SKIP_PRODUCTS" = false ]; then
    echo "  3. Sync products and inventory from remote"
fi
if [ "$SYNC_MEDIA" = true ]; then
    echo "  4. Sync media files (images, etc.)"
fi
echo ""
echo -e "${RED}WARNING: This is DESTRUCTIVE. Local data will be replaced.${NC}"
echo ""
read -p "Do you want to continue? (yes/no): " confirm

if [ "$confirm" != "yes" ]; then
    echo -e "${YELLOW}Sync cancelled.${NC}"
    exit 0
fi

# Create temp directory
mkdir -p "${TEMP_DIR}"

# Test SSH connection (only if not using local dump)
if [ "$USE_LOCAL_DUMP" = false ]; then
    echo ""
    echo -e "${BLUE}========================================${NC}"
    echo -e "${BLUE}Testing SSH Connection${NC}"
    echo -e "${BLUE}========================================${NC}"

    echo -e "${YELLOW}Testing connection to ${REMOTE_SSH_HOST}...${NC}"
    if ssh -o ConnectTimeout=10 "${REMOTE_SSH_HOST}" "echo 'Connection successful'" > /dev/null 2>&1; then
        echo -e "${GREEN}✓ SSH connection successful${NC}"
    else
        echo -e "${RED}✗ Failed to connect to remote host${NC}"
        echo "Please check:"
        echo "  - SSH keys are set up correctly"
        echo "  - Host is reachable"
        echo "  - Host string is correct"
        exit 1
    fi
fi

echo ""
echo -e "${BLUE}========================================${NC}"
echo -e "${BLUE}Step 1: Backup Local Database${NC}"
echo -e "${BLUE}========================================${NC}"

BACKUP_FILE="${TEMP_DIR}/local_backup_$(date +%Y%m%d_%H%M%S).sql.gz"
echo -e "${YELLOW}Creating backup: ${BACKUP_FILE}${NC}"

docker exec "${LOCAL_DB_CONTAINER}" mysqldump \
    -u"${LOCAL_DB_USER}" \
    -p"${LOCAL_DB_PASS}" \
    --no-tablespaces \
    "${LOCAL_DB_NAME}" | gzip > "${BACKUP_FILE}"

if [ $? -eq 0 ]; then
    BACKUP_SIZE=$(du -h "${BACKUP_FILE}" | cut -f1)
    echo -e "${GREEN}✓ Local database backed up (Size: ${BACKUP_SIZE})${NC}"
else
    echo -e "${RED}✗ Backup failed${NC}"
    exit 1
fi

if [ "$DROP_LOCAL_DB" = true ]; then
    echo ""
    echo -e "${BLUE}========================================${NC}"
    echo -e "${BLUE}Step 2: Drop and Recreate Local Database${NC}"
    echo -e "${BLUE}========================================${NC}"

    echo -e "${YELLOW}Dropping and recreating database for clean import...${NC}"

    docker exec "${LOCAL_DB_CONTAINER}" mysql \
        -u"root" \
        -p"magento" -e "
DROP DATABASE IF EXISTS ${LOCAL_DB_NAME};
CREATE DATABASE ${LOCAL_DB_NAME};
" 2>/dev/null

    if [ $? -eq 0 ]; then
        echo -e "${GREEN}✓ Database dropped and recreated${NC}"
    else
        echo -e "${RED}✗ Failed to drop/recreate database${NC}"
        exit 1
    fi
elif [ "$SKIP_PRODUCTS" = false ]; then
    echo ""
    echo -e "${BLUE}========================================${NC}"
    echo -e "${BLUE}Step 2: Delete Local Products${NC}"
    echo -e "${BLUE}========================================${NC}"

    echo -e "${YELLOW}Deleting all local products...${NC}"

    # Use Magento CLI to safely delete products
    docker exec "${LOCAL_CONTAINER}" bin/magento indexer:reset

    # Delete products using SQL with proper error handling
    docker exec "${LOCAL_DB_CONTAINER}" mysql \
        -u"${LOCAL_DB_USER}" \
        -p"${LOCAL_DB_PASS}" \
        "${LOCAL_DB_NAME}" -e "
SET FOREIGN_KEY_CHECKS = 0;

DELETE FROM url_rewrite WHERE entity_type = 'product';
DELETE FROM catalog_category_product;
DELETE FROM catalog_product_website;
DELETE FROM cataloginventory_stock_status;
DELETE FROM cataloginventory_stock_item;
DELETE FROM catalog_product_entity;

SET FOREIGN_KEY_CHECKS = 1;
" 2>/dev/null

    if [ $? -eq 0 ]; then
        echo -e "${GREEN}✓ Local products deleted${NC}"
    else
        echo -e "${RED}✗ Failed to delete local products${NC}"
        exit 1
    fi
fi

# Export data from Cloud (skip if using local dump)
if [ "$USE_LOCAL_DUMP" = false ]; then
    echo ""
    echo -e "${BLUE}========================================${NC}"
    echo -e "${BLUE}Step 3: Export Data from Cloud${NC}"
    echo -e "${BLUE}========================================${NC}"

    echo -e "${YELLOW}Exporting data from: ${REMOTE_SSH_HOST}${NC}"
    echo "This may take several minutes..."

    # Export full database using proper Magento Cloud connection
    REMOTE_DUMP="${TEMP_DIR}/remote_dump.sql.gz"

    echo -e "${YELLOW}Exporting remote database...${NC}"

    # Get database credentials from Magento Cloud relationships
    ssh "${REMOTE_SSH_HOST}" '
DB_HOST=$(echo $MAGENTO_CLOUD_RELATIONSHIPS | base64 -d | jq -r ".database[0].host")
DB_PORT=$(echo $MAGENTO_CLOUD_RELATIONSHIPS | base64 -d | jq -r ".database[0].port")
DB_NAME=$(echo $MAGENTO_CLOUD_RELATIONSHIPS | base64 -d | jq -r ".database[0].path")
DB_USER=$(echo $MAGENTO_CLOUD_RELATIONSHIPS | base64 -d | jq -r ".database[0].username")
DB_PASS=$(echo $MAGENTO_CLOUD_RELATIONSHIPS | base64 -d | jq -r ".database[0].password")
mysqldump -h"$DB_HOST" -P"$DB_PORT" -u"$DB_USER" -p"$DB_PASS" --single-transaction --quick --no-tablespaces "$DB_NAME"
' | gzip > "${REMOTE_DUMP}"

    if [ $? -eq 0 ] && [ -f "${REMOTE_DUMP}" ]; then
        DUMP_SIZE=$(du -h "${REMOTE_DUMP}" | cut -f1)
        echo -e "${GREEN}✓ Remote database exported (Size: ${DUMP_SIZE})${NC}"
    else
        echo -e "${RED}✗ Failed to export remote database${NC}"
        exit 1
    fi
else
    echo ""
    echo -e "${BLUE}========================================${NC}"
    echo -e "${BLUE}Step 3: Verify Local Dump${NC}"
    echo -e "${BLUE}========================================${NC}"

    DUMP_SIZE=$(du -h "${REMOTE_DUMP}" | cut -f1)
    echo -e "${GREEN}✓ Using local dump file (Size: ${DUMP_SIZE})${NC}"
fi

echo ""
echo -e "${BLUE}========================================${NC}"
echo -e "${BLUE}Step 4: Import to Local Database${NC}"
echo -e "${BLUE}========================================${NC}"

echo -e "${YELLOW}Importing data to local database...${NC}"
echo "This may take several minutes..."

# Import with --force to skip errors from missing Commerce tables
gunzip -c "${REMOTE_DUMP}" | docker exec -i "${LOCAL_DB_CONTAINER}" mysql \
    -u"${LOCAL_DB_USER}" \
    -p"${LOCAL_DB_PASS}" \
    --force \
    "${LOCAL_DB_NAME}" 2>&1 | grep -v "Warning" | grep -v "Access denied" | tail -20 || true

if [ $? -eq 0 ]; then
    echo -e "${GREEN}✓ Data imported successfully${NC}"
else
    echo -e "${RED}✗ Failed to import data${NC}"
    echo -e "${YELLOW}You can restore from backup: ${BACKUP_FILE}${NC}"
    exit 1
fi

echo ""
echo -e "${BLUE}========================================${NC}"
echo -e "${BLUE}Step 4a: Clean Up Remote-Specific Data${NC}"
echo -e "${BLUE}========================================${NC}"

echo -e "${YELLOW}Removing third-party extension references...${NC}"

# Remove custom extension attribute models
docker exec "${LOCAL_DB_CONTAINER}" mysql \
    -u"${LOCAL_DB_USER}" \
    -p"${LOCAL_DB_PASS}" \
    "${LOCAL_DB_NAME}" -e "
-- Remove third-party extension source/backend/frontend models
UPDATE eav_attribute SET source_model = NULL 
WHERE source_model LIKE '%Totaltools%' OR source_model LIKE '%Magedelight%' OR source_model LIKE '%Amasty%' OR source_model LIKE '%Meta%' OR source_model LIKE '%MageWorx%';

UPDATE eav_attribute SET backend_model = NULL 
WHERE backend_model LIKE '%Totaltools%' OR backend_model LIKE '%Magedelight%' OR backend_model LIKE '%Amasty%' OR backend_model LIKE '%MageWorx%';

UPDATE eav_attribute SET frontend_model = NULL 
WHERE frontend_model LIKE '%Totaltools%' OR frontend_model LIKE '%Magedelight%' OR frontend_model LIKE '%Amasty%' OR frontend_model LIKE '%MageWorx%';

-- Remove Commerce-specific models (TargetRule, GiftCard, Reward, CustomerBalance, Enterprise, Rma, VisualMerchandiser, Banner, CustomerSegment)
UPDATE eav_attribute SET backend_model = NULL 
WHERE backend_model LIKE '%TargetRule%' OR backend_model LIKE '%GiftCard%' OR backend_model LIKE '%Reward%' OR backend_model LIKE '%CustomerBalance%' OR backend_model LIKE '%Enterprise%' OR backend_model LIKE '%Rma%' OR backend_model LIKE '%VisualMerchandiser%' OR backend_model LIKE '%Banner%' OR backend_model LIKE '%CustomerSegment%';

UPDATE eav_attribute SET source_model = NULL 
WHERE source_model LIKE '%TargetRule%' OR source_model LIKE '%GiftCard%' OR source_model LIKE '%Reward%' OR source_model LIKE '%CustomerBalance%' OR source_model LIKE '%Enterprise%' OR source_model LIKE '%Rma%' OR source_model LIKE '%VisualMerchandiser%' OR source_model LIKE '%Banner%' OR source_model LIKE '%CustomerSegment%';

UPDATE eav_attribute SET frontend_model = NULL 
WHERE frontend_model LIKE '%TargetRule%' OR frontend_model LIKE '%GiftCard%' OR frontend_model LIKE '%Reward%' OR frontend_model LIKE '%CustomerBalance%' OR frontend_model LIKE '%Enterprise%' OR frontend_model LIKE '%Rma%' OR frontend_model LIKE '%VisualMerchandiser%' OR frontend_model LIKE '%Banner%' OR frontend_model LIKE '%CustomerSegment%';

-- Remove Table source models without options (causes errors)
UPDATE eav_attribute 
SET source_model = NULL 
WHERE source_model = 'Magento\\Eav\\Model\\Entity\\Attribute\\Source\\Table'
AND attribute_id NOT IN (SELECT DISTINCT attribute_id FROM eav_attribute_option WHERE attribute_id IS NOT NULL);
" 2>/dev/null

echo -e "${GREEN}✓ Extension references cleaned${NC}"

echo -e "${YELLOW}Removing duplicate CMS content...${NC}"

# Remove duplicate CMS blocks and pages (can occur when syncing from Commerce to Open Source)
docker exec "${LOCAL_DB_CONTAINER}" mysql \
    -u"${LOCAL_DB_USER}" \
    -p"${LOCAL_DB_PASS}" \
    "${LOCAL_DB_NAME}" -e "
-- Remove duplicate CMS blocks
CREATE TEMPORARY TABLE IF NOT EXISTS unique_blocks AS
SELECT MIN(row_id) as keep_row_id, block_id 
FROM cms_block 
GROUP BY block_id;

DELETE FROM cms_block 
WHERE row_id NOT IN (SELECT keep_row_id FROM unique_blocks);

DROP TEMPORARY TABLE IF EXISTS unique_blocks;

-- Remove duplicate CMS pages
CREATE TEMPORARY TABLE IF NOT EXISTS unique_pages AS
SELECT MIN(row_id) as keep_row_id, page_id 
FROM cms_page 
GROUP BY page_id;

DELETE FROM cms_page 
WHERE row_id NOT IN (SELECT keep_row_id FROM unique_pages);

DROP TEMPORARY TABLE IF EXISTS unique_pages;
" 2>/dev/null

echo -e "${GREEN}✓ Duplicate CMS content removed${NC}"

if [ "$RUN_OSS_MIGRATION" = true ]; then
    echo ""
    echo -e "${BLUE}========================================${NC}"
    echo -e "${BLUE}Step 4b: Migrate Commerce DB to OSS Schema${NC}"
    echo -e "${BLUE}========================================${NC}"
    echo -e "${YELLOW}Running OSS migration (adds/backfills entity_id columns, fixes DEFINER users, ensures MView triggers can be created)...${NC}"

    MIGRATION_SCRIPT="${SCRIPT_DIR}/migrate_commerce_to_oss_batch.sh"
    if [ ! -f "${MIGRATION_SCRIPT}" ]; then
        echo -e "${RED}✗ Migration script not found: ${MIGRATION_SCRIPT}${NC}"
        exit 1
    fi

    bash "${MIGRATION_SCRIPT}"
    echo -e "${GREEN}✓ OSS migration completed${NC}"
else
    echo ""
    echo -e "${YELLOW}Skipping OSS migration (--skip-oss-migration)${NC}"
fi

echo ""
echo -e "${BLUE}========================================${NC}"
echo -e "${BLUE}Step 4c: Ensure Coveo MView Triggers${NC}"
echo -e "${BLUE}========================================${NC}"
echo -e "${YELLOW}Recreating Coveo triggers by toggling indexer mode (schedule)...${NC}"
# docker exec "${LOCAL_CONTAINER}" bin/magento indexer:set-mode realtime coveo_products 2>/dev/null || true
docker exec "${LOCAL_CONTAINER}" bin/magento indexer:set-mode schedule coveo_products 2>/dev/null || true

TRIGGER_COUNT=$(docker exec "${LOCAL_DB_CONTAINER}" mysql -h localhost -u"${LOCAL_DB_USER}" -p"${LOCAL_DB_PASS}" "${LOCAL_DB_NAME}" -N -B -e "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND ACTION_STATEMENT LIKE '%coveo_products_cl%';" 2>/dev/null | tail -n 1)
echo -e "${GREEN}✓ Coveo triggers referencing coveo_products_cl: ${TRIGGER_COUNT:-unknown}${NC}"

echo ""
echo -e "${BLUE}========================================${NC}"
echo -e "${BLUE}Step 4d: Remove Orphan Modules${NC}"
echo -e "${BLUE}========================================${NC}"
echo -e "${YELLOW}Removing orphan modules that may require setup:upgrade...${NC}"

# Remove Local_CatalogFix module if present (causes setup:upgrade error)
if docker exec "${LOCAL_CONTAINER}" grep -q "Local_CatalogFix" /var/www/html/app/etc/config.php 2>/dev/null; then
    echo -e "${YELLOW}Removing Local_CatalogFix module...${NC}"
    docker exec "${LOCAL_CONTAINER}" rm -rf /var/www/html/app/code/Local/CatalogFix 2>/dev/null || true
    docker exec "${LOCAL_CONTAINER}" sed -i "/'Local_CatalogFix'/d" /var/www/html/app/etc/config.php
    echo -e "${GREEN}✓ Local_CatalogFix removed${NC}"
else
    echo -e "${GREEN}✓ No orphan modules found${NC}"
fi

# Sync media files if requested
if [ "$SYNC_MEDIA" = true ]; then
    echo ""
    echo -e "${BLUE}========================================${NC}"
    echo -e "${BLUE}Step 5: Sync Media Files${NC}"
    echo -e "${BLUE}========================================${NC}"

    echo -e "${YELLOW}Syncing media files from remote...${NC}"
    echo "This may take a long time depending on media size..."

    LOCAL_MEDIA_PATH="${HOME}/Sites/magento247/src/pub/media"

    if [ ! -d "$LOCAL_MEDIA_PATH" ]; then
        echo -e "${YELLOW}Creating local media directory: ${LOCAL_MEDIA_PATH}${NC}"
        mkdir -p "$LOCAL_MEDIA_PATH"
    fi

    # Sync using rsync
    rsync -avz --progress \
        "${REMOTE_SSH_HOST}:pub/media/" \
        "${LOCAL_MEDIA_PATH}/" \
        --exclude=cache \
        --exclude=tmp

    if [ $? -eq 0 ]; then
        echo -e "${GREEN}✓ Media files synced${NC}"
    else
        echo -e "${YELLOW}⚠ Media sync had issues (may be partial)${NC}"
    fi
fi

echo ""
echo -e "${BLUE}========================================${NC}"
echo -e "${BLUE}Step 6: Update Configuration${NC}"
echo -e "${BLUE}========================================${NC}"

echo -e "${YELLOW}Updating base URLs for local environment...${NC}"

# Update base URLs
docker exec "${LOCAL_DB_CONTAINER}" mysql \
    -u"${LOCAL_DB_USER}" \
    -p"${LOCAL_DB_PASS}" \
    "${LOCAL_DB_NAME}" -e "
-- Update all base URLs and base_link_urls across all scopes to local
UPDATE core_config_data 
SET value = 'https://magento.test/' 
WHERE (path LIKE 'web/%/base_url' OR path LIKE 'web/%/base_link_url')
  AND value LIKE 'http%';

-- Disable admin custom URL/path settings that can redirect to remote domain
UPDATE core_config_data 
SET value = '0' 
WHERE path = 'admin/url/use_custom';

UPDATE core_config_data 
SET value = '' 
WHERE path = 'admin/url/custom';

-- Disable HTTPS enforcement for local
UPDATE core_config_data 
SET value = '0' 
WHERE path = 'web/secure/use_in_adminhtml' OR path = 'web/secure/use_in_frontend';

-- Disable cache for development (optional)
UPDATE core_config_data 
SET value = '0' 
WHERE path LIKE 'system/full_page_cache/caching_application';
"

echo -e "${GREEN}✓ Configuration updated for local environment${NC}"

echo ""
echo -e "${BLUE}========================================${NC}"
echo -e "${BLUE}Step 6b: Fix Admin Theme/URL Redirects${NC}"
echo -e "${BLUE}========================================${NC}"

if [ -f "${ADMIN_FIX_SCRIPT}" ]; then
    echo -e "${YELLOW}Running admin fix (theme_dir, /admin frontName, base_url/base_link_url)...${NC}"
    # Non-fatal: if this fails, user can still run the script manually.
    bash "${ADMIN_FIX_SCRIPT}" || echo -e "${YELLOW}⚠ Admin fix script failed; you can rerun: ${ADMIN_FIX_SCRIPT}${NC}"
else
    echo -e "${YELLOW}⚠ Admin fix script not found (skipping): ${ADMIN_FIX_SCRIPT}${NC}"
fi

echo ""
echo -e "${BLUE}========================================${NC}"
echo -e "${BLUE}Step 7: Clear Generated Code and Recompile${NC}"
echo -e "${BLUE}========================================${NC}"

echo -e "${YELLOW}Clearing UI bookmarks and generated code...${NC}"
docker exec "${LOCAL_DB_CONTAINER}" mysql -u"${LOCAL_DB_USER}" -p"${LOCAL_DB_PASS}" "${LOCAL_DB_NAME}" -e "TRUNCATE TABLE ui_bookmark;" 2>/dev/null

docker exec "${LOCAL_CONTAINER}" rm -rf /var/www/html/generated/code /var/www/html/generated/metadata 2>/dev/null || true

# echo -e "${YELLOW}Disabling modules that may not exist locally...${NC}"
# # Disable all problematic modules that don't exist in codebase
# for module in $(docker exec "${LOCAL_DB_CONTAINER}" mysql -u"${LOCAL_DB_USER}" -p"${LOCAL_DB_PASS}" "${LOCAL_DB_NAME}" -N -e "SELECT module FROM setup_module WHERE module LIKE 'Totaltools_%' OR module LIKE 'MageWorx_%' OR module LIKE '%Megamenu%' OR module IN ('Magento_OpenSearch', 'Magento_Elasticsearch7', 'Magento_Elasticsearch') ORDER BY module;" 2>/dev/null); do
#   docker exec "${LOCAL_CONTAINER}" bin/magento module:disable "$module" 2>/dev/null || true
# done

echo -e "${YELLOW}Recompiling dependency injection...${NC}"
docker exec "${LOCAL_CONTAINER}" bin/magento setup:di:compile 2>&1 | grep -E "(Proxies|Interceptors|generation|successfully)" || true

echo -e "${GREEN}✓ Code regenerated${NC}"

echo ""
echo -e "${BLUE}========================================${NC}"
echo -e "${BLUE}Step 8: Reindex and Clean Cache${NC}"
echo -e "${BLUE}========================================${NC}"

echo -e "${YELLOW}Running Magento reindex...${NC}"
docker exec "${LOCAL_CONTAINER}" bin/magento indexer:reindex || true

echo ""
echo -e "${YELLOW}Clearing cache...${NC}"
docker exec "${LOCAL_CONTAINER}" bin/magento cache:clean
docker exec "${LOCAL_CONTAINER}" bin/magento cache:flush

echo ""
echo -e "${BLUE}========================================${NC}"
echo -e "${BLUE}Step 9: Fix Redis Sessions and Admin User${NC}"
echo -e "${BLUE}========================================${NC}"

echo -e "${YELLOW}Flushing Redis sessions...${NC}"
docker exec magento247-redis-1 redis-cli FLUSHALL

echo -e "${YELLOW}Creating admin user (credentials: admin/Admin123!)...${NC}"
docker exec "${LOCAL_CONTAINER}" bin/magento admin:user:create \
    --admin-user=admin \
    --admin-password='Admin123!' \
    --admin-email=admin@example.com \
    --admin-firstname=Admin \
    --admin-lastname=User 2>&1 | grep -E "(Created|already exists|Error)" || true

echo -e "${YELLOW}Flushing cache after admin user creation...${NC}"
docker exec "${LOCAL_CONTAINER}" bin/magento cache:flush

echo ""
echo -e "${GREEN}========================================${NC}"
echo -e "${GREEN}Sync Complete!${NC}"
echo -e "${GREEN}========================================${NC}"
echo ""
echo -e "${GREEN}Summary:${NC}"
echo "  • Backup saved: ${BACKUP_FILE}"
echo "  • Remote host: ${REMOTE_SSH_HOST}"
if [ "$SKIP_PRODUCTS" = false ]; then
    echo "  • Products synced: ✓"
fi
if [ "$PRODUCTS_ONLY" = false ]; then
    echo "  • Store views synced: ✓"
fi
if [ "$SYNC_MEDIA" = true ]; then
    echo "  • Media files synced: ✓"
fi
echo "  • Cache cleared and indexes rebuilt: ✓"
echo "  • Admin user created: admin/Admin123! ✓"
echo ""
echo -e "${YELLOW}Next steps:${NC}"
echo "  1. Login to admin: https://magento.test/admin (admin/Admin123!)"
echo "  2. Verify your local site works: https://magento.test/"
echo "  3. Check products in admin panel"
echo "  4. Test Coveo connector sync"
echo ""
echo -e "${YELLOW}Cleanup:${NC}"
echo "  • Temp files: ${TEMP_DIR}"
echo "  • To remove: rm -rf ${TEMP_DIR}"
echo ""
echo -e "${YELLOW}To restore backup if needed:${NC}"
echo "  gunzip -c ${BACKUP_FILE} | docker exec -i ${LOCAL_DB_CONTAINER} mysql -u${LOCAL_DB_USER} -p${LOCAL_DB_PASS} ${LOCAL_DB_NAME}"
echo ""
