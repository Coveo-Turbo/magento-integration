#!/usr/bin/env bash

set -euo pipefail

DB_CONTAINER="${DB_CONTAINER:-magento247-db-1}"
PHP_CONTAINER="${PHP_CONTAINER:-magento247-phpfpm-1}"
DB_HOST="${DB_HOST:-localhost}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-magento}"
DB_NAME="${DB_NAME:-magento}"

mysql_query() {
  docker exec "${DB_CONTAINER}" mysql -h "${DB_HOST}" -u "${DB_USER}" -p"${DB_PASS}" "${DB_NAME}" -N -B -e "$1" 2>/dev/null
}

hr() { echo "----------------------------------------"; }
section() { echo ""; hr; echo "$1"; hr; }

section "Baseline"
state_before=$(mysql_query "SELECT version_id FROM mview_state WHERE view_id='coveo_products';" | tail -n 1)
cl_max_before=$(mysql_query "SELECT COALESCE(MAX(version_id),0) FROM coveo_products_cl;" | tail -n 1)
cl_cnt_before=$(mysql_query "SELECT COUNT(*) FROM coveo_products_cl;" | tail -n 1)
echo "mview_state.version_id: ${state_before:-<none>}"
echo "coveo_products_cl max(version_id): ${cl_max_before:-<none>}"
echo "coveo_products_cl rows: ${cl_cnt_before:-<none>}"

section "Pick a product"
# Commerce DB uses row_id; OSS uses entity_id. We'll update by row_id if present.
link_field=$(mysql_query "SELECT IF(SUM(COLUMN_NAME='row_id')>0,'row_id','entity_id') FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='${DB_NAME}' AND TABLE_NAME='catalog_product_entity' AND COLUMN_NAME IN ('row_id','entity_id');" | tail -n 1)

target=$(mysql_query "SELECT row_id, entity_id, sku FROM catalog_product_entity WHERE type_id='simple' ORDER BY entity_id ASC LIMIT 1;" | head -n 1)
if [ -z "${target}" ]; then
  echo "No simple products found; cannot poke." >&2
  exit 1
fi
row_id=$(echo "${target}" | awk '{print $1}')
entity_id=$(echo "${target}" | awk '{print $2}')
sku=$(echo "${target}" | awk '{print $3}')
echo "Using SKU=${sku} row_id=${row_id} entity_id=${entity_id} (link_field=${link_field})"

section "Update price (should fire triggers)"
price_attr_id=$(mysql_query "
SELECT ea.attribute_id
FROM eav_attribute ea
JOIN eav_entity_type et ON et.entity_type_id = ea.entity_type_id
WHERE et.entity_type_code='catalog_product'
  AND ea.attribute_code='price'
LIMIT 1;
" | tail -n 1)

if [ -z "${price_attr_id}" ]; then
  echo "Could not find price attribute_id" >&2
  exit 1
fi

echo "price attribute_id=${price_attr_id}"

# Ensure a row exists for store 0
if [ "${link_field}" = "row_id" ]; then
  mysql_query "
INSERT INTO catalog_product_entity_decimal (attribute_id, store_id, row_id, value)
SELECT ${price_attr_id}, 0, ${row_id}, 0
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM catalog_product_entity_decimal
  WHERE attribute_id=${price_attr_id} AND store_id=0 AND row_id=${row_id}
);
" >/dev/null

  mysql_query "
UPDATE catalog_product_entity_decimal
SET value = value + 1
WHERE attribute_id=${price_attr_id} AND store_id=0 AND row_id=${row_id}
LIMIT 1;
" >/dev/null
else
  # OSS-only fallback (unlikely in this DB)
  mysql_query "
INSERT INTO catalog_product_entity_decimal (attribute_id, store_id, entity_id, value)
SELECT ${price_attr_id}, 0, ${entity_id}, 0
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM catalog_product_entity_decimal
  WHERE attribute_id=${price_attr_id} AND store_id=0 AND entity_id=${entity_id}
);
" >/dev/null

  mysql_query "
UPDATE catalog_product_entity_decimal
SET value = value + 1
WHERE attribute_id=${price_attr_id} AND store_id=0 AND entity_id=${entity_id}
LIMIT 1;
" >/dev/null
fi

echo "Updated price +1 for ${sku}"

section "After poke"
state_after=$(mysql_query "SELECT version_id FROM mview_state WHERE view_id='coveo_products';" | tail -n 1)
cl_max_after=$(mysql_query "SELECT COALESCE(MAX(version_id),0) FROM coveo_products_cl;" | tail -n 1)
cl_cnt_after=$(mysql_query "SELECT COUNT(*) FROM coveo_products_cl;" | tail -n 1)
echo "mview_state.version_id: ${state_after:-<none>}"
echo "coveo_products_cl max(version_id): ${cl_max_after:-<none>}"
echo "coveo_products_cl rows: ${cl_cnt_after:-<none>}"

section "Last changelog rows"
mysql_query "SELECT version_id, entity_id FROM coveo_products_cl ORDER BY version_id DESC LIMIT 5;" | cat

section "Run changelog command"
docker exec "${PHP_CONTAINER}" bin/magento coveo:sync:changelog | tail -n 40

echo ""
echo "Done"