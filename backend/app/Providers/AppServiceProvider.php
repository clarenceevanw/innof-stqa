<?php

namespace App\Providers;

use App\Contracts\AttendanceServiceInterface;
use App\Contracts\EventRegistrationServiceInterface;
use App\Services\AttendanceService;
use App\Services\EventRegistrationService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AttendanceServiceInterface::class, AttendanceService::class);
        $this->app->bind(EventRegistrationServiceInterface::class, EventRegistrationService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
