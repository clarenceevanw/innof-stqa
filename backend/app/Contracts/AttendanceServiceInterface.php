<?php

namespace App\Contracts;

use App\Data\TicketDTO;
use App\Enum\AttendedStatus;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\EventTicket;
use App\Models\User;
use Illuminate\Support\Collection;

interface AttendanceServiceInterface
{
    public function validateQuota(
        Event $event,
        int $requestedTickets,
        ?User $user = null,
        ?string $excludeRegistrationId = null
    ): void;

    /**
     * @param  array<int, string>  $guestNames
     * @return Collection<int, EventTicket>
     */
    public function generateTickets(EventRegistration $registration, array $guestNames = []): Collection;

    /**
     * @return Collection<int, TicketDTO>
     */
    public function getTickets(EventRegistration $registration): Collection;

    /**
     * Process admin check-in using ticket code, ticket UUID, or single-ticket registration UUID.
     *
     * @return array<string, mixed>
     */
    public function checkInByCode(string $identifier): array;

    /**
     * Process user self check-in via rotating event QR token.
     *
     * @return array<string, mixed>
     */
    public function checkInUserAtEvent(User $user, string $eventId): array;

    /**
     * Validate and transition checked-in ticket(s) on an event registration to CHECKED_OUT.
     */
    public function checkOutRegistrationTickets(EventRegistration $registration): void;

    /**
     * Update attendance state on an individual EventTicket.
     */
    public function updateTicketAttendance(string $ticketId, AttendedStatus $status): EventTicket;

    /**
     * Update attendance on a single-ticket EventRegistration via its underlying EventTicket.
     */
    public function updateRegistrationAttendance(string $registrationId, AttendedStatus $status): EventRegistration;
}
