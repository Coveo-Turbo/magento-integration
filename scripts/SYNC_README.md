# Cloud to Local Sync Scripts

This directory contains scripts to sync your local Magento Docker instance with Magento Cloud environments. These scripts help you replicate production/staging data locally for development and testing.

## Overview

**tests/magento_cloud_sync.sh** - Comprehensive sync script with selective options and media sync capabilities

## Prerequisites

- SSH access to Magento Cloud environment
- SSH keys configured for passwordless authentication
- Docker containers running locally (magento247-phpfpm-1, magento247-db-1)
- Sufficient disk space for database dumps

## Quick Start

### Basic Sync (Recommended for first-time use)

```bash
./tests/magento_cloud_sync.sh
```

This will:
1. Backup your local database
2. Export complete database from cloud
3. Import products and configuration to local
4. Clean up third-party extension references
5. Update base URLs for local environment
6. Reindex and clear cache
7. Fix Redis sessions and create admin user (admin/Admin123!)

### Sync with Options

```bash
# Sync everything including media files
./tests/magento_cloud_sync.sh --with-media

# Sync only products (skip store config)
./tests/magento_cloud_sync.sh --products-only

# Sync only store config (skip products)
./tests/magento_cloud_sync.sh --skip-products
```

## Available Options

| Option | Description |
|--------|-------------|
| `--with-media` | Also sync media files from pub/media directory |
| `--products-only` | Only sync products, skip store configuration |
| `--skip-products` | Only sync store configuration, skip products |
| `--help` | Show help message |

## What Gets Synced

### Products and Catalog Data
- Product entities and attributes
- Product variants (configurable, bundle, grouped)
- Product options and custom options
- Product images and media gallery
- Product links (related, upsell, cross-sell)
- Category assignments
- Inventory/stock data
- Product pricing
- URL rewrites for products

### Store Configuration (if not using --products-only)
- Store views
- Store groups
- Website configuration
- Core configuration data

### Media Files (with --with-media flag)
- Product images
- Category images
- Other media assets
- Excludes: cache, tmp directories

## What Does NOT Get Synced

- Customer data
- Orders and sales data
- Admin users
- CMS pages and blocks
- Categories (except product-category assignments)
- Third-party extension data (unless explicitly included)

## SSH Host Configuration

The scripts read available SSH hosts from `tests/ssh_hosts.md`. Format:

```
1.ent-izd7dnu5hj7jm-staging3-nf5kgsq@ssh.ap-3.magento.cloud
2.ent-izd7dnu5hj7jm-staging3-nf5kgsq@ssh.ap-3.magento.cloud
3.ent-izd7dnu5hj7jm-staging3-nf5kgsq@ssh.ap-3.magento.cloud
```

The script will present a menu to select which host to sync from.

## Local Environment Configuration

Default configuration (modify in script if different):

```bash
LOCAL_CONTAINER="magento247-phpfpm-1"
LOCAL_DB_CONTAINER="magento247-db-1"
LOCAL_DB_NAME="magento"
LOCAL_DB_USER="magento"
LOCAL_DB_PASS="magento"
```

## Safety Features

### Automatic Backup
Before any destructive operations, the script creates a backup:
```
temp_sync/local_backup_YYYYMMDD_HHMMSS.sql.gz
```

### Restore from Backup
If something goes wrong, restore using:
```bash
gunzip -c temp_sync/local_backup_*.sql.gz | \
  docker exec -i magento247-db-1 \
  mysql -umagento -pmagento magento
```

### Confirmation Prompts
Scripts require explicit confirmation before proceeding with destructive operations.

## Workflow Examples

### Use Case 1: Fresh Start with Production Data

```bash
# Full sync with media
./tests/magento_cloud_sync.sh --with-media
```

**Result:** Complete replica of production environment locally

### Use Case 2: Test Catalog Changes

```bash
# Sync only products
./tests/magento_cloud_sync.sh --products-only
```

**Result:** Latest products while keeping your local configuration

### Use Case 3: Update Store Configuration

```bash
# Sync only configuration
./tests/magento_cloud_sync.sh --skip-products
```

**Result:** Latest store settings while keeping your test products

### Use Case 4: Quick Product Refresh

```bash
# Basic sync (no media)
./tests/magento_cloud_sync.sh
```

**Result:** Fast sync without large media files

## Performance Considerations

### Sync Times (approximate)

| Operation | Small Catalog | Medium Catalog | Large Catalog |
|-----------|---------------|----------------|---------------|
| Product data | 1-2 min | 5-10 min | 30-60 min |
| Media files | 5-10 min | 30-60 min | 2-4 hours |

### Disk Space Requirements

- Database dump: 100MB - 5GB (compressed)
- Media files: 500MB - 50GB
- Temp files: 2x database size
- Backup: Same as database size

