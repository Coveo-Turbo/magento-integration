<?php
/**
 * Coveo Enrichment Core module registration.
 */

use Magento\Framework\Component\ComponentRegistrar;

ComponentRegistrar::register(
    ComponentRegistrar::MODULE,
    'Coveo_CoveoEnrichmentCore',
    __DIR__
);
