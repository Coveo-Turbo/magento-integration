# Coveo Field Configuration Updater

Python script to check and update Coveo field mappings in Magento based on the CSV schema.

## Purpose

This script automates the process of:
1. Reading required fields from the CSV spreadsheet
2. Checking current Magento Coveo configuration
3. Identifying missing fields
4. Updating the configuration after user confirmation

## Requirements

- Python 3.6+
- SSH access to Magento Cloud server
- CSV schema file at: `../../temp/Coveo@Total Tools Catalog Structure Worksheet - Schema.csv`

## Usage

```bash
# From the magentointegration directory
./update_coveo_fields.py

# Or from anywhere
python3 /path/to/update_coveo_fields.py
```

## What It Does

1. **Parses CSV Schema**: Extracts all `ec_ttl_` fields that have `TRUE` in any of these columns:
   - Facetable
   - Facet Generator Candidate
   - Sortable
   - Free Text Searchable
   - Result Template

2. **Connects to Magento**: Retrieves current field configuration via SSH

3. **Analyzes Gaps**: Compares expected vs. actual fields and shows:
   - Missing field names
   - Their Coveo field equivalents
   - Their capabilities (Facetable, Sortable, etc.)

4. **Confirms Update**: Asks for user confirmation before making changes

5. **Updates Config**: Adds missing fields to `coveoconnector/field_configuration_tab/fields_to_map`

6. **Verifies**: Confirms all fields were added successfully

## Example Output

```
================================================================================
COVEO FIELD CONFIGURATION CHECKER
================================================================================

Step 1: Parsing CSV spreadsheet...
✓ Found 21 required ec_ttl_ fields in CSV

Step 2: Retrieving current Magento configuration...
✓ Retrieved configuration: 42 fields configured

Step 3: Comparing configurations...
⚠ Found 9 missing fields!

================================================================================
MISSING FIELDS ANALYSIS
================================================================================

  • brushless_brushed
    Coveo field: ec_ttl_brushless_brushed
    Capabilities: Facet Generator Candidate

  • combo_kit
    Coveo field: ec_ttl_combo_kit
    Capabilities: Sortable

...

================================================================================
UPDATE CONFIRMATION
================================================================================

Current fields: 42
Fields to add: 9
Total after update: 51

Do you want to update the Magento configuration? (yes/no): yes

✓ Configuration updated successfully!
✓ All fields verified!
```

## Configuration

To change the SSH host or CSV path, edit these variables in the script:

```python
CSV_PATH = 'temp/Coveo@Total Tools Catalog Structure Worksheet - Schema.csv'
SSH_HOST = '1.ent-izd7dnu5hj7jm-staging3-nf5kgsq@ssh.ap-3.magento.cloud'
```

## Safety Features

- Requires explicit user confirmation before updating
- Verifies the update was successful
- Shows exactly what will be added before proceeding
- Colored output for easy scanning
- Safe error handling and rollback

## After Running

Once fields are added, you should:
1. Run a Coveo sync: `php bin/magento coveo:sync:delta`
2. Verify fields appear in the Coveo index
3. Update any field mappings or facet configurations as needed
