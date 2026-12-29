<?php

namespace App\Services;

use App\Contracts\AttendanceLogServiceInterface;
use App\Enum\TicketCategory;
use App\Enum\UserType;
use App\Models\EventTicket;

class AttendanceLogService implements AttendanceLogServiceInterface
{
    public function getAttendanceLogs(
        ?string $search = null,
        ?string $userType = null,
        ?string $eventId = null,
        ?string $ticketCategory = null,
        int $perPage = 15,
        int $page = 1
    ): array {
        $perPage = max(1, $perPage);
        $page = max(1, $page);

        $baseQuery = EventTicket::with(['registration.user', 'registration.event'])
            ->whereNotNull('check_in_at');

        if ($search) {
            $baseQuery->where(function ($q) use ($search) {
                $q->where('guest_name', 'like', "%{$search}%")
                    ->orWhere('ticket_code', 'like', "%{$search}%")
                    ->orWhereHas('registration.user', function ($u) use ($search) {
                        $u->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        if ($userType && $userType !== 'ALL') {
            $baseQuery->whereHas('registration.user', function ($u) use ($userType) {
                $u->where('type', $userType);
            });
        }

        if ($eventId) {
            $baseQuery->whereHas('registration', function ($r) use ($eventId) {
                $r->where('event_id', $eventId);
            });
        }

        if ($ticketCategory && $ticketCategory !== 'ALL') {
            $baseQuery->where('ticket_category', $ticketCategory);
        }

        $allMatchingForStats = (clone $baseQuery)->get();

        $stats = [
            'total_scanned' => $allMatchingForStats->count(),
            'internal' => $allMatchingForStats->filter(
                fn (EventTicket $ticket) => ($ticket->registration?->user?->type?->value ?? $ticket->registration?->user?->type) === UserType::INTERNAL->value
            )->count(),
            'external' => $allMatchingForStats->filter(
                fn (EventTicket $ticket) => ($ticket->registration?->user?->type?->value ?? $ticket->registration?->user?->type) === UserType::EXTERNAL->value
            )->count(),
            'guest' => $allMatchingForStats->filter(
                fn (EventTicket $ticket) => ($ticket->registration?->user?->type?->value ?? $ticket->registration?->user?->type ?? UserType::GUEST->value) === UserType::GUEST->value
            )->count(),
            'total_dft22' => $allMatchingForStats->filter(
                fn (EventTicket $ticket) => ($ticket->ticket_category?->value ?? TicketCategory::GUEST->value) === TicketCategory::DFT22->value
            )->count(),
            'total_participant' => $allMatchingForStats->filter(
                fn (EventTicket $ticket) => ($ticket->ticket_category?->value ?? TicketCategory::GUEST->value) === TicketCategory::COMPETITION_PARTICIPANT->value
            )->count(),
            'total_guest_ticket' => $allMatchingForStats->filter(
                fn (EventTicket $ticket) => ($ticket->ticket_category?->value ?? TicketCategory::GUEST->value) === TicketCategory::GUEST->value
            )->count(),
        ];

        $paginator = (clone $baseQuery)
            ->orderByDesc('check_in_at')
            ->paginate($perPage, ['*'], 'page', $page);

        return [
            'paginator' => $paginator,
            'stats' => $stats,
        ];
    }
}
