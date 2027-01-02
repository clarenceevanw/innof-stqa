<?php

use App\Jobs\SendN8nWebhookJob;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

uses(TestCase::class);

// ######################################################################
//  T E S T   C A S E S
// ######################################################################

it('posts payload with secret header when n8n webhook url and key are configured', function () {
    config(['services.n8n.secret_key' => 'test-n8n-secret']);
    Http::fake(['https://n8n.example.test/*' => Http::response(['ok' => true], 200)]);
    $payload = n8nFixture('WEBHOOK_PAYLOAD');

    (new SendN8nWebhookJob($payload, 'https://n8n.example.test/webhook'))->handle();

    Http::assertSent(function (Request $request) use ($payload) {
        return $request->url() === 'https://n8n.example.test/webhook'
            && $request->method() === 'POST'
            && $request->hasHeader('X-Secret-Key', 'test-n8n-secret')
            && $request->data() === $payload;
    });
});

it('skips http call and logs warning when webhook url is empty', function () {
    config(['services.n8n.secret_key' => 'test-n8n-secret']);
    Http::fake();
    Log::spy();

    (new SendN8nWebhookJob(n8nFixture('WEBHOOK_PAYLOAD'), null))->handle();

    Http::assertNothingSent();
    Log::shouldHaveReceived('warning')->once();
});

it('skips http call and logs warning when n8n secret key is empty', function () {
    config(['services.n8n.secret_key' => null]);
    Http::fake();
    Log::spy();

    (new SendN8nWebhookJob(n8nFixture('WEBHOOK_PAYLOAD'), 'https://n8n.example.test/webhook'))->handle();

    Http::assertNothingSent();
    Log::shouldHaveReceived('warning')->once();
});

it('catches network exceptions without rethrowing and logs error', function () {
    config(['services.n8n.secret_key' => 'test-n8n-secret']);
    Http::fake([
        'https://n8n.example.test/*' => fn () => throw new ConnectionException('Connection timed out'),
    ]);
    Log::spy();

    (new SendN8nWebhookJob(n8nFixture('WEBHOOK_PAYLOAD'), 'https://n8n.example.test/webhook'))->handle();

    Log::shouldHaveReceived('error')->once();
});
