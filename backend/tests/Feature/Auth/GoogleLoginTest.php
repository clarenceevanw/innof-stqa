<?php

use App\Enum\UserType;
use App\Models\Admin;
use App\Models\Division;
use App\Models\User;
use Spatie\Permission\PermissionRegistrar;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertDatabaseMissing;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withToken;

beforeEach(function () {
    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

// ######################################################################
//  T E S T   C A S E S
// ######################################################################

it('authenticates new google user and returns incomplete profile flag', function () {
    mockSocialiteSuccess(oauthFixture('INTERNAL_STUDENT'));

    postJson('/api/auth/login/google', ['token' => 'valid-google-token'])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('message', 'Login Berhasil')
        ->assertJsonPath('data.user.email', 'c14220001@john.petra.ac.id')
        ->assertJsonPath('data.user.is_profile_complete', false)
        ->assertJsonStructure([
            'code',
            'success',
            'message',
            'data' => ['token', 'user'],
        ]);
});

it('returns is_profile_complete true when existing completed user logs in', function () {
    User::factory()->internal()->create([
        'email' => oauthFixture('INTERNAL_STUDENT')['email'],
    ]);
    mockSocialiteSuccess(oauthFixture('INTERNAL_STUDENT'));

    postJson('/api/auth/login/google', ['token' => 'valid-google-token'])
        ->assertOk()
        ->assertJsonPath('data.user.is_profile_complete', true);
});

it('returns 422 when token field is missing on google login', function () {
    postJson('/api/auth/login/google', [])
        ->assertUnprocessable();
});

it('returns 422 when google token is invalid on user login', function () {
    mockSocialiteFailure('expired-token');

    postJson('/api/auth/login/google', ['token' => 'expired-token'])
        ->assertUnprocessable();
});

it('authenticates registered admin without exposing is_profile_complete', function () {
    $division = Division::factory()->create(['name' => 'IT', 'slug' => 'it']);
    Admin::factory()->create([
        'email' => oauthFixture('VALID_ADMIN')['email'],
        'division_id' => $division->id,
    ]);
    mockSocialiteSuccess(oauthFixture('VALID_ADMIN'));

    postJson('/api/auth/admin/login/google', ['token' => 'valid-google-token'])
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.admin.email', oauthFixture('VALID_ADMIN')['email'])
        ->assertJsonPath('data.admin.division', 'IT')
        ->assertJsonPath('data.admin.roles', 'super_admin')
        ->assertJsonMissingPath('data.admin.is_profile_complete');
});

it('returns 422 when non-petra email attempts admin login', function () {
    mockSocialiteSuccess(oauthFixture('NON_PETRA_ADMIN'));

    postJson('/api/auth/admin/login/google', ['token' => 'valid-google-token'])
        ->assertUnprocessable();
});

it('returns user profile with is_profile_complete flag', function () {
    $user = User::factory()->incomplete()->create(['type' => UserType::INTERNAL->value]);

    actingAs($user, 'user')
        ->getJson('/api/profile')
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.email', $user->email)
        ->assertJsonPath('data.is_profile_complete', false);
});

it('returns admin profile without is_profile_complete flag', function () {
    $division = Division::factory()->create(['name' => 'Acara', 'slug' => 'acara']);
    $admin = Admin::factory()->create(['division_id' => $division->id]);
    $admin->syncRoleByDivision();

    actingAs($admin, 'admin')
        ->getJson('/api/profile')
        ->assertOk()
        ->assertJsonPath('data.email', $admin->email)
        ->assertJsonPath('data.roles', 'acara')
        ->assertJsonMissingPath('data.is_profile_complete');
});

it('returns 401 when unauthenticated request accesses profile', function () {
    getJson('/api/profile')->assertUnauthorized();
});

it('revokes sanctum token on logout', function () {
    $user = User::factory()->create();
    $newToken = $user->createToken('USER_TOKEN');

    withToken($newToken->plainTextToken)
        ->postJson('/api/logout')
        ->assertOk()
        ->assertJsonPath('success', true);

    assertDatabaseMissing('personal_access_tokens', [
        'id' => $newToken->accessToken->id,
    ]);
});