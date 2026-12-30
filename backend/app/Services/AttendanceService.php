<?php

namespace App\Services;

use App\Contracts\AttendanceServiceInterface;
use App\Data\TicketDTO;
use App\Enum\AttendedStatus;
use App\Enum\StatusRegistration;
use App\Enum\TicketCategory;
use App\Events\TicketCheckedIn;
use App\Models\CompetitionMember;
use App\Models\CompetitionRegistration;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\EventTicket;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AttendanceService implements AttendanceServiceInterface
{
    public function validateQuota(
        Event $event,
        int $requestedTickets,
        ?User $user = null,
        ?string $excludeRegistrationId = null
    ): void {
        if ($requestedTickets < 1) {
            throw ValidationException::withMessages([
                'guest_names' => ['Jumlah tiket yang diminta minimal 1.'],
            ]);
        }

        $dynamicMaxTickets = TicketRuleService::calculateMaxTickets($event, $user);

        if ($requestedTickets > $dynamicMaxTickets) {
            throw ValidationException::withMessages([
                'guest_names' => ["Anda hanya dapat meminta maksimal {$dynamicMaxTickets} tiket."],
            ]);
        }

        $currentTickets = EventTicket::whereHas('registration', function ($query) use ($event, $excludeRegistrationId) {
            $query->where('event_id', $event->id)
                ->whereIn('status', [
                    StatusRegistration::VERIFIED->value,
                    StatusRegistration::PENDING->value,
                ])
                ->when($excludeRegistrationId, fn ($q) => $q->where('id', '!=', $excludeRegistrationId));
        })->count();

        if ($event->quota !== null && $event->quota > 0 && ($currentTickets + $requestedTickets) > $event->quota) {
            throw ValidationException::withMessages([
                'quota' => ['Mohon maaf, sisa kuota tiket tidak mencukupi untuk permintaan Anda.'],
            ]);
        }
    }

    public function generateTickets(EventRegistration $registration, array $guestNames = []): Collection
    {
        $registration->loadMissing('user');
        $user = $registration->user;

        $normalizedNames = collect($guestNames)
            ->map(fn ($name) => trim((string) $name))
            ->filter(fn ($name) => $name !== '')
            ->values();

        if ($normalizedNames->isEmpty()) {
            $normalizedNames = collect([$user?->name ?? 'Guest']);
        }

        $isParticipant = $user
            ? (CompetitionRegistration::where('user_id', $user->id)->exists()
                || CompetitionMember::where('user_id', $user->id)->exists())
            : false;

        $tickets = collect();

        foreach ($normalizedNames as $name) {
            $ticketCode = $this->generateUniqueTicketCode();
            $category = $this->resolveTicketCategory($name, $isParticipant);

            $tickets->push(EventTicket::create([
                'ticket_code' => $ticketCode,
                'event_registration_id' => $registration->id,
                'guest_name' => $name,
                'ticket_category' => $category->value,
                'attended_status' => AttendedStatus::PENDING->value,
            ]));
        }

        return $tickets;
    }

    public function getTickets(EventRegistration $registration): Collection
    {
        $registration->loadMissing(['user', 'tickets']);

        return $registration->tickets->map(fn (EventTicket $ticket) => new TicketDTO(
            ticketCode: $ticket->ticket_code,
            guestName: $ticket->guest_name ?: ($registration->user?->name ?? 'Guest'),
            attendedStatus: $ticket->attended_status?->value ?? AttendedStatus::PENDING->value,
            checkInAt: $ticket->check_in_at?->toIso8601String(),
            checkOutAt: $ticket->check_out_at?->toIso8601String(),
            ticketCategory: $ticket->ticket_category?->value ?? TicketCategory::GUEST->value,
        ));
    }

    public function checkInByCode(string $identifier): array
    {
        $ticket = $this->resolveTicketByIdentifier($identifier);
        $checkedInTicket = $this->performTicketCheckIn($ticket->id);

        return [
            'type' => 'TICKET',
            'ticket_id' => $checkedInTicket->id,
            'ticket_code' => $checkedInTicket->ticket_code,
            'item_name' => $checkedInTicket->registration?->event?->title ?? 'Event',
            'user_name' => $checkedInTicket->guest_name ?: ($checkedInTicket->registration?->user?->name ?? 'Guest'),
            'category' => $checkedInTicket->ticket_category?->value ?? TicketCategory::GUEST->value,
        ];
    }

    public function checkInUserAtEvent(User $user, string $eventId): array
    {
        $registration = EventRegistration::with(['event', 'tickets'])
            ->where('user_id', $user->id)
            ->where('event_id', $eventId)
            ->first();

        if (!$registration) {
            throw ValidationException::withMessages([
                'status' => ['ACCESS DENIED: Anda belum terdaftar di event ini.'],
            ]);
        }

        $this->assertRegistrationVerified($registration);

        if ($registration->tickets->isEmpty()) {
            throw ValidationException::withMessages([
                'ticket' => ['Tiket untuk pendaftaran ini belum tersedia.'],
            ]);
        }

        $ticket = $this->pickUserTicket($registration->tickets, $user);
        $checkedInTicket = $this->performTicketCheckIn($ticket->id);

        return [
            'event_name' => $checkedInTicket->registration?->event?->title ?? 'Event',
            'ticket_id' => $checkedInTicket->id,
            'ticket_code' => $checkedInTicket->ticket_code,
        ];
    }

    public function checkOutRegistrationTickets(EventRegistration $registration): void
    {
        $this->assertRegistrationVerified($registration);

        DB::transaction(function () use ($registration) {
            $tickets = EventTicket::where('event_registration_id', $registration->id)
                ->lockForUpdate()
                ->get();

            if ($tickets->isEmpty()) {
                throw ValidationException::withMessages([
                    'attended_status' => ['PROTOCOL ERROR: Tiket pendaftaran tidak ditemukan.'],
                ]);
            }

            $checkedInTickets = $tickets->filter(
                fn (EventTicket $ticket) => $ticket->attended_status === AttendedStatus::CHECKED_IN
            );

            if ($checkedInTickets->isEmpty()) {
                $alreadyCheckedOut = $tickets->contains(
                    fn (EventTicket $ticket) => $ticket->attended_status === AttendedStatus::CHECKED_OUT
                );

                if ($alreadyCheckedOut) {
                    throw ValidationException::withMessages([
                        'attended_status' => ['SESSION TERMINATED: Anda sudah melakukan Check-Out dan pengisian evaluasi sebelumnya.'],
                    ]);
                }

                throw ValidationException::withMessages([
                    'attended_status' => ['PROTOCOL ERROR: Anda harus melakukan Check-In terlebih dahulu sebelum Check-Out.'],
                ]);
            }

            $checkedOutAt = now();
            foreach ($checkedInTickets as $ticket) {
                $ticket->update([
                    'attended_status' => AttendedStatus::CHECKED_OUT,
                    'check_out_at' => $checkedOutAt,
                ]);
            }
        });
    }

    public function updateTicketAttendance(string $ticketId, AttendedStatus $status): EventTicket
    {
        if ($status === AttendedStatus::CHECKED_IN) {
            return $this->performTicketCheckIn($ticketId);
        }

        return DB::transaction(function () use ($ticketId, $status) {
            $ticket = EventTicket::with(['registration.event', 'registration.user'])
                ->lockForUpdate()
                ->find($ticketId);

            if (!$ticket) {
                throw ValidationException::withMessages([
                    'id' => ['Tiket tidak ditemukan.'],
                ]);
            }

            $this->assertRegistrationVerified($ticket->registration);

            if ($status === AttendedStatus::CHECKED_OUT) {
                if ($ticket->attended_status === AttendedStatus::CHECKED_OUT) {
                    throw ValidationException::withMessages([
                        'attended_status' => ['SESSION TERMINATED: Tiket ini sudah melakukan Check-Out sebelumnya!'],
                    ]);
                }

                if ($ticket->attended_status !== AttendedStatus::CHECKED_IN) {
                    throw ValidationException::withMessages([
                        'attended_status' => ['PROTOCOL ERROR: Tiket harus melakukan Check-In terlebih dahulu sebelum Check-Out.'],
                    ]);
                }

                $ticket->update([
                    'attended_status' => AttendedStatus::CHECKED_OUT,
                    'check_out_at' => $ticket->check_out_at ?? now(),
                ]);
            } else {
                $ticket->update([
                    'attended_status' => AttendedStatus::PENDING,
                    'check_in_at' => null,
                    'check_out_at' => null,
                ]);

                $hasRemainingCheckedOut = EventTicket::where('event_registration_id', $ticket->event_registration_id)
                    ->where('attended_status', AttendedStatus::CHECKED_OUT->value)
                    ->exists();

                if (!$hasRemainingCheckedOut) {
                    $ticket->registration?->evaluation()->delete();
                }
            }

            return $ticket->fresh(['registration.event', 'registration.user']);
        });
    }

    public function updateRegistrationAttendance(string $registrationId, AttendedStatus $status): EventRegistration
    {
        $registration = EventRegistration::with(['user', 'event', 'tickets'])->find($registrationId);

        if (!$registration) {
            throw ValidationException::withMessages([
                'id' => ['Pendaftaran tidak ditemukan.'],
            ]);
        }

        $this->assertRegistrationVerified($registration);

        $ticketCount = $registration->tickets->count();

        if ($ticketCount === 0) {
            throw ValidationException::withMessages([
                'tickets' => ['Tiket untuk pendaftaran ini tidak ditemukan.'],
            ]);
        }

        if ($ticketCount > 1) {
            throw ValidationException::withMessages([
                'tickets' => ['Pendaftaran ini memiliki lebih dari 1 tiket. Gunakan endpoint pembaruan kehadiran per tiket.'],
            ]);
        }

        $this->updateTicketAttendance($registration->tickets->first()->id, $status);

        return $registration->fresh(['user', 'event', 'tickets']);
    }

    private function performTicketCheckIn(string $ticketId): EventTicket
    {
        $checkedInTicket = DB::transaction(function () use ($ticketId) {
            $ticket = EventTicket::with(['registration.event', 'registration.user'])
                ->lockForUpdate()
                ->find($ticketId);

            if (!$ticket) {
                throw ValidationException::withMessages([
                    'id' => ['Data tiket tidak ditemukan di sistem.'],
                ]);
            }

            $this->assertRegistrationVerified($ticket->registration);

            if ($ticket->attended_status === AttendedStatus::CHECKED_IN) {
                throw ValidationException::withMessages([
                    'attended_status' => ['TICKET EXPIRED: Tiket ini sudah melakukan Check-In sebelumnya!'],
                ]);
            }

            if ($ticket->attended_status === AttendedStatus::CHECKED_OUT) {
                throw ValidationException::withMessages([
                    'attended_status' => ['SESSION TERMINATED: Tiket ini sudah melakukan Check-Out sebelumnya!'],
                ]);
            }

            $ticket->update([
                'attended_status' => AttendedStatus::CHECKED_IN,
                'check_in_at' => now(),
            ]);

            return $ticket->fresh(['registration.event', 'registration.user']);
        });

        event(new TicketCheckedIn($checkedInTicket));

        return $checkedInTicket;
    }

    private function resolveTicketByIdentifier(string $identifier): EventTicket
    {
        $ticket = EventTicket::with(['registration.event', 'registration.user'])
            ->where('ticket_code', $identifier)
            ->first();

        if ($ticket) {
            return $ticket;
        }

        if (Str::isUuid($identifier)) {
            $ticket = EventTicket::with(['registration.event', 'registration.user'])
                ->find($identifier);

            if ($ticket) {
                return $ticket;
            }

            $registrationTickets = EventTicket::with(['registration.event', 'registration.user'])
                ->where('event_registration_id', $identifier)
                ->get();

            if ($registrationTickets->count() === 1) {
                return $registrationTickets->first();
            }

            if ($registrationTickets->count() > 1) {
                throw ValidationException::withMessages([
                    'id' => ['Pendaftaran ini memiliki lebih dari 1 tiket. Silakan scan QR kode masing-masing tiket.'],
                ]);
            }
        }

        throw ValidationException::withMessages([
            'id' => ['Data tiket tidak ditemukan di sistem.'],
        ]);
    }

    private function pickUserTicket(Collection $tickets, User $user): EventTicket
    {
        if ($tickets->count() === 1) {
            return $tickets->first();
        }

        return $tickets->first(fn (EventTicket $ticket) => $ticket->guest_name === $user->name)
            ?? $tickets->first(fn (EventTicket $ticket) => $ticket->attended_status === AttendedStatus::PENDING)
            ?? $tickets->first();
    }

    private function assertRegistrationVerified(?EventRegistration $registration): void
    {
        if (!$registration) {
            throw ValidationException::withMessages([
                'status' => ['ACCESS DENIED: Data pendaftaran untuk tiket ini tidak ditemukan.'],
            ]);
        }

        if ($registration->status !== StatusRegistration::VERIFIED) {
            $statusValue = $registration->status?->value ?? (string) $registration->status;
            throw ValidationException::withMessages([
                'status' => ["ACCESS DENIED: Status pendaftaran peserta masih {$statusValue}."],
            ]);
        }
    }

    private function generateUniqueTicketCode(): string
    {
        do {
            $ticketCode = 'TIX-'.strtoupper(Str::random(8));
        } while (EventTicket::where('ticket_code', $ticketCode)->exists());

        return $ticketCode;
    }

    private function resolveTicketCategory(string $guestName, bool $isParticipant): TicketCategory
    {
        if (str_starts_with($guestName, 'Keluarga ')) {
            return TicketCategory::DFT22;
        }

        if ($isParticipant) {
            return TicketCategory::COMPETITION_PARTICIPANT;
        }

        return TicketCategory::GUEST;
    }
}
