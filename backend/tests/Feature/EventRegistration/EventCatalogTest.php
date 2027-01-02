<?php

use App\Models\Competition;
use App\Models\CompetitionRegistration;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\EventTicket;
use App\Models\EventTicketRule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Str;

use function Pest\Laravel\getJson;
use function Pest\Laravel\withToken;

afterEach(function () {
    Carbon::setTestNow();
});

// ######################################################################
//  T E S T   C A S E S
// ######################################################################

it('lists only active events with accurate quota_left and payment_details', function () {
    $freeEvent = Event::factory()->free()->create(['quota' => 5]);
    $paidEvent = Event::factory()->paid(75000)->create(['quota' => 10]);
    Event::factory()->inactive()->create();

    $verifiedReg = EventRegistration::factory()->verified()->create(['event_id' => $freeEvent->id]);
    EventTicket::factory()->count(2)->create(['event_registration_id' => $verifiedReg->id]);
    $rejectedReg = EventRegistration::factory()->rejected()->create(['event_id' => $freeEvent->id]);
    EventTicket::factory()->create(['event_registration_id' => $rejectedReg->id]);
    $draftReg = EventRegistration::factory()->draft()->create(['event_id' => $freeEvent->id]);
    EventTicket::factory()->create(['event_registration_id' => $draftReg->id]);

    $response = getJson('/api/events')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(2, 'data');

    $items = collect($response->json('data'))->keyBy('id');
    expect($items[$freeEvent->id]['quota_left'])->toBe(3);
    expect($items[$freeEvent->id]['payment_details'])->toBeNull();
    expect($items[$paidEvent->id]['payment_details']['bank_name'])->toBe('BCA');
    expect($items[$paidEvent->id]['quota_left'])->toBe(10);
});

it('fetches active event detail by slug and by uuid', function () {
    $event = Event::factory()->unlimitedQuota()->create(['max_tickets_per_user' => 2]);

    getJson("/api/events/{$event->slug}")
        ->assertOk()
        ->assertJsonPath('data.id', $event->id)
        ->assertJsonPath('data.quota_left', null)
        ->assertJsonPath('data.is_registration_open', true);

    getJson("/api/events/{$event->id}")
        ->assertOk()
        ->assertJsonPath('data.slug', $event->slug);
});

it('hydrates dynamic_max_tickets_per_user for authenticated competition leader', function () {
    $event = Event::factory()->create(['max_tickets_per_user' => 1]);
    $competition = Competition::factory()->individual()->create(['slug' => 'fashion-sketch']);
    $leader = User::factory()->internal()->create();

    EventTicketRule::factory()->create([
        'event_id' => $event->id,
        'condition_type' => 'competition',
        'condition_value' => 'fashion-sketch',
        'max_tickets' => 3,
    ]);
    CompetitionRegistration::factory()->verified()->create([
        'user_id' => $leader->id,
        'competition_id' => $competition->id,
    ]);

    getJson("/api/events/{$event->slug}")
        ->assertOk()
        ->assertJsonPath('data.dynamic_max_tickets_per_user', 1);

    $token = $leader->createToken('USER_TOKEN')->plainTextToken;
    withToken($token)
        ->getJson("/api/events/{$event->slug}")
        ->assertOk()
        ->assertJsonPath('data.dynamic_max_tickets_per_user', 3);
});

it('reports is_registration_open false after close_registration_at or when quota is full', function () {
    Carbon::setTestNow('2026-08-10 12:00:00');
    $closedEvent = Event::factory()->create(['close_registration_at' => '2026-08-10 11:59:59']);
    $fullEvent = Event::factory()->create(['quota' => 1, 'close_registration_at' => '2026-08-11 12:00:00']);
    $reg = EventRegistration::factory()->pending()->create(['event_id' => $fullEvent->id]);
    EventTicket::factory()->create(['event_registration_id' => $reg->id]);

    getJson("/api/events/{$closedEvent->slug}")
        ->assertOk()
        ->assertJsonPath('data.is_registration_open', false);

    getJson("/api/events/{$fullEvent->slug}")
        ->assertOk()
        ->assertJsonPath('data.quota_left', 0)
        ->assertJsonPath('data.is_registration_open', false);
});

it('returns 404 for unknown or inactive events', function () {
    $inactive = Event::factory()->inactive()->create();
    $unknownId = (string) Str::uuid();

    getJson('/api/events/non-existent-slug')->assertNotFound();
    getJson("/api/events/{$unknownId}")->assertNotFound();
    getJson("/api/events/{$inactive->slug}")->assertNotFound();
});
