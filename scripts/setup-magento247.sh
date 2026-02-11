#!/bin/bash

#######################################################################
# Magento 2.4.7-p8 Docker Setup Script
# 
# This script automates the setup of a Magento 2.4.7-p8 Docker environment
# using the Mark Shust Docker Magento template.
#
# Usage: ./setup-magento247.sh [OPTIONS]
#
# Options:
#   -p, --path PATH           Installation path (default: ~/magento247)
#   -n, --name NAME           Project/container name (default: magento247)
#   -d, --domain DOMAIN       Domain name (default: magento247.test)
#   --http-port PORT          HTTP port (default: 80)
#   --https-port PORT         HTTPS port (default: 443)
#   --mysql-port PORT         MySQL port (default: 3306)
#   --redis-port PORT         Redis port (default: 6379)
#   --opensearch-port PORT    OpenSearch HTTP port (default: 9200)
#   --opensearch-tcp PORT     OpenSearch TCP port (default: 9300)
#   --rabbitmq-port PORT      RabbitMQ port (default: 5672)
#   --rabbitmq-mgmt PORT      RabbitMQ management port (default: 15672)
#   --mailcatcher-port PORT   MailCatcher port (default: 1080)
#   --public-key KEY          Magento Marketplace public key
#   --private-key KEY         Magento Marketplace private key
#   --admin-user USER         Admin username (default: admin)
#   --admin-pass PASS         Admin password (default: Admin123!)
#   --admin-email EMAIL       Admin email (default: admin@example.com)
#   --skip-hosts              Skip adding hosts entry
#   -h, --help                Show this help message
#
#######################################################################

set -e

# Default values
INSTALL_PATH="$HOME/Sites/magento247"
PROJECT_NAME="magento247"
DOMAIN="magento247.test"
HTTP_PORT=80
HTTPS_PORT=443
MYSQL_PORT=3306
REDIS_PORT=6379
OPENSEARCH_PORT=9200
OPENSEARCH_TCP_PORT=9300
RABBITMQ_PORT=5672
RABBITMQ_MGMT_PORT=15672
MAILCATCHER_PORT=1080
PUBLIC_KEY=""
PRIVATE_KEY=""
ADMIN_USER="admin"
ADMIN_PASS="Admin123!"
ADMIN_EMAIL="admin@example.com"
SKIP_HOSTS=false

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Helper functions
log_info() {
    echo -e "${BLUE}[INFO]${NC} $1"
}

log_success() {
    echo -e "${GREEN}[SUCCESS]${NC} $1"
}

log_warning() {
    echo -e "${YELLOW}[WARNING]${NC} $1"
}

log_error() {
    echo -e "${RED}[ERROR]${NC} $1"
}

show_help() {
    head -40 "$0" | tail -35 | sed 's/^# //' | sed 's/^#//'
    exit 0
}

# Parse command line arguments
while [[ $# -gt 0 ]]; do
    case $1 in
        -p|--path)
            INSTALL_PATH="$2"
            shift 2
            ;;
        -n|--name)
            PROJECT_NAME="$2"
            shift 2
            ;;
        -d|--domain)
            DOMAIN="$2"
            shift 2
            ;;
        --http-port)
            HTTP_PORT="$2"
            shift 2
            ;;
        --https-port)
            HTTPS_PORT="$2"
            shift 2
            ;;
        --mysql-port)
            MYSQL_PORT="$2"
            shift 2
            ;;
        --redis-port)
            REDIS_PORT="$2"
            shift 2
            ;;
        --opensearch-port)
            OPENSEARCH_PORT="$2"
            shift 2
            ;;
        --opensearch-tcp)
            OPENSEARCH_TCP_PORT="$2"
            shift 2
            ;;
        --rabbitmq-port)
            RABBITMQ_PORT="$2"
            shift 2
            ;;
        --rabbitmq-mgmt)
            RABBITMQ_MGMT_PORT="$2"
            shift 2
            ;;
        --mailcatcher-port)
            MAILCATCHER_PORT="$2"
            shift 2
            ;;
        --public-key)
            PUBLIC_KEY="$2"
            shift 2
            ;;
        --private-key)
            PRIVATE_KEY="$2"
            shift 2
            ;;
        --admin-user)
            ADMIN_USER="$2"
            shift 2
            ;;
        --admin-pass)
            ADMIN_PASS="$2"
            shift 2
            ;;
        --admin-email)
            ADMIN_EMAIL="$2"
            shift 2
            ;;
        --skip-hosts)
            SKIP_HOSTS=true
            shift
            ;;
        -h|--help)
            show_help
            ;;
        *)
            log_error "Unknown option: $1"
            echo "Use -h or --help for usage information"
            exit 1
            ;;
    esac
