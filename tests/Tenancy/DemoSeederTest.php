<?php

use App\Enums\MessageKind;
use App\Enums\MessageType;
use App\Enums\UserRole;
use App\Models\AiKnowledge;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\QuickMessage;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Ai\SegmentCatalog;
use App\Support\TenantSettings;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Stancl\Tenancy\Events\TenancyInitialized;
use Tests\Support\TestTenants;

/*
 * The seeder creates company databases on purpose: that is the behavior under proof. Here the prefix is the
 * test one, so the example companies live in `teste_empresa_exemplo` and `teste_empresa_exemplo2`, never in
 * the databases of the local environment.
 *
 * The seeder runs once for the whole file (`demoCompanies()`), not once per test: the two companies are
 * kept by the arrangement until the file ends. The tests that need the companies absent come first.
 */

const DEMO_AI_NAME = 'Assistente Zeta';

/**
 * Runs a seeder as the local environment would, and puts the environment back (the cleaning of the suite
 * refuses to run outside `testing`).
 */
function seedAsLocal(string $seeder): void
{
    app()->detectEnvironment(fn (): string => 'local');

    try {
        test()->seed($seeder);
    } finally {
        app()->detectEnvironment(fn (): string => 'testing');
    }
}

/**
 * Names the AI of each example company as soon as its database is ready, before the scripts of the seeder run:
 * the companies do not exist before the seeder, so there is nowhere to store the name earlier.
 */
function nameTheAiOfTheDemoCompanies(): void
{
    Event::listen(TenancyInitialized::class, function (): void {
        if (Schema::hasTable('settings')) {
            useAiConfiguration(['name' => DEMO_AI_NAME]);
        }
    });
}

/**
 * The two example companies, seeded on the first call of the file through the database seeder.
 *
 * @return array{0: Tenant, 1: Tenant}
 */
function demoCompanies(): array
{
    if (TestTenants::kept() === []) {
        nameTheAiOfTheDemoCompanies();

        seedAsLocal(DatabaseSeeder::class);

        TestTenants::keep(DemoSeeder::FIRST_COMPANY, DemoSeeder::SECOND_COMPANY);
    }

    return [
        Tenant::query()->findOrFail(DemoSeeder::FIRST_COMPANY),
        Tenant::query()->findOrFail(DemoSeeder::SECOND_COMPANY),
    ];
}

/**
 * Runs the callback, expectations included, inside the first example company.
 */
function inFirstDemoCompany(Closure $callback): void
{
    inTenant(demoCompanies()[0], $callback);
}

function demoDatabaseExists(string $subdomain): bool
{
    return DB::table('pg_database')->where('datname', TestTenants::databaseName($subdomain))->exists();
}

afterAll(fn () => TestTenants::release());

test('outside the local environment the seeders create no company', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(Tenant::query()->whereKey([DemoSeeder::FIRST_COMPANY, DemoSeeder::SECOND_COMPANY])->exists())->toBeFalse()
        ->and(demoDatabaseExists(DemoSeeder::FIRST_COMPANY))->toBeFalse()
        ->and(demoDatabaseExists(DemoSeeder::SECOND_COMPANY))->toBeFalse();
})->skip(fn (): bool => TestTenants::kept() !== [], 'The example companies were already seeded by this file.');

test('a database that is already there stops the seeder, which names it and changes nothing', function () {
    $database = TestTenants::databaseName(DemoSeeder::SECOND_COMPANY);

    DB::statement('create database "'.$database.'"');

    config(['database.connections.de_antes' => array_merge(
        (array) config('database.connections.'.config('tenancy.database.central_connection')),
        ['database' => $database],
    )]);

    DB::connection('de_antes')->statement('create table lembrancas (texto varchar(50))');
    DB::connection('de_antes')->table('lembrancas')->insert(['texto' => 'de antes']);
    DB::purge('de_antes');

    expect(fn () => seedAsLocal(DemoSeeder::class))->toThrow(RuntimeException::class, $database);

    expect(Tenant::query()->whereKey([DemoSeeder::FIRST_COMPANY, DemoSeeder::SECOND_COMPANY])->exists())->toBeFalse()
        ->and(demoDatabaseExists(DemoSeeder::FIRST_COMPANY))->toBeFalse()
        ->and(demoDatabaseExists(DemoSeeder::SECOND_COMPANY))->toBeTrue()
        ->and(DB::connection('de_antes')->table('lembrancas')->pluck('texto')->all())->toBe(['de antes'])
        ->and(DB::connection('de_antes')->table('pg_tables')->where('schemaname', 'public')->pluck('tablename')->all())->toBe(['lembrancas']);

    DB::purge('de_antes');
})->skip(fn (): bool => TestTenants::kept() !== [], 'The example companies were already seeded by this file.');

