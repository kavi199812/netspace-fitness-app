<?php

namespace App\Providers;

use App\Contracts\KeyChecker;
use App\Contracts\FitnessAssistant;
use App\Contracts\MachineAnalyzer;
use App\Contracts\MealEstimator;
use App\Contracts\PlateScanner;
use App\Contracts\SupplementAdvisor;
use App\Services\AnthropicKeyChecker;
use App\Services\AppSettings;
use App\Services\Assistant\ClaudeFitnessAssistant;
use App\Services\Assistant\MockFitnessAssistant;
use App\Services\Scanning\ClaudeMachineAnalyzer;
use App\Services\Scanning\ClaudeMealEstimator;
use App\Services\Scanning\ClaudePlateScanner;
use App\Services\Scanning\MockMachineAnalyzer;
use App\Services\Scanning\MockMealEstimator;
use App\Services\Scanning\MockPlateScanner;
use App\Services\Supplements\ClaudeSupplementAdvisor;
use App\Services\Supplements\MockSupplementAdvisor;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PlateScanner::class, function () {
            $driver = config('fitness.scan.driver');

            if ($driver === 'mock') {
                // Customers must never get fake nutrition data.
                if ($this->app->isProduction()) {
                    throw new RuntimeException('SCAN_DRIVER=mock is not allowed in production.');
                }

                return new MockPlateScanner;
            }

            // Key and model come from the admin panel first, then .env.
            $settings = $this->app->make(AppSettings::class);

            return new ClaudePlateScanner($settings->anthropicKey(), $settings->model());
        });

        // Same driver switch and the same key and model as the photo scanner.
        $this->app->bind(MealEstimator::class, function () {
            if (config('fitness.scan.driver') === 'mock') {
                if ($this->app->isProduction()) {
                    throw new RuntimeException('SCAN_DRIVER=mock is not allowed in production.');
                }

                return new MockMealEstimator;
            }

            $settings = $this->app->make(AppSettings::class);

            return new ClaudeMealEstimator($settings->anthropicKey(), $settings->model());
        });

        $this->app->bind(FitnessAssistant::class, function () {
            if (config('fitness.scan.driver') === 'mock') {
                if ($this->app->isProduction()) {
                    throw new RuntimeException('SCAN_DRIVER=mock is not allowed in production.');
                }

                return new MockFitnessAssistant;
            }

            $settings = $this->app->make(AppSettings::class);

            return new ClaudeFitnessAssistant($settings->anthropicKey(), $settings->model());
        });

        $this->app->bind(MachineAnalyzer::class, function () {
            if (config('fitness.scan.driver') === 'mock') {
                if ($this->app->isProduction()) {
                    throw new RuntimeException('SCAN_DRIVER=mock is not allowed in production.');
                }

                return new MockMachineAnalyzer;
            }

            $settings = $this->app->make(AppSettings::class);

            return new ClaudeMachineAnalyzer($settings->anthropicKey(), $settings->model());
        });

        $this->app->bind(SupplementAdvisor::class, function () {
            if (config('fitness.scan.driver') === 'mock') {
                if ($this->app->isProduction()) {
                    throw new RuntimeException('SCAN_DRIVER=mock is not allowed in production.');
                }

                return new MockSupplementAdvisor;
            }

            $settings = $this->app->make(AppSettings::class);

            return new ClaudeSupplementAdvisor($settings->anthropicKey(), $settings->model());
        });

        $this->app->bind(KeyChecker::class, AnthropicKeyChecker::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Sign-ups can come with free AI credits, so one network may only make a few accounts a day.
        RateLimiter::for('register', fn (Request $request) => [
            Limit::perMinute(5)->by('register-minute:'.$request->ip()),
            Limit::perDay((int) config('fitness.signups_per_ip_per_day'))->by('register-day:'.$request->ip()),
        ]);
    }
}