done

# Expand path
INSTALL_PATH="${INSTALL_PATH/#\~/$HOME}"

# Display configuration
echo ""
echo "========================================"
echo " Magento 2.4.7-p8 Docker Setup"
echo "========================================"
echo ""
log_info "Configuration:"
echo "  Installation Path: $INSTALL_PATH"
echo "  Project Name:      $PROJECT_NAME"
echo "  Domain:            $DOMAIN"
echo "  HTTP Port:         $HTTP_PORT"
echo "  HTTPS Port:        $HTTPS_PORT"
echo "  MySQL Port:        $MYSQL_PORT"
echo "  Redis Port:        $REDIS_PORT"
echo "  OpenSearch Port:   $OPENSEARCH_PORT/$OPENSEARCH_TCP_PORT"
echo "  RabbitMQ Port:     $RABBITMQ_PORT/$RABBITMQ_MGMT_PORT"
echo "  MailCatcher Port:  $MAILCATCHER_PORT"
echo "  Admin User:        $ADMIN_USER"
echo ""

# Check for Magento keys
if [[ -z "$PUBLIC_KEY" || -z "$PRIVATE_KEY" ]]; then
    log_warning "Magento Marketplace keys not provided via command line."
    echo ""
    echo "Please enter your Magento Marketplace credentials:"
    echo "(Get them from https://marketplace.magento.com/customer/accessKeys/)"
    echo ""
    read -p "Public Key: " PUBLIC_KEY
    read -sp "Private Key: " PRIVATE_KEY
    echo ""
fi

if [[ -z "$PUBLIC_KEY" || -z "$PRIVATE_KEY" ]]; then
    log_error "Magento Marketplace keys are required"
    exit 1
fi

# Confirm before proceeding
echo ""
read -p "Proceed with installation? (y/N) " -n 1 -r
echo ""
if [[ ! $REPLY =~ ^[Yy]$ ]]; then
    log_info "Installation cancelled"
    exit 0
fi

echo ""

#######################################################################
# Step 1: Create installation directory
#######################################################################
log_info "Step 1: Creating installation directory..."

if [[ -d "$INSTALL_PATH" ]]; then
    log_warning "Directory $INSTALL_PATH already exists"
    read -p "Remove and recreate? (y/N) " -n 1 -r
    echo ""
    if [[ $REPLY =~ ^[Yy]$ ]]; then
        # Stop any running containers and remove volumes
        if [[ -f "$INSTALL_PATH/compose.yaml" ]]; then
            cd "$INSTALL_PATH"
            docker compose down -v 2>/dev/null || true
            cd - > /dev/null
        fi
        rm -rf "$INSTALL_PATH"
    else
        log_error "Cannot proceed with existing directory"
        exit 1
    fi
fi

mkdir -p "$INSTALL_PATH"
cd "$INSTALL_PATH"
log_success "Created $INSTALL_PATH"

#######################################################################
# Step 2: Download Mark Shust Docker template
#######################################################################
log_info "Step 2: Downloading Mark Shust Docker Magento template..."

curl -s https://raw.githubusercontent.com/markshust/docker-magento/master/lib/template | bash

log_success "Docker template downloaded"

#######################################################################
# Step 3: Modify compose.yaml for MySQL 8.0.36 and custom ports
#######################################################################
log_info "Step 3: Configuring compose.yaml..."

# Build the URL suffix for non-standard HTTPS ports
if [[ "$HTTPS_PORT" == "443" ]]; then
    BASE_URL="https://${DOMAIN}/"
else
    BASE_URL="https://${DOMAIN}:${HTTPS_PORT}/"
fi

