#!/usr/bin/env python3
"""
Coveo Field Configuration Checker and Updater for Magento

This script:
1. Reads the CSV spreadsheet to identify required ec_ttl_ fields
2. Connects to Magento SSH server to check current configuration
3. Identifies missing fields
4. Prompts user for confirmation before updating
5. Updates the Magento configuration if approved
"""

import csv
import subprocess
import sys
from typing import Dict, List, Set, Tuple


class Colors:
    """ANSI color codes for terminal output"""
    HEADER = '\033[95m'
    OKBLUE = '\033[94m'
    OKCYAN = '\033[96m'
    OKGREEN = '\033[92m'
    WARNING = '\033[93m'
    FAIL = '\033[91m'
    ENDC = '\033[0m'
    BOLD = '\033[1m'
    UNDERLINE = '\033[4m'


def print_header(text: str):
    """Print formatted header"""
    print(f"\n{Colors.HEADER}{Colors.BOLD}{'=' * 80}")
    print(f"{text}")
    print(f"{'=' * 80}{Colors.ENDC}\n")


def print_success(text: str):
    """Print success message"""
    print(f"{Colors.OKGREEN}✓ {text}{Colors.ENDC}")


def print_error(text: str):
    """Print error message"""
    print(f"{Colors.FAIL}✗ {text}{Colors.ENDC}")


def print_warning(text: str):
    """Print warning message"""
    print(f"{Colors.WARNING}⚠ {text}{Colors.ENDC}")


def print_info(text: str):
    """Print info message"""
    print(f"{Colors.OKCYAN}{text}{Colors.ENDC}")


def parse_csv_fields(csv_path: str) -> Dict[str, Dict]:
    """
    Parse CSV to extract ec_ttl_ fields that have TRUE in any capability column
    
    Returns:
        Dict mapping field names to their capabilities
    """
    fields_info = {}
    
    try:
        with open(csv_path, 'r', encoding='utf-8') as f:
            lines = f.readlines()
            
            for line in lines:
                parts = line.strip().split(',')
                if len(parts) < 12:
                    continue
                
                # Column 2 is the field name
                field_name = parts[2].strip()
                
                # Only focus on ec_ttl_ fields
                if not field_name.startswith('ec_ttl_'):
                    continue
                
                # Columns: 7=Facetable, 8=Facet Gen, 9=Sortable, 10=Free Text, 11=Result Template
                facetable = parts[7].strip().upper() == 'TRUE'
                facet_gen = parts[8].strip().upper() == 'TRUE'
                sortable = parts[9].strip().upper() == 'TRUE'
                free_text = parts[10].strip().upper() == 'TRUE'
                result_template = parts[11].strip().upper() == 'TRUE'
                
                if any([facetable, facet_gen, sortable, free_text, result_template]):
                    fields_info[field_name] = {
                        'facetable': facetable,
                        'facet_gen': facet_gen,
                        'sortable': sortable,
                        'free_text': free_text,
                        'result_template': result_template
                    }
        
        return fields_info
    
    except FileNotFoundError:
        print_error(f"CSV file not found: {csv_path}")
        sys.exit(1)
    except Exception as e:
        print_error(f"Error parsing CSV: {str(e)}")
        sys.exit(1)


def get_magento_config(connection_type: str, host: str) -> Tuple[List[str], List[str]]:
    """
    Retrieve current Coveo field configuration from Magento
    
    Args:
        connection_type: 'docker' or 'ssh'
        host: Docker container name or SSH host
    
    Returns:
        Tuple of (regular_fields, dictionary_fields)
    """
    print_info(f"Connecting to Magento server ({connection_type})...")
    
    try:
        # Build command based on connection type
        if connection_type == 'docker':
            base_cmd = ['docker', 'exec', host]
        else:
            base_cmd = ['ssh', host]
        
        # Get regular fields
        result = subprocess.run(
            base_cmd + ['php', 'bin/magento', 'config:show', 'coveoconnector/field_configuration_tab/fields_to_map'],
            capture_output=True,
            text=True,
            timeout=30
        )
        
        if result.returncode != 0:
            print_error(f"Failed to retrieve configuration: {result.stderr}")
            sys.exit(1)
        
        fields_config = result.stdout.strip()
        regular_fields = [f.strip() for f in fields_config.split(',') if f.strip()]
        
        # Get dictionary fields
        result = subprocess.run(
            base_cmd + ['php', 'bin/magento', 'config:show', 'coveoconnector/field_configuration_tab/dictionary_fields'],
            capture_output=True,
            text=True,
            timeout=30
        )
        
        dictionary_fields = []
        if result.returncode == 0:
            dict_config = result.stdout.strip()
            dictionary_fields = [f.strip() for f in dict_config.split(',') if f.strip()]
        
        print_success(f"Retrieved configuration: {len(regular_fields)} fields configured")
        return regular_fields, dictionary_fields
    
    except subprocess.TimeoutExpired:
        print_error("Connection timed out")
        sys.exit(1)
    except Exception as e:
        print_error(f"Error connecting to Magento: {str(e)}")
        sys.exit(1)


