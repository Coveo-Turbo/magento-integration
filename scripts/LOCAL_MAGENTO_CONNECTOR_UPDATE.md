# CoveoConnector2.1.0 Deployment Guide (macOS, Local Magento)

`CoveoConnector2.1.0.zip` package contains exactly these top-level folders:

```text
Coveo
ValueProviders
```

## What You Received

- `Coveo`: Shared Coveo modules (connector + enrichment core).
- `ValueProviders`: Customer-specific overlay modules, including Mitre10 enrichment providers.

## Internal Layout

```text
Coveo/
  CoveoConnector/
    ...
  CoveoEnrichmentCore/
    Api/
      StockAvailabilityProviderInterface.php
      LabelProviderInterface.php
    ...

ValueProviders/
  mitre10/
    app/
      code/
        Mitre10/
          CoveoEnrichment/
            composer.json
            registration.php
            README.md
            etc/
              module.xml
              di.xml
              adminhtml/
            Model/
              LabelProvider.php
              StockAvailabilityProvider.php
              ProviderNotes.md
```

## Placement in Local Magento

Place package content into your local Magento project as follows:

- Copy `Coveo/CoveoConnector` into `app/code/Coveo/CoveoConnector`.
- Copy `Coveo/CoveoEnrichmentCore` into `app/code/Coveo/CoveoEnrichmentCore`.
- Copy `ValueProviders/mitre10/app/code/Mitre10/CoveoEnrichment` into `app/code/Mitre10/CoveoEnrichment`.

Keep both modules present together so the enrichment wiring can resolve correctly.

## Receiver Checklist

1. Confirm module trees exist in local Magento under `app/code/Coveo` and `app/code/Mitre10`.
2. Confirm `Coveo/CoveoEnrichmentCore/Api/StockAvailabilityProviderInterface.php` exists.
3. Confirm `Mitre10_CoveoEnrichment` files are present, especially `etc/di.xml` and both provider classes in `Model/`.
4. Run your standard local Magento maintenance flow according to team convention (upgrade, compile, cache refresh).
5. Validate the Coveo-bound product output includes label and stock availability enrichment values.

## Module Intent

- Base connector logic stays in `Coveo/CoveoConnector`.
- Shared enrichment interfaces and defaults stay in `Coveo/CoveoEnrichmentCore`.
- Mitre10-specific enrichment stays in `ValueProviders/mitre10/.../Mitre10/CoveoEnrichment`.
- This separation preserves clean upgrade boundaries between shared connector code and customer-specific provider logic.