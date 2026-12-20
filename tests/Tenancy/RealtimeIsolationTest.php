<?php

use App\Enums\UserRole;
use App\Events\ConversationChanged;
use App\Events\ConversationClosedByAi;
use App\Events\ConversationHandedOff;
use App\Events\MessageReceived;
use App\Events\StagesChanged;
use App\Filament\Auth\Login;
use App\Http\Middleware\BindSessionToTenant;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\Tenant;
use App\Models\User;
use App\Support\InitialContent;
use App\Support\Realtime;
use App\Support\TenantChannel;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

/**
 * Swaps the broadcaster for one that only writes down what it is asked to send, and returns the list:
 * one entry per channel an event left on, in the order they left.
 *
 * @return ArrayObject<int, array{channel: string, event: string}>
 */
function recordBroadcasts(): ArrayObject
{
    /** @var ArrayObject<int, array{channel: string, event: string}> $sent */
    $sent = new ArrayObject;

    Broadcast::extend('recording', fn (): Broadcaster => new class($sent) extends Broadcaster
    {
        /**
         * @param  ArrayObject<int, array{channel: string, event: string}>  $sent
         */
        public function __construct(private ArrayObject $sent) {}

        public function auth($request): bool
        {
            return true;
        }

        public function validAuthenticationResponse($request, $result): mixed
        {
            return $result;
        }

        public function broadcast(array $channels, $event, array $payload = []): void
        {
            foreach ($channels as $channel) {
                $this->sent->append(['channel' => (string) $channel, 'event' => (string) $event]);
            }
        }
    });

    config(['broadcasting.default' => 'recording', 'broadcasting.connections.recording' => ['driver' => 'recording']]);
    Broadcast::purge('recording');

    return $sent;
}

/**
 * Makes the five events happen inside the given company, through the same doors the application uses:
 * the observers for the conversation and the stages, `Realtime::send` for the alerts.
 */
function fireTheFiveEventsIn(Tenant $tenant): void
{
    inTenant($tenant, function (): void {
        $conversation = Conversation::factory()->for(Stage::factory())->create();

        Realtime::send(MessageReceived::for($conversation, 'mensagem inventada'));
        Realtime::send(new ConversationHandedOff($conversation->id, 'Contato Inventado', 'Etapa', 'IA', $conversation->stage_id, false));
        Realtime::send(new ConversationClosedByAi($conversation->id, 'Contato Inventado', 'Motivo', 'IA'));
    });
}

/**
 * Uses the broadcaster of production (the signature needs no server), with invented keys, so the
 * authorization route answers as it does for the browser. The channels are registered again on it.
 */
function useSigningBroadcaster(): void
{
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'chave-inventada',
        'broadcasting.connections.reverb.secret' => 'segredo-inventado',
        'broadcasting.connections.reverb.app_id' => 'app-inventado',
        'broadcasting.connections.reverb.options.host' => 'reverb.invalid',
    ]);
    Broadcast::purge('reverb');

    require base_path('routes/channels.php');
}

/**
 * Asks, on the host of the given company, for the authorization of a private channel, as Echo does.
 */
function askChannelAt(Tenant $host, string $channel): TestResponse
{
    auth()->forgetGuards();

    return test()->post(tenantUrl($host, '/broadcasting/auth'), [
        'channel_name' => 'private-'.$channel,
        'socket_id' => '1234.5678',
    ]);
}

/**
 * Creates a Super Admin in the given company and signs in through the login form on its host, so the
 * login lives in the session, as in the browser.
 */
function signInThroughTheFormAt(Tenant $tenant, string $email): void
{
    inTenant($tenant, function () use ($email): void {
        app(InitialContent::class)->installPermissionsAndRoles();

        User::factory()->create(['email' => $email, 'password' => 'senha-inventada'])->assignRole(UserRole::SuperAdmin->value);
    });

    auth()->forgetGuards();
    test()->get(tenantUrl($tenant, '/admin/login'))->assertOk();

    Livewire::test(Login::class)
        ->fillForm(['email' => $email, 'password' => 'senha-inventada'])
        ->call('authenticate')
        ->assertHasNoFormErrors();
}

