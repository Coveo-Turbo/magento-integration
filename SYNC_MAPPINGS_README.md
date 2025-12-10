# Sync Mappings Script

Python script to synchronize Coveo field mappings between two JSON configuration files.

## Purpose

Automatically copies field mappings from a source configuration to a target configuration while:
- Preserving the target's source ID prefix
- Generating unique rule IDs for new mappings
- Detecting and updating content differences
- Sorting all rules alphabetically

## Usage

```bash
python3 sync_mappings.py <source_file> <target_file> [--dry-run]
```

### Options

- `--dry-run` - Preview changes without modifying files

### Examples

**Sync from STG3 to ACLocal:**
```bash
cd magento_docker/magentointegration
python3 sync_mappings.py temp_sync/stg3_mappings.json temp_sync/aclocal_mappings.json
```

**Preview changes without applying:**
```bash
python3 sync_mappings.py temp_sync/stg3_mappings.json temp_sync/aclocal_mappings.json --dry-run
```

## What It Does

### 1. Analysis Phase
- Loads both source and target mapping files
- Extracts and validates source ID prefixes
- Compares field names and content
- Identifies:
  - Missing fields (in source but not in target)
  - Extra fields (in target but not in source)
  - Content differences (same field, different mappings)

### 2. Sync Phase
- **Adds missing fields**: Creates new rules with unique IDs using the target's source prefix
- **Updates content**: Syncs content for fields that exist in both but have different mappings
- **Preserves structure**: Maintains proper ID format: `orgId-sourceId-uniqueRuleId`
- **Sorts rules**: Alphabetically orders all rules by field name

### 3. Output
Shows detailed information about:
- Number of fields added
- Number of fields updated
- Content changes (old vs new)
- Final rule count

## ID Structure

Rule IDs follow the format: `orgId-sourceId-ruleId`

Example:
```
totaltoolsnonproduction1b9a600cn-xml3gk7cn5ohhb7jqi7mdx2fum-q3eyiaqrm6jladpts7e6tysbpa
└────────────────┬───────────────┘ └───────────────┬──────────────┘ └───────┬──────────┘
            Organization ID                    Source ID                  Rule ID (26 chars)
```

The script:
- ✅ Preserves the target's `orgId-sourceId` prefix
- ✅ Generates unique 26-character `ruleId` suffixes
- ✅ Ensures no duplicate rule IDs

## Example Output

```
================================================================================
COVEO FIELD MAPPING SYNC
================================================================================

Source: temp_sync/stg3_mappings.json
Target: temp_sync/aclocal_mappings.json

Source prefix: totaltoolsnonproduction1b9a600cn-ur2pljeqeon3eiu7eifulpcdva
Target prefix: totaltoolsnonproduction1b9a600cn-xml3gk7cn5ohhb7jqi7mdx2fum

Source rules: 65
Target rules: 57

================================================================================
ANALYSIS
================================================================================

Missing in target: 8
  + ec_price
  + ec_ttl_brushless_brushed
  + ec_ttl_combo_kit
  + ec_ttl_corded_cordless
  + ec_ttl_eb_product
  + ec_ttl_model_number
  + ec_ttl_size
  + ec_ttl_warranty

================================================================================
ADDING 8 MISSING FIELDS
================================================================================
  + ec_price
    Content: ['%[ec_price]']
  + ec_ttl_brushless_brushed
    Content: ['%[cat_brushless_brushed]']
  ...

================================================================================
✅ SYNC COMPLETE
================================================================================

Target file updated: temp_sync/aclocal_mappings.json
Total rules: 65
Added: 8
Updated: 0
```

## Error Handling

The script will exit with an error if:
- Source or target file not found
- Invalid JSON in either file
- Missing required structure

## Common Use Cases

### 1. Sync Production Mappings to Staging
```bash
python3 sync_mappings.py prod_mappings.json staging_mappings.json
```

### 2. Update ACLocal from STG3
```bash
python3 sync_mappings.py temp_sync/stg3_mappings.json temp_sync/aclocal_mappings.json
```

### 3. Preview Changes Before Applying
```bash
python3 sync_mappings.py source.json target.json --dry-run
```

## Safety Features

- ✅ Dry-run mode for safe previewing
- ✅ Unique ID generation prevents conflicts
- ✅ Original target IDs are never modified
- ✅ Alphabetical sorting for easy review
- ✅ Detailed change reporting

## Integration

Can be integrated into CI/CD pipelines or deployment scripts:

```bash
# Sync mappings as part of deployment
python3 sync_mappings.py source_env.json target_env.json

# Check exit code
if [ $? -eq 0 ]; then
    echo "Mappings synced successfully"
else
    echo "Sync failed"
    exit 1
fi
```
