# ValueProviders Layout

This folder contains value-provider Magento modules that overlay the shared
connector code during deployment.

## Structure

- `ValueProviders/<customer>/app/code/...`: Value provider Magento modules
- Shared connector source remains in `Coveo/`
- Shared customer-agnostic enrichment modules live in `shared/app/code/...`

Example:

- `Coveo/CoveoConnector/...` (shared)
- `shared/app/code/Coveo/CoveoEnrichmentCore/...` (shared, customer-agnostic)
- `ValueProviders/mitre10/app/code/Mitre10/CoveoEnrichment/...` (value provider overlay)

Design rule:

- Shared modules must not reference customer namespaces.
- Value provider modules provide adapter implementations through DI preferences.

## Deployment

Use `scripts/deploy_to_docker_fpm.sh`.

- Shared overlay defaults to enabled (`RUN_SHARED_SYNC=1`).
- Value provider overlay is selected with `CUSTOMER=<customer>`.
- Select another value provider: `CUSTOMER=<customer> ./deploy_to_docker_fpm.sh`
- Disable value provider overlays: `RUN_CUSTOMER_SYNC=0 ./deploy_to_docker_fpm.sh`
- Disable shared overlays: `RUN_SHARED_SYNC=0 ./deploy_to_docker_fpm.sh`

Deployment order:

1. Sync shared connector (`Coveo/`) to `app/code/Coveo/`
2. Sync shared modules (`shared/app/code/`) to `app/code/`
3. Sync value provider overlay (`ValueProviders/<customer>/app/code/`) to `app/code/`
4. Run Magento upgrade/compile/cache steps
