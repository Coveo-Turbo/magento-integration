# Magento Local Docker Setup (mitre10)

This is the tested setup flow for this repository on macOS.

## 1) Prerequisites

- Docker Desktop running
- Homebrew installed
- `auth.json` present in repo root (`mitre10/auth.json`)

Verify Docker:

```bash
docker --version
docker compose version
```

## 2) Install only required host tools

`ece-docker` needs host `php`, and this repo needs `composer` for dependency install.

```bash
brew install php@8.2 composer
brew link --overwrite --force php@8.2
echo 'export PATH="/opt/homebrew/opt/php@8.2/bin:/opt/homebrew/opt/php@8.2/sbin:$PATH"' >> ~/.zshrc
source ~/.zshrc
php -v
composer --version
```

## 3) Install dependencies

```bash
cd /Users/acherney2/repos/ps_mitre10/mitre10
composer install --no-interaction --prefer-dist
```

If patch `patches/MIT0000-3869-unbxd-indexer-performance-optimisation.patch` fails in your environment, temporarily disable it for install:

```bash
mv patches/MIT0000-3869-unbxd-indexer-performance-optimisation.patch patches/MIT0000-3869-unbxd-indexer-performance-optimisation.patch.disabled
composer install --no-interaction --prefer-dist
# Optional restore after install
mv patches/MIT0000-3869-unbxd-indexer-performance-optimisation.patch.disabled patches/MIT0000-3869-unbxd-indexer-performance-optimisation.patch
```

## 4) Ensure Magento base files exist in project root

This repo may be missing root Magento base files before first bootstrap. Run:

```bash
mkdir -p app/etc
cp -f vendor/magento/magento2-base/app/etc/NonComposerComponentRegistration.php app/etc/NonComposerComponentRegistration.php
rsync -a vendor/magento/magento2-base/ ./ --exclude .git --exclude composer.json --exclude composer.lock
```

Validate:

```bash
php bin/magento --version
```

## 5) Build Docker config and start containers

```bash
php vendor/bin/ece-docker build:compose --mode=developer --sync-engine=native --expose-db-port=3306 --no-varnish
docker compose up -d
docker compose ps
```

Expected key services: `fpm`, `db`, `redis`, `opensearch`, `rabbitmq`, `tls`.

If compose warns about orphaned `varnish` container from an old build:

```bash
docker compose up -d --remove-orphans
```

## 6) Configure Magento for Docker service hostnames

Seed `app/etc/env.php` from repo `env.php` and update hosts/DB creds for Docker:

```bash
cp -f env.php app/etc/env.php
perl -0pi -e "s/'host' => '127\\.0\\.0\\.1'/'host' => 'db'/g; s/'host'\\s*=>\\s*'localhost'/'host' => 'rabbitmq'/g; s/'opensearch_server_hostname' => 'http:\\/\\/127\\.0\\.0\\.1'/'opensearch_server_hostname' => 'opensearch'/g; s/'dbname' => 'm10_stg'/'dbname' => 'magento2'/g; s/'username' => 'root'/'username' => 'magento2'/g; s/'password' => 'root'/'password' => 'magento2'/g" app/etc/env.php
```

## 7) Import database dump (recommended path)

Dump location in this workspace:

`stg3/db/040320261049.sql.gz`

Import into Docker DB:

```bash
docker compose exec -T db mysql -uroot -pmagento2 -e "DROP DATABASE IF EXISTS magento2; CREATE DATABASE magento2 CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;"
gzip -dc /Users/acherney2/repos/ps_mitre10/stg3/db/040320261049.sql.gz \
	| sed -E '/^USE `.*`;/d' \
	| docker compose exec -T db mysql -uroot -pmagento2 magento2
```

## 8) Run Magento post-import tasks

```bash
docker compose exec -T fpm php bin/magento --version
docker compose exec -T fpm php bin/magento setup:upgrade
docker compose exec -T fpm php bin/magento indexer:reindex
docker compose exec -T fpm php bin/magento cache:clean
docker compose exec -T fpm php bin/magento cache:flush
```

If `setup:upgrade` fails with ElasticSuite/OpenSearch connectivity, run:

```bash
docker compose exec -T db mysql -uroot -pmagento2 -D magento2 -e "\
INSERT INTO core_config_data (scope,scope_id,path,value) VALUES ('default',0,'smile_elasticsuite_core_base_settings/es_client/servers','opensearch:9200') ON DUPLICATE KEY UPDATE value=VALUES(value); \
INSERT INTO core_config_data (scope,scope_id,path,value) VALUES ('default',0,'smile_elasticsuite_core_base_settings/es_client/enable_https_mode','0') ON DUPLICATE KEY UPDATE value=VALUES(value); \
INSERT INTO core_config_data (scope,scope_id,path,value) VALUES ('default',0,'smile_elasticsuite_core_base_settings/es_client/enable_http_auth','0') ON DUPLICATE KEY UPDATE value=VALUES(value);"
docker compose exec -T fpm php bin/magento cache:clean config
docker compose exec -T fpm php bin/magento setup:upgrade
docker compose exec -T fpm php bin/magento indexer:reindex
```

