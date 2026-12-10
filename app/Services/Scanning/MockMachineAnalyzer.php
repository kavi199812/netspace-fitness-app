<?php

namespace App\Services\Scanning;

use App\Contracts\MachineAnalyzer;

/** Canned machine guides so the whole flow can be built and tested without an API key. */
class MockMachineAnalyzer implements MachineAnalyzer
{
    public function analyze(array $images, array $libraryNames): ScanReport
    {
        if (! app()->runningUnitTests()) {
            usleep(900_000); // feel like a real network call in local development
        }

        $samples = [
            [
                'machine_name' => 'Lat pulldown machine',
                'summary' => 'Pulls a bar down towards your chest to build the big muscles of your back. (Sample data from the mock analyzer.)',
                'primary_muscles' => ['Lats', 'Upper back'],
                'secondary_muscles' => ['Biceps', 'Rear shoulders', 'Forearms'],
                'how_to_use' => [
                    'Sit down and set the thigh pad so your legs are held firmly under it.',
                    'Reach up and hold the bar slightly wider than your shoulders, palms facing away.',
                    'Lean back a little and keep your chest up.',
                    'Pull the bar down to your upper chest by driving your elbows towards your hips.',
                    'Pause for a moment, then let the bar rise slowly until your arms are straight.',
                ],
                'setup_tips' => ['Pick a weight you can pull for 10 to 12 smooth reps.', 'Do not swing your body to move the bar.'],
                'common_mistakes' => ['Pulling the bar behind your neck.', 'Leaning far back and using momentum.'],
                'safety' => ['Let the bar up under control; never let the stack drop.'],
                'suggested_sets_reps' => '2-3 sets of 10-12 reps with a light weight',
                'exercises' => [
                    ['name' => 'Lat pulldown', 'how' => 'Wide overhand grip, pull to the upper chest.', 'search_query' => 'lat pulldown proper form beginner'],
                    ['name' => 'Close-grip pulldown', 'how' => 'Narrow grip handle, pull to the chest with elbows in.', 'search_query' => 'close grip lat pulldown form'],
                ],
                'confidence' => 'high',
            ],
            [
                'machine_name' => 'Leg press machine',
                'summary' => 'Pushes a weighted platform away with your legs, a safe way to train the whole front of your thighs. (Sample data from the mock analyzer.)',
                'primary_muscles' => ['Quadriceps', 'Glutes'],
                'secondary_muscles' => ['Hamstrings', 'Calves'],
                'how_to_use' => [
                    'Sit with your back and hips flat against the pad.',
                    'Place your feet shoulder-width apart in the middle of the platform.',
                    'Release the safety handles and lower the platform until your knees are about 90 degrees.',
                    'Push through your whole foot until your legs are almost straight, without locking your knees.',
                    'Lower slowly and repeat, then lock the safety handles when finished.',
                ],
                'setup_tips' => ['Start with a very light weight to learn the movement.', 'Keep your lower back against the seat the whole time.'],
                'common_mistakes' => ['Locking the knees at the top.', 'Letting the hips curl up off the seat at the bottom.'],
                'safety' => ['Always set the safety stops before you start.'],
                'suggested_sets_reps' => '2-3 sets of 10-15 reps with a light weight',
                'exercises' => [
                    ['name' => 'Leg press', 'how' => 'Feet shoulder-width, push the platform away.', 'search_query' => 'leg press proper form beginner'],
                    ['name' => 'Calf press on leg press', 'how' => 'Push with your toes only, keeping legs straight.', 'search_query' => 'leg press calf raise form'],
                ],
                'confidence' => 'high',
            ],
            [
                'machine_name' => 'Chest press machine',
                'summary' => 'Pushes handles forward to work your chest, shoulders and triceps. (Sample data from the mock analyzer.)',
                'primary_muscles' => ['Chest'],
                'secondary_muscles' => ['Front shoulders', 'Triceps'],
                'how_to_use' => [
                    'Adjust the seat so the handles are level with the middle of your chest.',
                    'Sit with your back flat and feet on the floor.',
                    'Hold the handles and push them forward until your arms are nearly straight.',
                    'Return slowly until you feel a stretch across your chest.',
                ],
                'setup_tips' => ['Keep your shoulders down and back, away from your ears.'],
                'common_mistakes' => ['Shrugging the shoulders up.', 'Bouncing the weight at the bottom.'],
                'safety' => ['Do not lock your elbows hard at the top.'],
                'suggested_sets_reps' => '2-3 sets of 10-12 reps with a light weight',
                'exercises' => [
                    ['name' => 'Chest press machine', 'how' => 'Push the handles straight forward from chest height.', 'search_query' => 'chest press machine proper form'],
                ],
                'confidence' => 'medium',
            ],
        ];

        $pick = $samples[crc32($images[0]['bytes'] ?? '') % count($samples)];

        return new ScanReport(
            result: MachineResult::normalize($pick + ['is_gym_equipment' => true]),
            model: 'mock',
        );
    }
}
