<?php

namespace App\Contracts;

use App\Services\Scanning\ScanReport;

interface SupplementAdvisor
{
    /**
     * Generate a personalized supplement guide from validated user profile inputs.
     *
     * @param  array<string, mixed>  $profile
     */
    public function recommend(array $profile): ScanReport;
}
