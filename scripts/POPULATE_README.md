# Product Population Scripts for Coveo Testing

This directory contains scripts to help you populate your Magento catalog with test products for Coveo Connector performance testing.

## Files

- **populate_products.php** - Core PHP script that creates products using Magento APIs
- **populate_products.sh** - Helper bash script with interactive menu and Docker support
- **POPULATE_README.md** - This file

## Quick Start

### Option 1: Using the Interactive Script (Recommended)

```bash
# Run from your host machine (outside Docker)
./populate_products.sh

# Or run from inside your Magento Docker container
docker exec -it <container_name> bash
cd /var/www/html
./populate_products.sh
```

The script will present a menu:
```
1) Populate to 100 products
2) Populate to 1,000 products
3) Populate to 10,000 products
4) Populate to 100,000 products
5) Custom count
6) Run all stages (100 → 1000 → 10000 → 100000)
```

### Option 2: Direct Command Line Usage

```bash
# Populate to specific count
./populate_products.sh 100
./populate_products.sh 1000
./populate_products.sh 10000
./populate_products.sh 100000
```

### Option 3: Run PHP Script Directly

If you prefer to run the PHP script directly inside your Docker container:

```bash
# First, copy the script to your Magento root
docker cp populate_products.php <container_name>:/var/www/html/

# Then execute
docker exec -it <container_name> php /var/www/html/populate_products.php 100
docker exec -it <container_name> php /var/www/html/populate_products.php 1000
docker exec -it <container_name> php /var/www/html/populate_products.php 10000
docker exec -it <container_name> php /var/www/html/populate_products.php 100000
```

## How It Works

### Incremental Population

The script is smart about population - it only creates the **additional** products needed to reach your target:

- If you have 2 products and run with target 100, it creates 98 products
- If you then run with target 1000, it creates 900 more products (not 1000)
- Running the same target twice won't create duplicates

### Product Details

Each test product includes:

- **SKU**: `TEST-PRODUCT-00000001` (sequential, zero-padded)
- **Name**: `Test Product 1` (sequential)
- **Status**: Enabled
- **Visibility**: Catalog and Search
- **Price**: Random between $10 and $500
- **Stock**: Random quantity 0-1000, In Stock
- **Weight**: Random 0.1-2.0 kg
- **Description**: Generic test description with product number
- **Type**: Simple product

### Performance

- Products are created in batches of 100
- Real-time progress indicator with ETA
- Automatic memory cleanup every 10 batches
- Typical performance: 5-20 products/second (depending on server)

**Expected Times** (approximate):
- 100 products: ~10-30 seconds
- 1,000 products: 1-3 minutes
- 10,000 products: 10-30 minutes
- 100,000 products: 1.5-5 hours

## Testing Workflow

### Recommended Testing Stages

1. **Start Small (100 products)**
   ```bash
   ./populate_products.sh 100
   ```
   - Test basic Coveo sync functionality
   - Verify configuration is correct
   - Check logs for any errors

2. **Medium Scale (1,000 products)**
   ```bash
   ./populate_products.sh 1000
   ```
   - Test sync performance with moderate dataset
   - Monitor memory usage
   - Verify batch processing works correctly

3. **Large Scale (10,000 products)**
   ```bash
   ./populate_products.sh 10000
   ```
   - Test with realistic catalog size
   - Monitor API rate limits
   - Check sync duration and resource usage

4. **Enterprise Scale (100,000 products)**
   ```bash
   ./populate_products.sh 100000
   ```
   - Stress test with very large catalog
   - Validate performance at scale
   - Test chunking and batch processing limits

### After Each Population

1. **Reindex** (automatically done by shell script):
   ```bash
   docker exec -it <container_name> php bin/magento indexer:reindex
   ```

2. **Clear Cache** (automatically done by shell script):
   ```bash
   docker exec -it <container_name> php bin/magento cache:flush
   ```

3. **Trigger Coveo Sync**:
   - Via Admin Panel: Catalog > Products > "Sync All Product Catalogs to Coveo"
   - Via CLI: 
     ```bash
     docker exec -it <container_name> php bin/magento coveo:fullsync
     ```

4. **Monitor Logs**:
   ```bash
   docker exec -it <container_name> tail -f var/log/CoveoConnectorLog.log
   ```

## Troubleshooting

### Container Not Found

If the script can't find your Docker container:

```bash
# List running containers
docker ps

# Set container name explicitly
export CONTAINER_NAME=your_magento_container
./populate_products.sh
```

### Memory Errors

If you encounter memory errors with large populations:

1. Increase PHP memory limit in your Docker container:
   ```bash
   docker exec -it <container_name> bash -c "echo 'memory_limit = 2G' > /usr/local/etc/php/conf.d/memory.ini"
   ```

2. Restart the container:
   ```bash
   docker restart <container_name>
   ```

### Permission Errors

If you get permission errors:

```bash
# Run from inside container as www-data user
docker exec -it -u www-data <container_name> php /var/www/html/populate_products.php 100
```

### Slow Performance

To speed up product creation:

1. Disable indexers temporarily:
   ```bash
   docker exec -it <container_name> php bin/magento indexer:set-mode schedule
   ```

2. Run population

3. Re-enable and run indexer:
   ```bash
   docker exec -it <container_name> php bin/magento indexer:set-mode realtime
   docker exec -it <container_name> php bin/magento indexer:reindex
   ```

## Cleaning Up

### Remove All Test Products

```bash
# SQL method (fastest)
docker exec -it <container_name> mysql -u root -p<password> <database_name> -e "
DELETE FROM catalog_product_entity WHERE sku LIKE 'TEST-PRODUCT-%';
"

# Then reindex
docker exec -it <container_name> php bin/magento indexer:reindex
docker exec -it <container_name> php bin/magento cache:flush
```

### Remove Specific Range

```bash
docker exec -it <container_name> mysql -u root -p<password> <database_name> -e "
DELETE FROM catalog_product_entity 
WHERE sku >= 'TEST-PRODUCT-00001000' 
  AND sku <= 'TEST-PRODUCT-00010000';
"
```

## Notes

- The script preserves your existing products (starts from current count + 1)
- Products use sequential SKUs for easy identification and cleanup
- All products are created in the default attribute set
- Products are assigned to default website and store
- Stock is managed and set to "In Stock"

## Support

For issues with:
- **This script**: Check the script output and logs
- **Magento**: Check Magento logs in `var/log/`
- **Coveo Connector**: Check `var/log/CoveoConnectorLog.log`
- **Docker**: Check Docker logs: `docker logs <container_name>`
