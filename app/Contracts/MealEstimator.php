<?php

namespace App\Contracts;

use App\Services\Scanning\ScanFailedException;
use App\Services\Scanning\ScanReport;

interface MealEstimator
{
    /**
     * Work out the nutrition of foods the customer typed in, each with the weight they ate.
     *
     * @param  list<array{name: string, grams: float|int}>  $foods
     *
     * @throws ScanFailedException when no usable result could be produced
     */
    public function estimate(array $foods): ScanReport;
}
