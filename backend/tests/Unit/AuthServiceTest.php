<?php

use App\Enum\UserType;
use App\Models\Admin;
use App\Models\Division;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

use function Pest\Laravel\assertDatabaseCount;
use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $dbName = config('database.connections.'.config('database.default').'.database');
    if (! str_ends_with((string) $dbName, '_test')) {
        throw new RuntimeException("ABORTED: Unsafe test database [{$dbName}]. Must end with _test.");
    }

    app(PermissionRegistrar::class)->forgetCachedPermissions();
});

// ######################################################################
//  T E S T   C A S E S
// ######################################################################

it('creates a new internal user with parsed nrp, batch, and incomplete profile', function () {
    mockSocialiteSuccess(oauthFixture('INTERNAL_STUDENT'));

    $result = authService()->googleLogin('valid-google-token');

    expect($result['token'])->toBeString()->not->toBeEmpty();
    expect($result['user']->email)->toBe('c14220001@john.petra.ac.id');
    expect($result['user']->nrp)->toBe('C14220001');
    expect($result['user']->batch)->toBe(2022);
    expect($result['user']->institution)->toBe('Petra Christian University');
    expect($result['user']->is_profile_complete)->toBeFalse();
    assertDatabaseHas('users', [
        'email' => 'c14220001@john.petra.ac.id',
        'type' => UserType::INTERNAL->value,
        'is_profile_complete' => false,
    ]);
});

it('creates a new external user with null student attributes and incomplete profile', function () {
    mockSocialiteSuccess(oauthFixture('EXTERNAL_USER'));

    $result = authService()->googleLogin('valid-google-token');

    expect($result['token'])->toBeString()->not->toBeEmpty();
    expect($result['user']->email)->toBe('siti.designer@gmail.com');
    expect($result['user']->nrp)->toBeNull();
    expect($result['user']->batch)->toBeNull();
    expect($result['user']->institution)->toBeNull();
    expect($result['user']->is_profile_complete)->toBeFalse();
    assertDatabaseHas('users', [
        'email' => 'siti.designer@gmail.com',
        'type' => UserType::EXTERNAL->value,
    ]);
});

it('returns existing user without creating a duplicate record', function () {
    $existing = User::factory()->create([
        'email' => oauthFixture('INTERNAL_STUDENT')['email'],
        'is_profile_complete' => true,
    ]);
    mockSocialiteSuccess(oauthFixture('INTERNAL_STUDENT'));

    $result = authService()->googleLogin('valid-google-token');

    expect($result['user']->id)->toBe($existing->id);
    expect($result['user']->is_profile_complete)->toBeTrue();
    assertDatabaseCount('users', 1);
});

it('leaves nrp and batch null for short internal email prefix', function () {
    mockSocialiteSuccess([
        'name' => 'Short Prefix',
        'email' => 'abcd@john.petra.ac.id',
    ]);

    $result = authService()->googleLogin('valid-google-token');

    expect($result['user']->nrp)->toBeNull();
    expect($result['user']->batch)->toBeNull();
    expect($result['user']->institution)->toBe('Petra Christian University');
});

it('sets nrp uppercase but leaves batch null when batch segment is non-numeric', function () {
    mockSocialiteSuccess([
        'name' => 'Lecturer Account',
        'email' => 'dosen@john.petra.ac.id',
    ]);

    $result = authService()->googleLogin('valid-google-token');

    expect($result['user']->nrp)->toBe('DOSEN');
    expect($result['user']->batch)->toBeNull();
});

it('throws validation exception when google token is invalid on user login', function () {
    mockSocialiteFailure('expired-token');

    expect(fn () => authService()->googleLogin('expired-token'))
        ->toThrow(ValidationException::class, 'Token Google tidak valid atau kadaluwarsa.');
});

it('logs in registered it admin and maps division role to super_admin', function () {
    $division = Division::factory()->create(['name' => 'IT', 'slug' => 'it']);
    $admin = Admin::factory()->create([
        'email' => oauthFixture('VALID_ADMIN')['email'],
        'division_id' => $division->id,
    ]);
    mockSocialiteSuccess(oauthFixture('VALID_ADMIN'));

    $result = authService()->loginAdmin('valid-google-token');

    expect($result['token'])->toBeString()->not->toBeEmpty();
    expect($result['admin']->id)->toBe($admin->id);
    expect($result['admin']->getRoleNames()->first())->toBe('super_admin');
});

it('throws validation exception when google token is invalid on admin login', function () {
    mockSocialiteFailure('expired-admin-token');

    expect(fn () => authService()->loginAdmin('expired-admin-token'))
        ->toThrow(ValidationException::class, 'Token Google tidak valid atau kadaluwarsa.');
});

it('rejects admin login when email is not from petra domain', function () {
    mockSocialiteSuccess(oauthFixture('NON_PETRA_ADMIN'));

    expect(fn () => authService()->loginAdmin('valid-google-token'))
        ->toThrow(ValidationException::class, 'Login gagal. Harap gunakan email @john.petra.ac.id.');
});

it('rejects admin login when petra email is not registered as admin', function () {
    mockSocialiteSuccess(oauthFixture('UNKNOWN_ADMIN'));

    expect(fn () => authService()->loginAdmin('valid-google-token'))
        ->toThrow(ValidationException::class, 'tidak terdaftar sebagai Admin.');
});

it('returns structured profile without is_profile_complete for admin', function () {
    $division = Division::factory()->create(['name' => 'Acara', 'slug' => 'acara']);
    $admin = Admin::factory()->create(['division_id' => $division->id]);
    $admin->syncRoleByDivision();

    $profile = authService()->profile($admin);

    expect($profile)->toBeArray()
        ->toHaveKeys(['name', 'email', 'division', 'roles', 'permissions'])
        ->not->toHaveKey('is_profile_complete');
    expect($profile['roles'])->toBe('acara');
});

it('returns user model with loaded registration relations for user profile', function () {
    $user = User::factory()->create(['is_profile_complete' => true]);

    $profile = authService()->profile($user);

    expect($profile)->toBeInstanceOf(User::class);
    expect($profile->relationLoaded('eventRegistrations'))->toBeTrue();
    expect($profile->relationLoaded('competitionRegistrations'))->toBeTrue();
    expect($profile->is_profile_complete)->toBeTrue();
});

it('returns null profile for unsupported user type', function () {
    expect(authService()->profile(new stdClass))->toBeNull();
});

it('deletes current access token on logout', function () {
    $user = User::factory()->create();
    $newToken = $user->createToken('USER_TOKEN');
    $user->withAccessToken($newToken->accessToken);

    $result = authService()->logout($user);

    expect($result)->toBeTrue();
    assertDatabaseMissing('personal_access_tokens', [
        'id' => $newToken->accessToken->id,
    ]);
});

it('issues impersonate token for existing user', function () {
    $user = User::factory()->create();

    $result = authService()->impersonate($user->id);

    expect($result['token'])->toBeString()->not->toBeEmpty();
    expect($result['user']->id)->toBe($user->id);
});

it('throws model not found when impersonating an unknown user id', function () {
    expect(fn () => authService()->impersonate((string) Str::uuid()))
        ->toThrow(ModelNotFoundException::class);
});
