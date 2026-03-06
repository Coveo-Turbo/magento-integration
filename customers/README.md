# Customer Overlay Layout

This folder contains customer-specific Magento modules that overlay the shared
connector code during deployment.

## Structure

- `customers/<customer>/app/code/...`: Customer-specific Magento modules
- Shared connector source remains in `Coveo/`

Example:

- `Coveo/CoveoConnector/...` (shared)
- `customers/mitre10/app/code/Mitre10/CoveoEnrichment/...` (customer overlay)

## Deployment

Use `scripts/deploy_to_docker_fpm.sh`.

- Default customer overlay: `mitre10`
- Select another customer: `CUSTOMER=<customer> ./deploy_to_docker_fpm.sh`
- Disable overlays: `RUN_CUSTOMER_SYNC=0 ./deploy_to_docker_fpm.sh`

Deployment order:

1. Sync shared connector (`Coveo/`) to `app/code/Coveo/`
2. Sync customer overlay (`customers/<customer>/app/code/`) to `app/code/`
3. Run Magento upgrade/compile/cache steps
