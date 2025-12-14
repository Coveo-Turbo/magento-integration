#!/bin/bash

# Comprehensive Magento Docker Backup & Restore Script
# Backs up both database and phpfpm containers with volumes
# Usage: ./comprehensive-backup.sh backup|restore|list|help [options]

set -euo pipefail

# Configuration
PHPFPM_CONTAINER="magento247-phpfpm-1"
DB_CONTAINER="magento247-db-1"
DB_HOST="localhost"
DB_USER="root"
DB_PASS="magento"
DB_NAME="magento"

BACKUP_BASE_DIR="$HOME/Sites/magento-backups"
TIMESTAMP=$(date +%Y%m%d-%H%M%S)
BACKUP_DIR="$BACKUP_BASE_DIR/$TIMESTAMP"

# Colors for output
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
RED='\033[0;31m'
NC='\033[0m'

# Functions
print_header() {
    echo -e "${BLUE}=========================================${NC}"
    echo -e "${BLUE}$1${NC}"
    echo -e "${BLUE}=========================================${NC}"
}

print_info() {
    echo -e "${YELLOW}ℹ  $1${NC}"
}

print_success() {
    echo -e "${GREEN}✓ $1${NC}"
}

print_error() {
    echo -e "${RED}✗ $1${NC}" >&2
}

backup() {
    print_header "Comprehensive Docker Backup"
    
    # Create backup directory
    mkdir -p "$BACKUP_DIR"
    print_success "Created backup directory: $BACKUP_DIR"
    
    echo ""
    print_info "Starting backup at $(date '+%Y-%m-%d %H:%M:%S')"
    
    # 1. Backup Database
    echo ""
    print_info "1. Backing up database ($DB_NAME)..."
    DB_DUMP="$BACKUP_DIR/database-$TIMESTAMP.sql.gz"
    docker exec "$DB_CONTAINER" mysqldump -h "$DB_HOST" -u "$DB_USER" -p"$DB_PASS" "$DB_NAME" 2>&1 | \
        grep -v "Warning" | gzip > "$DB_DUMP"
    DB_SIZE=$(du -h "$DB_DUMP" | cut -f1)
    print_success "Database backed up: $DB_DUMP ($DB_SIZE)"
    
    # 2. Backup phpfpm container volumes
    echo ""
    print_info "2. Backing up phpfpm container volumes..."
    PHPFPM_BACKUP="$BACKUP_DIR/phpfpm-volumes-$TIMESTAMP.tar.gz"
    
    # Create tar backup of phpfpm volumes
    docker run --rm \
        --volumes-from "$PHPFPM_CONTAINER" \
        -v "$BACKUP_DIR:/backup" \
        alpine tar czf /backup/phpfpm-volumes-$TIMESTAMP.tar.gz \
        -C / var/www/html var/www/magento 2>/dev/null || true
    
    if [ -f "$PHPFPM_BACKUP" ]; then
        PHPFPM_SIZE=$(du -h "$PHPFPM_BACKUP" | cut -f1)
        print_success "phpfpm volumes backed up: $PHPFPM_BACKUP ($PHPFPM_SIZE)"
    else
        print_info "phpfpm volumes backup skipped (no data)"
    fi
    
    # 3. Backup phpfpm container image/state
    echo ""
    print_info "3. Backing up phpfpm container image..."
    PHPFPM_IMAGE_BACKUP="$BACKUP_DIR/phpfpm-image-$TIMESTAMP.tar.gz"
    docker commit "$PHPFPM_CONTAINER" magento-phpfpm-backup:$TIMESTAMP > /dev/null 2>&1 || true
    docker save magento-phpfpm-backup:$TIMESTAMP 2>/dev/null | gzip > "$PHPFPM_IMAGE_BACKUP"
    PHPFPM_IMG_SIZE=$(du -h "$PHPFPM_IMAGE_BACKUP" | cut -f1)
    print_success "phpfpm image backed up: $PHPFPM_IMAGE_BACKUP ($PHPFPM_IMG_SIZE)"
    
    # 4. Create metadata file
    echo ""
    print_info "4. Creating backup metadata..."
    METADATA="$BACKUP_DIR/BACKUP_METADATA.txt"
    cat > "$METADATA" <<EOF
Comprehensive Magento Docker Backup
====================================
Timestamp: $TIMESTAMP
Date: $(date '+%Y-%m-%d %H:%M:%S')

Contents:
---------
1. Database: $DB_NAME
   File: database-$TIMESTAMP.sql.gz
   Command to restore: docker exec $DB_CONTAINER mysql -h $DB_HOST -u $DB_USER -p$DB_PASS $DB_NAME < database-$TIMESTAMP.sql

2. phpfpm Container Volumes
   File: phpfpm-volumes-$TIMESTAMP.tar.gz
   Includes: /var/www/html, /var/www/magento

3. phpfpm Container Image
   File: phpfpm-image-$TIMESTAMP.tar.gz
   Tag: magento-phpfpm-backup:$TIMESTAMP

Containers Backed Up:
---------------------
- phpfpm: $PHPFPM_CONTAINER
- Database: $DB_CONTAINER

Notes:
------
- Total backup size: $(du -sh "$BACKUP_DIR" | cut -f1)
- Backup location: $BACKUP_DIR
- To restore, use: ./comprehensive-backup.sh restore $TIMESTAMP

EOF
    print_success "Metadata created: $METADATA"
    
    # 5. Summary
    echo ""
    print_header "Backup Summary"
    echo "Timestamp: $TIMESTAMP"
    echo "Location: $BACKUP_DIR"
    echo "Total size: $(du -sh "$BACKUP_DIR" | cut -f1)"
    echo ""
    echo "Files:"
    ls -lh "$BACKUP_DIR" | tail -n +2 | awk '{printf "  %s (%s)\n", $9, $5}'
    echo ""
    print_success "Backup completed successfully!"
}

