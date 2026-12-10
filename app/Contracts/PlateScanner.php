<?php

namespace App\Contracts;

use App\Services\Scanning\ScanFailedException;
use App\Services\Scanning\ScanReport;

interface PlateScanner
{
    /**
     * Analyse one meal photo.
     *
     * @param  string  $imageBytes  raw image bytes (JPEG/PNG/WebP)
     * @param  string  $mediaType  e.g. "image/jpeg" (detected server-side, not client-claimed)
     *
     * @throws ScanFailedException when no usable result could be produced (the caller refunds the credit)
     */
    public function scan(string $imageBytes, string $mediaType): ScanReport;
}
