<?php

namespace App\Contracts;

use App\Services\Scanning\ScanFailedException;
use App\Services\Scanning\ScanReport;

interface MachineAnalyzer
{
    /**
     * Identify a gym machine from one to three photos and explain how to use it.
     *
     * @param  list<array{bytes: string, mediaType: string}>  $images
     * @param  list<string>  $libraryNames  names of the app's own exercises, so suggestions can link to their guides
     *
     * @throws ScanFailedException when no usable result could be produced (the caller refunds the credit)
     */
    public function analyze(array $images, array $libraryNames): ScanReport;
}
