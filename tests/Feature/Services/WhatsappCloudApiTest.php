<?php

use App\Services\Whatsapp\GraphWhatsappCloudApi;
use App\Services\Whatsapp\TenantWhatsappCloudApi;
use App\Services\Whatsapp\WhatsappCloudApi;
use App\Services\Whatsapp\WhatsappMediaUnavailable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['services.whatsapp.graph_version' => 'v23.0']);
    $this->api = new GraphWhatsappCloudApi('meta-token', 'v23.0');
});

it('binds the client of the company: unconfigured without a token and the graph one with a token', function () {
    Http::fake(['graph.facebook.com/v23.0/media-1' => Http::response(['error' => ['message' => 'Media expired']], 404)]);
    $client = app(WhatsappCloudApi::class);
    expect($client)->toBeInstanceOf(TenantWhatsappCloudApi::class)
        ->and($client->isConfigured())->toBeFalse();

    try {
        $client->downloadMedia('media-1');
        $this->fail('Deveria lançar');
    } catch (WhatsappMediaUnavailable $e) {
        expect($e->permanent)->toBeTrue();
    }

    Http::assertNothingSent();

    useWhatsappToken('meta-token');

    expect(app(WhatsappCloudApi::class))->toBeInstanceOf(TenantWhatsappCloudApi::class)
        ->and($client->isConfigured())->toBeTrue()
        ->and(fn () => $client->downloadMedia('media-1'))->toThrow(WhatsappMediaUnavailable::class, 'Media expired');

    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer meta-token'));
});

it('downloads media in two calls with the bearer token', function () {
    Http::fake([
        'graph.facebook.com/v23.0/media-1' => Http::response(['url' => 'https://lookaside.test/file-1', 'mime_type' => 'audio/ogg; codecs=opus', 'file_size' => 5, 'id' => 'media-1']),
        'lookaside.test/file-1' => Http::response('OGG12', 200, ['Content-Type' => 'audio/ogg']),
    ]);

    $media = $this->api->downloadMedia('media-1');

    expect($media)->toBe(['bytes' => 'OGG12', 'mime' => 'audio/ogg']);
    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer meta-token'));
});

it('refuses permanently when the metadata says the file is too big', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['url' => 'https://lookaside.test/file-1', 'mime_type' => 'application/pdf', 'file_size' => 11 * 1024 * 1024])]);

    try {
        $this->api->downloadMedia('media-1', 10 * 1024 * 1024);
        $this->fail('Deveria lançar');
    } catch (WhatsappMediaUnavailable $e) {
        expect($e->permanent)->toBeTrue()->and($e->getMessage())->toBe(WhatsappMediaUnavailable::TOO_BIG);
    }

    Http::assertSentCount(1);
});

it('refuses permanently when the downloaded body is bigger than allowed', function () {
    Http::fake([
        'graph.facebook.com/*' => Http::response(['url' => 'https://lookaside.test/file-1', 'mime_type' => 'application/pdf', 'file_size' => 1]),
        'lookaside.test/*' => Http::response(str_repeat('x', 11)),
    ]);

    expect(fn () => $this->api->downloadMedia('media-1', 10))->toThrow(WhatsappMediaUnavailable::class, WhatsappMediaUnavailable::TOO_BIG);
});

it('treats 4xx as permanent and 5xx as temporary', function () {
    Http::fake(['graph.facebook.com/v23.0/gone' => Http::response(['error' => ['message' => 'Media expired']], 404)]);
    try {
        $this->api->downloadMedia('gone');
        $this->fail('Deveria lançar');
    } catch (WhatsappMediaUnavailable $e) {
        expect($e->permanent)->toBeTrue()->and($e->getMessage())->toBe('Media expired');
    }

    Http::fake(['graph.facebook.com/v23.0/flaky' => Http::response('', 503)]);
    try {
        $this->api->downloadMedia('flaky');
        $this->fail('Deveria lançar');
    } catch (WhatsappMediaUnavailable $e) {
        expect($e->permanent)->toBeFalse()->and($e->getMessage())->toBe('HTTP 503');
    }
});

it('treats connection failures as temporary', function () {
    Http::fake(fn () => throw new ConnectionException('Tempo esgotado'));

    try {
        $this->api->downloadMedia('media-1');
        $this->fail('Deveria lançar');
    } catch (WhatsappMediaUnavailable $e) {
        expect($e->permanent)->toBeFalse();
    }
});

it('refuses a metadata response without url', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['id' => 'media-1'])]);

    expect(fn () => $this->api->downloadMedia('media-1'))->toThrow(WhatsappMediaUnavailable::class, 'Resposta da Meta sem o endereço da mídia');
});

it('downloads the binary without asking for json', function () {
    Http::fake([
        'graph.facebook.com/v23.0/media-1' => Http::response(['url' => 'https://lookaside.test/file-1', 'mime_type' => 'audio/ogg', 'file_size' => 5]),
        'lookaside.test/file-1' => Http::response('OGG12', 200, ['Content-Type' => 'audio/ogg']),
    ]);

    $this->api->downloadMedia('media-1');

    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://graph.facebook.com/') && $request->hasHeader('Accept', 'application/json'));
    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://lookaside.test/file-1'
        && $request->hasHeader('Authorization', 'Bearer meta-token')
        && ! $request->hasHeader('Accept', 'application/json'));
});

it('treats 429 as temporary', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Rate limit']], 429)]);

    try {
        $this->api->downloadMedia('media-1');
        $this->fail('Deveria ter lançado WhatsappMediaUnavailable');
    } catch (WhatsappMediaUnavailable $e) {
        expect($e->permanent)->toBeFalse();
    }
});
