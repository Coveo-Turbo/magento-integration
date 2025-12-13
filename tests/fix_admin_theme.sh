#!/usr/bin/env bash

set -euo pipefail

DB_CONTAINER="${DB_CONTAINER:-magento247-db-1}"
PHP_CONTAINER="${PHP_CONTAINER:-magento247-phpfpm-1}"
DB_HOST="${DB_HOST:-localhost}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-magento}"
DB_NAME="${DB_NAME:-magento}"

mysql_query() {
  docker exec "${DB_CONTAINER}" mysql -h "${DB_HOST}" -u "${DB_USER}" -p"${DB_PASS}" "${DB_NAME}" -N -B -e "$1" 2>/dev/null
}

magento() {
  docker exec "${PHP_CONTAINER}" bin/magento "$@" 2>/dev/null
}

hr() { echo "----------------------------------------"; }
section() { echo ""; hr; echo "$1"; hr; }

theme_is_registered() {
  # Expects a full theme path like: adminhtml/Magento/backend or frontend/Magento/luma
  local full_path="$1"
  if [ -z "${full_path}" ]; then
    echo "0"
    return 0
  fi

  docker exec -e THEME_FULL_PATH="${full_path}" "${PHP_CONTAINER}" php -r 'require "app/bootstrap.php"; $bootstrap=\Magento\Framework\App\Bootstrap::create(BP, []); $om=$bootstrap->getObjectManager(); $cr=$om->get(\Magento\Framework\Component\ComponentRegistrarInterface::class); $p=$cr->getPath(\Magento\Framework\Component\ComponentRegistrar::THEME, getenv("THEME_FULL_PATH")); echo ($p ? "1\n" : "0\n");' 2>/dev/null | tail -n 1
}

section "Locate admin theme_id (Magento/backend)"
admin_theme_id=$(mysql_query "SELECT theme_id FROM theme WHERE area='adminhtml' AND theme_path='Magento/backend' LIMIT 1;" | tail -n 1)
if [ -z "${admin_theme_id}" ]; then
  echo "adminhtml theme not found yet; running setup:upgrade to repopulate theme table (non-fatal)"
  set +e
  magento setup:upgrade
  set -e
  admin_theme_id=$(mysql_query "SELECT theme_id FROM theme WHERE area='adminhtml' AND theme_path='Magento/backend' LIMIT 1;" | tail -n 1)
fi

if [ -z "${admin_theme_id}" ]; then
  echo "ERROR: Could not find theme_id for adminhtml Magento/backend" >&2
  echo "Known adminhtml themes:" >&2
  mysql_query "SELECT theme_id, theme_path FROM theme WHERE area='adminhtml' ORDER BY theme_id;" >&2 || true
  exit 1
fi

echo "Magento/backend theme_id=${admin_theme_id}"

section "Locate frontend theme_id (Magento/luma)"
frontend_theme_id=$(mysql_query "SELECT theme_id FROM theme WHERE area='frontend' AND theme_path='Magento/luma' LIMIT 1;" | tail -n 1)
if [ -z "${frontend_theme_id}" ]; then
  echo "ERROR: Could not find theme_id for frontend Magento/luma" >&2
  echo "Known frontend themes:" >&2
  mysql_query "SELECT theme_id, theme_path FROM theme WHERE area='frontend' ORDER BY theme_id;" >&2 || true
  exit 1
fi
echo "Magento/luma theme_id=${frontend_theme_id}"

section "Current admin theme config"
mysql_query "SELECT scope, scope_id, value FROM core_config_data WHERE path='admin/design/theme/theme_id' ORDER BY scope, scope_id;" | cat

section "Current frontend theme config"
mysql_query "SELECT scope, scope_id, value FROM core_config_data WHERE path='design/theme/theme_id' ORDER BY scope, scope_id;" | cat