If DB is empty and you are not importing a dump, run first-time install instead:

```bash
docker compose exec -T fpm php bin/magento setup:install \
	--base-url=http://localhost/ \
	--db-host=db --db-name=magento2 --db-user=magento2 --db-password=magento2 \
	--admin-firstname=Admin --admin-lastname=User --admin-email=admin@example.com \
	--admin-user=admin --admin-password='Admin123!@#' \
	--language=en_US --currency=NZD --timezone=Pacific/Auckland --use-rewrites=1 \
	--search-engine=opensearch --opensearch-host=opensearch --opensearch-port=9200 --opensearch-enable-auth=0
```

## 9) Access and operations

- HTTPS endpoint (from current compose): `https://localhost`
- HTTP endpoint may also be mapped on `80` via `tls` service

### Local domain mapping (recommended for this dump)

Apply these DB updates (exact set used locally):

```bash
docker compose exec -T db mysql -uroot -pmagento2 -D magento2 <<'SQL'
UPDATE core_config_data SET value = 'http://mitre10.loc/' where path = 'web/unsecure/base_url' and scope = 'default';
UPDATE core_config_data SET value = 'http://mitre10.loc/' where path = 'web/secure/base_url' and scope = 'default';
UPDATE core_config_data SET value = 'http://mitre10.loc/' where path = 'web/unsecure/base_link_url' and scope = 'default';
UPDATE core_config_data SET value = 'http://mitre10.loc/' where path = 'web/secure/base_link_url' and scope = 'default';

UPDATE core_config_data SET value = 'http://hth.mitre10.loc/' where path = 'web/unsecure/base_url' and scope = 'websites' and scope_id = 7;
UPDATE core_config_data SET value = 'http://hth.mitre10.loc/' where path = 'web/secure/base_url' and scope = 'websites' and scope_id = 7;
UPDATE core_config_data SET value = 'http://hth.mitre10.loc/' where path = 'web/unsecure/base_link_url' and scope = 'websites' and scope_id = 7;
UPDATE core_config_data SET value = 'http://hth.mitre10.loc/' where path = 'web/secure/base_link_url' and scope = 'websites' and scope_id = 7;

UPDATE core_config_data SET value = 'http://pk.mitre10.loc/' where path = 'web/unsecure/base_url' and scope = 'websites' and scope_id = 9;
UPDATE core_config_data SET value = 'http://pk.mitre10.loc/' where path = 'web/secure/base_url' and scope = 'websites' and scope_id = 9;
UPDATE core_config_data SET value = 'http://pk.mitre10.loc/' where path = 'web/unsecure/base_link_url' and scope = 'websites' and scope_id = 9;
UPDATE core_config_data SET value = 'http://pk.mitre10.loc/' where path = 'web/secure/base_link_url' and scope = 'websites' and scope_id = 9;

UPDATE core_config_data SET value = '1' where path = 'system/full_page_cache/caching_application';
UPDATE core_config_data SET value = '0' where path = 'sales_email/general/async_sending';
UPDATE core_config_data SET value = '0' where path = 'catalog/magento_catalogpermissions/enabled';
SQL

docker compose exec -T fpm php bin/magento cache:clean config
docker compose exec -T fpm php bin/magento cache:flush
```

Add hosts on macOS:

```bash
echo '127.0.0.1 mitre10.loc hth.mitre10.loc pk.mitre10.loc' | sudo tee -a /etc/hosts
```

Verify:

```bash
curl -I http://mitre10.loc/
curl -I http://mitre10.loc/admin/
```

Expected from current workspace after the SQL update:

- `mitre10.loc` storefront: `200`
- `mitre10.loc/admin` : `200`
- `hth.mitre10.loc/admin` and `pk.mitre10.loc/admin` may return redirect (`301`) depending on website routing

### Admin user login / password reset

If admin prompts for Two-Factor setup in local Docker, disable 2FA modules in `app/etc/config.php`:

```php
'Magento_TwoFactorAuth' => 0,
'Magento_AdminAdobeImsTwoFactorAuth' => 0,
```

Then import config and verify module status:

```bash
docker compose exec -T fpm php bin/magento app:config:import
docker compose exec -T fpm php bin/magento module:status Magento_TwoFactorAuth Magento_AdminAdobeImsTwoFactorAuth
```

If `cache:clean` fails with `The OTP window must be a numeric value`, use filesystem-level cache cleanup:

```bash
docker compose exec -T fpm sh -lc 'rm -rf var/cache/* var/page_cache/* var/view_preprocessed/* generated/metadata/* generated/code/*'
docker compose restart fpm web tls
```