restore() {
    local RESTORE_TIMESTAMP="$1"
    
    if [ -z "$RESTORE_TIMESTAMP" ]; then
        print_error "Restore timestamp not specified"
        print_info "Available backups:"
        list_backups
        exit 1
    fi
    
    RESTORE_DIR="$BACKUP_BASE_DIR/$RESTORE_TIMESTAMP"
    
    if [ ! -d "$RESTORE_DIR" ]; then
        print_error "Backup directory not found: $RESTORE_DIR"
        exit 1
    fi
    
    print_header "Comprehensive Docker Restore"
    print_info "Restoring from: $RESTORE_TIMESTAMP"
    
    # Confirm before proceeding
    echo ""
    echo -e "${YELLOW}WARNING: This will restore containers and overwrite current data${NC}"
    read -p "Continue? (yes/no): " -r
    if [[ ! $REPLY =~ ^[Yy][Ee][Ss]$ ]]; then
        print_info "Restore cancelled"
        exit 0
    fi
    
    echo ""
    print_info "Starting restore at $(date '+%Y-%m-%d %H:%M:%S')"
    
    # 1. Restore database
    echo ""
    print_info "1. Restoring database..."
    DB_DUMP="$RESTORE_DIR/database-$RESTORE_TIMESTAMP.sql.gz"
    
    if [ -f "$DB_DUMP" ]; then
        gunzip -c "$DB_DUMP" | docker exec -i "$DB_CONTAINER" \
            mysql -h "$DB_HOST" -u "$DB_USER" -p"$DB_PASS" "$DB_NAME" 2>&1 | grep -v "Warning" || true
        print_success "Database restored"
    else
        print_error "Database backup not found: $DB_DUMP"
    fi
    
    # 2. Restore phpfpm volumes
    echo ""
    print_info "2. Restoring phpfpm volumes..."
    PHPFPM_BACKUP="$RESTORE_DIR/phpfpm-volumes-$RESTORE_TIMESTAMP.tar.gz"
    
    if [ -f "$PHPFPM_BACKUP" ]; then
        docker run --rm \
            --volumes-from "$PHPFPM_CONTAINER" \
            -v "$RESTORE_DIR:/backup" \
            alpine tar xzf /backup/phpfpm-volumes-$RESTORE_TIMESTAMP.tar.gz -C / 2>/dev/null || true
        print_success "phpfpm volumes restored"
    else
        print_info "phpfpm volumes backup not found (skipping)"
    fi
    
    # 3. Restore phpfpm container image
    echo ""
    print_info "3. Restoring phpfpm container image..."
    PHPFPM_IMAGE_BACKUP="$RESTORE_DIR/phpfpm-image-$RESTORE_TIMESTAMP.tar.gz"
    
    if [ -f "$PHPFPM_IMAGE_BACKUP" ]; then
        docker load < "$PHPFPM_IMAGE_BACKUP" > /dev/null 2>&1
        print_success "phpfpm image restored"
        
        # Optional: Create new container from restored image
        print_info "Note: Restored image available as magento-phpfpm-backup:$RESTORE_TIMESTAMP"
    else
        print_info "phpfpm image backup not found (skipping)"
    fi
    
    echo ""
    print_header "Restore Summary"
    echo "Restored from: $RESTORE_TIMESTAMP"
    echo "Location: $RESTORE_DIR"
    print_success "Restore completed successfully!"
}