section "Set admin/design/theme/theme_id to Magento/backend"
mysql_query "
INSERT INTO core_config_data (scope, scope_id, path, value)
VALUES ('default', 0, 'admin/design/theme/theme_id', '${admin_theme_id}')
ON DUPLICATE KEY UPDATE value=VALUES(value);
" >/dev/null

echo "Updated core_config_data."

section "Reset admin URL to /admin"
# Prefer CLI because it updates app/etc/env.php safely.
set +e
docker exec "${PHP_CONTAINER}" bin/magento setup:config:set --backend-frontname=admin 2>/dev/null
set -e

# Also clear any DB-level overrides.
mysql_query "
INSERT INTO core_config_data (scope, scope_id, path, value)
VALUES
  ('default', 0, 'admin/url/use_custom', '0'),
  ('default', 0, 'admin/url/custom', ''),
  ('default', 0, 'admin/url/use_custom_path', '0'),
  ('default', 0, 'admin/url/custom_path', ''),
  ('default', 0, 'admin/url/use_custom_url', '0'),
  ('default', 0, 'admin/url/custom_url', '')
ON DUPLICATE KEY UPDATE value=VALUES(value);
" >/dev/null || true

echo "Admin URL reset requested (frontName=admin; custom admin url/path disabled)."

section "Reset base URLs to https://magento.test/"
# After importing a cloud DB, base_link_url can be set for the admin store (stores/0), which can redirect admin to a remote domain.
mysql_query "
UPDATE core_config_data
SET value='https://magento.test/'
WHERE (path LIKE 'web/%/base_url' OR path LIKE 'web/%/base_link_url')
  AND value LIKE 'http%';
" >/dev/null || true

echo "Base URLs updated (web/*/base_url + web/*/base_link_url => https://magento.test/)."

section "Ensure frontend theme is registered (fallback to Magento/luma)"
current_frontend_id=$(mysql_query "SELECT value FROM core_config_data WHERE scope='default' AND scope_id=0 AND path='design/theme/theme_id' LIMIT 1;" | tail -n 1)
if [ -z "${current_frontend_id}" ]; then
  echo "No default frontend theme configured; setting to Magento/luma (${frontend_theme_id})."
  current_frontend_id=""
fi

if [ -n "${current_frontend_id}" ]; then
  current_frontend_full_path=$(mysql_query "SELECT CONCAT(area,'/',theme_path) FROM theme WHERE theme_id='${current_frontend_id}' LIMIT 1;" | tail -n 1)
  echo "Current frontend theme_id=${current_frontend_id} full_path=${current_frontend_full_path}"
  current_registered=$(theme_is_registered "${current_frontend_full_path}")
else
  current_registered="0"
fi

if [ "${current_registered}" != "1" ]; then
  echo "Frontend theme is missing/unregistered; switching to Magento/luma (${frontend_theme_id})."
  mysql_query "
INSERT INTO core_config_data (scope, scope_id, path, value)
VALUES ('default', 0, 'design/theme/theme_id', '${frontend_theme_id}')
ON DUPLICATE KEY UPDATE value=VALUES(value);
" >/dev/null
else
  echo "✓ Frontend theme appears registered; leaving as-is."
fi

section "Clear generated/view caches"
# Remove generated/view cache that can keep bad theme resolution around.
docker exec "${PHP_CONTAINER}" rm -rf \
  /var/www/html/var/cache \
  /var/www/html/var/page_cache \
  /var/www/html/var/view_preprocessed \
  /var/www/html/generated/code \
  /var/www/html/generated/metadata \
  2>/dev/null || true

set +e
magento cache:clean
magento cache:flush
set -e

echo "Caches cleared."

section "Verify"
mysql_query "SELECT scope, scope_id, value FROM core_config_data WHERE path='admin/design/theme/theme_id' ORDER BY scope, scope_id;" | cat
mysql_query "SELECT scope, scope_id, value FROM core_config_data WHERE path='design/theme/theme_id' ORDER BY scope, scope_id;" | cat

echo ""
echo "Done. Retry https://magento.test/ and https://magento.test/admin"