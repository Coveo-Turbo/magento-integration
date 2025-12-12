#!/bin/bash

# Test Coveo flow: deploy connector, update products, process changelog
# Usage: ./test_coveo_flow.sh

set -e

echo "========================================="
echo "Coveo Connector Test Flow"
echo "========================================="

echo ""
echo "1. Deploying connector..."
./update_connector.sh > /dev/null 2>&1
echo "✓ Connector deployed"

echo ""
echo "2. Updating 100 products (attribute_id=77, value += 5)..."
docker exec magento247-db-1 sh -c "mysql -h localhost -u root -pmagento magento -e \"UPDATE catalog_product_entity_decimal SET value = value + 5 WHERE attribute_id = 77 LIMIT 100;\"" 2>&1 | grep -v Warning
echo "✓ Products updated"

echo ""
echo "3. Processing changelog..."
docker exec magento247-phpfpm-1 bin/magento coveo:sync:changelog

echo ""
echo "4. Running delta sync..."
docker exec magento247-phpfpm-1 bin/magento coveo:sync:delta

echo ""
echo "5. Checking sync table..."
docker exec magento247-db-1 sh -c "mysql -h localhost -u root -pmagento magento -e \"SELECT 'Final Status:' as label, COUNT(*) as total_rows, SUM(CASE WHEN sync_status='Pending' THEN 1 ELSE 0 END) as pending, SUM(CASE WHEN sync_status='Completed' THEN 1 ELSE 0 END) as completed FROM coveo_record_sync;\"" 2>&1 | grep -v Warning

echo ""
echo "========================================="
echo "✓ Test flow completed successfully!"
echo "========================================="
