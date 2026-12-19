<?php

use App\Enums\MessageKind;
use App\Jobs\DeliverWhatsappMessage;
use App\Services\Whatsapp\GraphWhatsappCloudApi;
use App\Services\Whatsapp\UnconfiguredWhatsappCloudApi;
use App\Services\Whatsapp\WhatsappSendFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->api = new GraphWhatsappCloudApi('token-de-teste', 'v23.0');
});

it('sends a text message and returns the id Meta gave it', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.enviada1']]])]);

    $wamid = $this->api->sendText('100000000000001', '+55 11 9999-0001', "Olá!\nTudo bem?");

    expect($wamid)->toBe('wamid.enviada1')
        ->and($this->api->isConfigured())->toBeTrue();

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://graph.facebook.com/v23.0/100000000000001/messages'
        && $request->method() === 'POST'
        && $request->hasHeader('Authorization', 'Bearer token-de-teste')
        && $request->data() === [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => '551199990001',
            'type' => 'text',
            'text' => ['preview_url' => true, 'body' => "Olá!\nTudo bem?"],
        ]);
});

it('sends a template with its body parameters', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.modelo1']]])]);

    $wamid = $this->api->sendTemplate('100000000000001', '5511999990001', 'retomada_atendimento', 'pt_BR', ['Marina']);

    expect($wamid)->toBe('wamid.modelo1');

    Http::assertSent(fn (Request $request): bool => $request->data() === [
        'messaging_product' => 'whatsapp',
        'recipient_type' => 'individual',
        'to' => '5511999990001',
        'type' => 'template',
        'template' => [
            'name' => 'retomada_atendimento',
            'language' => ['code' => 'pt_BR'],
            'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => 'Marina']]]],
        ],
    ]);
});

it('sends a template without parameters with no components', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.modelo2']]])]);

    $this->api->sendTemplate('100000000000001', '5511999990001', 'retomada_simples', 'pt_BR');

    Http::assertSent(fn (Request $request): bool => $request->data()['template'] === [
        'name' => 'retomada_simples',
        'language' => ['code' => 'pt_BR'],
    ]);
});

it('reports a transient failure for errors worth retrying', function (int $status) {
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Temporário', 'code' => 2]], $status)]);

    try {
        $this->api->sendText('100000000000001', '5511999990001', 'Oi');
        $this->fail('Era para lançar');
    } catch (WhatsappSendFailed $e) {
        expect($e->transient)->toBeTrue();
    }
})->with([500, 502, 503, 408, 429]);

it('retries only when the request provably never reached Meta', function (string $error) {
    Http::fake(['graph.facebook.com/*' => fn () => throw new ConnectionException($error)]);

    try {
        $this->api->sendText('100000000000001', '5511999990001', 'Oi');
        $this->fail('Era para lançar');
    } catch (WhatsappSendFailed $e) {
        expect($e->transient)->toBeTrue()->and($e->unconfirmed)->toBeFalse();
    }
})->with([
    'cURL error 6: Could not resolve host: graph.facebook.com',
    'cURL error 7: Failed to connect to graph.facebook.com port 443',
    'cURL error 28: Connection timed out after 5001 milliseconds',
]);

it('never retries when Meta may have accepted the message without confirming', function (string $error) {
    Http::fake(['graph.facebook.com/*' => fn () => throw new ConnectionException($error)]);

    try {
        $this->api->sendText('100000000000001', '5511999990001', 'Oi');
        $this->fail('Era para lançar');
    } catch (WhatsappSendFailed $e) {
        expect($e->transient)->toBeFalse()->and($e->unconfirmed)->toBeTrue();
    }
})->with([
    'cURL error 28: Operation timed out after 15001 milliseconds with 0 bytes received',
    'cURL error 56: Recv failure: Connection reset by peer',
    'cURL error 52: Empty reply from server',
]);

it('reports a refusal with the code and the message of Meta', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Re-engagement message', 'code' => 131047]], 400)]);

    try {
        $this->api->sendText('100000000000001', '5511999990001', 'Oi');
        $this->fail('Era para lançar');
    } catch (WhatsappSendFailed $e) {
        expect($e->transient)->toBeFalse()
            ->and($e->metaCode)->toBe(131047)
            ->and($e->getMessage())->toBe('Re-engagement message');
    }
});

it('treats an accepted answer without the message id as unconfirmed, never retried', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messaging_product' => 'whatsapp'])]);

    try {
        $this->api->sendText('100000000000001', '5511999990001', 'Oi');
        $this->fail('Era para lançar');
    } catch (WhatsappSendFailed $e) {
        expect($e->transient)->toBeFalse()->and($e->unconfirmed)->toBeTrue();
    }
});

it('never sends while WhatsApp is not configured', function () {
    $api = new UnconfiguredWhatsappCloudApi;

    expect($api->isConfigured())->toBeFalse()
        ->and(fn () => $api->sendText('1', '5511999990001', 'Oi'))->toThrow(WhatsappSendFailed::class, 'WhatsApp não configurado')
        ->and(fn () => $api->sendTemplate('1', '5511999990001', 'modelo', 'pt_BR'))->toThrow(WhatsappSendFailed::class, 'WhatsApp não configurado');

    Http::assertNothingSent();
});