# Create the modified compose.yaml
cat > compose.yaml << COMPOSE_EOF
## Mark Shust's Docker Configuration for Magento
## (https://github.com/markshust/docker-magento)
##
## Modified for MySQL 8.0.36 and custom ports
##
## Project: ${PROJECT_NAME}
## Domain: ${DOMAIN}
## Base URL: ${BASE_URL}

name: ${PROJECT_NAME}

services:
  app:
    image: markoshust/magento-nginx:1.24-0
    ports:
      - "${HTTP_PORT}:8000"
      - "${HTTPS_PORT}:8443"
    volumes: &appvolumes
      - ~/.composer:/var/www/.composer:cached
      - ~/.ssh/id_rsa:/var/www/.ssh/id_rsa:cached
      - ~/.ssh/known_hosts:/var/www/.ssh/known_hosts:cached
      - appdata:/var/www/html
      - sockdata:/sock
      - ssldata:/etc/nginx/certs
    extra_hosts: &appextrahosts
      - "host.docker.internal:host-gateway"

  phpfpm:
    image: markoshust/magento-php:8.3-fpm-4
    volumes: *appvolumes
    extra_hosts: *appextrahosts
    env_file: env/phpfpm.env

  db:
    image: mysql:8.0.36
    command:
      - --max_allowed_packet=64M
      - --optimizer_switch=prefer_ordering_index=off
      - --default-authentication-plugin=mysql_native_password
    ports:
      - "${MYSQL_PORT}:3306"
    env_file: env/db.env
    volumes:
      - dbdata:/var/lib/mysql
    healthcheck:
      test: 'mysqladmin ping -h localhost -pmagento'
      interval: 30s
      timeout: 30s
      retries: 3
    extra_hosts: *appextrahosts

  redis:
    image: redis:7.4-alpine
    ports:
      - "${REDIS_PORT}:6379"
    extra_hosts: *appextrahosts

  opensearch:
    image: markoshust/magento-opensearch:2.12-0
    ports:
      - "${OPENSEARCH_PORT}:9200"
      - "${OPENSEARCH_TCP_PORT}:9300"
    env_file: env/opensearch.env
    environment:
      - "discovery.type=single-node"
      - "cluster.routing.allocation.disk.threshold_enabled=false"
      - "index.blocks.read_only_allow_delete"
      - "ES_JAVA_OPTS=-Xms512m -Xmx512m"
    extra_hosts: *appextrahosts

  rabbitmq:
    image: markoshust/magento-rabbitmq:4.1-0
    ports:
      - "${RABBITMQ_PORT}:5672"
      - "${RABBITMQ_MGMT_PORT}:15672"
    volumes:
      - rabbitmqdata:/var/lib/rabbitmq
    env_file: env/rabbitmq.env
    extra_hosts: *appextrahosts

  mailcatcher:
    image: sj26/mailcatcher
    ports:
      - "${MAILCATCHER_PORT}:1080"
    extra_hosts: *appextrahosts

volumes:
  appdata:
  dbdata:
  rabbitmqdata:
  sockdata:
  ssldata:
COMPOSE_EOF

log_success "compose.yaml configured with MySQL 8.0.36 and custom ports"

#######################################################################
# Step 4: Configure Composer authentication
#######################################################################
log_info "Step 4: Configuring Composer authentication..."

mkdir -p .composer
cat > .composer/auth.json << AUTH_EOF
{
    "http-basic": {
        "repo.magento.com": {
            "username": "${PUBLIC_KEY}",
            "password": "${PRIVATE_KEY}"
        }
    }
}
AUTH_EOF

log_success "Composer authentication configured"

#######################################################################
# Step 5: Download and Install Magento
# Using the template's built-in scripts which handle volume mounting
#######################################################################
log_info "Step 5: Downloading and installing Magento 2.4.7-p8..."
log_info "This will take 10-15 minutes. Please be patient..."

# Use the template's download script with our version
# First, create a patched version that uses our specific version
cat > bin/download-custom << 'DOWNLOAD_EOF'
#!/usr/bin/env bash
set -o errexit

VERSION=${1:-2.4.7-p8}
EDITION=${2:-community}

if [ -d "./src" ] && [ "$(ls -A ./src 2>/dev/null)" ]; then
  echo "Error: The \"src\" directory is not empty. Please remove all contents within this directory and try again."
  exit 1
fi

# Create src directory if it doesn't exist
mkdir -p src

