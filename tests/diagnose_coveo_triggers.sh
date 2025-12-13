#!/usr/bin/env bash

set -euo pipefail

DB_CONTAINER="${DB_CONTAINER:-magento247-db-1}"
PHP_CONTAINER="${PHP_CONTAINER:-magento247-phpfpm-1}"
DB_HOST="${DB_HOST:-localhost}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-magento}"
DB_NAME="${DB_NAME:-magento}"

MODE="diagnose"
if [[ "${1:-}" == "--fix" ]]; then
  MODE="fix"
fi

mysql_query() {
  docker exec "${DB_CONTAINER}" mysql -h "${DB_HOST}" -u "${DB_USER}" -p"${DB_PASS}" "${DB_NAME}" -N -B -e "$1" 2>/dev/null || true
}

magento() {
  docker exec "${PHP_CONTAINER}" bin/magento "$@" 2>/dev/null || true
}

hr() {
  echo "----------------------------------------"
}

section() {
  echo ""
  hr
  echo "$1"
  hr
}

section "Containers"
docker ps --format '{{.Names}}' 2>/dev/null | grep -E 'magento247-(db|phpfpm|redis)-1' | sort || true

section "Indexer (coveo_products)"
echo "mode:   $(magento indexer:show-mode coveo_products | head -n 1)"
echo "status: $(magento indexer:status coveo_products | head -n 1)"

section "Changelog tables"
mysql_query "SHOW TABLES LIKE 'coveo%_cl';" | head -n 20

section "mview_state (coveo*)"
mysql_query "SELECT view_id, status, updated, version_id FROM mview_state WHERE view_id LIKE 'coveo%';" | head -n 20

section "mview_subscription (coveo_products)"
mysql_query "SELECT view_id, table_name FROM mview_subscription WHERE view_id='coveo_products' ORDER BY table_name;" | head -n 50

section "Triggers writing to coveo_products_cl"
mysql_query "
SELECT TRIGGER_NAME, EVENT_OBJECT_TABLE
FROM INFORMATION_SCHEMA.TRIGGERS
WHERE TRIGGER_SCHEMA = DATABASE()
  AND ACTION_STATEMENT LIKE '%coveo_products_cl%'
ORDER BY EVENT_OBJECT_TABLE, TRIGGER_NAME
LIMIT 60;
" | cat

echo ""
echo "Trigger count (any coveo in name or body):"
mysql_query "
SELECT COUNT(*)
FROM INFORMATION_SCHEMA.TRIGGERS
WHERE TRIGGER_SCHEMA = DATABASE()
  AND (TRIGGER_NAME LIKE '%coveo%' OR ACTION_STATEMENT LIKE '%coveo%');
" | tail -n 1

section "Schema checks (entity_id columns)"
for t in \
  catalog_product_entity_media_gallery_value \
  catalog_product_entity_media_gallery_value_to_entity \
  catalog_product_entity_int \
  catalog_product_entity_decimal \
  catalog_product_entity_varchar \
  catalog_product_entity_text \
  catalog_product_entity_datetime
do
  has_entity_id=$(mysql_query "SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='${DB_NAME}' AND TABLE_NAME='${t}' AND COLUMN_NAME='entity_id';" | tail -n 1)
  printf "%-55s entity_id=%s\n" "${t}" "${has_entity_id:-?}"
done

section "Quick signal: changelog rows"
# If this table exists, changes should accumulate here for scheduled indexers.
cl_exists=$(mysql_query "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA='${DB_NAME}' AND TABLE_NAME='coveo_products_cl';" | tail -n 1)
if [[ "${cl_exists:-0}" == "1" ]]; then
  echo "coveo_products_cl rows: $(mysql_query 'SELECT COUNT(*) FROM coveo_products_cl;' | tail -n 1)"
else
  echo "coveo_products_cl: MISSING"
fi

if [[ "${MODE}" == "fix" ]]; then
  section "Fix: force schedule mode + recreate triggers"
  echo "Running: setup:upgrade"
  magento setup:upgrade | tail -n 20
  echo "Running: cache:clean"
  magento cache:clean | tail -n 20
  echo "Forcing trigger recreation by toggling realtime -> schedule: coveo_products"
  magento indexer:set-mode realtime coveo_products | tail -n 20
  magento indexer:set-mode schedule coveo_products | tail -n 20
  echo "Running: indexer:reindex coveo_products"
  magento indexer:reindex coveo_products | tail -n 20

  section "Re-check trigger count"
  mysql_query "
SELECT COUNT(*)
FROM INFORMATION_SCHEMA.TRIGGERS
WHERE TRIGGER_SCHEMA = DATABASE()
  AND ACTION_STATEMENT LIKE '%coveo_products_cl%';
" | tail -n 1
fi

section "Done"
echo "If trigger count is 0 and indexer mode is schedule, the usual cause is a schema mismatch (missing expected columns like entity_id) preventing trigger creation."