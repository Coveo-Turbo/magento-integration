<?php
/**
 * Mitre10 Coveo Enrichment Module Registration
 *
 * Enriches Coveo product feed with label and stock availability data
 * via DI plugins on the Coveo connector.
 */

use Magento\Framework\Component\ComponentRegistrar;

ComponentRegistrar::register(
    ComponentRegistrar::MODULE,
    'Mitre10_CoveoEnrichment',
    __DIR__
);