def find_missing_fields(expected_fields: Dict[str, Dict], current_fields: List[str]) -> List[str]:
    """
    Compare expected fields with current configuration to find missing fields
    
    Returns:
        List of missing Magento field names (without ec_ttl_ prefix)
    """
    # Convert ec_ttl_ field names to Magento field names
    expected_magento_fields = set()
    for field_name in expected_fields.keys():
        magento_field = field_name.replace('ec_ttl_', '')
        expected_magento_fields.add(magento_field)
    
    current_fields_set = set(current_fields)
    missing = expected_magento_fields - current_fields_set
    
    return sorted(list(missing))


def display_missing_fields(missing_fields: List[str], fields_info: Dict[str, Dict]):
    """Display detailed information about missing fields"""
    print_header("MISSING FIELDS ANALYSIS")
    
    for magento_field in missing_fields:
        ec_field = f"ec_ttl_{magento_field}"
        info = fields_info.get(ec_field, {})
        
        capabilities = []
        if info.get('facetable'):
            capabilities.append('Facetable')
        if info.get('facet_gen'):
            capabilities.append('Facet Generator Candidate')
        if info.get('sortable'):
            capabilities.append('Sortable')
def update_magento_config(connection_type: str, host: str, all_fields: List[str]) -> bool:
    """
    Update Magento configuration with new field list
    
    Args:
        connection_type: 'docker' or 'ssh'
        host: Docker container name or SSH host
        all_fields: List of field names to configure
    
    Returns:
        True if successful, False otherwise
    """
    print_info("Updating Magento configuration...")
    
    fields_string = ','.join(all_fields)
    
    try:
        # Build command based on connection type
        if connection_type == 'docker':
            cmd = ['docker', 'exec', host, 'php', 'bin/magento', 'config:set', 
                   'coveoconnector/field_configuration_tab/fields_to_map', fields_string]
        else:
            cmd = ['ssh', host, f"php bin/magento config:set coveoconnector/field_configuration_tab/fields_to_map '{fields_string}'"]
        
        result = subprocess.run(
            cmd,
            capture_output=True,
            text=True,
            timeout=30
        )
        
def verify_update(connection_type: str, host: str, expected_fields: List[str]) -> bool:
    """
    Verify that all expected fields are now in the configuration
    
    Args:
        connection_type: 'docker' or 'ssh'
        host: Docker container name or SSH host
        expected_fields: List of expected field names
    
    Returns:
        True if all fields are present, False otherwise
    """
    print_info("Verifying update...")
    
    current_fields, _ = get_magento_config(connection_type, host)
    current_set = set(current_fields)
    expected_set = set(expected_fields)
    
    still_missing = expected_set - current_set
    
    if not still_missing:
        print_success("All fields verified!")
        return True
def get_connection_info() -> Tuple[str, str]:
    """
    Prompt user for connection type and host information
    
    Returns:
        Tuple of (connection_type, host)
    """
    print_header("CONNECTION SETUP")
    
    # Ask for connection type
    print(f"\n{Colors.BOLD}Select connection type:{Colors.ENDC}")
    print("  1. Docker container (local)")
    print("  2. SSH (remote server)")
    print(f"\n{Colors.BOLD}Enter choice (1 or 2) [default: 1]:{Colors.ENDC} ", end='')
    
    choice = input().strip()
    
    if not choice:
        choice = '1'
    
    if choice == '1':
        connection_type = 'docker'
        print(f"\n{Colors.BOLD}Enter Docker container name [default: magento247-phpfpm-1]:{Colors.ENDC} ", end='')
        host = input().strip()
        if not host:
            host = 'magento247-phpfpm-1'
    elif choice == '2':
        connection_type = 'ssh'
        print(f"\n{Colors.BOLD}Enter SSH host [default: 1.ent-izd7dnu5hj7jm-staging3-nf5kgsq@ssh.ap-3.magento.cloud]:{Colors.ENDC} ", end='')
        host = input().strip()
        if not host:
            host = '1.ent-izd7dnu5hj7jm-staging3-nf5kgsq@ssh.ap-3.magento.cloud'
    else:
        print_error("Invalid choice. Exiting.")
        sys.exit(1)
    
    print_info(f"\nUsing {connection_type.upper()} connection to: {host}")
    return connection_type, host


