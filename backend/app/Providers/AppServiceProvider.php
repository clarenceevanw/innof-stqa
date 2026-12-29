<?php

namespace App\Providers;

use App\Contracts\AttendanceLogServiceInterface;
use App\Contracts\AttendanceServiceInterface;
use App\Contracts\DashboardServiceInterface;
use App\Contracts\EvaluationQuestionServiceInterface;
use App\Contracts\EventRegistrationServiceInterface;
use App\Events\RegistrationStatusUpdated;
use App\Events\RegistrationSubmitted;
use App\Events\TicketCheckedIn;
use App\Listeners\N8nNotificationListener;
use App\Services\AttendanceLogService;
use App\Services\AttendanceService;
use App\Services\DashboardService;
use App\Services\EvaluationQuestionService;
use App\Services\EventRegistrationService;
use Illuminate\Support\Facades\Event;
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
        $this->app->bind(AttendanceLogServiceInterface::class, AttendanceLogService::class);
        $this->app->bind(DashboardServiceInterface::class, DashboardService::class);
        $this->app->bind(EvaluationQuestionServiceInterface::class, EvaluationQuestionService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(RegistrationSubmitted::class, [N8nNotificationListener::class, 'handleRegistrationSubmitted']);
        Event::listen(RegistrationStatusUpdated::class, [N8nNotificationListener::class, 'handleStatusUpdated']);
        Event::listen(TicketCheckedIn::class, [N8nNotificationListener::class, 'handleCheckedIn']);
    }
}
