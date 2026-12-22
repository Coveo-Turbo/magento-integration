# Coveo Connector for Magento 3.0.0-beta

> **Beta:** version 3.0.0-beta adds the Atomic for Commerce storefront UI. See the [3.0.0-beta release notes](#version-300-beta).

## Overview

The Coveo Connector is a Magento 2 extension that integrates your e-commerce store with the Coveo Search Platform. This extension enables automatic synchronization of product data, categories, and inventory information to provide enhanced search and discovery capabilities for your customers.

**Last tested on Magento version 2.4.7+**

## Features

- **Product Data Synchronization**: Automatically sync product information including names, descriptions, prices, categories, and inventory status
- **Multi-Store Support**: Support for multiple stores and store views with individual configuration
- **B2B Commerce Integration**: Full support for Adobe Commerce B2B shared catalogs (Community Edition compatible)
- **Real-time Delta Sync**: Incremental updates to keep your Coveo index current with product changes
- **Batch Processing**: Configurable batch sizes for efficient large-scale data synchronization
- **Category Hierarchy**: Support for multi-level category structures and URLs
- **Product Variants**: Handle configurable, bundle, and grouped product relationships
- **Email Notifications**: Optional email alerts for synchronization status and errors
- **Comprehensive Logging**: Detailed logging for troubleshooting and monitoring
- **Storefront UI (beta)**: Coveo Atomic for Commerce search box, search results page, category listing pages and event tracking
- **Listing Page Sync (beta)**: Create Merchandising Hub listing pages from Magento categories

## Requirements

- Magento 2.4.x
- PHP 8.1 or higher
- Valid Coveo Cloud Platform account
- Coveo Push API credentials

## Installation

### Manual Installation

1. Extract the extension files to `app/code/Coveo/CoveoConnector/`
2. Run the following commands:

```bash
bin/magento module:enable Coveo_CoveoConnector
bin/magento setup:upgrade
bin/magento setup:di:compile
bin/magento setup:static-content:deploy
bin/magento cache:flush
```

## Configuration

### 1. Basic Configuration

Navigate to **Admin Panel > Stores > Configuration > Coveo > Connector Settings**

#### General Settings
- **Enable Module**: Enable/disable the Coveo Connector
- **Platform URL**: Your Coveo Cloud Platform URL
- **Organization ID**: Your Coveo organization identifier

#### Store-Specific Configuration

**Important**: API Key and Source ID must be configured separately for each store view to ensure proper data isolation and synchronization.

To configure per store:
1. In the configuration page, switch the **Store View** selector (top left) to the specific store you want to configure
2. Uncheck "Use Website" or "Use Default" for the following settings:
   - **Source ID**: The unique Coveo source ID for this specific store
   - **API Key**: The Coveo Push API key for this specific store (encrypted and stored securely)
3. Repeat this process for each store view in your Magento installation

- **Push API URL**: The Coveo Push API endpoint (can be shared across stores)

#### Data Index Configuration
- **Enable Product Data Index**: Toggle product synchronization
- **Full Sync Store Level Batch Size**: Number of products per batch for full synchronization
- **Delta Sync Store Level Batch Size**: Number of products per batch for incremental updates
- **Full Sync Shared Catalog Batch Size**: Batch size for B2B shared catalog synchronization
- **Delta Sync Shared Catalog Batch Size**: Batch size for B2B shared catalog incremental updates


### 2. Field Mapping

Configure which product attributes to include in the Coveo index:

- Product Name (`name`)
- SKU (`sku`)
- Description (`description`)
- Short Description (`short_description`)
- Price (`price`)
- Categories (`category_ids`)
- Images (`image`)
- Thumbnails (`thumbnail`)
- Custom Attributes

### 3. Debug Configuration

- **Debug Mode**: Enable detailed logging
- **Email Notifications**: Configure email alerts for sync status
- **Email Template**: Customize notification email template
- **Sender/Receiver Email**: Set notification email addresses

## Usage

### Cron Jobs

The extension includes several cron jobs for automated synchronization:

#### Full Synchronization
- **Store Level**: `full_sync_store_cron_job`
- **Shared Catalog Level**: `full_sync_sharedcatalog_cron_job`

#### Delta Synchronization
- **Store Level**: `delta_sync_store_cron_job`
- **Shared Catalog Level**: `delta_sync_sharedcatalog_cron_job`

### Manual Synchronization

#### CLI Commands

The extension provides command-line tools for manual control of synchronization:

**Start Full Sync:**
```bash
bin/magento coveo:sync:full
```
Initiates a full product synchronization for all stores with batch processing. Monitor progress in:
- Log file: `var/log/CoveoConnectorLog.log`
- Admin UI: **Coveo > Sync Monitor**

**Stop Running Sync:**
```bash
bin/magento coveo:sync:stop
```
Gracefully stops a running synchronization. The sync will complete the current batch before stopping.

**View Sync Progress:**
Navigate to **Coveo > Sync Monitor** in the admin panel to view real-time progress with:
- Current batch and completion percentage
- Estimated time remaining
- Total products synced
- Retry and throttle status
- Progress bar with live updates (auto-refreshes every 5 seconds)

#### Admin Panel Button

Trigger synchronization through the admin panel:

1. Navigate to **Catalog > Products** in the Magento Admin Panel
2. Click the **Sync All Product Catalogs to Coveo** button in the page header
3. The system will initiate a full synchronization for all configured stores and shared catalogs
4. Monitor the progress in **Coveo > Sync Monitor** or `var/log/CoveoConnectorLog.log`

#### Sync Monitor UI

Access the Sync Monitor at **Coveo > Sync Monitor** to:
- View real-time sync progress with visual progress bar
- Monitor batch completion and ETA
- Stop a running sync with the **Stop Sync** button
- View detailed sync statistics including retries and throttle events
- Manually refresh progress with **Refresh Now** button

#### Programmatic Synchronization

You can also trigger synchronization programmatically:

```php
use Coveo\CoveoConnector\Model\Sync\ProductSync;

// Inject ProductSync via dependency injection
$productSync = $objectManager->create(ProductSync::class);

// Full sync (Staging phase)
$productSync->stageFullSyncData();

// Full sync (Execution phase)
$productSync->runFullSync();

// Delta sync (Orchestrated)
$productSync->processDeltaSync('U'); // Updates
$productSync->processDeltaSync('D'); // Deletes

// Delta sync (Execution)
$productSync->runDeltaSync();
```

### Database Tables

The extension creates dedicated sync tables for each store:
- `coveo_record_sync_{store_code}` - Store-level product sync data

## API Integration

### Coveo Push API

The extension integrates with the following Coveo APIs:

- **Stream API**: For batch data uploads
- **File Container API**: For large dataset management
- **Source Management**: For source configuration

### Data Format

Products are synchronized in Coveo's expected JSON format:

```json
{
  "documentId": "https://store.com/product-url",
  "permanentid": "123",
  "ec_name": "Product Name",
  "ec_skus": "product-sku",
  "ec_price": 99.99,
  "ec_in_stock": true,
  "ec_category": "Category1; Category2",
  "ec_images": "https://store.com/image.jpg",
  "objecttype": "Product",
  "store_id": 1
}
```

## Troubleshooting

### Common Issues

1. **Sync Tables Not Created**
   - Check if module is properly installed and enabled
   - Verify database permissions
   - Review logs in `var/log/CoveoConnectorLog.log`

2. **API Connection Issues**
   - Verify API credentials in configuration
   - Check network connectivity to Coveo platform
   - Review API rate limits

3. **Sync Not Stopping**
   - The sync completes the current batch before stopping (graceful shutdown)
   - Check **Coveo > Sync Monitor** for status updates
   - Review logs for stop confirmation: `var/log/CoveoConnectorLog.log`

4. **Progress Not Showing in Sync Monitor**
   - Ensure cache is enabled (progress uses Magento cache)
   - Verify sync was started via CLI or admin button (not cron)
   - Check browser console for JavaScript errors



### Logging

Enable debug mode for detailed logging:
- Log file location: `var/log/CoveoConnectorLog.log`
- Email notifications for critical errors
- Performance metrics for sync operations
- Real-time progress tracking in admin UI

### Support Commands

Check module status:
```bash
bin/magento module:status Coveo_CoveoConnector
```

View available Coveo commands:
```bash
bin/magento list coveo
```

View cron job status:
```bash
bin/magento cron:status
```

Stop a running sync:
```bash
bin/magento coveo:sync:stop
```

## Architecture

### Key Components

- **Helper/Data.php**: Core helper with configuration and utility methods
- **Model/ProductSync.php**: Main synchronization logic
- **Model/CoveoStreamApi.php**: Coveo API communication
- **Cron/**: Scheduled synchronization jobs
- **Observer/**: Event-driven product updates
- **Logger/**: Custom logging functionality

### Data Flow

1. **Product Changes** → **Observer Events** → **Sync Queue**
2. **Cron Jobs** → **Batch Processing** → **Coveo API**
3. **API Response** → **Status Updates** → **Logging/Notifications**

### Product Types Supported

- **Simple Products**: Basic product synchronization
- **Configurable Products**: Parent-child variant relationships
- **Bundle Products**: Product bundles and their components
- **Grouped Products**: Product groupings and associations
- **Virtual Products**: Non-physical products

## Compatibility

- **Magento Open Source**: 2.4.x
- **Adobe Commerce**: 2.4.x
- **Adobe Commerce B2B**: Full shared catalog support
- **PHP Versions**: 8.1, 8.2, 8.3
- **Databases**: MySQL 8.0+, MariaDB 10.4+

## Contributing

1. Fork the repository
2. Create a feature branch
3. Make your changes
4. Add tests if applicable
5. Submit a pull request

## License

This extension is licensed under the terms specified in the LICENSE.txt file.

## Support

For technical support:
- Review the troubleshooting section
- Check log files for error details: `var/log/CoveoConnectorLog.log`
- Monitor sync progress in **Coveo > Sync Monitor**
- Use CLI commands for manual control and debugging
- Contact Coveo support with API-related issues
- Submit issues to the project repository

## Changelog

### Version 1.0.0
- Initial release
- Product synchronization
- Multi-store support
- B2B shared catalog integration
- Configurable batch processing
- Email notifications
- Community Edition compatibility

### Version 1.1.0
- Improved batching process with exponential backoff retry logic
- New **Coveo Sync Monitor** admin UI with real-time progress tracking
- CLI command: `bin/magento coveo:sync:full` for manual synchronization
- CLI command: `bin/magento coveo:sync:stop` for graceful sync termination
- Visual progress bar with percentage and ETA calculations
- Automatic throttle detection and display
- Enhanced logging with detailed batch processing information
- Cache-based progress tracking (2-hour lifetime)
- Admin UI stop button for user-initiated sync cancellation

### Version 1.2.0
- Improve batching process
- Fix issue with CLI command for full sync 
- Fix issues related to Coveo jobs monitoring

### Version 1.3.0
- Added support and configuration options for dictionary fields
- Improved product synchronization logic 
- Enhanced UI/UX for the Product Sync Monitoring
- Introduced a configuration option to disable refresh schedules
- Improved error handling

### Version 1.4.0
- Added configurable category filter settings for the Coveo integration
- Introduced recursive category processing and a debug product limit
- Fix issue with dropdowns fields to index labels instead of IDs
- Added tracking of child SKUs for parent products
- Improved indexing performance
- Added Product Type metadata

### Version 1.5.0
- Improved indexing performance
- Cleaned up of indexing logs
- Added min/max price handling for configurable product variants

### Version 1.6.0
- Normalized boolean values 
- Fix issue with incremental indexing 


### Version 1.7.0
- Changed coveoDocumentId to product://id format to avoid duplicate items after sync:delta
- Fixed issue with removal of disabled products from index during sync:delta
- Set setup_version='1.7' in module.xml (note that "bin/magento setup:upgrade" is required after connector update)


### Version 1.7.1
- Block concurrent execution of delta/changelog/full operationm
- Extend stop operation to changelog and delta
- Set setup_version='1.7.1' in module.xml (note that "bin/magento setup:upgrade" is required after connector update)

### Version 1.7.2
- Fix permanentid mapping fdor ML models (set to sku and remove leading dots)

### Version 2.0.0
- Performance improvements through optimized batching
- Increased test coverage
- Refactored codebase for improved readability and maintainability
- Enhanced error handling and stability

### Version 2.0.1
- Fixed a delta sync edge case that could trigger an undefined array key in parent/child variant processing

### Version 3.0.0-beta
**Beta release.** The storefront UI is new and Atomic for Commerce is itself in open beta. Test on a staging site before production. Run `bin/magento setup:upgrade` after updating.

#### Breaking change

**Breaking change: field prefix `cat_` is now `ec_`.** Fields built from Magento attributes were named `cat_<attribute>` (for example `cat_brand`). They are now named `ec_<attribute>` (for example `ec_brand`). This also applies to the category level fields (`cat_category_level_1_name` becomes `ec_category_level_1_name`) and to the shared catalog price field. A new setting, **Custom Field Prefix** in General Configuration, controls the prefix. Nothing is migrated for you. Before you upgrade an existing install, do one of these:
  - **Keep the old names:** set **Custom Field Prefix** to `cat_` right after the upgrade, before any sync runs (or set `coveoconnector/general/field_prefix` to `cat_` with `bin/magento config:set`). Nothing else changes.
  - **Move to the new names:** create the `ec_` fields in your Coveo organization (Content > Fields), update facets, listing rules, ranking rules and query pipelines that use `cat_` fields, re-select your **Dictionary Fields** in the admin, then run a full sync. Fields with the old prefix stay in the index until the full sync replaces the documents.
  - If you do neither, the next sync sends `ec_` fields. Coveo drops values for fields that do not exist in your organization, so those values vanish from the index.

- New storefront UI built with Coveo Atomic for Commerce (off by default, per store view): search box with query suggestions, instant products and recent queries, search results page at `/coveoui/search` with facets, sort and pagination, and optional Coveo product listing on category pages
- Magento's default search box (and, if enabled, category product list and layered navigation) is replaced when the UI is on
- New admin group **Storefront UI (Atomic for Commerce)**: enable, search token API key, search hub, tracking ID, Atomic version, token lifetime, category pages, sample mode
- Search tokens are created on the server at `/coveoui/token`, so no API key reaches the browser
- Sample mode for testing with Coveo's public sample organization (not for production)
- Event tracking with Headless for Commerce: product view, add to cart, quantity change, remove from cart and purchase. Search and click events come from Atomic. Tracking is off in sample mode
- New command `bin/magento coveo:listing:sync [--store=<code>] [--apply]` creates and updates Merchandising Hub listing pages from Magento categories. Dry run by default. New admin group **Listing Page Sync (Merchandising Hub)**
- New setting **Custom Field Prefix** (default `ec_`) sets the prefix of the Coveo fields built from Magento attributes. See the breaking change above
- Known limits: Luma theme only (Hyva not tested), no server-side rendering, the old `/catalogsearch/result` page is not redirected, event product ID is the SKU

---

**Note**: This extension requires a valid Coveo Cloud Platform subscription and proper API credentials. Contact Coveo for platform access and API key generation.
