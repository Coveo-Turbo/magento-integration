#!/bin/bash

# Migration Script: Convert Commerce Cloud Database to OSS Schema
# This script adds entity_id column to EAV tables for OSS compatibility
# Uses batching to handle large tables efficiently
#
# Usage: ./migrate_commerce_to_oss_batch.sh

set -euo pipefail

DB_CONTAINER="magento247-db-1"
PHP_CONTAINER="${PHP_CONTAINER:-magento247-phpfpm-1}"
DB_HOST="localhost"
DB_USER="root"
DB_PASS="magento"
DB_NAME="magento"
BATCH_SIZE=200000

echo "Starting Commerce Cloud to OSS migration (with batching)..."

# First, fix any definer issues from cloud export
echo "Fixing definer issues (dropping cloud-defined triggers if present)..."
docker exec -i "${DB_CONTAINER}" mysql -h "${DB_HOST}" -u "${DB_USER}" -p"${DB_PASS}" "${DB_NAME}" 2>&1 <<'EOSQL' | sed '/Warning/d' || true
DROP TRIGGER IF EXISTS catalog_product_entity_int_update;
DROP TRIGGER IF EXISTS catalog_product_entity_decimal_update;
DROP TRIGGER IF EXISTS catalog_product_entity_datetime_update;
DROP TRIGGER IF EXISTS catalog_product_entity_varchar_update;
DROP TRIGGER IF EXISTS catalog_product_entity_text_update;
EOSQL

mysql_exec() {
    docker exec -i "${DB_CONTAINER}" mysql -h "${DB_HOST}" -u "${DB_USER}" -p"${DB_PASS}" "${DB_NAME}" 2>&1 | sed '/Warning/d'
}

mysql_query() {
    docker exec "${DB_CONTAINER}" mysql -h "${DB_HOST}" -u "${DB_USER}" -p"${DB_PASS}" "${DB_NAME}" -N -B -e "$1" 2>&1 | sed '/Warning/d'
}

mysql_query_last_line() {
    local out
    out=$(mysql_query "$1")
    printf "%s" "$out" | tail -n 1
}

table_exists() {
    local table_name=$1
    local exists
    exists=$(mysql_query_last_line "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA='${DB_NAME}' AND TABLE_NAME='${table_name}';")
    [ "${exists:-0}" -gt 0 ]
}

