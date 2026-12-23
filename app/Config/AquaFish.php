<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Shared business and simulation parameters (docs/code-04-contract.md §3).
 */
class AquaFish extends BaseConfig
{
    public float $earthRadiusKm         = 6371.0;
    public int $baseShippingFee         = 30000;
    public int $baseShippingDistanceKm  = 10;
    public int $extraShippingFeePerKm   = 3000;
    public float $depositRate           = 0.30;
    public int $depositDeadlineHours    = 24;
    public int $slowSourceWarningHours  = 12;
}