/**
 * The board of the given company, as its signed-in browser receives it.
 */
function boardPageOf(Tenant $tenant, string $email): string
{
    session()->flush();
    signInThroughTheFormAt($tenant, $email);

    auth()->forgetGuards();

    return (string) test()->get(tenantUrl($tenant, '/admin/atendimento'))->assertOk()->getContent();
}

/*
|--------------------------------------------------------------------------
| The name of the channel carries the company (CT-04)
|--------------------------------------------------------------------------
*/

test('the channel of a company is named after it and differs from the one of the other', function () {
    $ofA = inTenant($this->a, fn (): string => TenantChannel::name());
    $ofB = inTenant($this->b, fn (): string => TenantChannel::name());

    expect($ofA)->toBe('atendimento.a')
        ->and($ofB)->toBe('atendimento.b')
        ->and(TenantChannel::for($this->a))->toBe($ofA);
});

test('outside of a company there is no channel to name', function () {
    expect(tenancy()->initialized)->toBeFalse()
        ->and(fn () => TenantChannel::name())->toThrow(RuntimeException::class)
        ->and(fn () => (new StagesChanged)->broadcastOn())->toThrow(RuntimeException::class);
});

/*
|--------------------------------------------------------------------------
| The five events leave only on the channel of the company they happened in (RF-34)
|--------------------------------------------------------------------------
*/

test('each of the five events fired in a company leaves on its channel, never on the one of the other', function () {
    $sent = recordBroadcasts();

    fireTheFiveEventsIn($this->a);

    $fromA = collect($sent->getArrayCopy());

    expect($fromA->pluck('event')->unique()->sort()->values()->all())->toBe([
        'conversation.changed',
        'conversation.closed-by-ai',
        'conversation.handed-off',
        'message.received',
        'stages.changed',
    ])
        ->and($fromA->pluck('channel')->unique()->values()->all())->toBe(['private-atendimento.a']);

    $sent->exchangeArray([]);

    fireTheFiveEventsIn($this->b);

    $fromB = collect($sent->getArrayCopy());

    expect($fromB->pluck('event')->unique())->toHaveCount(5)
        ->and($fromB->pluck('channel')->unique()->values()->all())->toBe(['private-atendimento.b']);
});

test('what a rolled back transaction left pending in a company never leaves on the channel of the other', function () {
    $sent = recordBroadcasts();

    inTenant($this->a, function (): void {
        try {
            DB::transaction(function (): void {
                Realtime::conversationChanged(4321);
                Realtime::stagesChanged();
                Realtime::send(new ConversationClosedByAi(4321, 'Contato Inventado', 'Motivo', 'IA'));

                throw new RuntimeException('desfaz a transação');
            });
        } catch (RuntimeException) {
            // The transaction is undone: nothing of it may ever be sent.
        }
    });

    inTenant($this->b, fn () => DB::transaction(fn () => Realtime::stagesChanged()));
    inTenant($this->a, fn () => DB::transaction(fn () => Realtime::stagesChanged()));

    expect($sent->getArrayCopy())->toBe([
        ['channel' => 'private-atendimento.b', 'event' => 'stages.changed'],
        ['channel' => 'private-atendimento.a', 'event' => 'stages.changed'],
    ]);
});