list_backups() {
    if [ ! -d "$BACKUP_BASE_DIR" ]; then
        print_info "No backups found (directory does not exist)"
        return
    fi
    
    print_info "Available backups:"
    echo ""
    
    if ls -d "$BACKUP_BASE_DIR"/*/ 1>/dev/null 2>&1; then
        for backup_dir in $(ls -td "$BACKUP_BASE_DIR"/*/ | head -10); do
            timestamp=$(basename "$backup_dir")
            size=$(du -sh "$backup_dir" | cut -f1)
            
            # Extract date from timestamp
            if [[ $timestamp =~ ^([0-9]{8})-([0-9]{6})$ ]]; then
                date_str="${BASH_REMATCH[1]:0:4}-${BASH_REMATCH[1]:4:2}-${BASH_REMATCH[1]:6:2} ${BASH_REMATCH[2]:0:2}:${BASH_REMATCH[2]:2:2}:${BASH_REMATCH[2]:4:2}"
            else
                date_str="$timestamp"
            fi
            
            printf "  %s  %-25s (%s)\n" "$timestamp" "$date_str" "$size"
        done
    else
        echo "  No backups found"
    fi
}

show_help() {
    cat <<EOF
Comprehensive Magento Docker Backup & Restore Script

Usage: ./comprehensive-backup.sh <command> [options]

Commands:
  backup              Create a comprehensive backup of both phpfpm and database
  restore <timestamp> Restore from a backup (use timestamp format: YYYYMMDD-HHMMSS)
  list                List available backups
  help                Show this help message

Examples:
  ./comprehensive-backup.sh backup
  ./comprehensive-backup.sh restore 20251213-143050
  ./comprehensive-backup.sh list

What Gets Backed Up:
  - Database ($DB_NAME)
  - phpfpm container volumes (/var/www/html, /var/www/magento)
  - phpfpm container image/state
  - Metadata file with restore information

Backup Location: $BACKUP_BASE_DIR

Requirements:
  - Docker installed and running
  - Required containers running: $PHPFPM_CONTAINER, $DB_CONTAINER
  - Write access to: $BACKUP_BASE_DIR

Notes:
  - Backups include full database dumps and container volumes
  - Each backup is timestamped and isolated in its own directory
  - Restore will require confirmation before overwriting data
  - Recommend keeping backups on external storage or cloud backup

EOF
}

# Main script logic
case "${1:-help}" in
    backup)
        backup
        ;;
    restore)
        restore "${2:-}"
        ;;
    list)
        list_backups
        ;;
    help)
        show_help
        ;;
    *)
        print_error "Unknown command: $1"
        echo ""
        show_help
        exit 1
        ;;
esac
