<?php

use App\Actions\Atendimento\CloseConversationByAi;
use App\Actions\Atendimento\FinishSimulation;
use App\Actions\Atendimento\RecordConversationEvent;
use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Support\TestTenants;

/*
 | The schedule runs outside of any company: "tenants:each" enters each ready company and runs the command
 | there. Every test starts with no company started, as the scheduler does.
 */

/**
 * Leaves in the given company one conversation "ai:close-silent" must close (the AI spoke last, 25 hours
 * ago) and returns its id.
 */
function silentConversationIn(Tenant $tenant, string $contactName): int
{
    return inTenant($tenant, function () use ($contactName): int {
        if (! ClosingReason::query()->where('name', 'Sem resposta')->exists()) {
            ClosingReason::factory()->create(['name' => 'Sem resposta']);
        }

        $conversation = Conversation::factory()
            ->for(Contact::factory()->create(['name' => $contactName]))
            ->for(Stage::factory()->handledByAi()->create())
            ->create(['last_message_at' => now()->subHours(25), 'last_message_preview' => 'Qual a data da viagem?']);

        Message::factory()->for($conversation)->ai()->create(['created_at' => now()->subHours(25)]);

        return $conversation->id;
    });
}

/**
 * The names of the contacts whose conversation is closed in the given company.
 *
 * @return list<string>
 */
function closedContactsIn(Tenant $tenant): array
{
    return inTenant($tenant, fn (): array => Conversation::query()
        ->whereNotNull('closed_at')
        ->with('contact')
        ->get()
        ->map(fn (Conversation $conversation): string => $conversation->contact->name)
        ->sort()
        ->values()
        ->all());
}

function conversationsIn(Tenant $tenant): int
{
    return inTenant($tenant, fn (): int => Conversation::query()->count());
}

/**
 * Records the error lines written to the log from here on.
 *
 * @return ArrayObject<int, MessageLogged>
 */
function recordErrorLogs(): ArrayObject
{
    /** @var ArrayObject<int, MessageLogged> $errors */
    $errors = new ArrayObject;

    Event::listen(MessageLogged::class, function (MessageLogged $event) use ($errors): void {
        if ($event->level === 'error') {
            $errors->append($event);
        }
    });

    return $errors;
}

/**
 * Makes the closing Action throw inside the given company only; in the others it works as it always does.
 */
function breakClosingIn(Tenant $tenant): void
{
    app()->bind(CloseConversationByAi::class, fn ($app) => new class($app->make(RecordConversationEvent::class), $app->make(FinishSimulation::class), $tenant->id) extends CloseConversationByAi
    {
        public function __construct(RecordConversationEvent $recordEvent, FinishSimulation $finishSimulation, private string $brokenTenant)
        {
            parent::__construct($recordEvent, $finishSimulation);
        }

        public function handle(Conversation $conversation, string $reasonKey, string $summary, string $aiName, bool $needsReview = true): void
        {
            if (tenant()?->getTenantKey() === $this->brokenTenant) {
                throw new RuntimeException("Falha provocada\nno teste");
            }

            parent::handle($conversation, $reasonKey, $summary, $aiName, $needsReview);
        }
    });
}

/**
 * Leaves in the given company one open conversation where the client wrote an e-mail address.
 */
function conversationWithEmailIn(Tenant $tenant, string $email): void
{
    inTenant($tenant, function () use ($email): void {
        $conversation = Conversation::factory()
            ->for(Contact::factory()->create(['email' => null]))
            ->for(Stage::factory()->create())
            ->create();

        Message::factory()->for($conversation)->create(['body' => "Pode mandar para {$email}"]);
    });
}

/**
 * One tick of the scheduled harvest at the given UTC instant.
 *
 * @return array<string, string> what the harvest printed in each company it ran in, by subdomain
 */