If you need known local admin credentials, create a local admin user:

```bash
docker compose exec -T fpm php bin/magento admin:user:create \
	--admin-user=localadmin \
	--admin-password='LocalAdmin123!@#' \
	--admin-email=localadmin@mitre10.loc \
	--admin-firstname=Local \
	--admin-lastname=Admin
```

If the username already exists, reset password for that user:

```bash
docker compose exec -T fpm php bin/magento admin:user:unlock localadmin
docker compose exec -T fpm php bin/magento admin:user:change-password \
	--username=localadmin \
	--password='LocalAdmin123!@#'
```

Optional: list active admin users from DB:

```bash
docker compose exec -T db mysql -uroot -pmagento2 -D magento2 -e "SELECT user_id,username,email,is_active FROM admin_user ORDER BY user_id;"
```

### Unbxd on first pass (recommended)

For local setup in this repo, keep Unbxd modules enabled from the first pass, and keep `Mitre10_SmileVirtualCategory` disabled.

Reason: `Mitre10_SmileVirtualCategory/etc/indexer.xml` currently breaks merged indexer XML validation during `setup:upgrade` (missing required attributes on `unbxd_products` override).

Apply this module state:

```bash
docker compose exec -T fpm php bin/magento module:disable Mitre10_SmileVirtualCategory
docker compose exec -T fpm php bin/magento module:enable Unbxd_ProductFeed Unbxd_SearchJs Mitre10_Unbxd
docker compose exec -T fpm php -d memory_limit=-1 bin/magento setup:upgrade
```

Verify:

```bash
docker compose exec -T fpm php bin/magento module:status Unbxd_ProductFeed Unbxd_SearchJs Mitre10_Unbxd Mitre10_SmileVirtualCategory
```

Expected:

- `Unbxd_ProductFeed : Module is enabled`
- `Unbxd_SearchJs : Module is enabled`
- `Mitre10_Unbxd : Module is enabled`
- `Mitre10_SmileVirtualCategory : Module is disabled`

Verification commands:

```bash
curl -k -I https://localhost/
curl -k -I https://localhost/admin/
docker compose exec -T fpm php bin/magento info:adminuri
curl -I http://mitre10.loc/
curl -I http://mitre10.loc/admin/
```

Current validated status in this workspace:

- Storefront: `https://localhost` returns HTTP `200`.
- Admin URI reported by CLI is `/admin`.
- Local-domain flow works after DB base-url updates and hosts mapping:
	- `http://mitre10.loc/` returns `200`
	- `http://mitre10.loc/admin/` returns `200`
- `https://localhost/admin/` can still be misleading depending on base URL config and host headers; use `mitre10.loc` for admin login.

Commands:

```bash
docker compose logs -f
docker compose down
docker compose down -v   # destructive
```

## 10) Install Coveo connector module (from `magento_connector`)

Source package path used in this workspace:

`/Users/acherney2/repos/ps_mitre10/magento_connector/CoveoConnector2.0.0.zip`

Install into Magento app code:

```bash
cd /Users/acherney2/repos/ps_mitre10/mitre10
rm -rf app/code/Coveo/CoveoConnector
mkdir -p app/code/Coveo
unzip -qo /Users/acherney2/repos/ps_mitre10/magento_connector/CoveoConnector2.0.0.zip -d /tmp
cp -R /tmp/CoveoConnector app/code/Coveo/CoveoConnector
```

Enable and run setup steps:

```bash
docker compose exec -T fpm php bin/magento module:enable Coveo_CoveoConnector
docker compose exec -T fpm php bin/magento setup:upgrade
docker compose exec -T fpm php bin/magento setup:di:compile
docker compose exec -T fpm php -d memory_limit=-1 bin/magento setup:static-content:deploy -f en_AU en_US
```

Verify:

```bash
docker compose exec -T fpm php bin/magento module:status Coveo_CoveoConnector
```

Expected:

- `Coveo_CoveoConnector : Module is enabled`

If `setup:upgrade` fails with invalid merged XML in `Mitre10_SmileVirtualCategory/etc/indexer.xml`, temporary workaround used locally:

```bash
docker compose exec -T fpm php bin/magento module:disable Mitre10_SmileVirtualCategory
docker compose exec -T fpm php bin/magento setup:upgrade
```

Then continue compile/deploy commands above.

Note: this leaves `Mitre10_SmileVirtualCategory` disabled until its `indexer.xml` is fixed.

## 11) Keep Docker-only footprint

If you accidentally installed extra native tooling, keep only Docker + PHP 8.2 (+ composer if you need dependency updates):

```bash
brew uninstall --ignore-dependencies php php@8.3 aspell || true
brew install php@8.2 composer
brew link --overwrite --force php@8.2
```
