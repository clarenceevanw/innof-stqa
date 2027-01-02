<?php

use App\Enum\TicketCategory;
use App\Models\Competition;
use App\Models\CompetitionRegistration;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\EventTicket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $dbName = config('database.connections.'.config('database.default').'.database');
    if (! str_ends_with((string) $dbName, '_test')) {
        throw new RuntimeException("ABORTED: Unsafe test database [{$dbName}]. Must end with _test.");
    }
});

// ######################################################################
//  T E S T   C A S E S
// ######################################################################

it('rejects zero requested tickets or requests exceeding dynamic max', function () {
    $service = attendanceService();
    $event = Event::factory()->create(['quota' => 10, 'max_tickets_per_user' => 1]);
    $user = User::factory()->external()->create();

    expect(fn () => $service->validateQuota($event, 0, $user))
        ->toThrow(ValidationException::class, 'minimal 1');
    expect(fn () => $service->validateQuota($event, 2, $user))
        ->toThrow(ValidationException::class, 'maksimal 1');
});

it('enforces exact quota boundaries of 1 remaining and 0 remaining tickets', function () {
    $service = attendanceService();
    $event = Event::factory()->create(['quota' => 2, 'max_tickets_per_user' => 2]);
    $existingReg = EventRegistration::factory()->verified()->create(['event_id' => $event->id]);
    EventTicket::factory()->create(['event_registration_id' => $existingReg->id]);

    $service->validateQuota($event, 1, User::factory()->create());
    expect(fn () => $service->validateQuota($event, 2, User::factory()->create()))
        ->toThrow(ValidationException::class, 'sisa kuota tiket tidak mencukupi');

    EventTicket::factory()->create(['event_registration_id' => $existingReg->id]);
    expect(fn () => $service->validateQuota($event, 1, User::factory()->create()))
        ->toThrow(ValidationException::class, 'sisa kuota tiket tidak mencukupi');
});

it('excludes draft, rejected, and self registration when validating remaining quota', function () {
    $service = attendanceService();
    $event = Event::factory()->create(['quota' => 1, 'max_tickets_per_user' => 1]);

    $draftReg = EventRegistration::factory()->draft()->create(['event_id' => $event->id]);
    EventTicket::factory()->create(['event_registration_id' => $draftReg->id]);
    $rejectedReg = EventRegistration::factory()->rejected()->create(['event_id' => $event->id]);
    EventTicket::factory()->create(['event_registration_id' => $rejectedReg->id]);

    $service->validateQuota($event, 1, User::factory()->create());

    $pendingReg = EventRegistration::factory()->pending()->create(['event_id' => $event->id]);
    EventTicket::factory()->create(['event_registration_id' => $pendingReg->id]);

    $service->validateQuota($event, 1, $pendingReg->user, $pendingReg->id);
    expect(true)->toBeTrue();
});

it('allows registration when event quota is zero for unlimited capacity', function () {
    $service = attendanceService();
    $event = Event::factory()->unlimitedQuota()->create(['quota' => 0, 'max_tickets_per_user' => 1]);
    $existing = EventRegistration::factory()->verified()->create(['event_id' => $event->id]);
    EventTicket::factory()->count(5)->create(['event_registration_id' => $existing->id]);

    $service->validateQuota($event, 1, User::factory()->create());
    expect(true)->toBeTrue();
});

it('generates tickets with unique codes and resolves guest and dft22 categories', function () {
    $service = attendanceService();
    $registration = EventRegistration::factory()->pending()->create();

    $tickets = $service->generateTickets($registration, ['  ', 'Keluarga Budi', 'Andi Tamu']);

    expect($tickets)->toHaveCount(2);
    expect($tickets[0]->ticket_code)->toStartWith('TIX-');
    expect($tickets[1]->ticket_code)->toStartWith('TIX-')->not->toBe($tickets[0]->ticket_code);
    expect($tickets[0]->ticket_category)->toBe(TicketCategory::DFT22);
    expect($tickets[1]->ticket_category)->toBe(TicketCategory::GUEST);
});

it('falls back to user name when guest names are empty and marks verified competition participants', function () {
    $service = attendanceService();
    $user = User::factory()->external()->create(['name' => 'Rina Designer']);
    $competition = Competition::factory()->individual()->create();

    CompetitionRegistration::factory()->verified()->create([
        'user_id' => $user->id,
        'competition_id' => $competition->id,
    ]);
    $registration = EventRegistration::factory()->pending()->create(['user_id' => $user->id]);

    $tickets = $service->generateTickets($registration, ['   ']);

    expect($tickets)->toHaveCount(1);
    expect($tickets[0]->guest_name)->toBe('Rina Designer');
    expect($tickets[0]->ticket_category)->toBe(TicketCategory::COMPETITION_PARTICIPANT);
});

it('[KNOWN BUG] does not mark unverified competition registrations as competition participant tickets', function () {
    $service = attendanceService();
    $user = User::factory()->external()->create(['name' => 'Draft Competitor']);
    $competition = Competition::factory()->individual()->create();

    CompetitionRegistration::factory()->draft()->create([
        'user_id' => $user->id,
        'competition_id' => $competition->id,
    ]);
    $registration = EventRegistration::factory()->pending()->create(['user_id' => $user->id]);

    // QA Finding: generateTickets() checks CompetitionRegistration/CompetitionMember exists() without filtering status = VERIFIED.
    $tickets = $service->generateTickets($registration, ['Draft Competitor']);

    expect($tickets[0]->ticket_category)->toBe(TicketCategory::GUEST);
})->group('known-bug')->fails();