def main():
    """Main execution flow"""
    # Configuration
    CSV_PATH = 'temp/Coveo@Total Tools Catalog Structure Worksheet - Schema.csv'
    
    print_header("COVEO FIELD CONFIGURATION CHECKER")
    
    # Get connection info from user
    connection_type, host = get_connection_info()
    
    # Step 1: Parse CSV to get expected fields
    print_info("\nStep 1: Parsing CSV spreadsheet...")
    expected_fields = parse_csv_fields(CSV_PATH)
    print_success(f"Found {len(expected_fields)} required ec_ttl_ fields in CSV")
    
    # Step 2: Get current Magento configuration
    print_info("\nStep 2: Retrieving current Magento configuration...")
    current_fields, dict_fields = get_magento_config(connection_type, host)
    
    # Step 3: Find missing fields
    print_info("\nStep 3: Comparing configurations...")
    missing_fields = find_missing_fields(expected_fields, current_fields)
    
    if not missing_fields:
        print_header("RESULT")
        print_success("All required fields are already configured!")
        print_info(f"Total fields configured: {len(current_fields)}")
        sys.exit(0)
    
    # Step 4: Display missing fields
    print_warning(f"Found {len(missing_fields)} missing fields!")
    display_missing_fields(missing_fields, expected_fields)
    
    # Step 5: Ask for confirmation
    print_header("UPDATE CONFIRMATION")
    print_info(f"Current fields: {len(current_fields)}")
    print_info(f"Fields to add: {len(missing_fields)}")
    print_info(f"Total after update: {len(current_fields) + len(missing_fields)}")
    
    print(f"\n{Colors.WARNING}Fields to be added:{Colors.ENDC}")
    for field in missing_fields:
        print(f"  • {field}")
    
    print(f"\n{Colors.BOLD}Do you want to update the Magento configuration? (yes/no):{Colors.ENDC} ", end='')
    response = input().strip().lower()
    
    if response not in ['yes', 'y']:
        print_warning("Update cancelled by user.")
        sys.exit(0)
    
    # Step 6: Update configuration
    print_info("\nStep 6: Updating configuration...")
    all_fields = current_fields + missing_fields
    
    if update_magento_config(connection_type, host, all_fields):
        # Step 7: Verify update
        print_info("\nStep 7: Verifying update...")
        if verify_update(connection_type, host, all_fields):
            print_header("SUCCESS")
            print_success("Configuration updated and verified!")
            print_info(f"Total fields now configured: {len(all_fields)}")
            print_info("\nNext steps:")
            print("  1. Run a delta sync to push updated products to Coveo")
            print("  2. Verify the new fields appear in the Coveo index")
        else:
            print_error("Update verification failed. Please check manually.")
            sys.exit(1)
    else:
        print_error("Failed to update configuration.")
        sys.exit(1)
    print(f"\n{Colors.BOLD}Do you want to update the Magento configuration? (yes/no):{Colors.ENDC} ", end='')
    response = input().strip().lower()
    
    if response not in ['yes', 'y']:
        print_warning("Update cancelled by user.")
        sys.exit(0)
    
    # Step 6: Update configuration
    print_info("\nStep 6: Updating configuration...")
    all_fields = current_fields + missing_fields
    
    if update_magento_config(SSH_HOST, all_fields):
        # Step 7: Verify update
        print_info("\nStep 7: Verifying update...")
        if verify_update(SSH_HOST, all_fields):
            print_header("SUCCESS")
            print_success("Configuration updated and verified!")
            print_info(f"Total fields now configured: {len(all_fields)}")
            print_info("\nNext steps:")
            print("  1. Run a delta sync to push updated products to Coveo")
            print("  2. Verify the new fields appear in the Coveo index")
        else:
            print_error("Update verification failed. Please check manually.")
            sys.exit(1)
    else:
        print_error("Failed to update configuration.")
        sys.exit(1)


if __name__ == "__main__":
    try:
        main()
    except KeyboardInterrupt:
        print(f"\n\n{Colors.WARNING}Operation cancelled by user.{Colors.ENDC}")
        sys.exit(0)
    except Exception as e:
        print_error(f"Unexpected error: {str(e)}")
        sys.exit(1)
