<?php

use App\Models\Competition;
use App\Models\CompetitionMember;
use App\Models\CompetitionRegistration;
use App\Models\Event;
use App\Models\EventTicketRule;
use App\Models\User;
use App\Services\TicketRuleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

it('returns default max_tickets_per_user for guest user or empty event collection', function () {
    $event = Event::factory()->create(['max_tickets_per_user' => 2]);
    $user = User::factory()->external()->create();

    expect(TicketRuleService::calculateMaxTickets($event, null))->toBe(2);
    expect(TicketRuleService::calculateMaxTickets($event, $user))->toBe(2);
    expect(TicketRuleService::calculateMaxTicketsMap(collect(), $user))->toBe([]);
});

it('grants full rule max tickets to verified leader of individual competition', function () {
    $event = Event::factory()->create(['max_tickets_per_user' => 1]);
    $competition = Competition::factory()->individual()->create(['slug' => 'fashion-sketch']);
    $user = User::factory()->internal()->create();

    EventTicketRule::factory()->create([
        'event_id' => $event->id,
        'condition_type' => 'competition',
        'condition_value' => 'fashion-sketch',
        'max_tickets' => 3,
    ]);
    CompetitionRegistration::factory()->verified()->create([
        'user_id' => $user->id,
        'competition_id' => $competition->id,
    ]);

    expect(TicketRuleService::calculateMaxTickets($event, $user))->toBe(3);
});

it('caps group leader tickets at team size plus one companion when below rule max', function () {
    $event = Event::factory()->create(['max_tickets_per_user' => 1]);
    $competition = Competition::factory()->group(2, 4)->create(['slug' => 'restyling']);
    $leader = User::factory()->external()->create();
    $member = User::factory()->external()->create();

    EventTicketRule::factory()->create([
        'event_id' => $event->id,
        'condition_type' => 'competition',
        'condition_value' => 'restyling',
        'max_tickets' => 5,
    ]);
    $registration = CompetitionRegistration::factory()->verified()->create([
        'user_id' => $leader->id,
        'competition_id' => $competition->id,
    ]);
    CompetitionMember::create([
        'registration_id' => $registration->id,
        'user_id' => $member->id,
        'member_order' => 2,
    ]);

    expect(TicketRuleService::calculateMaxTickets($event, $leader))->toBe(3);
    expect(TicketRuleService::calculateMaxTickets($event, $member))->toBe(1);
});

it('caps group leader tickets at rule max when team size plus companion exceeds rule max', function () {
    $event = Event::factory()->create(['max_tickets_per_user' => 1]);
    $competition = Competition::factory()->group(2, 4)->create(['slug' => 'restyling']);
    $leader = User::factory()->external()->create();
    $members = User::factory()->external()->count(2)->create();

    EventTicketRule::factory()->create([
        'event_id' => $event->id,
        'condition_type' => 'competition',
        'condition_value' => 'restyling',
        'max_tickets' => 3,
    ]);
    $registration = CompetitionRegistration::factory()->verified()->create([
        'user_id' => $leader->id,
        'competition_id' => $competition->id,
    ]);
    foreach ($members as $index => $member) {
        CompetitionMember::create([
            'registration_id' => $registration->id,
            'user_id' => $member->id,
            'member_order' => $index + 2,
        ]);
    }

    expect(TicketRuleService::calculateMaxTickets($event, $leader))->toBe(3);
});

it('ignores unverified competition registrations when calculating max tickets', function () {
    $event = Event::factory()->create(['max_tickets_per_user' => 1]);
    $competition = Competition::factory()->individual()->create(['slug' => 'fashion-sketch']);
    $pendingUser = User::factory()->external()->create();
    $rejectedUser = User::factory()->external()->create();

    EventTicketRule::factory()->create([
        'event_id' => $event->id,
        'condition_type' => 'competition',
        'condition_value' => 'fashion-sketch',
        'max_tickets' => 4,
    ]);
    CompetitionRegistration::factory()->pending()->create([
        'user_id' => $pendingUser->id,
        'competition_id' => $competition->id,
    ]);
    CompetitionRegistration::factory()->rejected()->create([
        'user_id' => $rejectedUser->id,
        'competition_id' => $competition->id,
    ]);

    expect(TicketRuleService::calculateMaxTickets($event, $pendingUser))->toBe(1);
    expect(TicketRuleService::calculateMaxTickets($event, $rejectedUser))->toBe(1);
});

it('uses the highest matching rule across multiple events without summing rules', function () {
    $eventA = Event::factory()->create(['max_tickets_per_user' => 1]);
    $eventB = Event::factory()->create(['max_tickets_per_user' => 5]);
    $compA = Competition::factory()->individual()->create(['slug' => 'sketch']);
    $compB = Competition::factory()->individual()->create(['slug' => 'design']);
    $user = User::factory()->external()->create();

    EventTicketRule::factory()->create([
        'event_id' => $eventA->id,
        'condition_value' => 'sketch',
        'max_tickets' => 2,
    ]);
    EventTicketRule::factory()->create([
        'event_id' => $eventA->id,
        'condition_value' => 'design',
        'max_tickets' => 4,
    ]);
    EventTicketRule::factory()->create([
        'event_id' => $eventB->id,
        'condition_value' => 'design',
        'max_tickets' => 3,
    ]);
    CompetitionRegistration::factory()->verified()->create([
        'user_id' => $user->id,
        'competition_id' => $compA->id,
    ]);
    CompetitionRegistration::factory()->verified()->create([
        'user_id' => $user->id,
        'competition_id' => $compB->id,
    ]);

    $map = TicketRuleService::calculateMaxTicketsMap(collect([$eventA, $eventB]), $user);

    expect($map[$eventA->id])->toBe(4);
    expect($map[$eventB->id])->toBe(5);
});