function harvestTickAt(CarbonImmutable $instant): array
{
    CarbonImmutable::setTestNow($instant);

    Artisan::call('tenants:each "contacts:harvest-emails --open" --local-time=03:00');

    $ran = [];

    foreach (preg_split('/^Empresa (?=[a-z0-9-]+:$)/m', Artisan::output()) ?: [] as $index => $part) {
        if ($index > 0) {
            $ran[Str::before($part, ':')] = Str::before(Str::after($part, ":\n"), 'Empresas atendidas:');
        }
    }

    return $ran;
}

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-10-19 15:00:00');

    // The company of `tests/Feature` also lives in the central database: here only `a` and `b` are ready.
    Tenant::query()->whereKey(TestTenants::PRINCIPAL)->update(['ready_at' => null]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

test('one round of ai:close-silent closes the conversation of each company inside that company', function () {
    silentConversationIn($this->a, 'Lead de A');
    silentConversationIn($this->b, 'Lead de B');

    $exitCode = Artisan::call('tenants:each', ['comando' => 'ai:close-silent']);

    expect($exitCode)->toBe(0)
        ->and(closedContactsIn($this->a))->toBe(['Lead de A'])
        ->and(closedContactsIn($this->b))->toBe(['Lead de B'])
        ->and(conversationsIn($this->a))->toBe(1)
        ->and(conversationsIn($this->b))->toBe(1)
        ->and(Artisan::output())->toContain('Empresa a:', 'Empresa b:', 'Empresas atendidas: 2. Empresas com falha: 0.')
        ->and(tenant())->toBeNull();
});

test('a conversation that only exists in one company is not touched by the run of the other', function () {
    silentConversationIn($this->a, 'Só de A');
    inTenant($this->b, fn () => ClosingReason::factory()->create(['name' => 'Sem resposta']));

    Artisan::call('tenants:each', ['comando' => 'ai:close-silent']);

    $output = Artisan::output();
    $ofA = Str::between($output, 'Empresa a:', 'Empresa b:');
    $ofB = Str::after($output, 'Empresa b:');

    expect($ofA)->toContain('Fechadas: 1')
        ->and($ofB)->toContain('Fechadas: 0')
        ->and(closedContactsIn($this->a))->toBe(['Só de A'])
        ->and(conversationsIn($this->b))->toBe(0)
        ->and(closedContactsIn($this->b))->toBe([]);
});

test('an exception in one company leaves one error line with its subdomain and the other company still runs', function () {
    silentConversationIn($this->a, 'Lead de A');
    silentConversationIn($this->b, 'Lead de B');
    breakClosingIn($this->a);
    $errors = recordErrorLogs();

    $exitCode = Artisan::call('tenants:each', ['comando' => 'ai:close-silent']);

    expect($exitCode)->toBe(1)
        ->and(closedContactsIn($this->a))->toBe([])
        ->and(closedContactsIn($this->b))->toBe(['Lead de B'])
        ->and($errors)->toHaveCount(1)
        ->and($errors[0]->message)->toContain('empresa [a]', 'ai:close-silent', 'Falha provocada no teste')
        ->and($errors[0]->message)->not->toContain("\n")
        ->and($errors[0]->context)->toBe(['empresa' => 'a', 'comando' => 'ai:close-silent'])
        ->and(Artisan::output())->toContain('Falhou na empresa a', 'Empresas atendidas: 1. Empresas com falha: 1.')
        ->and(tenant())->toBeNull();
});

test('a command that ends with a failure code in one company is logged the same way and the other still runs', function () {
    silentConversationIn($this->a, 'Lead de A');
    silentConversationIn($this->b, 'Lead de B');
    inTenant($this->a, fn () => ClosingReason::query()->where('name', 'Sem resposta')->get()->each->update(['is_active' => false]));
    $errors = recordErrorLogs();

    $exitCode = Artisan::call('tenants:each', ['comando' => 'ai:close-silent']);

    $ofA = collect($errors)->filter(fn (MessageLogged $event): bool => ($event->context['empresa'] ?? null) === 'a');

    expect($exitCode)->toBe(1)
        ->and(closedContactsIn($this->a))->toBe([])
        ->and(closedContactsIn($this->b))->toBe(['Lead de B'])
        ->and($ofA)->toHaveCount(1)
        ->and($ofA->first()->message)->toContain('empresa [a]', 'código de saída 1')
        ->and(collect($errors)->filter(fn (MessageLogged $event): bool => str_contains($event->message, 'empresa [b]')))->toHaveCount(0);
});

test('a company that is not ready is skipped', function () {
    silentConversationIn($this->a, 'Lead de A');
    silentConversationIn($this->b, 'Lead de B');
    $this->a->update(['ready_at' => null]);

    $exitCode = Artisan::call('tenants:each', ['comando' => 'ai:close-silent']);
    $output = Artisan::output();

    $this->a->update(['ready_at' => now()]);

    expect($exitCode)->toBe(0)
        ->and($output)->not->toContain('Empresa a:')
        ->and($output)->toContain('Empresa b:')
        ->and(closedContactsIn($this->a))->toBe([])
        ->and(closedContactsIn($this->b))->toBe(['Lead de B']);
});

test('a command that does not exist fails once, before entering any company', function () {
    $errors = recordErrorLogs();

    $exitCode = Artisan::call('tenants:each', ['comando' => 'nao:existe']);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain('O comando [nao:existe] não existe.')
        ->and(Artisan::output())->not->toContain('Empresa a:')
        ->and($errors)->toHaveCount(0);
});

test('the scheduled entries run through tenants:each, as the scheduler calls them', function () {
    silentConversationIn($this->a, 'Lead de A');
    silentConversationIn($this->b, 'Lead de B');

    Artisan::call('tenants:each ai:close-silent');

    expect(closedContactsIn($this->a))->toBe(['Lead de A'])
        ->and(closedContactsIn($this->b))->toBe(['Lead de B']);
});

test('the night harvest of each company is due at 03:00 of its own timezone, once per local day', function () {
    inTenant($this->a, fn () => useDisplayTimezone('America/Sao_Paulo'));
    inTenant($this->b, fn () => useDisplayTimezone('America/Manaus'));
    // The harvest ignores the example domain by configuration; here it is what the clients wrote.
    config(['marketing.ignored_email_domains' => []]);
    conversationWithEmailIn($this->a, 'cliente.a@example.com');
    conversationWithEmailIn($this->b, 'cliente.b@example.com');

    $start = CarbonImmutable::parse('2026-11-10 00:00:00', 'UTC');
    $runs = ['a' => [], 'b' => []];
    $printed = ['a' => [], 'b' => []];

    // Two whole days, one tick every 15 minutes, as the scheduler does.
    for ($tick = 0; $tick < 2 * 24 * 4; $tick++) {
        $instant = $start->addMinutes(15 * $tick);

        foreach (harvestTickAt($instant) as $company => $output) {
            $runs[$company][] = $instant->format('Y-m-d H:i');
            $printed[$company][] = $output;
        }
    }

    // 03:00 in São Paulo is 06:00 UTC; 03:00 in Manaus is 07:00 UTC.
    expect($runs)->toBe([
        'a' => ['2026-11-10 06:00', '2026-11-11 06:00'],
        'b' => ['2026-11-10 07:00', '2026-11-11 07:00'],
    ])
        ->and($printed['a'][0])->toContain('Conversas lidas: 1', 'E-mails gravados: 1')
        ->and($printed['b'][0])->toContain('Conversas lidas: 1', 'E-mails gravados: 1')
        ->and($printed['a'][1])->toContain('E-mails gravados: 0')
        ->and($printed['b'][1])->toContain('E-mails gravados: 0')
        ->and(tenant())->toBeNull();
});

test('the window of --local-time opens at the given local time and closes 15 minutes later', function (string $timezone, string $utc, bool $due) {
    inTenant($this->a, fn () => useDisplayTimezone($timezone));
    $this->b->update(['ready_at' => null]);

    $ran = harvestTickAt(CarbonImmutable::parse($utc, 'UTC'));

    expect(array_keys($ran))->toBe($due ? ['a'] : [])
        ->and(Artisan::output())->toBe('');
})->with([
    'one minute before 03:00 in São Paulo' => ['America/Sao_Paulo', '2026-11-10 05:59:59', false],
    '03:00 in São Paulo' => ['America/Sao_Paulo', '2026-11-10 06:00:00', true],
    'a late tick, 03:14 in São Paulo' => ['America/Sao_Paulo', '2026-11-10 06:14:59', true],
    '03:15 in São Paulo' => ['America/Sao_Paulo', '2026-11-10 06:15:00', false],
    '03:00 of a timezone 5h45 ahead of UTC' => ['Asia/Kathmandu', '2026-11-10 21:15:00', true],
    '03:00 UTC is not 03:00 of a timezone 5h45 ahead' => ['Asia/Kathmandu', '2026-11-10 03:00:00', false],
]);

test('without --local-time the command runs in every ready company at any time', function () {
    inTenant($this->a, fn () => useDisplayTimezone('America/Sao_Paulo'));
    inTenant($this->b, fn () => useDisplayTimezone('America/Manaus'));
    CarbonImmutable::setTestNow('2026-11-10 15:20:00');

    Artisan::call('tenants:each "contacts:harvest-emails --open"');

    expect(Artisan::output())->toContain('Empresa a:', 'Empresa b:', 'Empresas atendidas: 2. Empresas com falha: 0.');
});

test('a local time that is not HH:MM is refused before entering any company', function (string $time) {
    $exitCode = Artisan::call('tenants:each', ['comando' => 'ai:close-silent', '--local-time' => $time]);

    expect($exitCode)->toBe(1)
        ->and(Artisan::output())->toContain("O horário [{$time}] não vale")
        ->not->toContain('Empresa a:');
})->with(['3', '24:00', '03:60', '3h', '']);
