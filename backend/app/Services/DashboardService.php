<?php

namespace App\Services;

use App\Contracts\DashboardServiceInterface;
use App\Enum\StatusRegistration;
use App\Models\Competition;
use App\Models\CompetitionRegistration;
use App\Models\Event;
use App\Models\EventRegistration;

class DashboardService implements DashboardServiceInterface
{
    public function getStats(): array
    {
        return [
            'eventStats' => $this->buildStatusCounts(EventRegistration::class),
            'compStats' => $this->buildStatusCounts(CompetitionRegistration::class),
            'eventBreakdown' => Event::withCount(['eventRegistrations' => function ($query) {
                $query->where('status', '!=', StatusRegistration::DRAFT);
            }])
                ->where('is_active', true)
                ->get()
                ->map(fn (Event $event) => [
                    'label' => $event->title,
                    'count' => $event->event_registrations_count,
                ])
                ->all(),
            'compBreakdown' => Competition::withCount(['competitionRegistrations' => function ($query) {
                $query->where('status', '!=', StatusRegistration::DRAFT);
            }])
                ->where('is_active', true)
                ->get()
                ->map(fn (Competition $comp) => [
                    'label' => $comp->name,
                    'count' => $comp->competition_registrations_count,
                ])
                ->all(),
        ];
    }

    /**
     * @param  class-string<EventRegistration|CompetitionRegistration>  $modelClass
     * @return array{total: int, validated: int, pending: int}
     */
    private function buildStatusCounts(string $modelClass): array
    {
        return [
            'total' => $modelClass::where('status', '!=', StatusRegistration::DRAFT)->count(),
            'validated' => $modelClass::where('status', StatusRegistration::VERIFIED)->count(),
            'pending' => $modelClass::where('status', StatusRegistration::PENDING)->count(),
        ];
    }
}
