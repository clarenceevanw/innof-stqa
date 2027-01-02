<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)
    ->use(Illuminate\Foundation\Testing\RefreshDatabase::class)
    ->beforeEach(function () {
        $dbName = config('database.connections.' . config('database.default') . '.database');
        if (! str_ends_with((string) $dbName, '_test')) {
            throw new RuntimeException("ABORTED: Unsafe test database [{$dbName}]. Must end with _test.");
        }
    })
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/
use Laravel\Socialite\Contracts\Provider as SocialiteProvider;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use App\Services\AuthService;
use App\Services\AttendanceService;
use Laravel\Socialite\Facades\Socialite;

function oauthFixture(string $key): array
{
    static $fixtures = null;

    if ($fixtures === null) {
        $fixtures = json_decode(
            file_get_contents(base_path('tests/Fixtures/google_oauth_users.json')),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    return $fixtures[$key];
}

function n8nFixture(string $key): array
{
    static $fixtures = null;

    if ($fixtures === null) {
        $fixtures = json_decode(
            file_get_contents(base_path('tests/Fixtures/n8n_webhook_payloads.json')),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

    return $fixtures[$key];
}

function authService(): AuthService
{
    return app(AuthService::class);
}

function attendanceService(): AttendanceService
{
    return app(AttendanceService::class);
}

function mockSocialiteSuccess(array $payload, string $expectedToken = 'valid-google-token'): void
{
    $socialiteUser = Mockery::mock(SocialiteUser::class);
    $socialiteUser->shouldReceive('getEmail')->andReturn($payload['email']);
    $socialiteUser->shouldReceive('getName')->andReturn($payload['name']);

    $provider = Mockery::mock(SocialiteProvider::class);
    $provider->shouldReceive('stateless')->once()->andReturnSelf();
    $provider->shouldReceive('userFromToken')->with($expectedToken)->once()->andReturn($socialiteUser);

    Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);
}

function mockSocialiteFailure(string $expectedToken = 'expired-token'): void
{
    $provider = Mockery::mock(SocialiteProvider::class);
    $provider->shouldReceive('stateless')->once()->andReturnSelf();
    $provider->shouldReceive('userFromToken')
        ->with($expectedToken)
        ->once()
        ->andThrow(new RuntimeException('Invalid Google token'));

    Socialite::shouldReceive('driver')->with('google')->once()->andReturn($provider);
}