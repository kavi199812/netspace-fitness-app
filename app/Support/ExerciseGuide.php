<?php

namespace App\Support;

/**
 * Plain-language "how to do it" text for every built-in exercise: [steps, tips].
 * Keyed by exercise name (must match WorkoutLibrary::EXERCISES, a test checks this).
 * General guidance only: the app says so, and tells people to stop if something hurts.
 */
class ExerciseGuide
{
    public const GUIDE = [
        // ------------------------------------------------------------ chest
        'Push-up' => [
            ['Start in a high plank: hands a little wider than your shoulders, body in one straight line from head to heels.', 'Lower your chest toward the floor, elbows pointing about 45° back from your body.', 'Stop when your chest is just above the floor.', 'Push the floor away until your arms are straight again.'],
            ['Squeeze your abs and buttocks so your hips do not sag or pike up.', 'Too hard? Put your hands on a bench or table, or do them from your knees.'],
        ],
        'Incline push-up' => [
            ['Place your hands on a stable bench, table or step, a little wider than your shoulders.', 'Walk your feet back until your body is one straight line.', 'Lower your chest to the edge of the support.', 'Push back up until your arms are straight.'],
            ['The higher the support, the easier it is. Lower the support as you get stronger.', 'Keep your neck relaxed and look slightly ahead.'],
        ],
        'Bench press' => [
            ['Lie on the bench with your eyes under the bar, feet flat on the floor, shoulder blades pulled together.', 'Grip the bar a little wider than your shoulders and lift it off the rack with straight arms.', 'Lower the bar to your mid-chest, elbows about 45–75° from your body.', 'Press the bar back up until your arms are straight.'],
            ['Keep your buttocks on the bench and your wrists straight over your elbows.', 'Lifting heavy? Use a spotter or set the safety pins. Start light.'],
        ],
        'Incline dumbbell press' => [
            ['Set the bench to a slight incline (about 30°) and sit with a dumbbell on each thigh.', 'Lie back and bring the dumbbells to the sides of your chest, palms facing forward.', 'Press them up until your arms are straight, bringing them slightly together.', 'Lower slowly back to chest level.'],
            ['A steep incline shifts work to the shoulders. Keep it low for the upper chest.', 'Move both dumbbells evenly.'],
        ],
        'Dumbbell fly' => [
            ['Lie on a bench holding dumbbells above your chest, palms facing each other.', 'Keep a small bend in your elbows and open your arms out wide in an arc.', 'Lower until you feel a stretch across your chest, no lower than shoulder level.', 'Squeeze your chest to bring the dumbbells back together above you.'],
            ['Go light: this is a stretch-and-squeeze move, not a heavy lift.', 'Keep the elbow bend the same throughout. Do not turn it into a press.'],
        ],
        'Chest press machine' => [
            ['Adjust the seat so the handles are level with the middle of your chest.', 'Sit back with your shoulder blades against the pad and feet flat.', 'Push the handles forward until your arms are almost straight.', 'Return slowly until you feel a light stretch in your chest.'],
            ['Do not lock your elbows hard at the top.', 'Keep your back against the pad the whole time.'],
        ],
        'Cable crossover' => [
            ['Set both pulleys high. Hold a handle in each hand and step forward, one foot ahead for balance.', 'Lean slightly forward with a small bend in your elbows.', 'Bring the handles down and together in front of your hips in a wide arc.', 'Squeeze your chest, then return slowly with control.'],
            ['Keep your arms almost straight and your body still. Do not swing.', 'Use a light weight and focus on the squeeze.'],
        ],
        // ------------------------------------------------------------- back
        'Pull-up' => [
            ['Hang from the bar with an overhand grip a little wider than your shoulders, arms straight.', 'Pull your shoulder blades down, then pull your elbows toward your ribs.', 'Keep pulling until your chin is over the bar.', 'Lower slowly until your arms are straight again.'],
            ['Do not swing or kick. Slow and controlled counts more.', 'Too hard? Use a resistance band or the assisted pull-up machine, or lower slowly from the top.'],
        ],
        'Inverted row' => [
            ['Set a bar at about waist height. Lie under it and grip it a little wider than your shoulders.', 'Straighten your body from heels to head, heels on the floor.', 'Pull your chest up to the bar, squeezing your shoulder blades together.', 'Lower slowly until your arms are straight.'],
            ['Keep your hips up. Do not let them sag.', 'Bend your knees to make it easier, or walk your feet forward to make it harder.'],
        ],
        'Lat pulldown' => [
            ['Sit with your thighs under the pad and hold the bar with a wide overhand grip.', 'Lean back very slightly and keep your chest up.', 'Pull the bar down to your upper chest by driving your elbows down and back.', 'Let the bar rise slowly until your arms are straight.'],
            ['Do not pull the bar behind your neck.', 'Do not swing your body to get the weight down. Lower the weight if you do.'],
        ],
        'Barbell row' => [
            ['Stand with feet hip-width apart and hinge forward at the hips until your back is nearly flat, knees slightly bent.', 'Hold the bar with an overhand grip, arms straight.', 'Pull the bar to your lower ribs, keeping your elbows close to your body.', 'Lower it slowly until your arms are straight.'],
            ['Keep your back flat the whole time. Never round it.', 'Keep your head in line with your spine and do not jerk the weight.'],
        ],
        'Dumbbell row' => [
            ['Put one knee and the same-side hand on a bench. Keep your back flat and parallel to the floor.', 'Hold a dumbbell in the other hand with your arm hanging straight down.', 'Pull the dumbbell up to your hip, elbow close to your body.', 'Lower slowly, then repeat and switch sides.'],
            ['Think of pulling with your elbow, not your hand.', 'Keep your shoulders square. Do not twist your body.'],
        ],
        'Seated cable row' => [
            ['Sit at the machine with your feet on the platform and knees slightly bent. Hold the handle with straight arms.', 'Sit tall with your chest up.', 'Pull the handle to your belly, squeezing your shoulder blades together.', 'Return slowly until your arms are straight.'],
            ['Do not lean far back as you pull.', 'Keep your shoulders down, away from your ears.'],
        ],
        'Deadlift' => [
            ['Stand with feet hip-width apart and the bar over the middle of your feet.', 'Hinge at your hips and bend your knees to grip the bar just outside your legs. Keep your back flat and chest up.', 'Push the floor away with your legs and stand tall, keeping the bar close to your body.', 'Lower the bar by pushing your hips back first, then bending your knees.'],
            ['Never round your lower back. Start light and learn the movement first.', 'Squeeze your buttocks at the top and do not lean back.'],
        ],
        // --------------------------------------------------------- shoulders
        'Overhead press' => [
            ['Hold the bar at shoulder height with an overhand grip just outside your shoulders. Stand with feet hip-width apart.', 'Squeeze your buttocks and abs so your body stays steady.', 'Press the bar straight up, moving your head slightly back so it passes your face.', 'Finish with the bar over your head and lower it slowly to your shoulders.'],
            ['Do not arch your lower back. If you do, lower the weight.', 'Keep your wrists straight over your elbows.'],
        ],
        'Dumbbell shoulder press' => [
            ['Sit or stand holding a dumbbell at each shoulder, palms facing forward.', 'Brace your abs and keep your ribs down.', 'Press the dumbbells up until your arms are almost straight, bringing them slightly together.', 'Lower slowly to shoulder level.'],
            ['Do not shrug your shoulders up to your ears.', 'Sit with back support if you tend to arch your back.'],
        ],
        'Lateral raise' => [
            ['Stand holding light dumbbells at your sides, a small bend in your elbows.', 'Raise your arms out to the sides until they reach shoulder height.', 'Pause briefly, then lower slowly.'],
            ['Use light weights. Lifting too heavy makes you swing.', 'Lead with your elbows, not your hands, and keep your shoulders down.'],
        ],
        'Face pull' => [
            ['Set a rope handle on a cable at about face height. Take a step back with arms straight.', 'Pull the rope toward your face, spreading your hands apart.', 'Finish with your elbows high and your shoulder blades squeezed together.', 'Return slowly until your arms are straight.'],
            ['Use a light weight and keep your torso still.', 'This is great for your rear shoulders and posture.'],
        ],
        'Pike push-up' => [
            ['Start in a push-up position, then walk your feet in and lift your hips high so your body forms an upside-down V.', 'Bend your elbows and lower the top of your head toward the floor between your hands.', 'Push back up until your arms are straight.'],
            ['Keep your hips high the whole time.', 'Put your feet on a low step to make it harder.'],
        ],
        // -------------------------------------------------------------- arms
        'Biceps curl' => [
            ['Stand holding dumbbells at your sides, palms facing forward.', 'Keeping your elbows next to your body, curl the weights up to your shoulders.', 'Squeeze at the top, then lower slowly until your arms are straight.'],
            ['Do not swing your body to lift the weight.', 'Keep your elbows still. Only your forearms move.'],
        ],
        'Hammer curl' => [
            ['Stand holding dumbbells at your sides with palms facing each other.', 'Curl the weights up toward your shoulders, keeping your palms facing in.', 'Lower slowly until your arms are straight.'],
            ['Keep your elbows pinned to your sides.', 'This also works your forearms.'],
        ],
        'Triceps pushdown' => [
            ['Stand facing a high cable with a rope or bar. Hold it with elbows bent and tucked against your sides.', 'Push the handle down until your arms are straight.', 'Squeeze the back of your arms, then let it rise slowly until your forearms are just past parallel.'],
            ['Keep your elbows still. Do not let them drift forward.', 'Do not lean over the weight. Stand tall.'],
        ],
        'Triceps dip' => [
            ['Sit on the edge of a bench with your hands next to your hips. Slide your buttocks off the bench, legs out in front.', 'Bend your elbows to lower your body until your upper arms are about parallel to the floor.', 'Push through your palms to straighten your arms.'],
            ['Keep your back close to the bench and your shoulders down.', 'Bend your knees to make it easier. Stop if your shoulders hurt.'],
        ],
        'Skull crusher' => [
            ['Lie on a bench holding a bar or dumbbells above your chest with straight arms.', 'Keeping your upper arms still, bend your elbows to lower the weight toward your forehead.', 'Extend your arms to push the weight back up.'],
            ['Use a light weight and keep your elbows pointing at the ceiling.', 'Ask for a spotter when using a heavy bar.'],
        ],
        'Overhead triceps extension' => [
            ['Stand or sit holding one dumbbell with both hands above your head, arms straight.', 'Keeping your upper arms close to your ears, bend your elbows to lower the weight behind your head.', 'Straighten your arms to bring it back up.'],
            ['Keep your abs tight and do not arch your back.', 'Go lighter than you think. Control matters more than weight.'],
        ],
        // -------------------------------------------------------------- legs
        'Squat' => [
            ['Rest the bar across your upper back (not your neck). Stand with feet a little wider than your shoulders, toes slightly out.', 'Brace your abs, then bend your knees and hips to sit down and back.', 'Go down until your thighs are at least parallel to the floor, keeping your chest up and knees in line with your toes.', 'Push through your whole foot to stand back up.'],
            ['Keep your heels on the floor and your back flat.', 'Use the safety bars in a rack, and learn the movement with a light bar first.'],
        ],
        'Bodyweight squat' => [
            ['Stand with feet shoulder-width apart, toes slightly out, arms in front for balance.', 'Push your hips back and bend your knees as if sitting into a chair.', 'Lower until your thighs are about parallel to the floor, chest up.', 'Push through your feet to stand back up.'],
            ['Keep your knees in line with your toes. Do not let them cave in.', 'Keep your heels flat on the floor.'],
        ],
        'Goblet squat' => [
            ['Hold one dumbbell upright against your chest with both hands. Stand with feet a little wider than your shoulders.', 'Sit down between your knees, keeping your chest up and elbows inside your knees.', 'Go as low as you can with a flat back.', 'Stand back up by pushing through your feet.'],
            ['Holding the weight in front helps you keep your chest tall.', 'Great for learning a good squat.'],
        ],
        'Walking lunge' => [
            ['Stand tall holding a dumbbell in each hand at your sides.', 'Step forward with one leg and lower your back knee toward the floor, both knees bent about 90°.', 'Push through your front foot to bring your back leg forward into the next step.', 'Keep walking, alternating legs.'],
            ['Keep your torso upright and your front knee over your ankle.', 'Take big enough steps so your front heel stays down.'],
        ],
        'Romanian deadlift' => [
            ['Stand holding a bar in front of your thighs, feet hip-width apart, knees slightly bent.', 'Push your hips straight back, sliding the bar down your thighs with a flat back.', 'Lower until you feel a stretch in the back of your legs, usually just below your knees.', 'Squeeze your buttocks and drive your hips forward to stand tall.'],
            ['Keep the bar close to your legs and your back flat. Never round it.', 'It is a hip hinge, not a squat. Your knees stay almost straight.'],
        ],
        'Leg press' => [
            ['Sit in the machine with your back flat against the pad and feet shoulder-width apart on the platform.', 'Release the safety handles and bend your knees to lower the platform toward your chest.', 'Stop when your knees are at about 90°, with your lower back still on the pad.', 'Push the platform away, stopping just before your knees lock.'],
            ['Do not let your lower back lift off the seat.', 'Never lock your knees hard at the top.'],
        ],
        'Leg curl' => [
            ['Adjust the machine so the pad rests just above your heels and the pivot lines up with your knees.', 'Curl your heels toward your buttocks.', 'Squeeze the back of your thighs, then return slowly.'],
            ['Do not lift your hips off the pad.', 'Control the way down. Do not let the weight drop.'],
        ],
        'Leg extension' => [
            ['Sit with your back against the pad and the roller resting on your lower shins.', 'Straighten your legs until they are almost fully extended.', 'Squeeze the front of your thighs, then lower slowly.'],
            ['Do not swing the weight up.', 'If your knees hurt, use a lighter weight or skip this one and ask your coach.'],
        ],
        'Standing calf raise' => [
            ['Stand with the balls of your feet on a step or the machine platform, heels hanging off.', 'Rise up onto your toes as high as you can.', 'Pause, then lower slowly until you feel a deep stretch in your calves.'],
            ['Use the full range of motion, with a slow stretch at the bottom.', 'Keep your knees almost straight.'],
        ],
        'Glute bridge' => [
            ['Lie on your back with knees bent and feet flat on the floor, hip-width apart.', 'Push through your heels and lift your hips until your body is a straight line from shoulders to knees.', 'Squeeze your buttocks at the top, then lower slowly.'],
            ['Do not over-arch your lower back at the top.', 'Hold a dumbbell on your hips to make it harder.'],
        ],
        'Hip thrust' => [
            ['Sit on the floor with your upper back against a bench, a bar across your hips (use a pad), knees bent and feet flat.', 'Push through your heels and lift your hips until your thighs are parallel to the floor.', 'Squeeze your buttocks hard at the top, chin tucked.', 'Lower slowly.'],
            ['Your shins should be about vertical at the top.', 'Do not push your ribs up. Keep your core tight.'],
        ],
        'Step-up' => [
            ['Stand in front of a sturdy bench or step, holding a dumbbell in each hand.', 'Place one foot fully on the step.', 'Push through that heel to stand up on the step.', 'Lower slowly with the same leg, then repeat and switch sides.'],
            ['Use the front leg to do the work. Do not push off the back foot.', 'Pick a step height where your knee is about 90°.'],
        ],
        // -------------------------------------------------------------- core
        'Plank' => [
            ['Lie face down, then lift up onto your forearms and toes, elbows under your shoulders.', 'Make your body a straight line from head to heels.', 'Squeeze your abs and buttocks and breathe steadily.', 'Hold for the time your coach set.'],
            ['Do not let your hips sag or lift up.', 'Too hard? Rest your knees on the floor. Stop if your lower back hurts.'],
        ],
        'Side plank' => [
            ['Lie on your side with your elbow under your shoulder and legs stacked.', 'Lift your hips so your body is a straight line from head to feet.', 'Hold, breathing steadily, then switch sides.'],
            ['Do not let your hips drop.', 'Bend your bottom knee to make it easier.'],
        ],
        'Crunch' => [
            ['Lie on your back with knees bent and feet flat, hands lightly behind your head or across your chest.', 'Curl your shoulders up off the floor by tightening your abs.', 'Pause, then lower slowly.'],
            ['Do not pull on your neck. Look at the ceiling.', 'The movement is small. Focus on squeezing your abs.'],
        ],
        'Leg raise' => [
            ['Lie on your back with legs straight and hands under your hips for support.', 'Keeping your legs straight, lift them up until they point at the ceiling.', 'Lower slowly, stopping just above the floor.'],
            ['Do not let your lower back arch off the floor. Bend your knees if it does.', 'Go slowly on the way down.'],
        ],
        'Russian twist' => [
            ['Sit with knees bent, lean back slightly with a straight back and lift your feet if you can.', 'Hold your hands together in front of your chest (or hold a weight).', 'Twist your torso to one side, then the other.'],
            ['Keep your chest tall and twist from your ribs, not just your arms.', 'Keep your feet on the floor to make it easier.'],
        ],
        'Dead bug' => [
            ['Lie on your back with arms pointing at the ceiling and knees bent at 90° above your hips.', 'Press your lower back gently into the floor.', 'Slowly lower your opposite arm and leg toward the floor.', 'Return and switch sides.'],
            ['Move slowly and keep your lower back flat the whole time.', 'Only go as low as you can without your back arching.'],
        ],
        'Hanging knee raise' => [
            ['Hang from a bar with an overhand grip and arms straight.', 'Tighten your abs and lift your knees toward your chest.', 'Lower slowly without swinging.'],
            ['Do not swing. Curl your hips up to work your abs.', 'Use arm straps or a captain\'s chair if your grip tires first.'],
        ],
        // ------------------------------------------------------ full body, cardio
        'Burpee' => [
            ['Stand with feet shoulder-width apart, then squat down and place your hands on the floor.', 'Jump or step your feet back into a high plank.', 'Do a push-up (optional), then jump or step your feet back to your hands.', 'Jump up with your arms overhead.'],
            ['Keep your back flat in the plank position.', 'Too hard? Step instead of jumping, and skip the push-up.'],
        ],
        'Mountain climber' => [
            ['Start in a high plank, hands under your shoulders.', 'Drive one knee toward your chest, then quickly switch legs, like running on the spot.', 'Keep going for the time your coach set.'],
            ['Keep your hips low and your back flat.', 'Go slower to make it easier.'],
        ],
        'Kettlebell swing' => [
            ['Stand with feet a little wider than your shoulders, kettlebell on the floor just in front of you.', 'Hinge at your hips, grab it with both hands and hike it back between your legs.', 'Drive your hips forward powerfully to swing the bell up to chest height.', 'Let it fall back and hinge again for the next swing.'],
            ['The power comes from your hips, not your arms.', 'Keep your back flat. Learn it with a light kettlebell first.'],
        ],
        'Jumping jacks' => [
            ['Stand with feet together and arms at your sides.', 'Jump your feet out wide while raising your arms overhead.', 'Jump back to the start and repeat at a steady pace.'],
            ['Land softly on the balls of your feet.', 'Step side to side instead of jumping if your joints are sore.'],
        ],
        'Jump rope' => [
            ['Hold the handles with your elbows close to your sides.', 'Swing the rope over your head using your wrists.', 'Jump just high enough for the rope to pass under your feet.'],
            ['Land softly on the balls of your feet with small jumps.', 'Start with short rounds and rest between them.'],
        ],
        'Running' => [
            ['Warm up with a few minutes of walking or an easy jog.', 'Run at a pace where you can still speak in short sentences.', 'Keep your posture tall, shoulders relaxed and arms swinging gently.', 'Finish with a few minutes of easy walking.'],
            ['Wear proper running shoes and increase your time slowly.', 'Stop and rest if you feel sharp pain.'],
        ],
        'Cycling' => [
            ['Set the seat so your knee has a slight bend at the bottom of the pedal stroke.', 'Start with a few minutes of easy pedalling.', 'Pedal at the effort your coach set, keeping your back straight and shoulders relaxed.', 'Finish with an easy cool-down.'],
            ['Do not grip the handlebars tightly.', 'Drink water during longer sessions.'],
        ],
        'Rowing machine' => [
            ['Sit with your feet strapped in, knees bent and arms straight holding the handle.', 'Push with your legs first, then lean back slightly, then pull the handle to your lower ribs.', 'Reverse the order: arms out, lean forward, then bend your knees to slide back.'],
            ['Legs, back, arms on the way out. Arms, back, legs on the way in.', 'Keep your back straight and do not yank the handle.'],
        ],
    ];

    /** @return array{steps: list<string>, tips: list<string>}|null */
    public static function for(string $name): ?array
    {
        $entry = self::GUIDE[$name] ?? null;

        return $entry ? ['steps' => $entry[0], 'tips' => $entry[1]] : null;
    }
}
