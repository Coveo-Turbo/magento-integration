#!/usr/bin/env python3
"""
Sync Coveo Field Mappings Between Sources

This script synchronizes field mappings from a source JSON file to a target JSON file,
preserving the target's source ID prefix while ensuring all fields are present.

Usage:
    python3 sync_mappings.py <source_file> <target_file>
    
Example:
    python3 sync_mappings.py temp_sync/stg3_mappings.json temp_sync/aclocal_mappings.json
"""

import json
import random
import string
import sys
from pathlib import Path
from typing import Dict, List, Set


def extract_source_prefix(rule_id: str) -> str:
    """
    Extract the source prefix (org-source) from a rule ID.
    
    Rule ID format: orgId-sourceId-ruleId
    Returns: orgId-sourceId
    """
    parts = rule_id.split('-')
    if len(parts) >= 3:
        return '-'.join(parts[:2])
    return None


def generate_unique_suffix(existing_suffixes: Set[str]) -> str:
    """Generate a unique 26-character suffix for a new rule ID."""
    chars = string.ascii_lowercase + string.digits
    while True:
        suffix = ''.join(random.choices(chars, k=26))
        if suffix not in existing_suffixes:
            return suffix


def load_mapping_file(filepath: str) -> Dict:
    """Load a mapping JSON file."""
    try:
        with open(filepath, 'r') as f:
            return json.load(f)
    except FileNotFoundError:
        print(f"Error: File not found: {filepath}")
        sys.exit(1)
    except json.JSONDecodeError as e:
        print(f"Error: Invalid JSON in {filepath}: {e}")
        sys.exit(1)


def save_mapping_file(filepath: str, data: Dict):
    """Save mapping data to a JSON file."""
    with open(filepath, 'w') as f:
        json.dump(data, f, indent=2)