test('the message of the seeder says what the owner should do', function () {
    DB::statement('create database "'.TestTenants::databaseName(DemoSeeder::FIRST_COMPANY).'"');

    try {
        seedAsLocal(DemoSeeder::class);
        $this->fail('The seeder should have stopped.');
    } catch (RuntimeException $stopped) {
        expect($stopped->getMessage())
            ->toContain('"'.TestTenants::databaseName(DemoSeeder::FIRST_COMPANY).'"')
            ->toContain('"'.TestTenants::databaseName(DemoSeeder::SECOND_COMPANY).'"')
            ->toContain('não apaga nem altera')
            ->toContain('apague à mão')
            ->toContain('rode o seeder de novo');
    }
})->skip(fn (): bool => TestTenants::kept() !== [], 'The example companies were already seeded by this file.');

test('in the local environment the seeder creates exactly the two example companies, ready', function () {
    $before = Tenant::query()->whereKey(TestTenants::ids())->count();

    [$first, $second] = demoCompanies();

    expect(Tenant::query()->count())->toBe($before + 2)
        ->and($first->isReady())->toBeTrue()
        ->and($second->isReady())->toBeTrue()
        ->and($first->name)->not->toBe($second->name)
        ->and(demoDatabaseExists(DemoSeeder::FIRST_COMPANY))->toBeTrue()
        ->and(demoDatabaseExists(DemoSeeder::SECOND_COMPANY))->toBeTrue();
});

test('creates the example administrator and the example attendants with the system roles', function () {
    inFirstDemoCompany(function (): void {
        $admin = User::query()->where('email', 'admin@example.com')->firstOrFail();
        $attendants = User::role(UserRole::Attendant->value)->get();

        expect(User::query()->count())->toBe(4)
            ->and($admin->getRoleNames()->all())->toBe([UserRole::SuperAdmin->value])
            ->and(Hash::check('password', $admin->password))->toBeTrue()
            ->and(User::role(UserRole::SuperAdmin->value)->count())->toBe(1)
            ->and($attendants->count())->toBeGreaterThanOrEqual(2)->toBeLessThanOrEqual(3)
            ->and($attendants->every(fn (User $user): bool => $user->getRoleNames()->all() === [UserRole::Attendant->value]))->toBeTrue()
            ->and(User::query()->get()->every(fn (User $user): bool => str_ends_with($user->email, '@example.com')))->toBeTrue()
            ->and(User::query()->get()->every(fn (User $user): bool => Hash::check('password', $user->password)))->toBeTrue();
    });
});

test('spreads the conversations that have an owner across at least two attendants', function () {
    inFirstDemoCompany(function (): void {
        $attendantIds = User::role(UserRole::Attendant->value)->pluck('id')->all();
        $owners = Conversation::query()->whereNotNull('assigned_user_id')->distinct()->pluck('assigned_user_id')->all();
        $openOwners = Conversation::query()->open()->whereNotNull('assigned_user_id')->distinct()->pluck('assigned_user_id')->all();

        expect(count($owners))->toBeGreaterThanOrEqual(2)
            ->and(count($openOwners))->toBeGreaterThanOrEqual(2)
            ->and(array_diff($owners, $attendantIds))->toBe([]);
    });
});

test('lets the example administrator of each company open the panel, the board, the chat and the marketing audience', function (int $company) {
    $tenant = demoCompanies()[$company];

    tenancy()->initialize($tenant);

    expect(Auth::attempt(['email' => 'admin@example.com', 'password' => 'password']))->toBeTrue();

    $this->followingRedirects()->get(tenantUrl($tenant, '/admin'))->assertOk();

    foreach (['/admin/atendimento', '/admin/chat', '/admin/marketing/publico'] as $path) {
        $this->get(tenantUrl($tenant, $path))->assertOk();
    }
})->with([0, 1]);

test('writes the name of the AI from the configuration, never a fixed one', function () {
    inFirstDemoCompany(function (): void {
        expect(Message::query()->where('type', MessageType::Ai)->where('body', 'like', '%Aqui é '.DEMO_AI_NAME.',%')->exists())->toBeTrue()
            ->and(Message::query()->where('type', MessageType::Ai)->where('sender_name', '!=', DEMO_AI_NAME)->exists())->toBeFalse();
    });
});

test('spreads open conversations across the stages, with closed history behind some of them', function () {
    inFirstDemoCompany(function (): void {
        $openByStage = fn (string $stage): int => Conversation::query()->open()->whereHas('stage', fn ($q) => $q->where('name', $stage))->count();

        expect($openByStage('SDR'))->toBe(6)
            ->and($openByStage('ATENDIMENTO'))->toBe(8)
            ->and($openByStage('LOGISTICA'))->toBe(6)
            ->and($openByStage('POS-VENDA'))->toBe(5)
            ->and(Conversation::query()->closed()->count())->toBe(19)
            ->and(Conversation::query()->closed()->where(fn ($q) => $q->whereNull('closing_reason_id')->orWhereNull('summary'))->count())->toBe(0)
            ->and(Conversation::query()->pending()->count())->toBe(3)
            ->and(Conversation::query()->count())->toBe(44)
            ->and(Contact::query()->count())->toBe(30);
    });
});

