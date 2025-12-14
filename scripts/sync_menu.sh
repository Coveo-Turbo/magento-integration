#!/bin/bash

# Quick Sync Menu - Interactive wrapper for sync scripts

SCRIPT_DIR="$( cd "$( dirname "${BASH_SOURCE[0]}" )" && pwd )"

# Colors
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
CYAN='\033[0;36m'
NC='\033[0m'

clear
echo -e "${BLUE}╔════════════════════════════════════════╗${NC}"
echo -e "${BLUE}║  Magento Cloud to Local Sync Menu     ║${NC}"
echo -e "${BLUE}╚════════════════════════════════════════╝${NC}"
echo ""
echo -e "${CYAN}What would you like to sync?${NC}"
echo ""
echo "  1) Everything (products + config)"
echo "  2) Everything + media files"
echo "  3) Products only"
echo "  4) Store configuration only"
echo "  5) View sync documentation"
echo "  6) Exit"
echo ""
read -p "Select option (1-6): " choice

case $choice in
    1)
        echo ""
        echo -e "${GREEN}Running basic sync...${NC}"
        "${SCRIPT_DIR}/tests/magento_cloud_sync.sh"
        ;;
    2)
        echo ""
        echo -e "${GREEN}Running sync with media...${NC}"
        echo -e "${YELLOW}Note: This may take several hours!${NC}"
        "${SCRIPT_DIR}/tests/magento_cloud_sync.sh" --with-media
        ;;
    3)
        echo ""
        echo -e "${GREEN}Running products-only sync...${NC}"
        "${SCRIPT_DIR}/tests/magento_cloud_sync.sh" --products-only
        ;;
    4)
        echo ""
        echo -e "${GREEN}Running configuration-only sync...${NC}"
        "${SCRIPT_DIR}/tests/magento_cloud_sync.sh" --skip-products
        ;;
    5)
        echo ""
        if command -v less > /dev/null; then
            less "${SCRIPT_DIR}/SYNC_README.md"
        else
            cat "${SCRIPT_DIR}/SYNC_README.md"
        fi
        ;;
    6)
        echo -e "${YELLOW}Exiting...${NC}"
        exit 0
        ;;
    *)
        echo -e "${RED}Invalid option${NC}"
        exit 1
        ;;
esac

