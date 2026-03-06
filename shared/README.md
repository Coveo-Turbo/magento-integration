# Shared Modules

`shared/app/code` contains customer-agnostic Magento modules.

These modules can be deployed for any customer and should not reference
customer-specific namespaces.

Example:

- `Coveo/CoveoEnrichmentCore`: generic enrichment hooks + provider interfaces

Customer modules under `customers/<customer>/app/code` should provide concrete
implementations by wiring DI preferences to these interfaces.