**Tip:** Use `--products-only` to avoid syncing large configuration data if not needed.

## Troubleshooting

### SSH Connection Issues

```bash
# Test SSH connection manually
ssh 1.ent-izd7dnu5hj7jm-staging3-nf5kgsq@ssh.ap-3.magento.cloud "echo 'Connection OK'"

# Check SSH keys
ssh-add -l

# Add key if needed
ssh-add ~/.ssh/id_rsa
```

### Database Import Errors

If import fails with foreign key constraints:

```bash
# The scripts handle this automatically with:
SET FOREIGN_KEY_CHECKS = 0;
# ... import ...
SET FOREIGN_KEY_CHECKS = 1;
```

### Docker Container Not Found

```bash
# List running containers
docker ps

# Update script with correct container names
# Edit LOCAL_CONTAINER and LOCAL_DB_CONTAINER variables
```

### Out of Disk Space

```bash
# Clean up old temp files
rm -rf temp_sync/

# Clean up old Docker volumes
docker system prune -a --volumes

# Check available space
df -h
```

### Media Sync is Slow

Media sync can take hours for large catalogs. Options:

```bash
# Skip media entirely
./sync_from_cloud_advanced.sh

# Or sync media separately in background
nohup rsync -avz REMOTE:pub/media/ LOCAL/pub/media/ &
```

### Reindex Fails

```bash
# Run reindex manually if automatic reindex fails
docker exec magento247-phpfpm-1 bin/magento indexer:reindex

# Or reindex specific indexers
docker exec magento247-phpfpm-1 bin/magento indexer:reindex catalog_product_price
docker exec magento247-phpfpm-1 bin/magento indexer:reindex catalogsearch_fulltext
```

## Post-Sync Checklist

After running sync, verify:

1. **Site Loads**
   ```bash
   open http://localhost/
   ```

2. **Products Visible**
   - Check frontend product listings
   - Check admin catalog

3. **Images Display**
   - Verify product images load
   - Check media gallery

4. **Search Works**
   ```bash
   docker exec magento247-phpfpm-1 bin/magento indexer:status
   ```

5. **Configuration Correct**
   - Verify base URLs are set to localhost
   - Check store view settings

## Advanced Usage

### Custom Table Selection

Edit the script to add/remove tables:

```bash
# In tests/magento_cloud_sync.sh, modify:
TABLES_TO_EXPORT="catalog_product_% cataloginventory_% your_custom_table_%"
```

### Sync Specific Store View

```bash
# After sync, keep only specific store data
docker exec -i magento247-db-1 mysql -umagento -pmagento magento <<EOF
DELETE FROM store WHERE store_id NOT IN (0, 1, 2);
-- Adjust store_id values as needed
EOF
```

### Sync Without Deleting Products

If you want to merge instead of replace:

```bash
# Comment out the "Delete Local Products" section in the script
# Or manually skip by editing the script
```

## Cleanup

```bash
# Remove temporary files
rm -rf temp_sync/

# Keep only the most recent backup
ls -t temp_sync/local_backup_*.sql.gz | tail -n +2 | xargs rm
```

## Security Notes

⚠️ **Important:**

- Never commit database dumps to version control
- Keep `temp_sync/` in `.gitignore`
- Remote instances are treated as READ-ONLY
- No data is ever written back to cloud
- Backups contain sensitive data - protect them

## Integration with Coveo Connector

After syncing, test Coveo integration:

```bash
# Run full sync
docker exec magento247-phpfpm-1 bin/magento coveo:fullsync

# Or run delta sync
docker exec magento247-phpfpm-1 bin/magento coveo:deltasync

# Monitor sync progress
docker exec magento247-phpfpm-1 bin/magento coveo:monitor
```

## Scripts Reference

### tests/magento_cloud_sync.sh
- **Purpose:** Complete cloud-to-local sync with selective options
- **Use when:** You want to replicate cloud environment locally
- **Options:** Full sync, products-only, config-only, with/without media
- **Time:** 2 minutes - 4 hours depending on options and data size
- **Features:** Automatic cleanup, Redis session fix, admin user creation

## Support

For issues:

1. Check the troubleshooting section above
2. Review script output for error messages
3. Verify Docker containers are running
4. Test SSH connection manually
5. Check disk space availability

## Related Documentation

- [POPULATE_README.md](POPULATE_README.md) - Scripts for generating test products
- [README.md](README.md) - Coveo Connector documentation
- [tests/ssh_hosts.md](tests/ssh_hosts.md) - Available SSH hosts for sync

## Version History

- **v1.0** - Initial release with basic sync
- **v1.1** - Added advanced sync with selective options
- **v1.2** - Added media sync capability
- **v1.3** - Added automatic host selection from tests/ssh_hosts.md
- **v2.0** - Unified to single script (tests/magento_cloud_sync.sh), added Redis session cleanup and admin user creation
