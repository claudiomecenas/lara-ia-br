<?php

use App\Actions\Atendimento\SendAgentMessage;
use App\Enums\DeliveryStatus;
use App\Jobs\DeliverWhatsappMessage;
use App\Mail\AiReplyFailedMail;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WhatsappNumber;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Stancl\Tenancy\Bootstrappers\QueueTenancyBootstrapper;
use Tests\Support\RecordTenantJob;

/*
 | The suite runs with the "sync" queue. Only here the queue is the "database" one, as in production: a job is
 | stored in the central "jobs" table and one worker, started outside of any company, runs whatever is there.
 | The worker runs in the test process, so one call of workTheQueue() is one worker process.
 */

function centralDatabase(): Connection
{
    return DB::connection((string) config('tenancy.database.central_connection'));
}

/**
 * What is waiting in the central "jobs" table, oldest first.
 *
 * @return list<array{queue: string, tenant: string|null, name: string}>
 */
function waitingJobs(): array
{
    return centralDatabase()->table('jobs')->orderBy('id')->get()
        ->map(function (object $row): array {
            $payload = json_decode((string) $row->payload, true);

            return [
                'queue' => (string) $row->queue,
                'tenant' => $payload['tenant_id'] ?? null,
                'name' => (string) $payload['displayName'],
            ];
        })
        ->all();
}

/**
 * One worker, started outside of any company, runs every waiting job and stops. No job may fail.
 *
 * The worker stops after a job when its process is above the memory limit (128 MB by default), and here the
 * process is the whole suite: the limit is raised so it only stops when the queue is empty.
 */
function workTheQueue(): void
{
    expect(tenant())->toBeNull();

    Artisan::call('queue:work', ['--stop-when-empty' => true, '--queue' => 'whatsapp,media,default', '--memory' => 8192]);

    expect(centralDatabase()->table('failed_jobs')->pluck('exception')->all())->toBe([])
        ->and(centralDatabase()->table('jobs')->count())->toBe(0);
}

function contactsNamed(Tenant $tenant, string $marker): int
{
    return inTenant($tenant, fn (): int => Contact::query()->where('name', $marker)->count());
}

beforeEach(function () {
    config(['queue.default' => 'database']);

    RecordTenantJob::$seen = [];
});

test('the queue follows the company and its tables stay on the central connection', function () {
    expect(config('tenancy.bootstrappers'))->toContain(QueueTenancyBootstrapper::class)
        ->and(config('queue.connections.database.connection'))->toBe(config('tenancy.database.central_connection'))
        ->and(config('queue.batching.database'))->toBe(config('tenancy.database.central_connection'))
        ->and(config('queue.failed.database'))->toBe(config('tenancy.database.central_connection'))
        ->and(config('queue.connections.database.central'))->toBeNull();
});

test('a job dispatched in a company runs in the database of that company and nowhere else', function () {
    inTenant($this->a, function (): void {
        RecordTenantJob::dispatch('fila-de-a');
    });

    expect(waitingJobs())->toBe([['queue' => 'default', 'tenant' => 'a', 'name' => RecordTenantJob::class]])
        ->and(contactsNamed($this->a, 'fila-de-a'))->toBe(0);

    workTheQueue();

    expect(contactsNamed($this->a, 'fila-de-a'))->toBe(1)
        ->and(contactsNamed($this->b, 'fila-de-a'))->toBe(0)
        ->and(Schema::connection(centralDatabase()->getName())->hasTable('contacts'))->toBeFalse()
        ->and(RecordTenantJob::$seen)->toHaveCount(1)
        ->and(RecordTenantJob::$seen[0]['tenant'])->toBe('a')
        ->and(RecordTenantJob::$seen[0]['database'])->toBe($this->a->database()->getName())
        ->and(tenant())->toBeNull()
        ->and(DB::scalar('select current_database()'))->toBe('testing');
});

test('one worker runs a job of one company and then a job of the other, each in its own company', function () {
    inTenant($this->a, function (): void {
        RecordTenantJob::dispatch('primeiro-de-a');
    });
    inTenant($this->b, function (): void {
        RecordTenantJob::dispatch('depois-de-b');
    });
    inTenant($this->a, function (): void {
        RecordTenantJob::dispatch('de-novo-de-a');
    });

    expect(array_column(waitingJobs(), 'tenant'))->toBe(['a', 'b', 'a']);

    workTheQueue();

    expect(array_column(RecordTenantJob::$seen, 'marker'))->toBe(['primeiro-de-a', 'depois-de-b', 'de-novo-de-a'])
        ->and(array_column(RecordTenantJob::$seen, 'tenant'))->toBe(['a', 'b', 'a'])
        ->and(array_column(RecordTenantJob::$seen, 'database'))->toBe([
            $this->a->database()->getName(),
            $this->b->database()->getName(),
            $this->a->database()->getName(),
        ])
        ->and(contactsNamed($this->a, 'primeiro-de-a'))->toBe(1)
        ->and(contactsNamed($this->a, 'de-novo-de-a'))->toBe(1)
        ->and(contactsNamed($this->a, 'depois-de-b'))->toBe(0)
        ->and(contactsNamed($this->b, 'depois-de-b'))->toBe(1)
        ->and(contactsNamed($this->b, 'primeiro-de-a'))->toBe(0)
        ->and(contactsNamed($this->b, 'de-novo-de-a'))->toBe(0)
        ->and(tenant())->toBeNull();
});

