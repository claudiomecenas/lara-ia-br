<?php

use App\Broadcasting\AtendimentoChannel;
use App\Models\User;
use App\Support\TenantChannel;
use Illuminate\Support\Facades\Broadcast;

test('the atendimento channel of the company is registered and admits its panel users', function () {
    $user = User::factory()->create();

    expect(Broadcast::driver()->getChannels()->has('atendimento.{tenant}'))->toBeTrue()
        ->and(Broadcast::driver()->getChannels()->has('atendimento'))->toBeFalse()
        ->and(TenantChannel::name())->toBe('atendimento.principal')
        ->and(app(AtendimentoChannel::class)->join($user, 'principal'))->toBeTrue();
});

test('the channel of another company, or no company started, admits nobody', function () {
    $user = User::factory()->create();

    expect(app(AtendimentoChannel::class)->join($user, 'outra'))->toBeFalse()
        ->and(app(AtendimentoChannel::class)->join($user, ''))->toBeFalse();

    tenancy()->end();

    expect(app(AtendimentoChannel::class)->join($user, 'principal'))->toBeFalse();
});

it('gives up quickly when Reverb hangs, so the n8n API is never held for long', function () {
    $options = config('broadcasting.connections.reverb.client_options');

    expect($options['timeout'] ?? null)->toBe(3)
        ->and($options['connect_timeout'] ?? null)->toBe(1);
});
