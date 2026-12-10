<?php

use App\Http\Controllers\AccessRequestController;
use App\Http\Controllers\Admin\AccessRequestController as AdminAccessRequestController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BodyEntryController;
use App\Http\Controllers\ExerciseController;
use App\Http\Controllers\FoodLogController;
use App\Http\Controllers\GoalsController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\PlanDayController;
use App\Http\Controllers\PlanDayExerciseController;
use App\Http\Controllers\RoutineController;
use App\Http\Controllers\MachineGuideController;
use App\Http\Controllers\MealEstimateController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProgressPhotoController;
use App\Http\Controllers\ScanController;
use App\Http\Controllers\SupplementGuideController;
use App\Http\Controllers\WeeklyCheckinController;
use App\Http\Controllers\WorkoutController;
use App\Http\Controllers\WorkoutExerciseController;
use App\Http\Controllers\WorkoutSetController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| JSON API for the React app
|--------------------------------------------------------------------------
| These live in the "web" group on purpose: the React app is served from the
| same domain, so we use the normal session cookie + CSRF protection. That also
| means switching from the temporary domain to the real one needs no config.
*/
Route::prefix('api')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/login/pin', [AuthController::class, 'loginWithPin'])->middleware('throttle:15,1');

    Route::middleware('auth')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);

        // Everything below needs an ACTIVE account: a suspended customer can see who they are and
        // sign out (above), and nothing else.
        Route::middleware('active')->group(function () {
            Route::post('/access-request', [AccessRequestController::class, 'store'])->middleware('throttle:10,1');

            Route::post('/scans', [ScanController::class, 'store'])->middleware('throttle:12,1');
            Route::patch('/scans/{foodScan}', [ScanController::class, 'update']);

            Route::middleware('access')->group(function () {
                Route::post('/meal-estimates', [MealEstimateController::class, 'store'])->middleware('throttle:30,60');

                Route::get('/assistant', [AssistantController::class, 'index']);
                Route::post('/assistant', [AssistantController::class, 'store'])->middleware('throttle:20,1');
                Route::delete('/assistant', [AssistantController::class, 'destroy']);
                Route::put('/assistant/profile', [AssistantController::class, 'saveProfile'])->middleware('throttle:20,1');

                Route::post('/machine-guides', [MachineGuideController::class, 'store'])->middleware('throttle:12,1');
                Route::get('/machine-guides', [MachineGuideController::class, 'index']);
                Route::get('/machine-guides/{machineGuide}', [MachineGuideController::class, 'show']);

                Route::get('/supplement-guides', [SupplementGuideController::class, 'index']);
                Route::post('/supplement-guides', [SupplementGuideController::class, 'store'])->middleware('throttle:10,1');
                Route::get('/supplement-guides/{supplementGuide}', [SupplementGuideController::class, 'show']);
                Route::post('/supplement-guides/{supplementGuide}/ask', [SupplementGuideController::class, 'ask'])->middleware('throttle:20,1');
                Route::delete('/supplement-guides/{supplementGuide}', [SupplementGuideController::class, 'destroy']);

                Route::get('/body', [BodyEntryController::class, 'index']);
                Route::post('/body', [BodyEntryController::class, 'store'])->middleware('throttle:60,1');
                Route::delete('/body/{bodyEntry}', [BodyEntryController::class, 'destroy']);

                Route::post('/onboarding', [OnboardingController::class, 'store'])->middleware('throttle:20,1');
                Route::get('/profile', [ProfileController::class, 'show']);
                Route::put('/profile', [ProfileController::class, 'update'])->middleware('throttle:30,1');
                Route::patch('/profile/units', [ProfileController::class, 'updateUnits'])->middleware('throttle:60,1');
                Route::get('/profile/avatar', [ProfileController::class, 'avatar']);
                Route::post('/profile/avatar', [ProfileController::class, 'uploadAvatar'])->middleware('throttle:20,1');
                Route::delete('/profile/avatar', [ProfileController::class, 'deleteAvatar'])->middleware('throttle:20,1');
                Route::put('/profile/pin', [ProfileController::class, 'updatePin'])->middleware('throttle:10,1');
                Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:10,1');

                Route::get('/checkin', [WeeklyCheckinController::class, 'show']);
                Route::post('/checkin', [WeeklyCheckinController::class, 'store'])->middleware('throttle:20,1');

                Route::get('/progress-photos', [ProgressPhotoController::class, 'index']);
                Route::post('/progress-photos', [ProgressPhotoController::class, 'store'])->middleware('throttle:20,1');
                Route::get('/progress-photos/{progressPhoto}/image', [ProgressPhotoController::class, 'image']);
                Route::delete('/progress-photos/{progressPhoto}', [ProgressPhotoController::class, 'destroy']);

                Route::get('/food-log', [FoodLogController::class, 'index']);
                Route::get('/food-log/summary', [FoodLogController::class, 'summary']);
                Route::post('/food-log', [FoodLogController::class, 'store'])->middleware('throttle:60,1');
                Route::delete('/food-log/{foodLogEntry}', [FoodLogController::class, 'destroy']);

                // Workouts module
                Route::get('/exercises', [ExerciseController::class, 'index']);
                Route::post('/exercises', [ExerciseController::class, 'store'])->middleware('throttle:30,1');
                Route::get('/exercises/{exercise}', [ExerciseController::class, 'show']);
                Route::patch('/exercises/{exercise}', [ExerciseController::class, 'update'])->middleware('throttle:60,1');
                Route::delete('/exercises/{exercise}', [ExerciseController::class, 'destroy']);
                Route::get('/exercises/{exercise}/progress', [ExerciseController::class, 'progress']);

                Route::get('/routines', [RoutineController::class, 'index']);
                Route::delete('/routines/{routine}', [RoutineController::class, 'destroy']);

                Route::get('/workouts', [WorkoutController::class, 'index']);
                Route::post('/workouts', [WorkoutController::class, 'store'])->middleware('throttle:60,1');
                Route::get('/workouts/{workout}', [WorkoutController::class, 'show']);
                Route::patch('/workouts/{workout}', [WorkoutController::class, 'update']);
                Route::delete('/workouts/{workout}', [WorkoutController::class, 'destroy']);
                Route::post('/workouts/{workout}/exercises', [WorkoutController::class, 'addExercise']);
                Route::post('/workouts/{workout}/save-as-routine', [WorkoutController::class, 'saveAsRoutine'])->middleware('throttle:20,1');

                Route::delete('/workout-exercises/{workoutExercise}', [WorkoutExerciseController::class, 'destroy']);
                Route::post('/workout-exercises/{workoutExercise}/sets', [WorkoutExerciseController::class, 'storeSet'])->middleware('throttle:120,1');
                Route::patch('/sets/{workoutSet}', [WorkoutSetController::class, 'update']);
                Route::delete('/sets/{workoutSet}', [WorkoutSetController::class, 'destroy']);

                // Coach plan module
                Route::get('/plan/today', [PlanController::class, 'today']);
                Route::get('/plans', [PlanController::class, 'index']);
                Route::post('/plans', [PlanController::class, 'store'])->middleware('throttle:20,1');
                Route::get('/plans/{plan}', [PlanController::class, 'show']);
                Route::patch('/plans/{plan}', [PlanController::class, 'update']);
                Route::delete('/plans/{plan}', [PlanController::class, 'destroy']);
                Route::get('/plans/{plan}/week', [PlanController::class, 'week']);
                Route::get('/plans/{plan}/adherence', [PlanController::class, 'adherence']);
                Route::patch('/plan-days/{planDay}', [PlanDayController::class, 'update']);
                Route::post('/plan-days/{planDay}/exercises', [PlanDayController::class, 'addExercise'])->middleware('throttle:120,1');
                Route::post('/plan-days/{planDay}/copy', [PlanDayController::class, 'copy'])->middleware('throttle:30,1');
                Route::patch('/plan-day-exercises/{planDayExercise}', [PlanDayExerciseController::class, 'update']);
                Route::post('/plan-day-exercises/{planDayExercise}/move', [PlanDayExerciseController::class, 'move']);
                Route::delete('/plan-day-exercises/{planDayExercise}', [PlanDayExerciseController::class, 'destroy']);

                Route::get('/goals', [GoalsController::class, 'show']);
                Route::put('/goals', [GoalsController::class, 'update']);
                Route::post('/goals/calculate', [GoalsController::class, 'calculate']);
            });

            Route::prefix('admin')->middleware('admin')->group(function () {
                Route::get('/access-requests', [AdminAccessRequestController::class, 'index']);
                Route::post('/access-requests/{accessRequest}/approve', [AdminAccessRequestController::class, 'approve']);
                Route::post('/access-requests/{accessRequest}/reject', [AdminAccessRequestController::class, 'reject']);

                Route::get('/stats', [CustomerController::class, 'stats']);
                Route::get('/customers', [CustomerController::class, 'index']);
                Route::get('/customers/{customer}', [CustomerController::class, 'show']);
                Route::patch('/customers/{customer}', [CustomerController::class, 'update'])->middleware('throttle:60,1');
                Route::post('/customers/{customer}/credits', [CustomerController::class, 'credits'])->middleware('throttle:60,1');
                Route::delete('/customers/{customer}', [CustomerController::class, 'destroy'])->middleware('throttle:20,1');

                Route::get('/settings', [SettingsController::class, 'show']);
                Route::put('/settings', [SettingsController::class, 'update'])->middleware('throttle:20,1');
                Route::post('/settings/test-key', [SettingsController::class, 'testKey'])->middleware('throttle:6,1');
            });
        });
    });
});

// Everything else is the React single-page app.
Route::view('/{any?}', 'app')->where('any', '^(?!api/|up$).*$');
