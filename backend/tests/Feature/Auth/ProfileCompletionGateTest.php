<?php

use App\Enum\UserType;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseHas;

// ######################################################################
//  T E S T   C A S E S
// ######################################################################

it('returns is_completed false for an incomplete user', function () {
    $user = User::factory()->incomplete()->create([
        'type' => UserType::INTERNAL->value,
    ]);

    actingAs($user, 'user')
        ->getJson('/api/complete-registration/status')
        ->assertOk()
        ->assertJsonPath('data.is_completed', false);
});

it('returns is_completed true for a user with completed profile', function () {
    $user = User::factory()->internal()->create();

    actingAs($user, 'user')
        ->getJson('/api/complete-registration/status')
        ->assertOk()
        ->assertJsonPath('data.is_completed', true);
});

it('completes internal user profile and stores uploaded ktm on public disk', function () {
    Storage::fake('public');

    $user = User::factory()->incomplete()->create([
        'type' => UserType::INTERNAL->value,
    ]);

    actingAs($user, 'user')
        ->postJson('/api/complete-registration/submit', [
            'name' => 'Budi Santoso',
            'institution' => 'Petra Christian University',
            'phone' => '+6281234567890',
            'line' => 'budi.santoso',
            'major' => 'Informatics',
            'nrp' => 'C14220001',
            'batch' => '2022',
            'ktm_path' => UploadedFile::fake()->image('ktm.jpg'),
        ])
        ->assertOk()
        ->assertJsonPath('success', true);

    $user->refresh();

    expect($user->is_profile_complete)->toBeTrue();
    expect($user->draft_data)->toBeNull();
    expect($user->ktm_path)->not->toBeNull();
    Storage::disk('public')->assertExists($user->ktm_path);
});

it('rejects pdf upload on ktm_path with 422 validation error', function () {
    Storage::fake('public');

    $user = User::factory()->incomplete()->create([
        'type' => UserType::INTERNAL->value,
    ]);

    actingAs($user, 'user')
        ->postJson('/api/complete-registration/submit', [
            'name' => 'Budi Santoso',
            'institution' => 'Petra Christian University',
            'phone' => '+6281234567891',
            'major' => 'Informatics',
            'nrp' => 'C14220002',
            'batch' => '2022',
            'ktm_path' => UploadedFile::fake()->create('ktm.pdf', 100, 'application/pdf'),
        ])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonValidationErrors(['ktm_path'], 'data');
});

it('completes external user profile and stores uploaded id card on public disk', function () {
    Storage::fake('public');

    $user = User::factory()->incomplete()->create([
        'type' => UserType::EXTERNAL->value,
    ]);

    actingAs($user, 'user')
        ->postJson('/api/complete-registration/submit', [
            'name' => 'Siti Rahma',
            'institution' => 'Institut Seni Indonesia',
            'phone' => '+6281234567893',
            'line' => 'siti.rahma',
            'major' => 'Fashion Design',
            'id_card_path' => UploadedFile::fake()->image('id_card.jpg'),
        ])
        ->assertOk()
        ->assertJsonPath('success', true);

    $user->refresh();

    expect($user->is_profile_complete)->toBeTrue();
    expect($user->nrp)->toBeNull();
    expect($user->batch)->toBeNull();
    expect($user->id_card_path)->not->toBeNull();
    Storage::disk('public')->assertExists($user->id_card_path);
});

it('rejects pdf upload on id_card_path with 422 validation error', function () {
    Storage::fake('public');

    $user = User::factory()->incomplete()->create([
        'type' => UserType::EXTERNAL->value,
    ]);

    actingAs($user, 'user')
        ->postJson('/api/complete-registration/submit', [
            'name' => 'Siti Rahma',
            'institution' => 'Institut Seni Indonesia',
            'phone' => '+6281234567894',
            'major' => 'Fashion Design',
            'id_card_path' => UploadedFile::fake()->create('id_card.pdf', 100, 'application/pdf'),
        ])
        ->assertUnprocessable()
        ->assertJsonPath('success', false)
        ->assertJsonValidationErrors(['id_card_path'], 'data');
});

it('completes registration as guest and sets user type to guest', function () {
    $user = User::factory()->incomplete()->create();

    actingAs($user, 'user')
        ->postJson('/api/complete-registration/guest', [
            'name' => 'Guest Visitor',
            'phone' => '+6281234567892',
        ])
        ->assertOk()
        ->assertJsonPath('success', true);

    assertDatabaseHas('users', [
        'id' => $user->id,
        'type' => UserType::GUEST->value,
        'is_profile_complete' => true,
    ]);
});

it('rejects re-submission when profile is already complete', function () {
    Storage::fake('public');

    $user = User::factory()->internal()->create();

    actingAs($user, 'user')
        ->postJson('/api/complete-registration/submit', [
            'name' => $user->name,
            'institution' => $user->institution,
            'phone' => $user->phone,
            'major' => $user->major,
            'nrp' => $user->nrp,
            'batch' => (string) $user->batch,
        ])
        ->assertUnprocessable();

    actingAs($user, 'user')
        ->postJson('/api/complete-registration/guest', [
            'name' => $user->name,
        ])
        ->assertUnprocessable();
});