bin/stop 2>/dev/null || true

bin/start --no-dev
[ $? != 0 ] && echo "Failed to start Docker services" && exit

bin/setup-composer-auth

bin/fixowns

echo "Downloading Magento ${EDITION} edition version ${VERSION}..."
bin/clinotty composer create-project --repository=https://repo.magento.com/ magento/project-${EDITION}-edition="${VERSION}" .

# Copy auth.json to var/composer_home if it doesn't exist
bin/clinotty [ ! -f "./var/composer_home/auth.json" ] && bin/clinotty mkdir -p ./var/composer_home && bin/clinotty cp /var/www/.composer/auth.json ./var/composer_home/auth.json || true

echo "Magento download complete."
DOWNLOAD_EOF
chmod +x bin/download-custom

# Run the custom download script
bin/download-custom "2.4.7-p8" "community"

log_success "Magento 2.4.7-p8 downloaded"

#######################################################################
# Step 6: Install Magento
#######################################################################
log_info "Step 6: Installing Magento..."

bin/setup-install "${DOMAIN}"

log_success "Magento installed"

#######################################################################
# Step 7: Copy files from container to host
#######################################################################
log_info "Step 7: Copying files from container to host..."

bin/copyfromcontainer --all

log_success "Files copied"

#######################################################################
# Step 8: Create admin user
#######################################################################
log_info "Step 8: Creating admin user..."

bin/clinotty bin/magento admin:user:create \
    --admin-user="${ADMIN_USER}" \
    --admin-password="${ADMIN_PASS}" \
    --admin-email="${ADMIN_EMAIL}" \
    --admin-firstname="Admin" \
    --admin-lastname="User"

log_success "Admin user created: ${ADMIN_USER}"

#######################################################################
# Step 9: Disable TwoFactorAuth and Adobe modules
# (These cause issues without proper configuration)
#######################################################################
log_info "Step 9: Disabling TwoFactorAuth and Adobe IMS modules..."

bin/clinotty bin/magento module:disable \
    Magento_AdminAdobeImsTwoFactorAuth \
    Magento_TwoFactorAuth \
    Magento_AdminAdobeIms \
    Magento_AdobeImsApi \
    Magento_AdobeIms \
    Magento_AdobeStockAdminUi \
    Magento_AdobeStockImageAdminUi \
    Magento_AdobeStockClient \
    Magento_AdobeStockAsset \
    Magento_AdobeStockImage

# Clear generated code to remove TFA observers
log_info "Clearing generated code..."
bin/clinotty bash -c "rm -rf generated/code generated/metadata && mkdir -p generated/code generated/metadata"

# Copy updated config.php back to host (module:disable modified it in container)
bin/copyfromcontainer app/etc/config.php

log_success "Modules disabled"

#######################################################################
# Step 10: Run setup:upgrade and DI compile
#######################################################################
log_info "Step 10: Running setup:upgrade..."

bin/clinotty bin/magento setup:upgrade

log_info "Compiling DI..."

bin/clinotty bin/magento setup:di:compile

log_success "Setup upgrade and DI compile completed"

#######################################################################
# Step 11: Configure base URLs for non-standard ports
#######################################################################
if [[ "$HTTPS_PORT" != "443" ]]; then
    log_info "Step 11: Configuring base URLs for port ${HTTPS_PORT}..."
    
    bin/clinotty bin/magento config:set web/unsecure/base_url "http://${DOMAIN}:${HTTP_PORT}/"
    bin/clinotty bin/magento config:set web/secure/base_url "${BASE_URL}"
    
    log_success "Base URLs configured"
else
    log_info "Step 11: Using standard ports, skipping base URL configuration"
fi

#######################################################################
# Step 12: Setup SSL certificate
#######################################################################
log_info "Step 12: Setting up SSL certificate..."

bin/setup-ssl "${DOMAIN}"

log_success "SSL certificate generated"

#######################################################################
# Step 13: Deploy static content and flush cache
#######################################################################
log_info "Step 13: Deploying static content..."

bin/clinotty bin/magento setup:static-content:deploy -f

log_info "Flushing cache..."

bin/clinotty bin/magento cache:flush

log_success "Static content deployed and cache flushed"

