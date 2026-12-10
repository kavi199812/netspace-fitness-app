<?php

namespace App\Services\Supplements;

use App\Contracts\SupplementAdvisor;
use App\Services\Scanning\ScanReport;

/** Local-dev fake advisor so the Supplement Guide works without an Anthropic API key. */
class MockSupplementAdvisor implements SupplementAdvisor
{
    public function recommend(array $profile): ScanReport
    {
        $isPlantBased = in_array($profile['diet'] ?? '', ['vegan', 'vegetarian'], true);
        $isVegan = ($profile['diet'] ?? '') === 'vegan';
        $goal = $profile['goal'] ?? 'muscle';
        $budget = $profile['budget'] ?? 'moderate';
        $caffeine = $profile['caffeine'] ?? 'normal';
        $isMinor = ((int) ($profile['age'] ?? 25)) < 18;

        $protein = $isPlantBased
            ? [
                'name' => 'Plant Protein Blend (Pea & Rice)',
                'category' => 'Protein',
                'priority' => 'essential',
                'why_for_you' => 'Gives you a complete amino acid profile without dairy so you can comfortably hit your daily protein target.',
                'dosage' => '1 scoop (20-25 g protein) as needed',
                'timing' => 'Post-workout or mixed into oatmeal/smoothies',
                'top_brands' => ['Orgain', 'Vega Sport', 'Myprotein'],
                'what_to_look_for' => 'Pea + brown rice blend with 20+ g protein per scoop, low added sugar, and third-party heavy-metal testing.',
                'cautions' => '',
                'where_to_buy' => [
                    ['store' => 'iHerb', 'search_query' => 'Vega Sport Premium Plant Protein', 'note' => 'Reliable global shipping and verified stock'],
                    ['store' => 'Myprotein', 'search_query' => 'Vegan Protein Blend', 'note' => 'Great value per serving during frequent sales'],
                    ['store' => 'Amazon', 'search_query' => 'Orgain Organic Plant Protein Powder', 'note' => 'Buy from the official brand storefront'],
                ],
            ]
            : [
                'name' => 'Whey Protein Isolate',
                'category' => 'Protein',
                'priority' => 'essential',
                'why_for_you' => 'Fast-digesting, high-protein, low-calorie support to help hit your daily protein goal for recovery and lean mass.',
                'dosage' => '1 scoop (24-25 g protein) 1-2 times daily as needed',
                'timing' => 'After training or whenever a meal is low in protein',
                'top_brands' => ['Optimum Nutrition', 'Dymatize', 'Myprotein'],
                'what_to_look_for' => 'At least 24 g protein per scoop, minimal added sugars, and Informed Choice or NSF testing.',
                'cautions' => 'Skip or choose lactose-free isolate if you are sensitive to dairy.',
                'where_to_buy' => [
                    ['store' => 'iHerb', 'search_query' => 'Optimum Nutrition Gold Standard 100 Whey', 'note' => 'Direct brand sourcing with worldwide delivery'],
                    ['store' => 'Amazon', 'search_query' => 'Dymatize ISO100 Whey Protein Isolate', 'note' => 'Choose "Sold by Amazon" or the official store'],
                    ['store' => 'Myprotein', 'search_query' => 'Impact Whey Isolate', 'note' => 'Labdoor-tested and cost-effective in bulk'],
                ],
            ];

        $creatine = [
            'name' => 'Creatine Monohydrate',
            'category' => 'Strength & Performance',
            'priority' => 'essential',
            'why_for_you' => 'The most researched sports supplement in the world — improves strength, training volume, and muscle recovery.',
            'dosage' => '3-5 g daily (no loading phase needed)',
            'timing' => 'Any time of day, mixed with water or a meal',
            'top_brands' => ['Optimum Nutrition', 'Thorne', 'Nutricost'],
            'what_to_look_for' => '100% pure micronized creatine monohydrate (or Creapure) with zero fillers.',
            'cautions' => 'Drink plenty of water daily; mild 1-2 kg water weight gain in muscles is normal.',
            'where_to_buy' => [
                ['store' => 'iHerb', 'search_query' => 'Thorne Creatine Monohydrate', 'note' => 'NSF Certified for Sport, ships globally'],
                ['store' => 'Amazon', 'search_query' => 'Optimum Nutrition Micronized Creatine Monohydrate', 'note' => 'Widely available in 60-120 serving tubs'],
                ['store' => 'Bodybuilding.com', 'search_query' => 'Micronized Creatine Monohydrate', 'note' => 'Easy to compare price per gram'],
            ],
        ];

        $omega = $isVegan
            ? [
                'name' => 'Algae Omega-3 (EPA + DHA)',
                'category' => 'Recovery & Health',
                'priority' => 'helpful',
                'why_for_you' => '100% plant-based EPA and DHA to support joint comfort, heart health, and post-workout recovery.',
                'dosage' => '500-1,000 mg combined EPA + DHA daily',
                'timing' => 'With a meal that contains healthy fats',
                'top_brands' => ['Nordic Naturals', 'Sports Research', 'NOW Foods'],
                'what_to_look_for' => 'Vegan softgels with clearly listed EPA and DHA amounts, not just total algae oil.',
                'cautions' => '',
                'where_to_buy' => [
                    ['store' => 'iHerb', 'search_query' => 'Nordic Naturals Algae Omega', 'note' => 'Fresh batches with expiry dates listed'],
                    ['store' => 'Amazon', 'search_query' => 'Sports Research Vegan Omega 3 Algae', 'note' => 'Check official brand seller'],
                ],
            ]
            : [
                'name' => 'Omega-3 Fish Oil (EPA + DHA)',
                'category' => 'Recovery & Health',
                'priority' => 'helpful',
                'why_for_you' => 'Supports joint health, reduces exercise inflammation, and fills gaps if you eat oily fish less than twice a week.',
                'dosage' => '1,000-2,000 mg combined EPA + DHA daily',
                'timing' => 'With a main meal to improve absorption',
                'top_brands' => ['Nordic Naturals', 'Sports Research', 'NOW Foods'],
                'what_to_look_for' => 'IFOS 5-star or USP tested, triglyceride form, high EPA+DHA concentration.',
                'cautions' => 'Check with a doctor if you take blood-thinning medication.',
                'where_to_buy' => [
                    ['store' => 'iHerb', 'search_query' => 'Sports Research Triple Strength Omega 3 Fish Oil', 'note' => 'Climate-controlled storage and global shipping'],
                    ['store' => 'Amazon', 'search_query' => 'Nordic Naturals Ultimate Omega', 'note' => 'Look for official Nordic Naturals storefront'],
                ],
            ];

        $vitaminD = [
            'name' => 'Vitamin D3 (with K2)',
            'category' => 'Micronutrient',
            'priority' => 'helpful',
            'why_for_you' => 'Supports bone strength, immune function, and normal muscle performance, especially if you train indoors.',
            'dosage' => '1,000-2,000 IU daily',
            'timing' => 'In the morning with a meal containing fat',
            'top_brands' => ['Thorne', 'NOW Foods', 'Sports Research'],
            'what_to_look_for' => 'Cholecalciferol (D3) in oil softgels or drops; vegan lichen D3 if plant-based.',
            'cautions' => 'A quick blood test is the best way to confirm your exact dose.',
            'where_to_buy' => [
                ['store' => 'iHerb', 'search_query' => 'NOW Foods Vitamin D3 2000 IU', 'note' => 'Very affordable and GMP certified'],
                ['store' => 'Official Brand Site', 'search_query' => 'Thorne Vitamin D K2', 'note' => 'Direct from manufacturer'],
            ],
        ];

        $magnesium = [
            'name' => 'Magnesium Glycinate',
            'category' => 'Sleep & Recovery',
            'priority' => 'optional',
            'why_for_you' => 'Gentle on the stomach and supports deeper sleep and muscle relaxation on heavy training days.',
            'dosage' => '200-350 mg elemental magnesium daily',
            'timing' => '30-60 minutes before bed',
            'top_brands' => ['Doctor\'s Best', 'Pure Encapsulations', 'NOW Foods'],
            'what_to_look_for' => 'Chelated magnesium glycinate / bisglycinate (avoid magnesium oxide, which absorbs poorly).',
            'cautions' => '',
            'where_to_buy' => [
                ['store' => 'iHerb', 'search_query' => 'Doctors Best High Absorption Magnesium Glycinate', 'note' => 'Consistent stock and transparent reviews'],
                ['store' => 'GNC', 'search_query' => 'Magnesium Glycinate', 'note' => 'Available online and in global retail stores'],
            ],
        ];

        $supplements = $isMinor
            ? [$protein, $omega, $vitaminD]
            : ($budget === 'budget' ? [$protein, $creatine, $vitaminD] : [$protein, $creatine, $omega, $vitaminD, $magnesium]);

        $avoid = [
            'Proprietary "fat burner" pills (overpriced, poorly studied, and often overloaded with stimulants).',
            'BCAA powders if you already eat enough protein or use a protein shake — whole protein already includes BCAAs.',
        ];

        if ($caffeine === 'none' || $isMinor) {
            $avoid[] = 'Caffeinated pre-workout blends — skip stimulants and rely on a carb-rich snack and hydration before training.';
        }

        $titles = [
            'lose' => 'Fat Loss & Lean Retention Stack',
            'muscle' => 'Muscle & Strength Essentials',
            'endurance' => 'Endurance & Recovery Stack',
            'recovery' => 'Recovery & Joint Support Stack',
            'fit' => 'Daily Fitness Foundation Stack',
        ];

        return new ScanReport(
            result: SupplementResult::normalize([
                'title' => $titles[$goal] ?? 'Your Personalized Supplement Stack',
                'summary' => 'A focused, science-backed stack tailored to your goal, diet, and budget. Start with the Essential items first and only add Helpful or Optional picks once your training and meals are consistent.',
                'food_first_note' => 'Supplements cover the final 5-10%. Prioritize daily protein, colorful vegetables, hydration, and 7-8 hours of sleep first.',
                'supplements' => $supplements,
                'avoid' => $avoid,
                'buying_tips' => [
                    'Look for independent third-party testing seals like NSF Certified for Sport, Informed Choice, USP, or IFOS.',
                    'Avoid random third-party marketplace resellers — buy from iHerb, Myprotein, or the official brand store to prevent counterfeits.',
                    'Compare price per effective serving, not just tub size, and skip "proprietary blends" that hide exact ingredient amounts.',
                ],
                'safety_disclaimer' => 'General sports nutrition guidance only, not medical advice. Speak with a doctor or pharmacist before starting supplements if you are under 18, pregnant, or taking medication.',
            ]),
            model: 'mock',
            inputTokens: 0,
            outputTokens: 0,
        );
    }
}