test('every event names the channel of the company it is built in', function (Closure $event) {
    $ofA = inTenant($this->a, fn (): string => $event()->broadcastOn()[0]->name);
    $ofB = inTenant($this->b, fn (): string => $event()->broadcastOn()[0]->name);

    expect($ofA)->toBe('private-atendimento.a')
        ->and($ofB)->toBe('private-atendimento.b');
})->with([
    'ConversationChanged' => [fn () => ConversationChanged::removed(1)],
    'StagesChanged' => [fn () => new StagesChanged],
    'MessageReceived' => [fn () => new MessageReceived(1, null, true, 'Contato Inventado', 'oi', 1, false)],
    'ConversationHandedOff' => [fn () => new ConversationHandedOff(1, 'Contato Inventado', 'Etapa', 'IA', 1, false)],
    'ConversationClosedByAi' => [fn () => new ConversationClosedByAi(1, 'Contato Inventado', 'Motivo', 'IA')],
]);

test('outside of a company nothing is sent and the operation is not broken', function () {
    $sent = recordBroadcasts();

    Realtime::send(new StagesChanged);

    expect($sent)->toHaveCount(0);
});

/*
|--------------------------------------------------------------------------
| The authorization checks the company (RF-35, RF-09)
|--------------------------------------------------------------------------
*/

test('a person of a company is authorized on its channel and gets 403 on the one of the other', function () {
    useSigningBroadcaster();
    signInThroughTheFormAt($this->a, 'admin@example.com');

    askChannelAt($this->a, 'atendimento.a')->assertOk()->assertJsonStructure(['auth']);
    askChannelAt($this->a, 'atendimento.b')->assertForbidden();

    expect(session()->get(BindSessionToTenant::SESSION_KEY))->toBe('a');
});

test('the channel without a company no longer exists', function () {
    useSigningBroadcaster();
    signInThroughTheFormAt($this->a, 'admin@example.com');

    askChannelAt($this->a, 'atendimento')->assertForbidden();
    askChannelAt($this->a, 'atendimento.')->assertForbidden();
    askChannelAt($this->a, 'atendimento.a.b')->assertForbidden();

    expect(Broadcast::driver()->getChannels()->keys()->all())->toBe(['atendimento.{tenant}']);
});

test('the session of a company presented on the host of the other is authorized on no channel', function () {
    useSigningBroadcaster();
    signInThroughTheFormAt($this->a, 'admin@example.com');

    // A person with the same e-mail and the same id lives in the other company: only the company tells them apart.
    inTenant($this->b, function (): void {
        app(InitialContent::class)->installPermissionsAndRoles();

        User::factory()->create(['email' => 'admin@example.com'])->assignRole(UserRole::SuperAdmin->value);
    });

    askChannelAt($this->b, 'atendimento.a')->assertForbidden();
    askChannelAt($this->b, 'atendimento.b')->assertForbidden();

    expect(auth()->check())->toBeFalse();
});

test('a visitor is authorized on no channel', function () {
    useSigningBroadcaster();

    askChannelAt($this->a, 'atendimento.a')->assertForbidden();
});

/*
|--------------------------------------------------------------------------
| The screens listen to the channel of the company of the host (RF-36)
|--------------------------------------------------------------------------
*/

test('the two screens listen to the channel of the company of the host and never to the one without a company', function () {
    $pageOfA = boardPageOf($this->a, 'admin@example.com');
    $pageOfB = boardPageOf($this->b, 'admin@example.com');

    // The board (atendimento.blade.php) and the alerts (realtime-alerts.blade.php) each open the channel once.
    expect(substr_count($pageOfA, "Echo.private('atendimento.a')"))->toBe(2)
        ->and(substr_count($pageOfB, "Echo.private('atendimento.b')"))->toBe(2)
        ->and($pageOfA)->not->toContain('atendimento.b')
        ->and($pageOfB)->not->toContain('atendimento.a');

    foreach ([$pageOfA, $pageOfB] as $page) {
        expect($page)->not->toContain("Echo.private('atendimento')")
            ->not->toContain('echo-private:atendimento,');
    }

    // The Livewire components of the page listen to the same channel.
    expect($pageOfA)->toContain('echo-private:atendimento.a,.conversation.changed')
        ->and($pageOfB)->toContain('echo-private:atendimento.b,.conversation.changed');
});
