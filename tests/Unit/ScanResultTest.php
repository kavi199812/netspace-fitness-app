<?php

namespace Tests\Unit;

use App\Services\Scanning\ScanFailedException;
use App\Services\Scanning\ScanResult;
use PHPUnit\Framework\TestCase;

class ScanResultTest extends TestCase
{
    public function test_it_cleans_and_bounds_model_output(): void
    {
        $result = ScanResult::normalize([
            'is_food' => true,
            'notes' => str_repeat('x', 500),
            'items' => [
                ['name' => '  Rice  ', 'portion_grams' => -5, 'calories' => 99999, 'protein_g' => 'abc', 'carbs_g' => 12.345, 'fat_g' => 1, 'confidence' => 'very sure'],
                ['name' => '', 'portion_grams' => 10, 'calories' => 10, 'protein_g' => 1, 'carbs_g' => 1, 'fat_g' => 1, 'confidence' => 'high'],
                'not an item',
            ],
        ]);

        $this->assertCount(1, $result['items']);
        $this->assertSame('Rice', $result['items'][0]['name']);
        $this->assertSame(0, $result['items'][0]['portion_grams']);
        $this->assertSame(5000, $result['items'][0]['calories']);
        $this->assertSame(0.0, $result['items'][0]['protein_g']);
        $this->assertSame(12.3, $result['items'][0]['carbs_g']);
        $this->assertSame('low', $result['items'][0]['confidence']);
        $this->assertSame(200, mb_strlen($result['notes']));
    }

    public function test_totals_are_computed_by_us_not_the_model(): void
    {
        $result = ScanResult::normalize([
            'is_food' => true, 'notes' => '',
            'items' => [
                ['name' => 'A', 'portion_grams' => 100, 'calories' => 100, 'protein_g' => 1.5, 'carbs_g' => 10, 'fat_g' => 2, 'confidence' => 'high'],
                ['name' => 'B', 'portion_grams' => 50, 'calories' => 50, 'protein_g' => 2.25, 'carbs_g' => 5, 'fat_g' => 1, 'confidence' => 'high'],
            ],
        ]);

        $this->assertSame(['calories' => 150.0, 'protein_g' => 3.8, 'carbs_g' => 15.0, 'fat_g' => 3.0], $result['totals']);
    }

    public function test_not_food_has_no_items(): void
    {
        $result = ScanResult::normalize(['is_food' => false, 'notes' => 'a cat', 'items' => [['name' => 'Cat', 'portion_grams' => 1, 'calories' => 1, 'protein_g' => 1, 'carbs_g' => 1, 'fat_g' => 1, 'confidence' => 'high']]]);

        $this->assertFalse($result['is_food']);
        $this->assertSame([], $result['items']);
    }

    public function test_food_claim_with_no_usable_items_counts_as_not_food(): void
    {
        $this->assertFalse(ScanResult::normalize(['is_food' => true, 'notes' => '', 'items' => []])['is_food']);
    }

    public function test_garbage_structure_fails_safely(): void
    {
        $this->expectException(ScanFailedException::class);
        ScanResult::normalize(null);
    }
}
