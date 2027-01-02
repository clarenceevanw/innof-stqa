<?php

use App\Enum\EventCategory;
use App\Enum\StatusRegistration;
use App\Enum\TicketCategory;
use App\Events\RegistrationSubmitted;
use App\Models\Admin;
use App\Models\Competition;
use App\Models\CompetitionMember;
use App\Models\CompetitionRegistration;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\EventTicket;
use App\Models\EventTicketRule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

afterEach(function () {
    Carbon::setTestNow();
});

// ######################################################################
//  T E S T   C A S E S
// ######################################################################

it('rejects unauthenticated and admin guard access on user event lifecycle endpoints', function () {
    $event = Event::factory()->create();
    $admin = Admin::factory()->create();

    getJson("/api/events/{$event->slug}/status")->assertUnauthorized();
    postJson("/api/events/{$event->slug}/draft", [])->assertUnauthorized();
    postJson("/api/events/{$event->slug}/submit", [])->assertUnauthorized();

    actingAs($admin, 'admin')->getJson("/api/events/{$event->slug}/status")->assertUnauthorized();
    actingAs($admin, 'admin')->postJson("/api/events/{$event->slug}/draft", [])->assertUnauthorized();
    actingAs($admin, 'admin')->postJson("/api/events/{$event->slug}/submit", [])->assertUnauthorized();
});

it('returns unregistered, draft, pending, and eligibility_error statuses accurately', function () {
    $talkshow = Event::factory()->create();
    $restyling = Event::factory()->category(EventCategory::RESTYLING)->create();
    $user = User::factory()->external()->create();

    actingAs($user, 'user')
        ->getJson("/api/events/{$talkshow->slug}/status")
        ->assertOk()
        ->assertJsonPath('data.status', 'UNREGISTERED')
        ->assertJsonPath('data.is_locked', false);

    actingAs($user, 'user')
        ->getJson("/api/events/{$restyling->slug}/status")
        ->assertOk()
        ->assertJsonPath('data.status', 'UNREGISTERED')
        ->assertJsonPath('data.is_locked', true)
        ->assertJsonPath('data.eligibility_error', fn ($msg) => is_string($msg) && $msg !== '');

    EventRegistration::factory()->draft()->create(['user_id' => $user->id, 'event_id' => $talkshow->id]);
    actingAs($user, 'user')
        ->getJson("/api/events/{$talkshow->slug}/status")
        ->assertOk()
        ->assertJsonPath('data.status', StatusRegistration::DRAFT->value)
        ->assertJsonPath('data.is_locked', false);
});

it('reports is_locked true for rejected registration on checkStatus', function () {
    $event = Event::factory()->create();
    $user = User::factory()->external()->create();
    EventRegistration::factory()->rejected('Blurry transfer receipt')->create([
        'user_id' => $user->id,
        'event_id' => $event->id,
    ]);

    // By design: checkStatus sets is_locked = (status !== DRAFT); frontend handles REJECTED resubmission separately.
    actingAs($user, 'user')
        ->getJson("/api/events/{$event->slug}/status")
        ->assertOk()
        ->assertJsonPath('data.status', StatusRegistration::REJECTED->value)
        ->assertJsonPath('data.is_locked', true);
});

it('[KNOWN BUG] returns rejection_reason on checkStatus when event registration is rejected', function () {
    $event = Event::factory()->create();
    $user = User::factory()->external()->create();
    EventRegistration::factory()->rejected('Blurry transfer receipt')->create([
        'user_id' => $user->id,
        'event_id' => $event->id,
    ]);

    // QA Finding: EventRegistrationController::checkStatus() omits rejection_reason even though EventRegisterClient reads it.
    actingAs($user, 'user')
        ->getJson("/api/events/{$event->slug}/status")
        ->assertOk()
        ->assertJsonPath('data.rejection_reason', 'Blurry transfer receipt');
})->group('known-bug')->fails();

it('saves draft payment proof and replaces previous draft file on re-upload', function () {
    Storage::fake('public');
    $event = Event::factory()->paid()->create();
    $user = User::factory()->external()->create();

    actingAs($user, 'user')
        ->postJson("/api/events/{$event->slug}/draft", [
            'draft_data' => ['payment_proof' => UploadedFile::fake()->image('draft1.jpg')],
        ])
        ->assertOk()
        ->assertJsonPath('data.status', StatusRegistration::DRAFT->value);

    $firstPath = EventRegistration::where('user_id', $user->id)->firstOrFail()->draft_data['payment_proof'];
    Storage::disk('public')->assertExists($firstPath);

    actingAs($user, 'user')
        ->postJson("/api/events/{$event->slug}/draft", [
            'draft_data' => ['payment_proof' => UploadedFile::fake()->image('draft2.png')],
        ])
        ->assertOk();

    $secondPath = EventRegistration::where('user_id', $user->id)->firstOrFail()->draft_data['payment_proof'];
    Storage::disk('public')->assertMissing($firstPath);
    Storage::disk('public')->assertExists($secondPath);
});

