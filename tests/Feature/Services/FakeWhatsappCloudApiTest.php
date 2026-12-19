<?php

use App\Enums\MessageKind;
use App\Services\Whatsapp\WhatsappSendFailed;
use Tests\Support\FakeWhatsappCloudApi;

it('records the quoted wamid of each send', function () {
    $fake = FakeWhatsappCloudApi::sending();

    $fake->sendText('1', '+5511999990001', 'Oi', 'wamid.a');
    $fake->sendText('1', '+5511999990001', 'Oi');
    $fake->sendMedia('1', '+5511999990001', MessageKind::Image, 'm1', null, null, 'wamid.b');

    expect(array_column($fake->sent, 'reply_to'))->toBe(['wamid.a', null, 'wamid.b']);
});

it('fails only the next send with failingSendOnce', function () {
    $fake = FakeWhatsappCloudApi::sending()->failingSendOnce(transient: true, message: 'fora do ar');

    expect(fn () => $fake->sendText('1', '+5511999990001', 'Oi'))->toThrow(WhatsappSendFailed::class, 'fora do ar');

    $wamid = $fake->sendText('1', '+5511999990001', 'Oi');

    expect($wamid)->toBe('wamid.fake.1')
        ->and($fake->attempts)->toBe(2)
        ->and($fake->sent)->toHaveCount(1);
});

it('fails the next sends in the order failingSendOnce was called', function () {
    $fake = FakeWhatsappCloudApi::sending()
        ->failingSendOnce(transient: false, code: 131009, message: 'primeira')
        ->failingSendOnce(transient: true, message: 'segunda');

    expect(fn () => $fake->sendText('1', '+5511999990001', 'Oi'))->toThrow(WhatsappSendFailed::class, 'primeira');
    expect(fn () => $fake->sendText('1', '+5511999990001', 'Oi'))->toThrow(WhatsappSendFailed::class, 'segunda');

    expect($fake->sendText('1', '+5511999990001', 'Oi'))->toBe('wamid.fake.1')
        ->and($fake->attempts)->toBe(3);
});
