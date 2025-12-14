#!/usr/bin/env bash

set -euo pipefail

DB_CONTAINER="${DB_CONTAINER:-magento247-db-1}"
DB_HOST="${DB_HOST:-localhost}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-magento}"
DB_NAME="${DB_NAME:-magento}"

mysql_query() {
  docker exec "${DB_CONTAINER}" mysql -h "${DB_HOST}" -u "${DB_USER}" -p"${DB_PASS}" "${DB_NAME}" -N -B -e "$1" 2>/dev/null || true
}

echo "DB: ${DB_CONTAINER}/${DB_NAME}"

echo "Ping:"
mysql_query "SELECT 'ok' AS ping;" | head -n 1

echo ""
echo "Before counts (Magento\\GiftCard\\% refs):"
mysql_query "
SELECT 'backend_model' AS col, COUNT(*) AS cnt FROM eav_attribute WHERE backend_model LIKE 'Magento\\\\GiftCard\\\\%'
UNION ALL
SELECT 'source_model', COUNT(*) FROM eav_attribute WHERE source_model LIKE 'Magento\\\\GiftCard\\\\%'
UNION ALL
SELECT 'frontend_model', COUNT(*) FROM eav_attribute WHERE frontend_model LIKE 'Magento\\\\GiftCard\\\\%';
" | cat

echo ""
echo "Sample offending rows (up to 20):"
mysql_query "
SELECT attribute_id, attribute_code, backend_model
FROM eav_attribute
WHERE backend_model LIKE 'Magento\\\\GiftCard\\\\%'
ORDER BY attribute_id
LIMIT 20;
" | cat

echo ""
echo "Applying cleanup updates..."

cat <<'EOSQL' | docker exec -i "${DB_CONTAINER}" mysql -h "${DB_HOST}" -u "${DB_USER}" -p"${DB_PASS}" "${DB_NAME}" 2>/dev/null
UPDATE eav_attribute
SET backend_model = NULL
WHERE backend_model = 'Magento\\GiftCard\\Model\\Attribute\\Backend\\Giftcard\\Amount'
   OR backend_model LIKE 'Magento\\GiftCard\\%'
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
   OR frontend_model LIKE '%TargetRule%'
   OR frontend_model LIKE '%Reward%'
   OR frontend_model LIKE '%CustomerBalance%'
   OR frontend_model LIKE '%Rma%'
   OR frontend_model LIKE '%VisualMerchandiser%'
   OR frontend_model LIKE '%Banner%'
   OR frontend_model LIKE '%CustomerSegment%'
   OR frontend_model LIKE '%Enterprise%';
EOSQL

echo "✓ Updates applied"

echo ""
echo "After counts (Magento\\GiftCard\\% refs):"
mysql_query "
SELECT 'backend_model' AS col, COUNT(*) AS cnt FROM eav_attribute WHERE backend_model LIKE 'Magento\\\\GiftCard\\\\%'
UNION ALL
SELECT 'source_model', COUNT(*) FROM eav_attribute WHERE source_model LIKE 'Magento\\\\GiftCard\\\\%'
UNION ALL
SELECT 'frontend_model', COUNT(*) FROM eav_attribute WHERE frontend_model LIKE 'Magento\\\\GiftCard\\\\%';
" | cat

echo ""
echo "Done"
