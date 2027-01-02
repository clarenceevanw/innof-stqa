<?php

use App\Enum\EventCategory;
use App\Enum\StatusRegistration;
use App\Events\RegistrationStatusUpdated;
use App\Mail\RegistrationRejected;
use App\Mail\RegistrationVerified;
use App\Models\Admin;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\EventTicket;
use App\Models\User;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\withHeader;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

// ######################################################################
//  T E S T   C A S E S
// ######################################################################

it('enforces manage_registrations rbac on event verification endpoint', function () {
    $reg = EventRegistration::factory()->pending()->create();
    $user = User::factory()->external()->create();
    $plainAdmin = Admin::factory()->create();

    patchJson("/api/admin/registrations/events/{$reg->id}/status", ['status' => 'VERIFIED'])->assertUnauthorized();
    actingAs($user, 'user')->patchJson("/api/admin/registrations/events/{$reg->id}/status", ['status' => 'VERIFIED'])->assertUnauthorized();
    actingAs($plainAdmin, 'admin')->patchJson("/api/admin/registrations/events/{$reg->id}/status", ['status' => 'VERIFIED'])->assertForbidden();
});

it('verifies pending registration, queues verified mail, and dispatches status event', function () {
    Mail::fake();
    EventFacade::fake([RegistrationStatusUpdated::class]);

    $admin = Admin::factory()->create();
    $admin->givePermissionTo(Permission::firstOrCreate(['name' => 'manage_registrations', 'guard_name' => 'admin']));
    $reg = EventRegistration::factory()->pending()->create();
    EventTicket::factory()->create(['event_registration_id' => $reg->id]);

    actingAs($admin, 'admin')
        ->patchJson("/api/admin/registrations/events/{$reg->id}/status", ['status' => 'VERIFIED'])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.status', StatusRegistration::VERIFIED->value)
        ->assertJsonPath('data.verified_by', $admin->id)
        ->assertJsonPath('data.rejection_reason', null);

    Mail::assertQueued(RegistrationVerified::class, fn (RegistrationVerified $mail) => $mail->hasTo($reg->user->email));
    EventFacade::assertDispatched(RegistrationStatusUpdated::class);
});