test('a job of one company inherits nothing of the job of the other that ran before it', function () {
    inTenant($this->a, function (): void {
        RecordTenantJob::dispatch('primeiro-de-a');
    });
    inTenant($this->b, function (): void {
        RecordTenantJob::dispatch('depois-de-b');
    });
    inTenant($this->a, function (): void {
        RecordTenantJob::dispatch('de-novo-de-a');
    });

    workTheQueue();

    [$first, $second, $third] = RecordTenantJob::$seen;

    // The cache key the first job wrote is not read by the job of the other company, and is by its own.
    expect($first['cached'])->toBeNull()
        ->and($second['cached'])->toBeNull()
        ->and($third['cached'])->toBe('primeiro-de-a')
        ->and($first['files_root'])->toEndWith(config('tenancy.filesystem.suffix_base').'a')
        ->and($second['files_root'])->toEndWith(config('tenancy.filesystem.suffix_base').'b')
        ->and($third['files_root'])->toBe($first['files_root'])
        ->and(Cache::get(RecordTenantJob::CACHE_KEY))->toBeNull()
        ->and(inTenant($this->b, fn (): mixed => Cache::get(RecordTenantJob::CACHE_KEY)))->toBe('depois-de-b');
});

test('a job reads the display timezone of the company that dispatched it', function () {
    inTenant($this->a, fn () => useDisplayTimezone('America/Recife'));
    inTenant($this->b, fn () => useDisplayTimezone('America/Manaus'));

    inTenant($this->a, function (): void {
        RecordTenantJob::dispatch('fuso-de-a');
    });
    inTenant($this->b, function (): void {
        RecordTenantJob::dispatch('fuso-de-b');
    });
    inTenant($this->a, function (): void {
        RecordTenantJob::dispatch('fuso-de-a-outra-vez');
    });

    workTheQueue();

    expect(array_column(RecordTenantJob::$seen, 'timezone'))->toBe(['America/Recife', 'America/Manaus', 'America/Recife']);
});

test('a job dispatched after the commit goes to the queue still inside the company', function () {
    $waitingInsideTheTransaction = inTenant($this->a, function (): int {
        return DB::transaction(function (): int {
            RecordTenantJob::dispatch('depois-do-commit')->afterCommit();

            return centralDatabase()->table('jobs')->count();
        });
    });

    expect($waitingInsideTheTransaction)->toBe(0)
        ->and(waitingJobs())->toBe([['queue' => 'default', 'tenant' => 'a', 'name' => RecordTenantJob::class]]);

    workTheQueue();

    expect(contactsNamed($this->a, 'depois-do-commit'))->toBe(1)
        ->and(contactsNamed($this->b, 'depois-do-commit'))->toBe(0);
});

test('the delivery queued by the sending Action is run in the company of the message', function () {
    $whatsapp = fakeWhatsapp();

    $messageId = inTenant($this->a, function (): int {
        WhatsappNumber::factory()->default()->create();
        $user = User::factory()->create();
        $conversation = Conversation::factory()->assignedTo($user)->withWindowOpen()->create();

        return app(SendAgentMessage::class)->handle($conversation, $user, 'Olá, tudo bem?')->id;
    });

    expect(waitingJobs())->toBe([['queue' => DeliverWhatsappMessage::QUEUE, 'tenant' => 'a', 'name' => DeliverWhatsappMessage::class]])
        ->and($whatsapp->sent)->toBe([]);

    workTheQueue();

    expect($whatsapp->sent)->toHaveCount(1)
        ->and(inTenant($this->a, fn (): ?DeliveryStatus => Message::query()->findOrFail($messageId)->delivery_status))->toBe(DeliveryStatus::Sent)
        ->and(inTenant($this->a, fn (): ?string => Message::query()->findOrFail($messageId)->wamid))->not->toBeNull()
        ->and(inTenant($this->b, fn (): int => Message::query()->count()))->toBe(0);
});

test('an e-mail queued in a company waits in the central jobs table and no company database has one', function () {
    inTenant($this->a, function (): void {
        Mail::to('equipe@example.com')->queue(new AiReplyFailedMail([[
            'name' => 'Lead de exemplo',
            'phone' => '+5511900000000',
            'since' => '10/11/2026 09:00',
            'url' => tenantUrl($this->a, '/admin/chat'),
            'after_request' => false,
        ]]));
    });

    $waiting = waitingJobs();

    expect($waiting)->toHaveCount(1)
        ->and($waiting[0]['tenant'])->toBe('a')
        ->and($waiting[0]['name'])->toBe(AiReplyFailedMail::class);

    foreach ([$this->a, $this->b] as $tenant) {
        expect(inTenant($tenant, fn (): bool => Schema::hasTable('jobs')))->toBeFalse()
            ->and(inTenant($tenant, fn (): bool => Schema::hasTable('job_batches')))->toBeFalse()
            ->and(inTenant($tenant, fn (): bool => Schema::hasTable('failed_jobs')))->toBeFalse();
    }

    expect(Schema::connection(centralDatabase()->getName())->hasTable('jobs'))->toBeTrue();

    workTheQueue();

    $sent = app('mailer')->getSymfonyTransport()->messages();

    expect($sent)->toHaveCount(1)
        ->and($sent[0]->getOriginalMessage()->getTo()[0]->getAddress())->toBe('equipe@example.com')
        ->and($sent[0]->getOriginalMessage()->getHtmlBody())->toContain('Lead de exemplo');
});