test('marks some open conversations as returning contacts', function () {
    inFirstDemoCompany(function (): void {
        $returning = Conversation::query()->open()->withCount('contactConversations')->get()
            ->filter(fn (Conversation $conversation): bool => $conversation->isReturning());

        expect($returning)->toHaveCount(8)
            ->and($returning->pluck('stage.name')->unique()->sort()->values()->all())->toBe(['ATENDIMENTO', 'LOGISTICA', 'POS-VENDA', 'SDR']);
    });
});

test('chains three closed conversations before the open one of the returning contact', function () {
    inFirstDemoCompany(function (): void {
        $contact = Contact::query()->where('phone', '+5511990000001')->firstOrFail();
        $open = $contact->conversations()->whereNull('closed_at')->firstOrFail();

        expect(Conversation::previousOf($open)->count())->toBe(3)
            ->and(Conversation::previousOf($open)->get()->every(fn (Conversation $c): bool => ! $c->isOpen() && $c->summary !== null))->toBeTrue();
    });
});

test('builds a long history with ai, notes, events and agent messages', function () {
    inFirstDemoCompany(function (): void {
        $long = Contact::query()->where('phone', '+5511990000001')->firstOrFail()->conversations()->whereNull('closed_at')->firstOrFail();

        expect($long->messages()->count())->toBeGreaterThan(50)
            ->and($long->messages()->where('type', MessageType::Ai)->exists())->toBeTrue()
            ->and($long->messages()->where('type', MessageType::Note)->exists())->toBeTrue()
            ->and($long->messages()->where('type', MessageType::Event)->exists())->toBeTrue()
            ->and($long->messages()->where('type', MessageType::Outbound)->exists())->toBeTrue()
            ->and($long->messages()->min('created_at'))->not->toBe($long->messages()->max('created_at'));
    });
});

test('keeps demo messages in chronological order within the last weeks', function (int $company) {
    inTenant(demoCompanies()[$company], function (): void {
        foreach (Conversation::query()->get() as $conversation) {
            $dates = $conversation->messages()->orderBy('id')->pluck('created_at')->all();

            expect($dates)->toBe(collect($dates)->sort()->values()->all())
                ->and($conversation->last_message_at?->greaterThanOrEqualTo($conversation->opened_at))->toBeTrue()
                ->and($conversation->isOpen() ? $conversation->opened_at->greaterThanOrEqualTo(now()->subDays(15)) : true)->toBeTrue();
        }
    });
})->with([0, 1]);

test('seeds a transcribed audio and an image waiting for download in an sdr conversation', function () {
    inFirstDemoCompany(function (): void {
        $audio = Message::query()->where('kind', MessageKind::Audio)->firstOrFail();
        $image = Message::query()->where('kind', MessageKind::Image)->firstOrFail();

        expect($audio->conversation->stage->name)->toBe('SDR')
            ->and($audio->conversation->isOpen())->toBeTrue()
            ->and($audio->media_path)->toBeNull()
            ->and($audio->transcriptionStatus())->toBe(Message::TRANSCRIPTION_DONE)
            ->and($audio->body)->not->toBe('Transcrevendo…')
            ->and($image->conversation_id)->toBe($audio->conversation_id)
            ->and($image->media_path)->toBeNull()
            ->and($image->meta['caption'])->not->toBeNull()
            ->and(Message::query()->whereNotNull('wamid')->count())->toBe(2);
    });
});

test('seeds three example quick messages', function () {
    inFirstDemoCompany(function (): void {
        expect(QuickMessage::query()->orderBy('title')->pluck('title')->all())
            ->toBe(['Boas-vindas', 'Formas de pagamento', 'Pedido de medidas do ambiente'])
            ->and(QuickMessage::query()->where('is_active', true)->count())->toBe(3);
    });
});

test('seeds two examples of what the team teaches the AI, in force', function () {
    inFirstDemoCompany(function (): void {
        expect(AiKnowledge::query()->orderBy('title')->pluck('title')->all())->toBe(['Campanha de cozinhas', 'Feira de decoração'])
            ->and(AiKnowledge::inForce()->count())->toBe(2)
            ->and(AiKnowledge::query()->where('title', 'Feira de decoração')->firstOrFail()->content)->toContain('pavilhão de exposições');
    });
});

