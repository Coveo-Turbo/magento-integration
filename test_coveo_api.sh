#!/bin/bash

# Coveo API Test Script
# This script sends the captured request to Coveo API for testing

set -e

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

echo -e "${BLUE}========================================${NC}"
echo -e "${BLUE}Coveo API Test Script${NC}"
echo -e "${BLUE}========================================${NC}"
echo ""

# Check if test file exists
if [ ! -f "test_request.json" ]; then
    echo -e "${RED}Error: test_request.json not found${NC}"
    echo "Please copy a request file first"
    exit 1
fi

# Get file size
FILE_SIZE=$(wc -c < test_request.json | tr -d ' ')
echo -e "${YELLOW}Request file size: ${FILE_SIZE} bytes${NC}"

# Get API credentials from Magento config
echo -e "${YELLOW}Reading Coveo configuration...${NC}"

# Set these values directly
API_URL="https://api-au.cloud.coveo.com/push/v1/"
ORG_ID="totaltoolsnonproduction1b9a600cn"
SOURCE_ID="totaltoolsnonproduction1b9a600cn-sabxnxzympohbfsapusxes2knm"
API_KEY="xx9d1911ac-1be2-471f-a27f-ad3db4fbb2a2"  # ADD YOUR API KEY HERE

# Or try to read from Magento config
if [ -z "$API_KEY" ]; then
    echo -e "${YELLOW}Trying to read from Magento config...${NC}"
    API_KEY=$(docker exec magento247-phpfpm-1 bin/magento config:show coveoconnector/general/api_key 2>/dev/null | grep -v "doesn't exist" || echo "")
fi

if [ -z "$API_URL" ] || [ -z "$API_KEY" ]; then
    echo -e "${RED}Could not retrieve API credentials from Magento${NC}"
    echo ""
    echo "Please provide them manually:"
    read -p "API URL (e.g., https://api-au.cloud.coveo.com/push/v1/): " API_URL
    read -p "Organization ID: " ORG_ID
    read -p "Source ID: " SOURCE_ID
    read -p "API Key: " API_KEY
fi

echo -e "${GREEN}API URL: ${API_URL}${NC}"
echo -e "${GREEN}Organization ID: ${ORG_ID}${NC}"
echo -e "${GREEN}Source ID: ${SOURCE_ID}${NC}"
echo -e "${GREEN}API Key: ${API_KEY:0:8}...${NC}"
echo ""

# Option to test with modified JSON (remove false values)
echo "Test options:"
echo "  1) Send original JSON (100 products, 228K)"
echo "  2) Send cleaned JSON (remove false/null values)"
echo "  3) Send half (50 products, 98K)"
echo "  4) Send quarter (25 products, 50K)"
echo "  5) Send 10 products (22K)"
echo "  6) Exit"
echo ""
read -p "Choose option [1-6]: " choice

case $choice in
    1)
        echo -e "${BLUE}Sending original JSON (100 products)...${NC}"
        REQUEST_FILE="test_request.json"
        ;;
    2)
        echo -e "${BLUE}Creating cleaned JSON (removing false/null values)...${NC}"
        jq 'walk(if type == "object" then with_entries(select(.value != false and .value != null and .value != "")) else . end)' test_request.json > test_request_cleaned.json
        REQUEST_FILE="test_request_cleaned.json"
        FILE_SIZE=$(wc -c < "$REQUEST_FILE" | tr -d ' ')
        echo -e "${GREEN}Cleaned file size: ${FILE_SIZE} bytes${NC}"
        ;;
    3)
        echo -e "${BLUE}Sending half (50 products)...${NC}"
        REQUEST_FILE="test_request_half.json"
        ;;
    4)
        echo -e "${BLUE}Sending quarter (25 products)...${NC}"
        REQUEST_FILE="test_request_quarter.json"
        ;;
    5)
        echo -e "${BLUE}Sending 10 products...${NC}"
        REQUEST_FILE="test_request_10.json"
        ;;
    6)
        echo "Exiting..."
        exit 0
        ;;
    *)
        echo -e "${RED}Invalid choice${NC}"
        exit 1
        ;;
esac

echo ""
echo -e "${BLUE}Sending request to Coveo...${NC}"
echo ""

# Send request to Coveo
HTTP_CODE=$(curl -w "%{http_code}" -o response.json \
    -X PUT \
    -H "Content-Type: application/octet-stream" \
    -H "x-amz-server-side-encryption: AES256" \
    --data-binary "@${REQUEST_FILE}" \
    "${API_URL}" 2>/dev/null)

echo -e "${YELLOW}HTTP Status Code: ${HTTP_CODE}${NC}"
echo ""

if [ -s response.json ]; then
    echo -e "${YELLOW}Response Body:${NC}"
    cat response.json | jq . 2>/dev/null || cat response.json
    echo ""
fi

if [ "$HTTP_CODE" = "200" ] || [ "$HTTP_CODE" = "201" ] || [ "$HTTP_CODE" = "202" ]; then
    echo -e "${GREEN}✓ Success!${NC}"
    exit 0
else
    echo -e "${RED}✗ Failed${NC}"
    exit 1
fi
