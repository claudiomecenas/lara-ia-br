<?php

use App\Mail\AiReplyFailedMail;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\Tenant;
use App\Support\TenantUrl;
use Carbon\CarbonImmutable;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\Support\TestTenants;

/*
 | The schedule runs outside of any HTTP request, so there is no host to follow: the "abrir no Chat" link of the
 | e-mail and of the log of ai:watch-replies must still leave on the host of the company the round is in.
 */

/**
 * Leaves in the given company one lead the AI kept waiting for 12 minutes and returns the conversation id.
 */
function waitingLeadIn(Tenant $tenant, string $name): int
{
    return inTenant($tenant, fn (): int => Conversation::factory()
        ->for(Stage::factory()->handledByAi()->create())
        ->for(Contact::factory()->create(['name' => $name]))
        ->awaitingReplySince(CarbonImmutable::now()->subMinutes(12))
        ->create()
        ->id);
}

/**
 * Runs one round of the scheduled ai:watch-replies and returns the link each company got.
 *
 * @return array{mail: array<string, string>, html: array<string, string>, log: list<string>}
 */
function watchRepliesRound(): array
{
    Mail::fake();

    $logged = [];

    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        if ($event->message === 'IA: leads sem resposta') {
            $logged = [...$logged, ...$event->context['conversations']];
        }
    });

    expect(Artisan::call('tenants:each ai:watch-replies'))->toBe(0);

    $mail = $html = [];

    foreach (Mail::queued(AiReplyFailedMail::class) as $queued) {
        expect($queued->items)->toHaveCount(1);

        $mail[$queued->items[0]['name']] = $queued->items[0]['url'];
        $html[$queued->items[0]['name']] = $queued->render();
    }

    return ['mail' => $mail, 'html' => $html, 'log' => $logged];
}

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-11-23 12:00:00');

    foreach ([$this->a, $this->b] as $company) {
        inTenant($company, fn () => useAiConfiguration(['replyAlertMinutes' => 5, 'replyAlertEmails' => 'dono@example.com']));
    }

    // The company of `tests/Feature` also lives in the central database: here only `a` and `b` are ready.
    Tenant::query()->whereKey(TestTenants::PRINCIPAL)->update(['ready_at' => null]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

test('in one round of ai:watch-replies the link of each company starts with the base of that company', function () {
    config(['app.url' => 'https://plataforma.example.com']);

    $inA = waitingLeadIn($this->a, 'Lead de A');
    $inB = waitingLeadIn($this->b, 'Lead de B');

    $round = watchRepliesRound();

    $baseOfA = 'https://a.'.config('tenancy.product_domain');
    $baseOfB = 'https://b.'.config('tenancy.product_domain');

    expect(TenantUrl::base($this->a))->toBe($baseOfA)
        ->and(TenantUrl::base($this->b))->toBe($baseOfB)
        ->and(array_keys($round['mail']))->toBe(['Lead de A', 'Lead de B'])
        ->and($round['mail']['Lead de A'])->toStartWith($baseOfA.'/admin/')->toContain("conversa={$inA}")
        ->and($round['mail']['Lead de B'])->toStartWith($baseOfB.'/admin/')->toContain("conversa={$inB}")
        ->and($round['html']['Lead de A'])->toContain('href="'.e($round['mail']['Lead de A']).'"')->not->toContain($baseOfB)
        ->and($round['html']['Lead de B'])->toContain('href="'.e($round['mail']['Lead de B']).'"')->not->toContain($baseOfA)
        ->and($round['log'])->toBe([$round['mail']['Lead de A'], $round['mail']['Lead de B']]);

    foreach ([...$round['mail'], ...$round['html'], ...$round['log']] as $text) {
        expect($text)->not->toContain(TenantUrl::central().'/')
            ->not->toContain('plataforma.example.com');
    }

    // After the round no company is left started and the generator is off the host of the last one.
    expect(tenant())->toBeNull()
        ->and(url('/'))->not->toStartWith($baseOfA)->not->toStartWith($baseOfB);
});

test('the links carry the scheme and the port of APP_URL', function () {
    config(['app.url' => 'http://localhost:8000']);

    waitingLeadIn($this->a, 'Lead de A');
    waitingLeadIn($this->b, 'Lead de B');

    $round = watchRepliesRound();

    $baseOfA = 'http://a.'.config('tenancy.product_domain').':8000';
    $baseOfB = 'http://b.'.config('tenancy.product_domain').':8000';

    expect($round['mail']['Lead de A'])->toStartWith($baseOfA.'/admin/')
        ->and($round['mail']['Lead de B'])->toStartWith($baseOfB.'/admin/')
        ->and($round['html']['Lead de A'])->toContain('href="'.$baseOfA.'/admin/')
        ->and($round['html']['Lead de B'])->toContain('href="'.$baseOfB.'/admin/')
        ->and($round['log'])->toHaveCount(2)
        ->and($round['log'][0])->toStartWith($baseOfA.'/')
        ->and($round['log'][1])->toStartWith($baseOfB.'/');

    foreach ([...$round['mail'], ...$round['log']] as $url) {
        expect($url)->not->toStartWith('https://')
            ->not->toStartWith('http://localhost')
            ->not->toStartWith(TenantUrl::central().'/');
    }
});