it('rejects invalid draft upload mime and oversized payment proof with 422', function () {
    Storage::fake('public');
    $event = Event::factory()->paid()->create();
    $user = User::factory()->external()->create();

    actingAs($user, 'user')
        ->postJson("/api/events/{$event->slug}/draft", [
            'draft_data' => ['payment_proof' => UploadedFile::fake()->create('proof.pdf', 100, 'application/pdf')],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonValidationErrors(['draft_data.payment_proof'], 'data');

    actingAs($user, 'user')
        ->postJson("/api/events/{$event->slug}/draft", [
            'draft_data' => ['payment_proof' => UploadedFile::fake()->image('huge.jpg')->size(2500)],
        ])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonValidationErrors(['draft_data.payment_proof'], 'data');
});

it('blocks draft updates on pending or verified registrations but allows rejected revisions', function () {
    $event = Event::factory()->free()->create();
    $pendingUser = User::factory()->external()->create();
    $verifiedUser = User::factory()->external()->create();
    $rejectedUser = User::factory()->external()->create();

    EventRegistration::factory()->pending()->create(['user_id' => $pendingUser->id, 'event_id' => $event->id]);
    EventRegistration::factory()->verified()->create(['user_id' => $verifiedUser->id, 'event_id' => $event->id]);
    EventRegistration::factory()->rejected()->create(['user_id' => $rejectedUser->id, 'event_id' => $event->id]);

    actingAs($pendingUser, 'user')->postJson("/api/events/{$event->slug}/draft", ['draft_data' => []])->assertUnprocessable();
    actingAs($verifiedUser, 'user')->postJson("/api/events/{$event->slug}/draft", ['draft_data' => []])->assertUnprocessable();
    actingAs($rejectedUser, 'user')
        ->postJson("/api/events/{$event->slug}/draft", ['draft_data' => []])
        ->assertOk()
        ->assertJsonPath('data.status', StatusRegistration::REJECTED->value);
});

it('still allows saveDraft after close_registration_at', function () {
    $event = Event::factory()->closed()->create();
    $user = User::factory()->external()->create();

    // Low-risk note: saveDraft() omits close_registration_at check, though UI closes the form and submitFinal() enforces it.
    actingAs($user, 'user')
        ->postJson("/api/events/{$event->slug}/draft", ['draft_data' => []])
        ->assertOk()
        ->assertJsonPath('data.status', StatusRegistration::DRAFT->value);
});

it('submits free event without payment proof and dispatches RegistrationSubmitted', function () {
    EventFacade::fake([RegistrationSubmitted::class]);
    $event = Event::factory()->free()->create(['quota' => 10]);
    $user = User::factory()->external()->create(['name' => 'Budi Free']);

    actingAs($user, 'user')
        ->postJson("/api/events/{$event->slug}/submit", [])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.status', StatusRegistration::PENDING->value)
        ->assertJsonCount(1, 'data.tickets');

    assertDatabaseHas('event_tickets', [
        'guest_name' => 'Budi Free',
        'ticket_category' => TicketCategory::GUEST->value,
    ]);
    EventFacade::assertDispatched(RegistrationSubmitted::class);
});

it('submits paid event with new payment proof and promotes draft payment proof to final folder', function () {
    Storage::fake('public');
    EventFacade::fake([RegistrationSubmitted::class]);
    $event = Event::factory()->paid()->create();
    $directUser = User::factory()->external()->create();
    $draftUser = User::factory()->external()->create();

    actingAs($directUser, 'user')
        ->postJson("/api/events/{$event->slug}/submit", [
            'payment_proof' => UploadedFile::fake()->image('receipt.png'),
        ])
        ->assertOk();

    $directReg = EventRegistration::where('user_id', $directUser->id)->firstOrFail();
    Storage::disk('public')->assertExists($directReg->payment_proof);

    $draftPath = UploadedFile::fake()->image('draft_receipt.jpg')->store('payments/draft', 'public');
    EventRegistration::factory()->draft()->create([
        'user_id' => $draftUser->id,
        'event_id' => $event->id,
        'draft_data' => ['payment_proof' => $draftPath],
    ]);

    actingAs($draftUser, 'user')
        ->postJson("/api/events/{$event->slug}/submit", [])
        ->assertOk();

    $draftReg = EventRegistration::where('user_id', $draftUser->id)->firstOrFail();
    expect($draftReg->payment_proof)->toStartWith('payments/')->not->toContain('/draft/');
    expect($draftReg->draft_data)->toBeNull();
    Storage::disk('public')->assertMissing($draftPath);
    Storage::disk('public')->assertExists($draftReg->payment_proof);
});

it('generates multi-guest competition participant tickets for verified competition leader', function () {
    EventFacade::fake([RegistrationSubmitted::class]);
    $event = Event::factory()->free()->create(['quota' => 10, 'max_tickets_per_user' => 1]);
    $competition = Competition::factory()->individual()->create(['slug' => 'fashion-sketch']);
    $leader = User::factory()->external()->create();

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

    actingAs($leader, 'user')
        ->postJson("/api/events/{$event->slug}/submit", [
            'guest_names' => ['Ani Leader', 'Budi Member'],
        ])
        ->assertOk()
        ->assertJsonCount(2, 'data.tickets');

    assertDatabaseHas('event_tickets', ['guest_name' => 'Ani Leader', 'ticket_category' => TicketCategory::COMPETITION_PARTICIPANT->value]);
    assertDatabaseHas('event_tickets', ['guest_name' => 'Budi Member', 'ticket_category' => TicketCategory::COMPETITION_PARTICIPANT->value]);
});

it('rejects paid submit without payment proof and rolls back file when registration is closed', function () {
    Storage::fake('public');
    Carbon::setTestNow('2026-08-10 12:00:00');
    $paidEvent = Event::factory()->paid()->create(['close_registration_at' => '2026-08-11 12:00:00']);
    $closedEvent = Event::factory()->paid()->create(['close_registration_at' => '2026-08-10 11:59:59']);
    $user = User::factory()->external()->create();

    actingAs($user, 'user')
        ->postJson("/api/events/{$paidEvent->slug}/submit", [])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonValidationErrors(['payment_proof'], 'data');

    actingAs($user, 'user')
        ->postJson("/api/events/{$closedEvent->slug}/submit", [
            'payment_proof' => UploadedFile::fake()->image('late.jpg'),
        ])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonValidationErrors(['status'], 'data');

    expect(Storage::disk('public')->allFiles('payments'))->toBeEmpty();
});

it('enforces quota boundary of 1 remaining and rejects duplicate or ineligible submits', function () {
    EventFacade::fake([RegistrationSubmitted::class]);
    $event = Event::factory()->free()->create(['quota' => 1]);
    $firstUser = User::factory()->external()->create();
    $secondUser = User::factory()->external()->create();

    actingAs($firstUser, 'user')->postJson("/api/events/{$event->slug}/submit", [])->assertOk();

    actingAs($firstUser, 'user')
        ->postJson("/api/events/{$event->slug}/submit", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status'], 'data');

    actingAs($secondUser, 'user')
        ->postJson("/api/events/{$event->slug}/submit", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['quota'], 'data');

    $fashionShow = Event::factory()->category(EventCategory::FASHION_SHOW)->free()->create();
    $groupComp = Competition::factory()->group()->create();
    $groupReg = CompetitionRegistration::factory()->verified()->create(['competition_id' => $groupComp->id]);
    $member = User::factory()->external()->create();
    CompetitionMember::create(['registration_id' => $groupReg->id, 'user_id' => $member->id, 'member_order' => 2]);

    actingAs($member, 'user')
        ->postJson("/api/events/{$fashionShow->slug}/submit", [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status'], 'data');
});

it('allows resubmission from rejected registration and replaces old tickets', function () {
    EventFacade::fake([RegistrationSubmitted::class]);
    $event = Event::factory()->free()->create(['quota' => 5]);
    $user = User::factory()->external()->create();
    $reg = EventRegistration::factory()->rejected('Old reason')->create([
        'user_id' => $user->id,
        'event_id' => $event->id,
    ]);
    $oldTicket = EventTicket::factory()->create(['event_registration_id' => $reg->id]);

    actingAs($user, 'user')
        ->postJson("/api/events/{$event->slug}/submit", ['guest_names' => ['Revised Name']])
        ->assertOk()
        ->assertJsonPath('data.status', StatusRegistration::PENDING->value)
        ->assertJsonPath('data.rejection_reason', null);

    expect(EventTicket::find($oldTicket->id))->toBeNull();
    assertDatabaseHas('event_tickets', ['event_registration_id' => $reg->id, 'guest_name' => 'Revised Name']);
});