it('rejects registration with reason, queues rejected mail, and releases event quota', function () {
    Mail::fake();
    EventFacade::fake([RegistrationStatusUpdated::class]);

    $admin = Admin::factory()->create();
    $admin->givePermissionTo(Permission::firstOrCreate(['name' => 'manage_registrations', 'guard_name' => 'admin']));
    $event = Event::factory()->free()->create(['quota' => 1]);
    $firstReg = EventRegistration::factory()->pending()->create(['event_id' => $event->id]);
    EventTicket::factory()->create(['event_registration_id' => $firstReg->id]);

    actingAs($admin, 'admin')
        ->patchJson("/api/admin/registrations/events/{$firstReg->id}/status", ['status' => 'REJECTED'])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonValidationErrors(['rejection_reason'], 'data');

    actingAs($admin, 'admin')
        ->patchJson("/api/admin/registrations/events/{$firstReg->id}/status", [
            'status' => 'REJECTED',
            'rejection_reason' => 'Invalid transfer amount',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', StatusRegistration::REJECTED->value)
        ->assertJsonPath('data.rejection_reason', 'Invalid transfer amount');

    Mail::assertQueued(RegistrationRejected::class, fn (RegistrationRejected $mail) => $mail->hasTo($firstReg->user->email));

    $replacementUser = User::factory()->external()->create();
    actingAs($replacementUser, 'user')
        ->postJson("/api/events/{$event->slug}/submit", [])
        ->assertOk();
});

it('rejects verifying an already verified registration, invalid status, or unknown id', function () {
    $admin = Admin::factory()->create();
    $admin->givePermissionTo(Permission::firstOrCreate(['name' => 'manage_registrations', 'guard_name' => 'admin']));
    $verifiedReg = EventRegistration::factory()->verified()->create();

    actingAs($admin, 'admin')
        ->patchJson("/api/admin/registrations/events/{$verifiedReg->id}/status", ['status' => 'VERIFIED'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status'], 'data');

    actingAs($admin, 'admin')
        ->patchJson("/api/admin/registrations/events/{$verifiedReg->id}/status", ['status' => 'UNKNOWN'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status'], 'data');

    // QA Finding: updateStatus throws ValidationException (422) instead of ModelNotFoundException (404) for unknown IDs.
    actingAs($admin, 'admin')
        ->patchJson('/api/admin/registrations/events/'.Str::uuid().'/status', ['status' => 'VERIFIED'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['id'], 'data');
});

it('[KNOWN BUG] blocks re-verifying a rejected registration when event quota is already full', function () {
    Mail::fake();
    EventFacade::fake([RegistrationStatusUpdated::class]);

    $admin = Admin::factory()->create();
    $admin->givePermissionTo(Permission::firstOrCreate(['name' => 'manage_registrations', 'guard_name' => 'admin']));
    $event = Event::factory()->free()->create(['quota' => 1]);

    $rejectedReg = EventRegistration::factory()->rejected('Old issue')->create(['event_id' => $event->id]);
    EventTicket::factory()->create(['event_registration_id' => $rejectedReg->id]);

    $activeReg = EventRegistration::factory()->verified()->create(['event_id' => $event->id]);
    EventTicket::factory()->create(['event_registration_id' => $activeReg->id]);

    // QA Finding: updateStatus() allows REJECTED -> VERIFIED without re-checking quota, causing overbooking.
    actingAs($admin, 'admin')
        ->patchJson("/api/admin/registrations/events/{$rejectedReg->id}/status", ['status' => 'VERIFIED'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['quota'], 'data');
})->group('known-bug')->fails();

it('enforces manage_events rbac and creates an event', function () {
    $plainAdmin = Admin::factory()->create();
    $eventAdmin = Admin::factory()->create();
    $eventAdmin->givePermissionTo(Permission::firstOrCreate(['name' => 'manage_events', 'guard_name' => 'admin']));

    $payload = [
        'title' => 'Runway Talkshow',
        'category' => EventCategory::TALKSHOW->value,
        'description' => 'Main stage panel discussion.',
        'price' => 0,
        'quota' => 50,
        'max_tickets_per_user' => 1,
        'start_time' => now()->addDays(5)->toIso8601String(),
    ];

    actingAs($plainAdmin, 'admin')->postJson('/api/admin/events', $payload)->assertForbidden();
    actingAs($eventAdmin, 'admin')->postJson('/api/admin/events', [])->assertUnprocessable()->assertJsonValidationErrors(['title'], 'data');

    actingAs($eventAdmin, 'admin')
        ->postJson('/api/admin/events', $payload)
        ->assertCreated()
        ->assertJsonPath('data.title', 'Runway Talkshow');

    assertDatabaseHas('events', ['title' => 'Runway Talkshow', 'is_active' => true]);
});

it('updates an existing event without crashing on virtual dynamic_max_tickets_per_user', function () {
    $eventAdmin = Admin::factory()->create();
    $eventAdmin->givePermissionTo(Permission::firstOrCreate(['name' => 'manage_events', 'guard_name' => 'admin']));
    $event = Event::factory()->create(['title' => 'Runway Talkshow']);

    $payload = [
        'title' => 'Runway Talkshow Updated',
        'category' => EventCategory::TALKSHOW->value,
        'description' => 'Updated description.',
        'price' => 0,
        'quota' => 50,
        'max_tickets_per_user' => 1,
        'start_time' => now()->addDays(5)->toIso8601String(),
    ];

    // QA Finding: EventService::hydrateDynamicMaxTickets() sets a dirty virtual attribute on the model,
    // causing PUT /api/admin/events/{key} to crash with HTTP 500 (Unknown column 'dynamic_max_tickets_per_user').
    actingAs($eventAdmin, 'admin')
        ->putJson("/api/admin/events/{$event->slug}", $payload)
        ->assertOk()
        ->assertJsonPath('data.title', 'Runway Talkshow Updated');
});

it('soft deletes an existing event without crashing on virtual dynamic_max_tickets_per_user', function () {
    $eventAdmin = Admin::factory()->create();
    $eventAdmin->givePermissionTo(Permission::firstOrCreate(['name' => 'manage_events', 'guard_name' => 'admin']));
    $event = Event::factory()->create();

    // QA Finding: EventService::delete() calls $event->save() on the hydrated model,
    // causing DELETE /api/admin/events/{key} to crash with HTTP 500 (Unknown column 'dynamic_max_tickets_per_user').
    actingAs($eventAdmin, 'admin')
        ->deleteJson("/api/admin/events/{$event->slug}")
        ->assertOk();

    assertDatabaseHas('events', ['id' => $event->id, 'is_active' => false]);
});

it('exposes n8n tickets endpoint with exact title-case contract keys', function () {
    config(['services.n8n.secret_key' => 'test-n8n-secret']);
    $ticket = EventTicket::factory()->create(['guest_name' => 'N8N Guest']);

    $response = withHeader('X-Secret-Key', 'test-n8n-secret')
        ->getJson('/api/admin/tickets')
        ->assertOk()
        ->assertJsonPath('success', true);

    $item = $response->json('data.0');
    expect(array_keys($item))->toBe(n8nFixture('TICKET_RESOURCE_KEYS'));
    expect($item['Ticket Code'])->toBe($ticket->ticket_code);
    expect($item['Guest Name'])->toBe('N8N Guest');
});