test('the second company is smaller and has its own administrator with the example password', function () {
    [$first, $second] = demoCompanies();

    $conversationsOfFirst = inTenant($first, fn (): int => Conversation::query()->count());

    inTenant($second, function () use ($conversationsOfFirst): void {
        $admin = User::query()->where('email', 'admin@example.com')->firstOrFail();

        expect($admin->getRoleNames()->all())->toBe([UserRole::SuperAdmin->value])
            ->and(Hash::check('password', $admin->password))->toBeTrue()
            ->and(User::role(UserRole::SuperAdmin->value)->count())->toBe(1)
            ->and(User::query()->count())->toBe(2)
            ->and(User::query()->get()->every(fn (User $user): bool => str_ends_with($user->email, '@example.com')))->toBeTrue()
            ->and(User::query()->get()->every(fn (User $user): bool => Hash::check('password', $user->password)))->toBeTrue()
            ->and(Contact::query()->count())->toBe(5)
            ->and(Conversation::query()->count())->toBe(6)->toBeLessThan($conversationsOfFirst)
            ->and(Conversation::query()->open()->count())->toBe(5)
            ->and(Conversation::query()->closed()->count())->toBe(1)
            ->and(Conversation::query()->whereNotNull('assigned_user_id')->distinct()->pluck('assigned_user_id')->all())
            ->toBe([User::role(UserRole::Attendant->value)->firstOrFail()->id]);
    });
});

test('the second company has no record of the first one', function () {
    [$first, $second] = demoCompanies();

    $snapshot = fn (): array => [
        'phones' => Contact::query()->pluck('phone')->all(),
        'contacts' => Contact::query()->pluck('name')->all(),
        'emails' => User::query()->where('email', '!=', DemoSeeder::ADMIN_EMAIL)->pluck('email')->all(),
        'people' => User::query()->where('email', '!=', DemoSeeder::ADMIN_EMAIL)->pluck('name')->all(),
        'inbound' => Message::query()->where('type', MessageType::Inbound)->pluck('body')->all(),
        'quick_messages' => QuickMessage::query()->pluck('title')->all(),
        'ai_knowledge' => AiKnowledge::query()->pluck('title')->all(),
    ];

    $ofFirst = inTenant($first, $snapshot);
    $ofSecond = inTenant($second, $snapshot);

    foreach (['phones', 'contacts', 'emails', 'people', 'inbound'] as $what) {
        expect($ofFirst[$what])->not->toBeEmpty()
            ->and($ofSecond[$what])->not->toBeEmpty()
            ->and(array_intersect($ofSecond[$what], $ofFirst[$what]))->toBe([]);
    }

    expect($ofSecond['quick_messages'])->toBe([])
        ->and($ofSecond['ai_knowledge'])->toBe([])
        ->and($first->database()->getName())->not->toBe($second->database()->getName());
});

test('run again with the companies in place, the seeder stops with the name of the database and changes nothing', function () {
    [$first, $second] = demoCompanies();

    $counts = fn (): array => [Conversation::query()->count(), Message::query()->count(), User::query()->count()];
    $before = [inTenant($first, $counts), inTenant($second, $counts)];

    expect(fn () => seedAsLocal(DatabaseSeeder::class))
        ->toThrow(RuntimeException::class, TestTenants::databaseName(DemoSeeder::FIRST_COMPANY));

    expect([inTenant($first, $counts), inTenant($second, $counts)])->toBe($before)
        ->and($before[0][0])->toBe(44)
        ->and(Tenant::query()->whereKey([DemoSeeder::FIRST_COMPANY, DemoSeeder::SECOND_COMPANY])->count())->toBe(2);
});

test('the two companies are born with the AI off and with different segments of the catalog', function () {
    [$first, $second] = demoCompanies();

    $configurations = [
        inTenant($first, fn () => TenantSettings::aiConfiguration()),
        inTenant($second, fn () => TenantSettings::aiConfiguration()),
    ];

    foreach ($configurations as $configuration) {
        expect($configuration->enabled)->toBeFalse()
            ->and(SegmentCatalog::find((string) $configuration->segment))->not->toBeNull();
    }

    expect($configurations[0]->segment)->not->toBe($configurations[1]->segment)
        ->and(array_column($configurations, 'segment'))->toContain('delivery-de-comida');
});

test('the seeders never drop a database', function () {
    foreach (glob(database_path('seeders/*.php')) ?: [] as $file) {
        expect((string) file_get_contents($file))->not->toMatch('/drop\s+database/i');
    }
});

test('every e-mail written in the seeders is an invented one, at example.com', function () {
    $found = [];

    foreach (glob(database_path('seeders/*.php')) ?: [] as $file) {
        preg_match_all('/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/', (string) file_get_contents($file), $matches);

        $found = [...$found, ...$matches[0]];
    }

    expect($found)->not->toBeEmpty()
        ->and(array_filter($found, fn (string $email): bool => ! str_ends_with($email, '@example.com')))->toBe([]);
});
