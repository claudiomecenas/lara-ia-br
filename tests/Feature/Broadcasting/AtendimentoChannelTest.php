<?php

use App\Broadcasting\AtendimentoChannel;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

test('the atendimento channel is registered and admits panel users', function () {
    $user = User::factory()->create();

    expect(Broadcast::driver()->getChannels()->has('atendimento'))->toBeTrue()
        ->and(app(AtendimentoChannel::class)->join($user))->toBeTrue();
});

it('gives up quickly when Reverb hangs, so the n8n API is never held for long', function () {
    $options = config('broadcasting.connections.reverb.client_options');

    expect($options['timeout'] ?? null)->toBe(3)
        ->and($options['connect_timeout'] ?? null)->toBe(1);
});
