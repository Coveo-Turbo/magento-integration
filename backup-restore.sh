#!/bin/bash

# Magento PHP Container Backup & Restore Script
# Usage: ./backup-restore.sh backup|restore [backup_file]

set -e

CONTAINER_NAME="magento247-phpfpm-1"
IMAGE_NAME="magento-php-backup"
BACKUP_DIR="$HOME/Sites"
TIMESTAMP=$(date +%Y%m%d-%H%M%S)

# Colors for output
GREEN='\033[0;32m'
BLUE='\033[0;34m'
RED='\033[0;31m'
NC='\033[0m' # No Color

function print_info() {
  echo -e "${BLUE}ℹ  $1${NC}"
}

function print_success() {
  echo -e "${GREEN}✓ $1${NC}"
}

function print_error() {
  echo -e "${RED}✗ $1${NC}"
}

function backup() {
  print_info "Creating backup of $CONTAINER_NAME..."
  
  # Commit the container to an image
  docker commit "$CONTAINER_NAME" "$IMAGE_NAME:latest" > /dev/null
  print_success "Container committed to image"
  
  # Save the image as tar.gz
  BACKUP_FILE="$BACKUP_DIR/magento247-phpfpm-backup-$TIMESTAMP.tar.gz"
  print_info "Saving image to $BACKUP_FILE..."
  docker save "$IMAGE_NAME:latest" | gzip > "$BACKUP_FILE"
  
  SIZE=$(du -h "$BACKUP_FILE" | cut -f1)
  print_success "Backup created: $BACKUP_FILE ($SIZE)"
  
  # List recent backups
  echo ""
  print_info "Recent backups:"
  ls -lh "$BACKUP_DIR"/magento247-phpfpm-backup-*.tar.gz 2>/dev/null | tail -5 | awk '{print "  " $9 " (" $5 ")"}'
}

function restore() {
  local BACKUP_FILE=$1
  
  if [ -z "$BACKUP_FILE" ]; then
    print_error "Backup file not specified"
    echo "Available backups:"
    ls -lh "$BACKUP_DIR"/magento247-phpfpm-backup-*.tar.gz 2>/dev/null || echo "  No backups found"
    exit 1
  fi
  
  if [ ! -f "$BACKUP_FILE" ]; then
    print_error "Backup file not found: $BACKUP_FILE"
    exit 1
  fi
  
  print_info "Loading backup image from $BACKUP_FILE..."
  docker load < "$BACKUP_FILE" > /dev/null
  print_success "Image loaded"
  
  print_info "Stopping container $CONTAINER_NAME..."
  docker stop "$CONTAINER_NAME" > /dev/null 2>&1 || true
  
  print_info "Removing old container..."
  docker rm "$CONTAINER_NAME" > /dev/null 2>&1 || true
  
  print_info "Creating new container from backup..."
  # Note: This is a simplified example. Adjust docker run parameters as needed.
  docker run -d \
    --name "$CONTAINER_NAME" \
    --network magento247_default \
    "$IMAGE_NAME:latest" > /dev/null
  
  print_success "Container restored from backup"
  print_info "Container started: $CONTAINER_NAME"
}

function list_backups() {
  print_info "Available backups:"
  if ls "$BACKUP_DIR"/magento247-phpfpm-backup-*.tar.gz 1> /dev/null 2>&1; then
    ls -lh "$BACKUP_DIR"/magento247-phpfpm-backup-*.tar.gz | awk '{printf "  %s (%s)\n", $9, $5}'
  else
    echo "  No backups found in $BACKUP_DIR"
  fi
}

function show_help() {
  cat <<EOF
Magento PHP Container Backup & Restore Script

Usage: ./backup-restore.sh <command> [options]

Commands:
  backup              Create a backup of the current magento-php container
  restore <file>      Restore container from a backup file
  list                List available backups
  help                Show this help message

Examples:
  ./backup-restore.sh backup
  ./backup-restore.sh restore /path/to/magento247-phpfpm-backup-20251211-211236.tar.gz
  ./backup-restore.sh list

Note: 
  - Backup files are ~407MB each
  - Restore will stop and recreate the container
  - Ensure you're in the magento247 directory when restoring

EOF
}

# Main script logic
case "${1:-help}" in
  backup)
    backup
    ;;
  restore)
    restore "$2"
    ;;
  list)
    list_backups
    ;;
  help)
    show_help
    ;;
  *)
    print_error "Unknown command: $1"
    show_help
    exit 1
    ;;
esac