def sync_mappings(source_file: str, target_file: str, dry_run: bool = False) -> Dict:
    """
    Synchronize field mappings from source to target.
    
    Returns:
        Dict with sync statistics
    """
    print("=" * 80)
    print("COVEO FIELD MAPPING SYNC")
    print("=" * 80)
    print(f"\nSource: {source_file}")
    print(f"Target: {target_file}")
    
    # Load files
    source_data = load_mapping_file(source_file)
    target_data = load_mapping_file(target_file)
    
    source_rules = source_data['common']['rules']
    target_rules = target_data['common']['rules']
    
    # Extract source prefixes
    source_prefix = extract_source_prefix(source_rules[0]['id']) if source_rules else None
    target_prefix = extract_source_prefix(target_rules[0]['id']) if target_rules else None
    
    print(f"\nSource prefix: {source_prefix}")
    print(f"Target prefix: {target_prefix}")
    print(f"\nSource rules: {len(source_rules)}")
    print(f"Target rules: {len(target_rules)}")
    
    # Create mappings
    source_by_field = {rule['field']: rule for rule in source_rules}
    target_by_field = {rule['field']: rule for rule in target_rules}
    
    # Find differences
    source_fields = set(source_by_field.keys())
    target_fields = set(target_by_field.keys())
    
    missing_fields = source_fields - target_fields
    extra_fields = target_fields - source_fields
    common_fields = source_fields & target_fields
    
    # Check for content differences
    content_diffs = []
    for field in common_fields:
        if source_by_field[field]['content'] != target_by_field[field]['content']:
            content_diffs.append({
                'field': field,
                'source_content': source_by_field[field]['content'],
                'target_content': target_by_field[field]['content']
            })
    
    # Display analysis
    print("\n" + "=" * 80)
    print("ANALYSIS")
    print("=" * 80)
    
    print(f"\nMissing in target: {len(missing_fields)}")
    if missing_fields:
        for field in sorted(missing_fields):
            print(f"  + {field}")
    
    if extra_fields:
        print(f"\nExtra in target (not in source): {len(extra_fields)}")
        for field in sorted(extra_fields):
            print(f"  - {field}")
    
    if content_diffs:
        print(f"\nContent differences: {len(content_diffs)}")
        for diff in content_diffs[:5]:  # Show first 5
            print(f"\n  {diff['field']}")
            print(f"    Source: {diff['source_content']}")
            print(f"    Target: {diff['target_content']}")
        if len(content_diffs) > 5:
            print(f"\n  ... and {len(content_diffs) - 5} more")
    
    # If nothing to sync
    if not missing_fields and not content_diffs:
        print("\n" + "=" * 80)
        print("✅ TARGET IS ALREADY IN SYNC")
        print("=" * 80)
        return {
            'missing': 0,
            'updated': 0,
            'total': len(target_rules)
        }
    
    # Perform sync
    if dry_run:
        print("\n" + "=" * 80)
        print("DRY RUN - No changes will be made")
        print("=" * 80)
        return {
            'missing': len(missing_fields),
            'updated': len(content_diffs),
            'total': len(target_rules),
            'dry_run': True
        }
    
    # Get existing rule suffixes from target
    existing_suffixes = set()
    for rule in target_rules:
        parts = rule['id'].split('-')
        if len(parts) >= 3:
            existing_suffixes.add(parts[-1])
    
    # Add missing fields
    new_rules = []
    if missing_fields:
        print("\n" + "=" * 80)
        print(f"ADDING {len(missing_fields)} MISSING FIELDS")
        print("=" * 80)
        
        for field in sorted(missing_fields):
            source_rule = source_by_field[field]
            new_id = f"{target_prefix}-{generate_unique_suffix(existing_suffixes)}"
            existing_suffixes.add(new_id.split('-')[-1])
            
            new_rule = {
                'id': new_id,
                'field': source_rule['field'],
                'content': source_rule['content']
            }
            new_rules.append(new_rule)
            print(f"  + {field}")
            print(f"    Content: {source_rule['content']}")
    
    # Update fields with content differences
    updated_count = 0
    if content_diffs:
        print("\n" + "=" * 80)
        print(f"UPDATING {len(content_diffs)} FIELDS WITH CONTENT DIFFERENCES")
        print("=" * 80)
        
        for diff in content_diffs:
            field = diff['field']
            target_by_field[field]['content'] = diff['source_content']
            updated_count += 1
            print(f"  ~ {field}")
            print(f"    Old: {diff['target_content']}")
            print(f"    New: {diff['source_content']}")
    
    # Combine and sort all rules
    all_rules = list(target_by_field.values()) + new_rules
    all_rules_sorted = sorted(all_rules, key=lambda x: x['field'])
    
    # Update target data
    target_data['common']['rules'] = all_rules_sorted
    
    # Save updated target file
    save_mapping_file(target_file, target_data)
    
    print("\n" + "=" * 80)
    print("✅ SYNC COMPLETE")
    print("=" * 80)
    print(f"\nTarget file updated: {target_file}")
    print(f"Total rules: {len(all_rules_sorted)}")
    print(f"Added: {len(new_rules)}")
    print(f"Updated: {updated_count}")
    
    return {
        'missing': len(missing_fields),
        'updated': updated_count,
        'total': len(all_rules_sorted)
    }


def main():
    """Main entry point."""
    if len(sys.argv) < 3:
        print("Usage: python3 sync_mappings.py <source_file> <target_file> [--dry-run]")
        print("\nExample:")
        print("  python3 sync_mappings.py temp_sync/stg3_mappings.json temp_sync/aclocal_mappings.json")
        print("\nOptions:")
        print("  --dry-run    Show what would be changed without making changes")
        sys.exit(1)
    
    source_file = sys.argv[1]
    target_file = sys.argv[2]
    dry_run = '--dry-run' in sys.argv
    
    # Verify files exist
    if not Path(source_file).exists():
        print(f"Error: Source file not found: {source_file}")
        sys.exit(1)
    
    if not Path(target_file).exists():
        print(f"Error: Target file not found: {target_file}")
        sys.exit(1)
    
    # Perform sync
    try:
        stats = sync_mappings(source_file, target_file, dry_run)
        
        # Exit with appropriate code
        if stats.get('dry_run'):
            sys.exit(0)
        elif stats['missing'] > 0 or stats['updated'] > 0:
            sys.exit(0)  # Success with changes
        else:
            sys.exit(0)  # Success, no changes needed
    
    except Exception as e:
        print(f"\nError: {str(e)}")
        import traceback
        traceback.print_exc()
        sys.exit(1)


if __name__ == "__main__":
    main()
