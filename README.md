# Coveo Connector for Magento 2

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

#### Admin Panel Button

The easiest way to manually trigger a full synchronization is through the admin panel:

1. Navigate to **Catalog > Products** in the Magento Admin Panel
2. Click the **Sync All Product Catalogs to Coveo** button in the page header
3. The system will initiate a full synchronization for all configured stores and shared catalogs
4. Monitor the progress in `var/log/coveo_connector.log`

#### Programmatic Synchronization

You can also trigger synchronization programmatically:

```php
use Coveo\CoveoConnector\Model\Sync\ProductSync;

// Inject ProductSync via dependency injection
$productSync = $objectManager->create(ProductSync::class);

// Full sync (all stores)
$productSync->runFullSync();

// Delta sync for updates
$productSync->processDeltaSync('U');

// Delta sync for deletes
$productSync->processDeltaSync('D');

// Execute delta sync
$productSync->runDeltaSync();
```

### Database Tables

The extension creates dedicated sync tables for each store:
- `coveo_record_sync_{store_code}` - Store-level product sync data
- `coveo_record_sync_sharedcatalog_{catalog_id}` - B2B shared catalog sync data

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
   - Review logs in `var/log/coveo_connector.log`

2. **API Connection Issues**
   - Verify API credentials in configuration
   - Check network connectivity to Coveo platform
   - Review API rate limits



### Logging

Enable debug mode for detailed logging:
- Log file location: `var/log/coveo_connector.log`
- Email notifications for critical errors
- Performance metrics for sync operations

### Support Commands

Check module status:
```bash
bin/magento module:status Coveo_CoveoConnector
```

View cron job status:
```bash
bin/magento cron:status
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
- Check log files for error details: `var/log/coveo_connector.log`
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

---

### Version 1.1.0
- Improve batching process
- New Coveo Sync UI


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

### Version 2.1.0
- Introduced ValueProviders overlay structure

### Version 2.1.1
- Introduced coveo:sync:unlock command


**Note**: This extension requires a valid Coveo Cloud Platform subscription and proper API credentials. Contact Coveo for platform access and API key generation.