it('uploads media to the number and returns the Meta id', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['id' => 'm1'])]);

    $id = $this->api->uploadMedia('100000000000001', 'bytes-da-foto', 'image/jpeg', 'foto.jpg');

    expect($id)->toBe('m1');

    Http::assertSent(function (Request $request): bool {
        $parts = collect($request->data())->keyBy('name');

        return $request->url() === 'https://graph.facebook.com/v23.0/100000000000001/media'
            && $request->method() === 'POST'
            && $request->isMultipart()
            && $request->hasHeader('Authorization', 'Bearer token-de-teste')
            && $parts['messaging_product']['contents'] === 'whatsapp'
            && $parts['type']['contents'] === 'image/jpeg'
            && $parts['file']['contents'] === 'bytes-da-foto'
            && $parts['file']['filename'] === 'foto.jpg';
    });
});

it('sends a voice note with voice true', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.voz1']]])]);

    $wamid = $this->api->sendMedia('100000000000001', '+55 11 9999-0001', MessageKind::Audio, 'm1', 'ignorada', null);

    expect($wamid)->toBe('wamid.voz1');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://graph.facebook.com/v23.0/100000000000001/messages'
        && $request->data() === [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => '551199990001',
            'type' => 'audio',
            'audio' => ['id' => 'm1', 'voice' => true],
        ]);
});

it('sends a document with filename and caption', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.doc1']]])]);

    $this->api->sendMedia('100000000000001', '5511999990001', MessageKind::Document, 'm2', 'Segue o voucher', 'voucher.pdf');

    Http::assertSent(fn (Request $request): bool => $request->data()['type'] === 'document'
        && $request->data()['document'] === ['id' => 'm2', 'filename' => 'voucher.pdf', 'caption' => 'Segue o voucher']);
});

it('sends an image without caption key when caption is null', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.img1']]])]);

    $this->api->sendMedia('100000000000001', '5511999990001', MessageKind::Image, 'm3', null, null);

    Http::assertSent(fn (Request $request): bool => $request->data()['type'] === 'image'
        && $request->data()['image'] === ['id' => 'm3']);
});

it('rejects a kind that cannot be sent as media', function () {
    expect(fn () => $this->api->sendMedia('1', '5511999990001', MessageKind::Text, 'm', null, null))
        ->toThrow(InvalidArgumentException::class);

    Http::assertNothingSent();
});

it('treats a refused upload as a permanent failure with the Meta code', function () {
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Tipo de arquivo não suportado', 'code' => 131053]], 400)]);

    try {
        $this->api->uploadMedia('100000000000001', 'x', 'image/jpeg', 'foto.jpg');
        $this->fail('Era para lançar');
    } catch (WhatsappSendFailed $e) {
        expect($e->transient)->toBeFalse()->and($e->metaCode)->toBe(131053);
    }
});

it('treats any connection failure on upload as transient', function () {
    Http::fake(['graph.facebook.com/*' => fn () => throw new ConnectionException('cURL error 28: Operation timed out')]);

    try {
        $this->api->uploadMedia('100000000000001', 'x', 'image/jpeg', 'foto.jpg');
        $this->fail('Era para lançar');
    } catch (WhatsappSendFailed $e) {
        expect($e->transient)->toBeTrue()->and($e->unconfirmed)->toBeFalse();
    }
});

it('never uploads or sends media while WhatsApp is not configured', function () {
    $api = new UnconfiguredWhatsappCloudApi;

    expect(fn () => $api->uploadMedia('1', 'x', 'image/jpeg', 'a.jpg'))->toThrow(WhatsappSendFailed::class, 'WhatsApp não configurado')
        ->and(fn () => $api->sendMedia('1', '5511999990001', MessageKind::Image, 'm', null, null))->toThrow(WhatsappSendFailed::class, 'WhatsApp não configurado');

    Http::assertNothingSent();
});

it('gives up on an upload after 30 seconds, inside the time the queue gives the job', function () {
    $timeouts = [];
    Http::fake(function (Request $request, array $options) use (&$timeouts) {
        $timeouts = [$options['connect_timeout'] ?? null, $options['timeout'] ?? null];

        return Http::response(['id' => 'm1']);
    });

    $this->api->uploadMedia('100000000000001', 'x', 'image/jpeg', 'foto.jpg');

    expect($timeouts)->toBe([5, 30])
        ->and((new DeliverWhatsappMessage(1))->timeout)->toBe(90);
});

it('quotes a message in text and media with context.message_id', function (MessageKind $kind) {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.resp']]])]);

    $this->api->sendText('100000000000001', '5511999990001', 'Oi', 'wamid.citada');
    $this->api->sendMedia('100000000000001', '5511999990001', $kind, 'media.1', null, 'a.pdf', 'wamid.citada');

    $sent = [];
    Http::assertSent(function (Request $request) use (&$sent): bool {
        $sent[] = $request->data();

        return true;
    });

    expect($sent)->toHaveCount(2)
        ->and($sent[0]['context'])->toBe(['message_id' => 'wamid.citada'])
        ->and($sent[1]['context'])->toBe(['message_id' => 'wamid.citada']);
})->with([MessageKind::Image, MessageKind::Document, MessageKind::Audio]);

it('leaves context out when there is nothing to quote', function (?string $reply) {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.resp']]])]);

    $this->api->sendText('100000000000001', '5511999990001', 'Oi', $reply);
    $this->api->sendMedia('100000000000001', '5511999990001', MessageKind::Image, 'media.1', null, null, $reply);
    $this->api->sendTemplate('100000000000001', '5511999990001', 'retomada', 'pt_BR', ['Ana']);

    Http::assertSentCount(3);
    Http::assertNotSent(fn (Request $request): bool => array_key_exists('context', $request->data()));
})->with([null, '']);
