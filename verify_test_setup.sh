#!/bin/bash
# Quick verification that the test suite is properly set up
# Run this after initial setup to verify everything is in place

set -euo pipefail

GREEN='\033[0;32m'
YELLOW='\033[1;33m'
RED='\033[0;31m'
NC='\033[0m'

echo "========================================="
echo "Coveo Connector Test Suite Verification"
echo "========================================="
echo ""

# Check files exist
echo -e "${YELLOW}Checking test files...${NC}"

FILES=(
    "Makefile"
    "TESTING.md"
    "AI_AGENT_REFERENCE.md"
    "Coveo/CoveoConnector/Test/Unit/phpunit.xml"
    "Coveo/CoveoConnector/Test/Unit/Helper/DataTest.php"
    "Coveo/CoveoConnector/Test/Unit/Model/ProductSyncTest.php"
    "Coveo/CoveoConnector/Test/Integration/Model/SyncTableTest.php"
    "Coveo/CoveoConnector/Test/Integration/Observer/ProductSaveObserverTest.php"
    "Coveo/CoveoConnector/Test/Integration/Cron/ProcessChangelogTest.php"
)

MISSING=0
for file in "${FILES[@]}"; do
    if [ -f "$file" ]; then
        echo -e "  ${GREEN}✓${NC} $file"
    else
        echo -e "  ${RED}✗${NC} $file (MISSING)"
        MISSING=$((MISSING + 1))
    fi
done

if [ $MISSING -gt 0 ]; then
    echo ""
    echo -e "${RED}Error: $MISSING files missing${NC}"
    exit 1
fi

echo ""
echo -e "${GREEN}✓ All test files present${NC}"

# Check Makefile targets
echo ""
echo -e "${YELLOW}Checking Makefile targets...${NC}"

TARGETS=(
    "test-unit"
    "test-integration"
    "test-all"
    "test-e2e"
    "ai-verify"
)

for target in "${TARGETS[@]}"; do
    if grep -q "^${target}:" Makefile; then
        echo -e "  ${GREEN}✓${NC} make $target"
    else
        echo -e "  ${RED}✗${NC} make $target (MISSING)"
    fi
done

# Count test files
echo ""
echo -e "${YELLOW}Test inventory:${NC}"
UNIT_COUNT=$(find Coveo/CoveoConnector/Test/Unit -name "*Test.php" | wc -l | xargs)
INTEGRATION_COUNT=$(find Coveo/CoveoConnector/Test/Integration -name "*Test.php" | wc -l | xargs)
echo "  Unit tests: $UNIT_COUNT files"
echo "  Integration tests: $INTEGRATION_COUNT files"
echo "  Total: $((UNIT_COUNT + INTEGRATION_COUNT)) test files"

# Check Docker (non-fatal)
echo ""
echo -e "${YELLOW}Checking Docker environment...${NC}"
if docker ps &>/dev/null; then
    if docker ps --format '{{.Names}}' | grep -q 'magento247-phpfpm-1'; then
        echo -e "  ${GREEN}✓${NC} Docker is running"
        echo -e "  ${GREEN}✓${NC} PHP container found: magento247-phpfpm-1"
        
        # Try to check PHPUnit
        if docker exec magento247-phpfpm-1 test -f /var/www/html/vendor/bin/phpunit 2>/dev/null; then
            echo -e "  ${GREEN}✓${NC} PHPUnit is available in container"
        else
            echo -e "  ${YELLOW}⚠${NC} PHPUnit not found (may need composer install in Magento)"
        fi
    else
        echo -e "  ${YELLOW}⚠${NC} Docker running but magento247-phpfpm-1 not found"
        echo "     Containers available:"
        docker ps --format '  - {{.Names}}' | head -5
    fi
else
    echo -e "  ${YELLOW}⚠${NC} Docker not running (start it to run tests)"
    echo "     This is OK for setup verification"
fi

echo ""
echo "========================================="
echo -e "${GREEN}✓ Test suite setup complete!${NC}"
echo "========================================="
echo ""
echo "Next steps:"
echo "  1. Start Docker if not running"
echo "  2. Run: make check-containers"
echo "  3. Run: make test-quick"
echo ""
echo "For AI Agents:"
echo "  - Quick reference: cat AI_AGENT_REFERENCE.md"
echo "  - Full guide: cat TESTING.md"
echo "  - Run tests: make test-quick"
echo ""