#######################################################################
# Step 14: Add hosts entry
#######################################################################
if [[ "$SKIP_HOSTS" == false ]]; then
    log_info "Step 14: Adding hosts entry..."
    
    if grep -q "${DOMAIN}" /etc/hosts; then
        log_warning "${DOMAIN} already exists in /etc/hosts"
    else
        log_warning "Adding ${DOMAIN} to /etc/hosts requires sudo"
        echo "127.0.0.1 ${DOMAIN}" | sudo tee -a /etc/hosts > /dev/null
        log_success "Added ${DOMAIN} to /etc/hosts"
    fi
else
    log_info "Step 14: Skipping hosts entry (--skip-hosts specified)"
    log_warning "You need to manually add '127.0.0.1 ${DOMAIN}' to /etc/hosts"
fi

#######################################################################
# Installation complete
#######################################################################
echo ""
echo "========================================"
echo " Installation Complete!"
echo "========================================"
echo ""
log_success "Magento 2.4.7-p8 has been installed successfully!"
echo ""
echo "  Frontend URL:  ${BASE_URL}"
echo "  Admin URL:     ${BASE_URL}admin/"
echo "  Admin User:    ${ADMIN_USER}"
echo "  Admin Pass:    ${ADMIN_PASS}"
echo ""
echo "  MailCatcher:   http://localhost:${MAILCATCHER_PORT}"
echo "  RabbitMQ:      http://localhost:${RABBITMQ_MGMT_PORT}"
echo ""
echo "  Installation Path: ${INSTALL_PATH}"
echo ""
echo "Useful commands (run from ${INSTALL_PATH}):"
echo "  bin/start      - Start containers"
echo "  bin/stop       - Stop containers"
echo "  bin/bash       - Open bash in PHP container"
echo "  bin/magento    - Run Magento CLI commands"
echo "  bin/composer   - Run Composer commands"
echo ""

# Save configuration for reference
cat > "${INSTALL_PATH}/setup-config.txt" << CONFIG_EOF
# Magento 2.4.7-p8 Installation Configuration
# Generated: $(date)

INSTALL_PATH=${INSTALL_PATH}
PROJECT_NAME=${PROJECT_NAME}
DOMAIN=${DOMAIN}
BASE_URL=${BASE_URL}

# Ports
HTTP_PORT=${HTTP_PORT}
HTTPS_PORT=${HTTPS_PORT}
MYSQL_PORT=${MYSQL_PORT}
REDIS_PORT=${REDIS_PORT}
OPENSEARCH_PORT=${OPENSEARCH_PORT}
OPENSEARCH_TCP_PORT=${OPENSEARCH_TCP_PORT}
RABBITMQ_PORT=${RABBITMQ_PORT}
RABBITMQ_MGMT_PORT=${RABBITMQ_MGMT_PORT}
MAILCATCHER_PORT=${MAILCATCHER_PORT}

# Admin
ADMIN_USER=${ADMIN_USER}
ADMIN_EMAIL=${ADMIN_EMAIL}

# Database (from env/db.env)
# Host: db
# Database: magento
# User: magento
# Password: magento

# To recreate this setup:
# ./setup-magento247.sh \\
#   --path "${INSTALL_PATH}" \\
#   --name "${PROJECT_NAME}" \\
#   --domain "${DOMAIN}" \\
#   --http-port ${HTTP_PORT} \\
#   --https-port ${HTTPS_PORT} \\
#   --mysql-port ${MYSQL_PORT} \\
#   --redis-port ${REDIS_PORT} \\
#   --opensearch-port ${OPENSEARCH_PORT} \\
#   --opensearch-tcp ${OPENSEARCH_TCP_PORT} \\
#   --rabbitmq-port ${RABBITMQ_PORT} \\
#   --rabbitmq-mgmt ${RABBITMQ_MGMT_PORT} \\
#   --mailcatcher-port ${MAILCATCHER_PORT} \\
#   --admin-user "${ADMIN_USER}" \\
#   --admin-pass "YOUR_PASSWORD" \\
#   --public-key "YOUR_PUBLIC_KEY" \\
#   --private-key "YOUR_PRIVATE_KEY"
CONFIG_EOF

log_info "Configuration saved to ${INSTALL_PATH}/setup-config.txt"
echo ""