echo "Ensuring DEFINER users exist for triggers/views/routines/events..."
ensure_definer_users() {
    # Collect definers that exist in schema objects.
    # NOTE: INFORMATION_SCHEMA returns DEFINER as user@host.
    local definers
    definers=$(mysql_query "
SELECT DISTINCT DEFINER FROM INFORMATION_SCHEMA.TRIGGERS WHERE TRIGGER_SCHEMA='${DB_NAME}'
UNION
SELECT DISTINCT DEFINER FROM INFORMATION_SCHEMA.ROUTINES WHERE ROUTINE_SCHEMA='${DB_NAME}'
UNION
SELECT DISTINCT DEFINER FROM INFORMATION_SCHEMA.VIEWS WHERE TABLE_SCHEMA='${DB_NAME}'
UNION
SELECT DISTINCT DEFINER FROM INFORMATION_SCHEMA.EVENTS WHERE EVENT_SCHEMA='${DB_NAME}';
")

    if [ -z "$definers" ]; then
        echo "✓ No DEFINERs found"
        return 0
    fi

    # Create/ensure each definer user exists and can execute definers safely.
    # This avoids MySQL errors like: "The user specified as a definer (...) does not exist".
    while IFS= read -r definer; do
        [ -z "$definer" ] && continue
        [ "$definer" = "NULL" ] && continue

        local user host
        user=${definer%@*}
        host=${definer#*@}

        # Defensive: if parsing fails, skip.
        if [ -z "$user" ] || [ -z "$host" ] || [ "$user" = "$definer" ] || [ "$host" = "$definer" ]; then
            echo "↷ Skipping unparseable DEFINER: $definer"
            continue
        fi

        mysql_exec <<EOSQL
CREATE USER IF NOT EXISTS '${user}'@'${host}' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON ${DB_NAME}.* TO '${user}'@'${host}';
EOSQL
    done <<< "$definers"

    mysql_exec <<'EOSQL'
FLUSH PRIVILEGES;
EOSQL

    echo "✓ DEFINER users ensured"
}

ensure_definer_users

echo "Cleaning Commerce-only EAV attribute models (GiftCard/Reward/etc.)..."
mysql_exec <<'EOSQL'
-- These modules/classes exist in Adobe Commerce but not in Magento Open Source.
-- Leaving these references in eav_attribute can cause runtime failures when attributes are loaded.
UPDATE eav_attribute
SET backend_model = NULL
WHERE backend_model = 'Magento\\GiftCard\\Model\\Attribute\\Backend\\Giftcard\\Amount'
    OR backend_model LIKE 'Magento\\GiftCard\\%'
    OR backend_model LIKE '%GiftCard%'
    OR backend_model LIKE '%TargetRule%'
    OR backend_model LIKE '%Reward%'
    OR backend_model LIKE '%CustomerBalance%'
    OR backend_model LIKE '%Rma%'
    OR backend_model LIKE '%VisualMerchandiser%'
    OR backend_model LIKE '%Banner%'
    OR backend_model LIKE '%CustomerSegment%'
    OR backend_model LIKE '%Enterprise%';

UPDATE eav_attribute
SET source_model = NULL
WHERE source_model LIKE 'Magento\\GiftCard\\%'
    OR source_model LIKE '%GiftCard%'
    OR source_model LIKE '%TargetRule%'
    OR source_model LIKE '%Reward%'
    OR source_model LIKE '%CustomerBalance%'
    OR source_model LIKE '%Rma%'
    OR source_model LIKE '%VisualMerchandiser%'
    OR source_model LIKE '%Banner%'
    OR source_model LIKE '%CustomerSegment%'
    OR source_model LIKE '%Enterprise%';

UPDATE eav_attribute
SET frontend_model = NULL
WHERE frontend_model LIKE 'Magento\\GiftCard\\%'
    OR frontend_model LIKE '%GiftCard%'
    OR frontend_model LIKE '%TargetRule%'
    OR frontend_model LIKE '%Reward%'
    OR frontend_model LIKE '%CustomerBalance%'
    OR frontend_model LIKE '%Rma%'
    OR frontend_model LIKE '%VisualMerchandiser%'
    OR frontend_model LIKE '%Banner%'
    OR frontend_model LIKE '%CustomerSegment%'
    OR frontend_model LIKE '%Enterprise%';
EOSQL

echo "✓ Commerce-only EAV attribute models cleaned"

# Function to migrate a table with batching
migrate_eav_table_batch() {
    local table_name=$1
    local entity_table=${2:-catalog_product_entity}
    echo ""
    echo "=== Migrating $table_name ==="

    if ! table_exists "$table_name"; then
        echo "↷ Skipping (table not found): $table_name"
        return 0
    fi

    if ! table_exists "$entity_table"; then
        echo "✗ Entity table not found: $entity_table"
        exit 1
    fi
    
    # Check if entity_id column exists
    local col_exists=$(mysql_query "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='${DB_NAME}' AND TABLE_NAME='${table_name}' AND COLUMN_NAME='entity_id';")
    
    if [ "$col_exists" -eq 0 ]; then
        echo "✓ Adding entity_id column to $table_name"
        mysql_exec <<EOSQL
ALTER TABLE ${table_name}
  ADD COLUMN entity_id INT UNSIGNED DEFAULT NULL AFTER value_id,
  ADD INDEX IDX_ENTITY_ID (entity_id);
EOSQL
    else
        echo "✓ entity_id column already exists in $table_name"
    fi
    
    # Count rows that need updating
    local null_count
    null_count=$(mysql_query_last_line "SELECT COUNT(*) FROM ${table_name} WHERE entity_id IS NULL;")
    echo "Rows needing update: $null_count"

    if [ "${null_count:-0}" -le 0 ]; then
        echo "✓ All rows already have entity_id"
        return 0
    fi

    echo "Starting batch update (batch size: $BATCH_SIZE, mapping: ${entity_table}.row_id -> ${table_name}.entity_id)"
    local processed=0

    while true; do
        local current_id
        current_id=$(mysql_query_last_line "SELECT MIN(value_id) FROM ${table_name} WHERE entity_id IS NULL;")

        # When nothing is left, MIN(...) returns NULL (or empty once piped)
        if [ -z "${current_id}" ] || [ "${current_id}" = "NULL" ]; then
            break
        fi

        local next_id=$((current_id + BATCH_SIZE))
        echo -n "Processing value_ids $current_id-$next_id... "

        # IMPORTANT: ROW_COUNT() must be queried in the *same* mysql session as the UPDATE.
        local batch_count
        batch_count=$(mysql_query_last_line "
UPDATE ${table_name} eav
    JOIN ${entity_table} ent ON ent.row_id = eav.row_id
    SET eav.entity_id = ent.entity_id
WHERE eav.entity_id IS NULL
  AND eav.value_id >= ${current_id}
  AND eav.value_id < ${next_id};
SELECT ROW_COUNT();
")

        if [[ ! "$batch_count" =~ ^-?[0-9]+$ ]]; then
            echo "✗ Could not read batch rowcount (got: '$batch_count')"
            exit 1
        fi

        # ROW_COUNT() can be 0 when the range has no rows needing updates.
        if [ "$batch_count" -gt 0 ]; then
            processed=$((processed + batch_count))
        fi

        echo "✓ Updated $batch_count rows (total: $processed/$null_count)"
    done

    echo "✓ Completed $table_name"
}

migrate_rowid_table_entity_id() {
    local table_name=$1
    local entity_table=${2:-catalog_product_entity}
    echo ""
    echo "=== Migrating $table_name (row_id -> entity_id) ==="

    if ! table_exists "$table_name"; then
        echo "↷ Skipping (table not found): $table_name"
        return 0
    fi

    if ! table_exists "$entity_table"; then
        echo "✗ Entity table not found: $entity_table"
        exit 1
    fi

    # Add entity_id if needed.
    local col_exists
    col_exists=$(mysql_query_last_line "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='${DB_NAME}' AND TABLE_NAME='${table_name}' AND COLUMN_NAME='entity_id';")
    if [ "${col_exists:-0}" -eq 0 ]; then
        echo "✓ Adding entity_id column to $table_name"
        mysql_exec <<EOSQL
ALTER TABLE ${table_name}
  ADD COLUMN entity_id INT UNSIGNED DEFAULT NULL,
  ADD INDEX IDX_ENTITY_ID (entity_id);
EOSQL
    else
        echo "✓ entity_id column already exists in $table_name"
    fi

    # Backfill entity_id from row_id.
    local null_count
    null_count=$(mysql_query_last_line "SELECT COUNT(*) FROM ${table_name} WHERE entity_id IS NULL;")
    echo "Rows needing update: $null_count"
    if [ "${null_count:-0}" -le 0 ]; then
        echo "✓ All rows already have entity_id"
        return 0
    fi

    echo "Updating entity_id from ${entity_table}.row_id mapping..."
    mysql_exec <<EOSQL
UPDATE ${table_name} t
JOIN ${entity_table} ent ON ent.row_id = t.row_id
SET t.entity_id = ent.entity_id
WHERE t.entity_id IS NULL;
EOSQL

    echo "✓ Completed $table_name"
}

# Migrate product EAV tables
migrate_eav_table_batch "catalog_product_entity_datetime" "catalog_product_entity"
migrate_eav_table_batch "catalog_product_entity_decimal" "catalog_product_entity"
migrate_eav_table_batch "catalog_product_entity_int" "catalog_product_entity"
migrate_eav_table_batch "catalog_product_entity_text" "catalog_product_entity"
migrate_eav_table_batch "catalog_product_entity_varchar" "catalog_product_entity"

# Migrate product media gallery tables that are row_id-based in Commerce Cloud.
# Magento MView trigger generation expects NEW.entity_id, so these must have entity_id.
migrate_rowid_table_entity_id "catalog_product_entity_media_gallery_value" "catalog_product_entity"
migrate_rowid_table_entity_id "catalog_product_entity_media_gallery_value_to_entity" "catalog_product_entity"

# Migrate category EAV tables (Commerce Cloud exports commonly use row_id; OSS expects entity_id)
migrate_eav_table_batch "catalog_category_entity_datetime" "catalog_category_entity"
migrate_eav_table_batch "catalog_category_entity_decimal" "catalog_category_entity"
migrate_eav_table_batch "catalog_category_entity_int" "catalog_category_entity"
migrate_eav_table_batch "catalog_category_entity_text" "catalog_category_entity"
migrate_eav_table_batch "catalog_category_entity_varchar" "catalog_category_entity"

echo ""
echo "=== Verification ==="

echo "Table                               total_rows  null_count  null_%"
echo "-------------------------------------------------------------------"

verify_entity_id_table() {
    local table_name=$1
    if ! table_exists "$table_name"; then
     return 0
    fi

    local total_rows
    local null_count
    total_rows=$(mysql_query_last_line "SELECT COUNT(*) FROM ${table_name};")
    null_count=$(mysql_query_last_line "SELECT COUNT(*) FROM ${table_name} WHERE entity_id IS NULL;")

    local pct
    pct=$(awk -v n="${null_count:-0}" -v t="${total_rows:-0}" 'BEGIN { if (t==0) { printf "0.00" } else { printf "%.2f", (n/t)*100 } }')

    printf "%-35s %10s %10s %6s%%\n" "$table_name" "$total_rows" "$null_count" "$pct"
}

# Products
verify_entity_id_table "catalog_product_entity_datetime"
verify_entity_id_table "catalog_product_entity_decimal"
verify_entity_id_table "catalog_product_entity_int"
verify_entity_id_table "catalog_product_entity_text"
verify_entity_id_table "catalog_product_entity_varchar"

# Categories
verify_entity_id_table "catalog_category_entity_datetime"
verify_entity_id_table "catalog_category_entity_decimal"
verify_entity_id_table "catalog_category_entity_int"
verify_entity_id_table "catalog_category_entity_text"
verify_entity_id_table "catalog_category_entity_varchar"

echo ""
echo "✓ Migration completed successfully!"

echo ""
echo "=== Updating Coveo Connector (ensures indexers are available) ==="
SCRIPT_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" && pwd )"
if [ -f "${SCRIPT_DIR}/update_connector.sh" ]; then
    bash "${SCRIPT_DIR}/update_connector.sh"
else
    echo "⚠ update_connector.sh not found at ${SCRIPT_DIR}/update_connector.sh"
fi

echo ""
echo "=== Magento CLI steps (required for Coveo triggers/indexer) ==="
# echo "Running setup:upgrade (non-fatal if it fails)..."
# set +e
# docker exec "${PHP_CONTAINER}" bin/magento setup:upgrade
# upgrade_rc=$?
# set -e
# if [ "${upgrade_rc}" -ne 0 ]; then
#     echo "⚠ setup:upgrade failed (rc=${upgrade_rc}). Continuing; triggers/indexer steps may still work."
# fi

echo "Running cache:clean (non-fatal if it fails)..."
set +e
docker exec "${PHP_CONTAINER}" bin/magento cache:clean
cache_rc=$?
set -e
if [ "${cache_rc}" -ne 0 ]; then
    echo "⚠ cache:clean failed (rc=${cache_rc}). Continuing."
fi

echo "Setting indexer mode to schedule: coveo_products"
echo "Forcing trigger recreation by toggling realtime -> schedule"
docker exec "${PHP_CONTAINER}" bin/magento indexer:set-mode realtime coveo_products || true
docker exec "${PHP_CONTAINER}" bin/magento indexer:set-mode schedule coveo_products

echo "Reindexing: coveo_products"
set +e
docker exec "${PHP_CONTAINER}" bin/magento indexer:reindex coveo_products
reindex_rc=$?
set -e
if [ "${reindex_rc}" -ne 0 ]; then
    echo "⚠ indexer:reindex coveo_products failed (rc=${reindex_rc}). Continuing."
fi

echo "✓ Magento CLI steps completed"
