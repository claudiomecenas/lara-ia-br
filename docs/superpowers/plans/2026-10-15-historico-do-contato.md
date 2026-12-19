# Histórico do Contato — Plano de implementação (fase 3a)

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Fechar conversa vira definitivo, com motivo cadastrável e resumo sugerido pela IA; contato que volta ganha conversa nova; o Chat mostra o histórico encadeado do contato.

**Architecture:** Regras em `app/Actions/Atendimento/` (uma classe por operação, `LocksConversation` + `DB::transaction`, `ConversationActionNotAllowed` para pré-condições). Nova tabela `closing_reasons` e três colunas em `conversations`. Serviço `ConversationSummarizer` com implementação Claude (SDK `anthropic-ai/sdk`), nula e falsa. Chat (`ConversationThread`) ganha modal de fechamento com formulário e um bloco de histórico; Filament ganha o CRUD de motivos.

**Tech Stack:** Laravel 13, Filament 5.10, Livewire 4.4, Tailwind 4, PostgreSQL via Sail, Pest 4, Larastan nível 7, Pint, `anthropic-ai/sdk` (novo).

**Spec:** `docs/superpowers/specs/2026-10-15-historico-do-contato-design.md`

## Global Constraints

- Regras absolutas do `CLAUDE.md`: nunca `migrate:fresh`/`refresh`/`rollback`/`db:wipe`, nunca `DELETE`/`UPDATE` em massa fora da suíte de testes, nunca commit na `main`, nunca `merge`/`push` sem autorização por escrito no turno. Subagentes recebem essas regras no prompt.
- Banco só pelo Sail: `vendor/bin/sail artisan ...`, `vendor/bin/sail test --compact`. Pint, PHPStan, composer, npm e git no host.
- Portões antes de todo commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress` (nível 7, zero erros, sem ignores), `vendor/bin/pint --dirty --format agent`.
- Mudou Blade ou classe Tailwind em `app/`, `resources/views/filament/` ou `resources/views/livewire/`: `npm run build` antes do commit.
- Models Laravel 13: `#[Fillable([...])]`, `#[Scope]`, PHPDoc `@property` por coluna. `nunomaduro/essentials`: models estritos, sem lazy loading em coleção, datas `CarbonImmutable`. Ao criar registros lidos na mesma requisição, passar todas as colunas.
- Nenhum model em propriedade pública de componente Livewire; handlers recebem ids e usam `findOrFail`.
- Código em inglês; rótulos, mensagens, eventos e docs em português. Commits em inglês (`feat:`, `fix:`, `docs:`, `chore:`), com trailer `Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>`.
- Dados de exemplo inventados; segredos só no `.env`. Modelo de resumo padrão `claude-haiku-5-5`.
- Branch `feature/historico-do-contato` a partir da `dev`. Parar no último commit local e perguntar ao dono sobre merge e push.

## Review Focus

1. Resumo com 2000 caracteres exatos deve fechar; 2001 deve recusar. Teste em Task 3 (`CloseConversationTest`).
2. Duas conversas do mesmo contato abertas no mesmo minuto: `previousOf` ordena por `opened_at` desc e desempata por `id` desc, nunca mistura a atual na lista. Teste em Task 2 (`ConversationTest`).
3. Transcrição para a IA com mensagem só de espaços ou com milhares de mensagens: o texto não quebra e fica limitado aos últimos 60 000 caracteres. Teste em Task 6 (`SuggestConversationSummaryTest`).
4. Reabrir quando o contato já tem outra conversa aberta: não cria uma segunda; a interface notifica e abre a existente. Teste em Task 5 (`ReopenConversationTest` e `ConversationThreadTest`).
5. Fechar pelo painel administrativo (listagem de Conversas) exige os mesmos motivo e resumo do Chat; não existe mais "Reabrir" na tabela. Teste em Task 9 (`ConversationResourceTest`).

---

### Task 0: Branch

- [ ] **Step 1: Conferir branch e criar a feature**

```bash
cd /home/mecenas/Projects/lara-atende
git branch --show-current          # deve imprimir: dev
git status --short                 # deve estar vazio
git checkout -b feature/historico-do-contato
```

---

### Task 1: Motivos de fechamento (tabela, model, factory, seeder)

**Files:**
- Create: `database/migrations/2026_10_15_100000_create_closing_reasons_table.php`
- Create: `app/Models/ClosingReason.php`
- Create: `database/factories/ClosingReasonFactory.php`
- Create: `database/seeders/ClosingReasonSeeder.php`
- Modify: `database/seeders/DatabaseSeeder.php`
- Test: `tests/Feature/Models/ClosingReasonTest.php`, `tests/Feature/Seeders/ClosingReasonSeederTest.php`

**Interfaces:**
- Produces: `App\Models\ClosingReason` com `name`, `position`, `is_active`; scopes `active()`, `ordered()`; relação `conversations()` (HasMany, usada a partir da Task 2). `ClosingReasonFactory` com estado `inactive()`. `ClosingReasonSeeder` idempotente com os seis motivos.

- [ ] **Step 1: Escrever os testes que falham**

`tests/Feature/Models/ClosingReasonTest.php`:

```php
<?php

use App\Models\ClosingReason;

it('lists active reasons in position order', function () {
    ClosingReason::factory()->create(['name' => 'Outro', 'position' => 5]);
    ClosingReason::factory()->create(['name' => 'Contratou', 'position' => 0]);
    ClosingReason::factory()->inactive()->create(['name' => 'Antigo', 'position' => 1]);

    expect(ClosingReason::query()->active()->ordered()->pluck('name')->all())->toBe(['Contratou', 'Outro']);
});

it('assigns the last position when none is given', function () {
    ClosingReason::factory()->create(['position' => 3]);

    $reason = ClosingReason::query()->create(['name' => 'Novo', 'is_active' => true]);

    expect($reason->position)->toBe(4);
});
```

`tests/Feature/Seeders/ClosingReasonSeederTest.php`:

```php
<?php

use App\Models\ClosingReason;
use Database\Seeders\ClosingReasonSeeder;

it('seeds the six default reasons once', function () {
    $this->seed(ClosingReasonSeeder::class);
    $this->seed(ClosingReasonSeeder::class);

    expect(ClosingReason::query()->ordered()->pluck('name')->all())
        ->toBe(['Contratou', 'Sem resposta', 'Preço', 'Fora da área', 'Duplicado', 'Outro'])
        ->and(ClosingReason::query()->where('is_active', false)->count())->toBe(0);
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Models/ClosingReasonTest.php tests/Feature/Seeders/ClosingReasonSeederTest.php`
Expected: FAIL com "Class App\Models\ClosingReason not found".

- [ ] **Step 3: Migration**

`database/migrations/2026_10_15_100000_create_closing_reasons_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('closing_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('closing_reasons');
    }
};
```

- [ ] **Step 4: Model**

`app/Models/ClosingReason.php`:

```php
<?php

namespace App\Models;

use Database\Factories\ClosingReasonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Why a conversation was closed. Cadastrável para medir o resultado dos atendimentos.
 *
 * @property int $id
 * @property string $name
 * @property int $position
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Conversation> $conversations
 */
#[Fillable(['name', 'position', 'is_active'])]
class ClosingReason extends Model
{
    /** @use HasFactory<ClosingReasonFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (ClosingReason $reason): void {
            if ($reason->getAttribute('position') === null) {
                $reason->position = static::query()->exists()
                    ? (int) static::query()->max('position') + 1
                    : 0;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<Conversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /**
     * @param  Builder<ClosingReason>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<ClosingReason>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }
}
```

- [ ] **Step 5: Factory e seeder**

`database/factories/ClosingReasonFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\ClosingReason;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ClosingReason>
 */
class ClosingReasonFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->unique()->words(2, true)),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => ['is_active' => false]);
    }
}
```

`database/seeders/ClosingReasonSeeder.php`:

```php
<?php

namespace Database\Seeders;

use App\Models\ClosingReason;
use Illuminate\Database\Seeder;

class ClosingReasonSeeder extends Seeder
{
    /** @var list<string> */
    private const array REASONS = ['Contratou', 'Sem resposta', 'Preço', 'Fora da área', 'Duplicado', 'Outro'];

    public function run(): void
    {
        foreach (self::REASONS as $position => $name) {
            ClosingReason::query()->firstOrCreate(['name' => $name], ['position' => $position, 'is_active' => true]);
        }
    }
}
```

Em `database/seeders/DatabaseSeeder.php`, trocar `$this->call([StageSeeder::class, RoleSeeder::class]);` por `$this->call([StageSeeder::class, RoleSeeder::class, ClosingReasonSeeder::class]);`.

- [ ] **Step 6: Migrar e rodar os testes**

Run: `vendor/bin/sail artisan migrate` (só para frente, banco local) e depois `vendor/bin/sail test --compact tests/Feature/Models/ClosingReasonTest.php tests/Feature/Seeders/ClosingReasonSeederTest.php`
Expected: PASS.

- [ ] **Step 7: Portões e commit**

```bash
vendor/bin/sail test --compact && vendor/bin/phpstan analyse --no-progress && vendor/bin/pint --dirty --format agent
git add database app tests
git commit -m "feat: closing reasons table, model and seeder

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 2: Colunas de fechamento e encadeamento em `Conversation`

**Files:**
- Create: `database/migrations/2026_10_15_100100_add_closing_fields_to_conversations_table.php`
- Modify: `app/Models/Conversation.php`
- Modify: `database/factories/ConversationFactory.php`
- Test: `tests/Feature/Models/ConversationTest.php`

**Interfaces:**
- Consumes: `App\Models\ClosingReason` (Task 1).
- Produces: colunas `closing_reason_id`, `summary`, `closed_by_user_id`; relações `closingReason()`, `closedBy()`; scope `forContact(Contact $contact)`; `Conversation::previousOf(Conversation $conversation): Builder<Conversation>` (mesmo contato, `opened_at` menor, ordem `opened_at` desc e `id` desc). `ConversationFactory::closed()` passa a preencher motivo, resumo e quem fechou; novo estado `openedAt(CarbonImmutable $at)`.

- [ ] **Step 1: Escrever os testes que falham**

`tests/Feature/Models/ConversationTest.php`:

```php
<?php

use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\User;
use Carbon\CarbonImmutable;

it('lists previous conversations of the same contact newest first, breaking ties by id', function () {
    $contact = Contact::factory()->create();
    $noon = CarbonImmutable::parse('2026-10-15 12:00:00');

    $oldest = Conversation::factory()->for($contact)->closed()->openedAt($noon->subDays(30))->create();
    $sameMinuteA = Conversation::factory()->for($contact)->closed()->openedAt($noon->subDay())->create();
    $sameMinuteB = Conversation::factory()->for($contact)->closed()->openedAt($noon->subDay())->create();
    $current = Conversation::factory()->for($contact)->openedAt($noon)->create();
    Conversation::factory()->closed()->openedAt($noon->subDays(2))->create(); // outro contato

    expect(Conversation::previousOf($current)->pluck('id')->all())
        ->toBe([$sameMinuteB->id, $sameMinuteA->id, $oldest->id]);
});

it('does not list the conversation itself nor later ones', function () {
    $contact = Contact::factory()->create();
    $noon = CarbonImmutable::parse('2026-10-15 12:00:00');

    $earlier = Conversation::factory()->for($contact)->closed()->openedAt($noon->subHour())->create();
    $current = Conversation::factory()->for($contact)->closed()->openedAt($noon)->create();
    Conversation::factory()->for($contact)->openedAt($noon->addHour())->create();

    expect(Conversation::previousOf($current)->pluck('id')->all())->toBe([$earlier->id]);
});

it('stores who closed it, why and the summary', function () {
    $reason = ClosingReason::factory()->create(['name' => 'Contratou']);
    $user = User::factory()->create();
    $conversation = Conversation::factory()->closed()->create([
        'closing_reason_id' => $reason->id,
        'closed_by_user_id' => $user->id,
        'summary' => 'Fechou o transfer.',
    ]);

    expect($conversation->closingReason->name)->toBe('Contratou')
        ->and($conversation->closedBy?->id)->toBe($user->id)
        ->and($conversation->summary)->toBe('Fechou o transfer.');
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Models/ConversationTest.php`
Expected: FAIL ("Call to undefined method ... openedAt" ou coluna inexistente).

- [ ] **Step 3: Migration**

`database/migrations/2026_10_15_100100_add_closing_fields_to_conversations_table.php`:

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->foreignId('closing_reason_id')->nullable()->after('closed_at')->constrained()->restrictOnDelete();
            $table->text('summary')->nullable()->after('closing_reason_id');
            $table->foreignId('closed_by_user_id')->nullable()->after('summary')->constrained('users')->nullOnDelete();
            $table->index(['contact_id', 'opened_at']);
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropIndex(['contact_id', 'opened_at']);
            $table->dropConstrainedForeignId('closed_by_user_id');
            $table->dropColumn('summary');
            $table->dropConstrainedForeignId('closing_reason_id');
        });
    }
};
```

- [ ] **Step 4: Model**

Em `app/Models/Conversation.php`:

- No PHPDoc, acrescentar após `@property CarbonImmutable|null $closed_at`:

```php
 * @property int|null $closing_reason_id
 * @property string|null $summary
 * @property int|null $closed_by_user_id
```

e após `@property-read User|null $assignee`:

```php
 * @property-read ClosingReason|null $closingReason
 * @property-read User|null $closedBy
```

- No `#[Fillable]`, acrescentar `'closing_reason_id'`, `'summary'`, `'closed_by_user_id'` após `'closed_at'`.
- Após `assignee()`:

```php
    /**
     * @return BelongsTo<ClosingReason, $this>
     */
    public function closingReason(): BelongsTo
    {
        return $this->belongsTo(ClosingReason::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_user_id');
    }

    /**
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function forContact(Builder $query, Contact $contact): void
    {
        $query->where('contact_id', $contact->id);
    }

    /**
     * Earlier conversations of the same contact, newest first. The chain has no pointer:
     * it is the contact plus the opening date and time.
     *
     * @return Builder<Conversation>
     */
    public static function previousOf(Conversation $conversation): Builder
    {
        return static::query()
            ->where('contact_id', $conversation->contact_id)
            ->whereKeyNot($conversation->id)
            ->where('opened_at', '<=', $conversation->opened_at)
            ->where(fn (Builder $query) => $query
                ->where('opened_at', '<', $conversation->opened_at)
                ->orWhere('id', '<', $conversation->id))
            ->orderByDesc('opened_at')
            ->orderByDesc('id');
    }
```

- [ ] **Step 5: Factory**

Em `database/factories/ConversationFactory.php`, importar `App\Models\ClosingReason` e `Carbon\CarbonImmutable`, e substituir `closed()`:

```php
    public function closed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'closed_at' => now(),
            'closing_reason_id' => ClosingReason::factory(),
            'closed_by_user_id' => User::factory(),
            'summary' => fake()->sentence(10),
        ]);
    }

    public function openedAt(CarbonImmutable $at): static
    {
        return $this->state(fn (array $attributes): array => ['opened_at' => $at]);
    }
```

- [ ] **Step 6: Migrar e rodar**

Run: `vendor/bin/sail artisan migrate` e `vendor/bin/sail test --compact tests/Feature/Models/ConversationTest.php`
Expected: PASS.

- [ ] **Step 7: Suíte inteira, portões e commit**

Run: `vendor/bin/sail test --compact` (tudo deve continuar verde: `closed()` ainda satisfaz os testes atuais).

```bash
vendor/bin/phpstan analyse --no-progress && vendor/bin/pint --dirty --format agent
git add database app tests
git commit -m "feat: closing fields on conversations and previousOf chain by contact

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 3: `CloseConversation` com motivo e resumo

**Files:**
- Modify: `app/Actions/Atendimento/CloseConversation.php`
- Modify: `tests/Feature/Actions/ConversationOwnershipTest.php:94-115` (remover os dois testes de fechar/reabrir; eles voltam nas novas suítes)
- Modify: `app/Filament/Resources/Conversations/Tables/ConversationsTable.php` (ação da tabela)
- Modify: `tests/Feature/Filament/ConversationResourceTest.php:58-70,103-111`
- Modify: `database/seeders/DemoSeeder.php` (passo `close`)
- Modify: `app/Livewire/Chat/ConversationThread.php` (`closeAction`, versão mínima; a sugestão da IA entra na Task 7)
- Modify: `tests/Feature/Livewire/Chat/ConversationThreadTest.php:160-163`
- Create: `tests/Feature/Actions/CloseConversationTest.php`

**Interfaces:**
- Consumes: `ClosingReason` (Task 1), colunas (Task 2).
- Produces: `CloseConversation::handle(Conversation $conversation, User $actor, ClosingReason $reason, string $summary): void`; constante `CloseConversation::SUMMARY_MAX = 2000`.

- [ ] **Step 1: Escrever os testes que falham**

`tests/Feature/Actions/CloseConversationTest.php`:

```php
<?php

use App\Actions\Atendimento\CloseConversation;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\ClosingReason;
use App\Models\Conversation;
use App\Models\User;

function closeEvent(Conversation $conversation): ?string
{
    return $conversation->messages()->where('type', MessageType::Event)->latest('id')->value('body');
}

it('closes with reason, summary and actor, recording the reason in the event', function () {
    $actor = User::factory()->create(['name' => 'Claudio']);
    $reason = ClosingReason::factory()->create(['name' => 'Contratou']);
    $conversation = Conversation::factory()->assignedTo($actor)->create();

    app(CloseConversation::class)->handle($conversation, $actor, $reason, '  Fechou o transfer para o GP.  ');

    expect($conversation->isOpen())->toBeFalse()
        ->and($conversation->closing_reason_id)->toBe($reason->id)
        ->and($conversation->closed_by_user_id)->toBe($actor->id)
        ->and($conversation->summary)->toBe('Fechou o transfer para o GP.')
        ->and(closeEvent($conversation))->toBe('Claudio fechou a conversa: Contratou');
});

it('refuses to close a closed conversation', function () {
    app(CloseConversation::class)->handle(
        Conversation::factory()->closed()->create(),
        User::factory()->create(),
        ClosingReason::factory()->create(),
        'Resumo',
    );
})->throws(ConversationActionNotAllowed::class, 'A conversa já está fechada');

it('refuses an inactive reason', function () {
    app(CloseConversation::class)->handle(
        Conversation::factory()->create(),
        User::factory()->create(),
        ClosingReason::factory()->inactive()->create(),
        'Resumo',
    );
})->throws(ConversationActionNotAllowed::class, 'Motivo de fechamento inativo');

it('refuses an empty summary', function () {
    app(CloseConversation::class)->handle(
        Conversation::factory()->create(),
        User::factory()->create(),
        ClosingReason::factory()->create(),
        "   \n ",
    );
})->throws(ConversationActionNotAllowed::class, 'Informe o resumo do atendimento');

it('accepts a summary of exactly 2000 characters and refuses 2001', function () {
    $reason = ClosingReason::factory()->create();
    $actor = User::factory()->create();

    $ok = Conversation::factory()->create();
    app(CloseConversation::class)->handle($ok, $actor, $reason, str_repeat('a', 2000));
    expect($ok->isOpen())->toBeFalse();

    expect(fn () => app(CloseConversation::class)->handle(Conversation::factory()->create(), $actor, $reason, str_repeat('a', 2001)))
        ->toThrow(ConversationActionNotAllowed::class, 'O resumo pode ter no máximo 2000 caracteres');
});

it('does not close through a stale instance when another attendant closed it meanwhile', function () {
    $conversation = Conversation::factory()->create();
    $stale = Conversation::query()->findOrFail($conversation->id);
    $reason = ClosingReason::factory()->create();

    app(CloseConversation::class)->handle($conversation, User::factory()->create(), $reason, 'Primeiro');

    expect(fn () => app(CloseConversation::class)->handle($stale, User::factory()->create(), $reason, 'Segundo'))
        ->toThrow(ConversationActionNotAllowed::class);
    expect($conversation->refresh()->summary)->toBe('Primeiro');
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Actions/CloseConversationTest.php`
Expected: FAIL (assinatura antiga, "Too few arguments" ou tipo).

- [ ] **Step 3: Action**

`app/Actions/Atendimento/CloseConversation.php`:

```php
<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\ClosingReason;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CloseConversation
{
    use LocksConversation;

    public const int SUMMARY_MAX = 2000;

    public function __construct(private RecordConversationEvent $recordEvent) {}

    /**
     * Closing is final: the conversation never reopens. A new message from the contact
     * or "Reabrir" by the team starts a new conversation.
     */
    public function handle(Conversation $conversation, User $actor, ClosingReason $reason, string $summary): void
    {
        $summary = trim($summary);

        if ($summary === '') {
            throw new ConversationActionNotAllowed('Informe o resumo do atendimento');
        }

        if (mb_strlen($summary) > self::SUMMARY_MAX) {
            throw new ConversationActionNotAllowed('O resumo pode ter no máximo '.self::SUMMARY_MAX.' caracteres');
        }

        if (! $reason->is_active) {
            throw new ConversationActionNotAllowed('Motivo de fechamento inativo');
        }

        DB::transaction(function () use ($conversation, $actor, $reason, $summary): void {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isOpen()) {
                throw new ConversationActionNotAllowed('A conversa já está fechada');
            }

            $locked->forceFill([
                'closed_at' => now(),
                'closing_reason_id' => $reason->id,
                'closed_by_user_id' => $actor->id,
                'summary' => $summary,
            ])->save();

            $this->recordEvent->handle($locked, "{$actor->name} fechou a conversa: {$reason->name}");
        });

        $conversation->refresh();
    }
}
```

- [ ] **Step 4: Ajustar os chamadores**

1. `tests/Feature/Actions/ConversationOwnershipTest.php`: apagar os testes `closes and reopens a conversation, reopening without attendant` e `refuses to close a closed conversation and to reopen an open one` e os `use` de `CloseConversation` e `ReopenConversation` que ficarem sem uso.

2. `app/Filament/Resources/Conversations/Tables/ConversationsTable.php`: substituir a ação `toggleClosed` por uma ação `close` com formulário (sem sugestão de IA no painel administrativo). Remover o `use` de `ReopenConversation` (o de `Heroicon` continua em uso); importar `App\Models\ClosingReason`, `Filament\Forms\Components\Select`, `Filament\Forms\Components\Textarea`, `Filament\Notifications\Notification`, `App\Exceptions\Atendimento\ConversationActionNotAllowed`:

```php
                Action::make('close')
                    ->label('Fechar')
                    ->icon(Heroicon::OutlinedLockClosed)
                    ->visible(fn (Conversation $record): bool => $record->isOpen())
                    ->modalHeading('Fechar conversa')
                    ->modalSubmitActionLabel('Fechar conversa')
                    ->schema([
                        Select::make('closing_reason_id')
                            ->label('Motivo')
                            ->options(fn (): array => ClosingReason::query()->active()->ordered()->pluck('name', 'id')->all())
                            ->required(),
                        Textarea::make('summary')
                            ->label('Resumo do atendimento')
                            ->rows(5)
                            ->required()
                            ->maxLength(CloseConversation::SUMMARY_MAX),
                    ])
                    ->action(function (Conversation $record, array $data): void {
                        /** @var User $actor */
                        $actor = auth()->user();
                        $reason = ClosingReason::query()->findOrFail((int) $data['closing_reason_id']);

                        try {
                            app(CloseConversation::class)->handle($record, $actor, $reason, (string) $data['summary']);
                        } catch (ConversationActionNotAllowed $exception) {
                            Notification::make()->danger()->title($exception->getMessage())->send();
                        }
                    }),
```

3. `tests/Feature/Filament/ConversationResourceTest.php`: substituir `closes and reopens a conversation from the table` e `records events when closing and reopening from the table` por:

```php
it('closes a conversation from the table with reason and summary', function () {
    $conversation = Conversation::factory()->create();
    $reason = ClosingReason::factory()->create(['name' => 'Sem resposta']);

    Livewire::test(ListConversations::class)
        ->callAction(TestAction::make('close')->table($conversation), data: [
            'closing_reason_id' => $reason->id,
            'summary' => 'Cliente não respondeu.',
        ])
        ->assertHasNoFormErrors();

    $conversation->refresh();
    expect($conversation->closed_at)->not->toBeNull()
        ->and($conversation->closing_reason_id)->toBe($reason->id)
        ->and($conversation->summary)->toBe('Cliente não respondeu.')
        ->and($conversation->messages()->where('type', MessageType::Event)->value('body'))->toEndWith(': Sem resposta');
});

it('requires reason and summary to close from the table', function () {
    Livewire::test(ListConversations::class)
        ->callAction(TestAction::make('close')->table(Conversation::factory()->create()), data: [
            'closing_reason_id' => null,
            'summary' => '',
        ])
        ->assertHasFormErrors(['closing_reason_id' => 'required', 'summary' => 'required']);
});

it('hides the close action on closed conversations', function () {
    Livewire::test(ListConversations::class)
        ->assertActionHidden(TestAction::make('close')->table(Conversation::factory()->closed()->create()));
});
```

   e acrescentar `use App\Models\ClosingReason;` no topo.

4. `database/seeders/DemoSeeder.php`: o passo `close` passa a ter quatro argumentos `[dia, hora, 'close', usuário, motivo, resumo]`:

```php
                'close' => app(CloseConversation::class)->handle(
                    $conversation,
                    $this->users[(string) $step[3]],
                    ClosingReason::query()->where('name', (string) $step[4])->firstOrFail(),
                    (string) $step[5],
                ),
```

   importar `App\Models\ClosingReason`; em `run()`, `$this->callSilent([StageSeeder::class, RoleSeeder::class, ClosingReasonSeeder::class]);`; e o passo da Juliana vira `[-8, '18:00', 'close', 'aliah', 'Preço', 'Pediu orçamento BH → Ouro Preto para duas pessoas, ida sábado e volta domingo. Achou R$ 890 acima do esperado e disse que ia pensar. Sem retorno.']`.

5. `app/Livewire/Chat/ConversationThread.php`: `closeAction` mínima com formulário (a Task 7 acrescenta a sugestão). Importar `App\Models\ClosingReason` e `Filament\Forms\Components\Textarea`:

```php
    public function closeAction(): Action
    {
        return Action::make('close')
            ->label('Fechar')
            ->icon(Heroicon::OutlinedXMark)
            ->color('danger')
            ->modalHeading('Fechar conversa')
            ->modalSubmitActionLabel('Fechar conversa')
            ->visible(fn (): bool => $this->isActiveWithAttendant())
            ->schema([
                Select::make('closing_reason_id')
                    ->label('Motivo')
                    ->options(fn (): array => ClosingReason::query()->active()->ordered()->pluck('name', 'id')->all())
                    ->required(),
                Textarea::make('summary')
                    ->label('Resumo do atendimento')
                    ->rows(6)
                    ->required()
                    ->maxLength(CloseConversation::SUMMARY_MAX),
            ])
            ->action(function (array $data): void {
                $reason = ClosingReason::query()->findOrFail((int) $data['closing_reason_id']);
                $summary = (string) $data['summary'];

                $this->perform(
                    fn (Conversation $conversation, User $user) => app(CloseConversation::class)->handle($conversation, $user, $reason, $summary),
                    'Conversa fechada',
                );
            });
    }
```

6. `tests/Feature/Livewire/Chat/ConversationThreadTest.php`, em `runs the header actions`: trocar

```php
    thread($pending)->callAction('close');
    expect($pending->refresh()->isOpen())->toBeFalse();

    thread($pending)->callAction('reopen');
    expect($pending->refresh()->isOpen())->toBeTrue()
        ->and($pending->assigned_user_id)->toBeNull();

    thread($pending)->callAction('accept');
    thread($pending)->callAction('returnToPending');
    expect($pending->refresh()->assigned_user_id)->toBeNull();
```

   por

```php
    thread($pending)->callAction('returnToPending');
    expect($pending->refresh()->assigned_user_id)->toBeNull();

    thread($pending)->callAction('accept');
    $reason = ClosingReason::factory()->create();
    thread($pending)->callAction('close', data: ['closing_reason_id' => $reason->id, 'summary' => 'Encerrado.']);
    expect($pending->refresh()->isOpen())->toBeFalse()
        ->and($pending->closing_reason_id)->toBe($reason->id);
```

   e importar `App\Models\ClosingReason`. O trecho `thread($pending)->callAction('reopen')` sai daqui; a Task 5 cobre o novo Reabrir.

- [ ] **Step 5: Rodar a suíte inteira**

Run: `vendor/bin/sail test --compact`
Expected: PASS (o passo `close` da Juliana já traz motivo e resumo).

- [ ] **Step 6: Portões e commit**

```bash
vendor/bin/phpstan analyse --no-progress && vendor/bin/pint --dirty --format agent && npm run build
git add app database tests public/build
git commit -m "feat: closing a conversation requires a reason and a summary

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 4: `OpenConversation` e `RecordInboundMessage` sem reabertura

**Files:**
- Create: `app/Actions/Atendimento/OpenConversation.php`
- Modify: `app/Actions/Atendimento/RecordInboundMessage.php`
- Modify: `tests/Feature/Actions/RecordMessagesTest.php:42-52,78-88`
- Modify: `database/seeders/DemoSeeder.php` (criação da conversa)
- Create: `tests/Feature/Actions/OpenConversationTest.php`

**Interfaces:**
- Produces: `OpenConversation::handle(Contact $contact, Stage $stage): Conversation` (cria aberta, sem atendente, `opened_at` agora, `position` ao final da etapa, evento "Conversa aberta"; lança `ConversationActionNotAllowed('O contato já tem uma conversa aberta')`). `RecordInboundMessage::handle()` lança `ConversationActionNotAllowed('A conversa está fechada')` em conversa fechada.

- [ ] **Step 1: Escrever os testes que falham**

`tests/Feature/Actions/OpenConversationTest.php`:

```php
<?php

use App\Actions\Atendimento\OpenConversation;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;

it('opens a conversation at the end of the stage with an event', function () {
    $stage = Stage::factory()->create();
    Conversation::factory()->for($stage)->create(['position' => 0]);
    $contact = Contact::factory()->create();

    $conversation = app(OpenConversation::class)->handle($contact, $stage);

    expect($conversation->contact_id)->toBe($contact->id)
        ->and($conversation->stage_id)->toBe($stage->id)
        ->and($conversation->assigned_user_id)->toBeNull()
        ->and($conversation->isOpen())->toBeTrue()
        ->and($conversation->position)->toBe(1)
        ->and($conversation->unread_count)->toBe(0)
        ->and($conversation->messages()->where('type', MessageType::Event)->value('body'))->toBe('Conversa aberta');
});

it('opens a new conversation for a contact whose previous one is closed', function () {
    $contact = Contact::factory()->create();
    $closed = Conversation::factory()->for($contact)->closed()->create();

    $conversation = app(OpenConversation::class)->handle($contact, Stage::factory()->create());

    expect($conversation->id)->not->toBe($closed->id)
        ->and($closed->refresh()->isOpen())->toBeFalse()
        ->and(Conversation::previousOf($conversation)->pluck('id')->all())->toBe([$closed->id]);
});

it('refuses to open when the contact already has an open conversation', function () {
    $contact = Contact::factory()->create();
    Conversation::factory()->for($contact)->create();

    app(OpenConversation::class)->handle($contact, Stage::factory()->create());
})->throws(ConversationActionNotAllowed::class, 'O contato já tem uma conversa aberta');
```

Em `tests/Feature/Actions/RecordMessagesTest.php`, substituir `reopens a closed conversation as pending when the customer writes` por:

```php
it('refuses customer messages on a closed conversation', function () {
    $conversation = Conversation::factory()->closed()->create();

    app(RecordInboundMessage::class)->handle($conversation, 'Oi, voltei');
})->throws(ConversationActionNotAllowed::class, 'A conversa está fechada');
```

e `reopens a conversation closed meanwhile even through a stale instance` por:

```php
it('refuses customer messages through a stale instance when the conversation was closed meanwhile', function () {
    $conversation = Conversation::factory()->assignedTo(User::factory()->create())->create();
    $stale = Conversation::query()->findOrFail($conversation->id);
    $conversation->forceFill(['closed_at' => now()])->save();

    expect(fn () => app(RecordInboundMessage::class)->handle($stale, 'Oi, ainda estão aí?'))
        ->toThrow(ConversationActionNotAllowed::class);
    expect($conversation->refresh()->messages()->count())->toBe(0);
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Actions/OpenConversationTest.php tests/Feature/Actions/RecordMessagesTest.php`
Expected: FAIL (classe inexistente; reabertura ainda acontece).

- [ ] **Step 3: Implementar**

`app/Actions/Atendimento/OpenConversation.php`:

```php
<?php

namespace App\Actions\Atendimento;

use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use Illuminate\Support\Facades\DB;

class OpenConversation
{
    public function __construct(private RecordConversationEvent $recordEvent) {}

    /**
     * Start a new conversation for the contact. Closed conversations stay closed; a returning
     * contact gets a fresh one, chained to the earlier ones by contact and opening time.
     */
    public function handle(Contact $contact, Stage $stage): Conversation
    {
        return DB::transaction(function () use ($contact, $stage): Conversation {
            Contact::query()->lockForUpdate()->findOrFail($contact->id);

            if (Conversation::query()->open()->where('contact_id', $contact->id)->exists()) {
                throw new ConversationActionNotAllowed('O contato já tem uma conversa aberta');
            }

            $conversation = Conversation::query()->create([
                'contact_id' => $contact->id,
                'stage_id' => $stage->id,
                'assigned_user_id' => null,
                'last_message_preview' => null,
                'last_message_at' => null,
                'unread_count' => 0,
                'opened_at' => now(),
                'closed_at' => null,
                'closing_reason_id' => null,
                'summary' => null,
                'closed_by_user_id' => null,
            ]);

            $this->recordEvent->handle($conversation, 'Conversa aberta');

            return $conversation;
        });
    }
}
```

(`position` fica por conta do `creating` do model, que coloca ao final da etapa.)

`app/Actions/Atendimento/RecordInboundMessage.php`: substituir o bloco

```php
            if (! $locked->isOpen()) {
                $locked->forceFill(['closed_at' => null, 'assigned_user_id' => null])->save();
                $this->recordEvent->handle($locked, 'Conversa reaberta pelo cliente');
            }
```

por

```php
            if (! $locked->isOpen()) {
                throw new ConversationActionNotAllowed('A conversa está fechada');
            }
```

importar `App\Exceptions\Atendimento\ConversationActionNotAllowed`, remover o construtor e o `use` de `RecordConversationEvent` (ficam sem uso), e atualizar o PHPDoc do método para `Store a customer message. Closed conversations refuse it: the caller opens a new one.`

`database/seeders/DemoSeeder.php`, em `play()`: substituir

```php
            $conversation ??= Conversation::query()->create([
                'contact_id' => $contact->id,
                'stage_id' => $this->stage('SDR')->id,
                'assigned_user_id' => null,
                'last_message_preview' => null,
                'last_message_at' => null,
                'unread_count' => 0,
                'closed_at' => null,
            ]);
```

por

```php
            if ($conversation === null || ! $conversation->isOpen()) {
                $conversation = app(OpenConversation::class)->handle($contact, $this->stage('SDR'));
            }
```

importar `App\Actions\Atendimento\OpenConversation`; o `use App\Models\Conversation;` continua necessário pelo tipo da variável (`?Conversation`): declarar `/** @var Conversation|null $conversation */` acima de `$conversation = null;`.

- [ ] **Step 4: Rodar e ver passar**

Run: `vendor/bin/sail test --compact`
Expected: PASS (o `DemoSeederTest` conta eventos "Conversa aberta" como eventos, sem mudar as contagens de conversas).

- [ ] **Step 5: Portões e commit**

```bash
vendor/bin/phpstan analyse --no-progress && vendor/bin/pint --dirty --format agent
git add app database tests
git commit -m "feat: OpenConversation action; inbound messages no longer reopen closed conversations

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 5: `ReopenConversation` cria uma conversa nova; Chat abre a nova

**Files:**
- Modify: `app/Actions/Atendimento/ReopenConversation.php`
- Modify: `app/Livewire/Chat/ConversationThread.php` (`reopenAction`)
- Modify: `tests/Feature/Livewire/Chat/ConversationThreadTest.php`
- Create: `tests/Feature/Actions/ReopenConversationTest.php`

**Interfaces:**
- Consumes: `OpenConversation` (Task 4), `Stage::firstHumanStage()`.
- Produces: `ReopenConversation::handle(Conversation $closed, User $actor): Conversation` (devolve a conversa nova).

- [ ] **Step 1: Escrever os testes que falham**

`tests/Feature/Actions/ReopenConversationTest.php`:

```php
<?php

use App\Actions\Atendimento\ReopenConversation;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;

beforeEach(function () {
    $this->ai = Stage::factory()->handledByAi()->create(['position' => 0]);
    $this->human = Stage::factory()->create(['position' => 1]);
});

it('starts a new pending conversation in the first human stage and leaves the old one closed', function () {
    $actor = User::factory()->create(['name' => 'Felipe']);
    $contact = Contact::factory()->create();
    $closed = Conversation::factory()->for($contact)->closed()->create(['summary' => 'Resumo antigo']);
    $closedEvents = $closed->messages()->count();

    $new = app(ReopenConversation::class)->handle($closed, $actor);

    expect($new->id)->not->toBe($closed->id)
        ->and($new->contact_id)->toBe($contact->id)
        ->and($new->stage_id)->toBe($this->human->id)
        ->and($new->assigned_user_id)->toBeNull()
        ->and($new->isOpen())->toBeTrue()
        ->and($new->messages()->where('type', MessageType::Event)->latest('id')->value('body'))->toBe('Felipe reabriu o atendimento')
        ->and($closed->refresh()->isOpen())->toBeFalse()
        ->and($closed->summary)->toBe('Resumo antigo')
        ->and($closed->messages()->count())->toBe($closedEvents);
});

it('refuses to reopen an open conversation', function () {
    app(ReopenConversation::class)->handle(Conversation::factory()->create(), User::factory()->create());
})->throws(ConversationActionNotAllowed::class, 'A conversa ainda está aberta');

it('refuses when the contact already has an open conversation', function () {
    $contact = Contact::factory()->create();
    $closed = Conversation::factory()->for($contact)->closed()->create();
    Conversation::factory()->for($contact)->create();

    app(ReopenConversation::class)->handle($closed, User::factory()->create());
})->throws(ConversationActionNotAllowed::class, 'O contato já tem uma conversa aberta');

it('refuses without an active human stage', function () {
    $this->human->update(['is_active' => false]);

    app(ReopenConversation::class)->handle(Conversation::factory()->closed()->create(), User::factory()->create());
})->throws(ConversationActionNotAllowed::class, 'Nenhuma etapa de atendimento humano ativa');
```

Em `tests/Feature/Livewire/Chat/ConversationThreadTest.php`, acrescentar ao fim:

```php
it('reopening opens a new conversation and selects it', function () {
    Stage::factory()->create(['position' => 0]);
    $closed = Conversation::factory()->closed()->create();

    thread($closed)
        ->callAction('reopen')
        ->assertDispatched('conversation-updated')
        ->assertDispatched('conversation-selected');

    $new = Conversation::query()->open()->where('contact_id', $closed->contact_id)->firstOrFail();
    expect($new->id)->not->toBe($closed->id)
        ->and($closed->refresh()->isOpen())->toBeFalse();
});

it('reopening a contact with an open conversation notifies and selects the open one', function () {
    Stage::factory()->create(['position' => 0]);
    $closed = Conversation::factory()->closed()->create();
    $open = Conversation::factory()->for($closed->contact)->create();

    thread($closed)
        ->callAction('reopen')
        ->assertNotified('O contato já tem uma conversa aberta')
        ->assertDispatched('conversation-selected', conversationId: $open->id);

    expect(Conversation::query()->where('contact_id', $closed->contact_id)->count())->toBe(2);
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Actions/ReopenConversationTest.php tests/Feature/Livewire/Chat/ConversationThreadTest.php`
Expected: FAIL (a action ainda reabre o mesmo registro).

- [ ] **Step 3: Action**

`app/Actions/Atendimento/ReopenConversation.php`:

```php
<?php

namespace App\Actions\Atendimento;

use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReopenConversation
{
    public function __construct(
        private OpenConversation $openConversation,
        private RecordConversationEvent $recordEvent,
    ) {}

    /**
     * "Reabrir" never touches the closed conversation: it starts a new one for the same contact,
     * pending in the first human stage, so the team can talk again.
     */
    public function handle(Conversation $closed, User $actor): Conversation
    {
        if ($closed->isOpen()) {
            throw new ConversationActionNotAllowed('A conversa ainda está aberta');
        }

        $humanStage = Stage::firstHumanStage()
            ?? throw new ConversationActionNotAllowed('Nenhuma etapa de atendimento humano ativa');

        $contact = Contact::query()->findOrFail($closed->contact_id);

        return DB::transaction(function () use ($contact, $actor, $humanStage): Conversation {
            $conversation = $this->openConversation->handle($contact, $humanStage);
            $this->recordEvent->handle($conversation, "{$actor->name} reabriu o atendimento");

            return $conversation;
        });
    }
}
```

- [ ] **Step 4: Chat**

Em `app/Livewire/Chat/ConversationThread.php`, substituir `reopenAction`:

```php
    public function reopenAction(): Action
    {
        return Action::make('reopen')
            ->label('Reabrir')
            ->icon(Heroicon::OutlinedLockOpen)
            ->visible(fn (): bool => $this->conversation !== null && ! $this->conversation->isOpen())
            ->action(function (): void {
                $conversation = $this->conversation;

                if ($conversation === null) {
                    return;
                }

                try {
                    $new = app(ReopenConversation::class)->handle($conversation, $this->currentUser());
                } catch (ConversationActionNotAllowed $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    $open = Conversation::query()->open()->where('contact_id', $conversation->contact_id)->first();

                    if ($open !== null) {
                        $this->dispatch('conversation-selected', conversationId: $open->id);
                    }

                    return;
                }

                Notification::make()->success()->title('Novo atendimento aberto')->send();
                $this->dispatch('conversation-updated');
                $this->dispatch('conversation-selected', conversationId: $new->id);
            });
    }
```

- [ ] **Step 5: Rodar e ver passar**

Run: `vendor/bin/sail test --compact`
Expected: PASS.

- [ ] **Step 6: Portões e commit**

```bash
vendor/bin/phpstan analyse --no-progress && vendor/bin/pint --dirty --format agent && npm run build
git add app tests public/build
git commit -m "feat: reopening starts a new conversation for the contact

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 6: Sugestão de resumo pela IA (serviço, SDK, Action)

**Files:**
- Modify: `composer.json` (via `composer require anthropic-ai/sdk`)
- Modify: `config/services.php`, `.env.example`
- Create: `app/Services/Ai/ConversationSummarizer.php`, `app/Services/Ai/SummaryUnavailable.php`, `app/Services/Ai/ClaudeConversationSummarizer.php`, `app/Services/Ai/NullConversationSummarizer.php`
- Create: `tests/Support/FakeConversationSummarizer.php`
- Modify: `app/Providers/AppServiceProvider.php`
- Create: `app/Actions/Atendimento/SuggestConversationSummary.php`
- Test: `tests/Feature/Actions/SuggestConversationSummaryTest.php`, `tests/Feature/Services/ConversationSummarizerBindingTest.php`

**Interfaces:**
- Produces: `ConversationSummarizer::summarize(string $transcript): string` (lança `SummaryUnavailable`); `SuggestConversationSummary::handle(Conversation $conversation): ?string`; `SuggestConversationSummary::transcriptOf(Conversation $conversation): string` (pública, estática, para teste); `Tests\Support\FakeConversationSummarizer` com `__construct(?string $summary)` (nulo = lança).

- [ ] **Step 1: Instalar o SDK**

Run no host: `composer require anthropic-ai/sdk`
Expected: `composer.json` ganha `"anthropic-ai/sdk": "^0.51"` (ou a versão atual do packagist; não fixar abaixo da que o central usa, 0.51).

- [ ] **Step 2: Escrever os testes que falham**

`tests/Support/FakeConversationSummarizer.php`:

```php
<?php

namespace Tests\Support;

use App\Services\Ai\ConversationSummarizer;
use App\Services\Ai\SummaryUnavailable;

final class FakeConversationSummarizer implements ConversationSummarizer
{
    public ?string $lastTranscript = null;

    public function __construct(private ?string $summary) {}

    public function summarize(string $transcript): string
    {
        $this->lastTranscript = $transcript;

        return $this->summary ?? throw new SummaryUnavailable('fake');
    }
}
```

`tests/Feature/Actions/SuggestConversationSummaryTest.php`:

```php
<?php

use App\Actions\Atendimento\SuggestConversationSummary;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Ai\ConversationSummarizer;
use Tests\Support\FakeConversationSummarizer;

function fakeSummarizer(?string $summary): FakeConversationSummarizer
{
    $fake = new FakeConversationSummarizer($summary);
    app()->instance(ConversationSummarizer::class, $fake);

    return $fake;
}

it('returns the suggestion built from the transcript without events', function () {
    $fake = fakeSummarizer('Cliente pediu transfer e fechou.');
    $user = User::factory()->create(['name' => 'Ingrid']);
    $conversation = Conversation::factory()->create();
    Message::factory()->for($conversation)->create(['body' => 'Oi, preciso de um transfer']);
    Message::factory()->for($conversation)->outbound($user)->create(['body' => 'Claro! Para quando?']);
    Message::factory()->for($conversation)->ai()->create(['body' => 'Sou a Bela']);
    Message::factory()->for($conversation)->note()->create(['body' => 'Lead quente', 'sender_name' => 'Bela']);
    Message::factory()->for($conversation)->event()->create(['body' => 'Ingrid aceitou o atendimento']);

    $suggestion = app(SuggestConversationSummary::class)->handle($conversation);

    expect($suggestion)->toBe('Cliente pediu transfer e fechou.')
        ->and($fake->lastTranscript)->toContain('Cliente: Oi, preciso de um transfer')
        ->and($fake->lastTranscript)->toContain('Ingrid: Claro! Para quando?')
        ->and($fake->lastTranscript)->toContain('Bela (IA): Sou a Bela')
        ->and($fake->lastTranscript)->toContain('Nota interna (Bela): Lead quente')
        ->and($fake->lastTranscript)->not->toContain('aceitou o atendimento');
});

it('returns null when the summarizer fails', function () {
    fakeSummarizer(null);
    $conversation = Conversation::factory()->create();
    Message::factory()->for($conversation)->create();

    expect(app(SuggestConversationSummary::class)->handle($conversation))->toBeNull();
});

it('returns null without calling the model when there are no messages', function () {
    $fake = fakeSummarizer('nunca');

    expect(app(SuggestConversationSummary::class)->handle(Conversation::factory()->create()))->toBeNull()
        ->and($fake->lastTranscript)->toBeNull();
});

it('keeps only the last 60000 characters of a huge transcript and skips blank bodies', function () {
    $fake = fakeSummarizer('ok');
    $conversation = Conversation::factory()->create();
    Message::factory()->for($conversation)->create(['body' => '   ']);
    foreach (range(1, 40) as $i) {
        Message::factory()->for($conversation)->create(['body' => str_repeat("m{$i} ", 500)]);
    }

    app(SuggestConversationSummary::class)->handle($conversation);

    expect(mb_strlen((string) $fake->lastTranscript))->toBeLessThanOrEqual(60000)
        ->and($fake->lastTranscript)->toContain('m40 ')
        ->and($fake->lastTranscript)->not->toContain("Cliente: \n");
});
```

`tests/Feature/Services/ConversationSummarizerBindingTest.php`:

```php
<?php

use App\Services\Ai\ClaudeConversationSummarizer;
use App\Services\Ai\ConversationSummarizer;
use App\Services\Ai\NullConversationSummarizer;
use App\Services\Ai\SummaryUnavailable;

it('binds the null summarizer without an api key', function () {
    config()->set('services.anthropic.key', '');

    $summarizer = app(ConversationSummarizer::class);

    expect($summarizer)->toBeInstanceOf(NullConversationSummarizer::class)
        ->and(fn () => $summarizer->summarize('x'))->toThrow(SummaryUnavailable::class);
});

it('binds the claude summarizer with an api key', function () {
    config()->set('services.anthropic.key', 'sk-ant-test');

    expect(app(ConversationSummarizer::class))->toBeInstanceOf(ClaudeConversationSummarizer::class);
});
```

- [ ] **Step 3: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Actions/SuggestConversationSummaryTest.php tests/Feature/Services/ConversationSummarizerBindingTest.php`
Expected: FAIL (interfaces inexistentes).

- [ ] **Step 4: Configuração**

`config/services.php`, acrescentar antes de `'slack'`:

```php
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'summary_model' => env('ANTHROPIC_SUMMARY_MODEL', 'claude-haiku-5-5'),
    ],
```

`.env.example`, ao fim:

```
ANTHROPIC_API_KEY=
ANTHROPIC_SUMMARY_MODEL=claude-haiku-5-5
```

- [ ] **Step 5: Serviço**

`app/Services/Ai/ConversationSummarizer.php`:

```php
<?php

namespace App\Services\Ai;

interface ConversationSummarizer
{
    /**
     * Summarize a conversation transcript in a few lines of Portuguese.
     *
     * @throws SummaryUnavailable when the model is not configured or fails
     */
    public function summarize(string $transcript): string;
}
```

`app/Services/Ai/SummaryUnavailable.php`:

```php
<?php

namespace App\Services\Ai;

use RuntimeException;

class SummaryUnavailable extends RuntimeException {}
```

`app/Services/Ai/NullConversationSummarizer.php`:

```php
<?php

namespace App\Services\Ai;

/**
 * Bound when no AI key is configured: the attendant writes the summary from scratch.
 */
final class NullConversationSummarizer implements ConversationSummarizer
{
    public function summarize(string $transcript): string
    {
        throw new SummaryUnavailable('Modelo de resumo não configurado');
    }
}
```

`app/Services/Ai/ClaudeConversationSummarizer.php`:

```php
<?php

namespace App\Services\Ai;

use Anthropic\Client;
use Throwable;

final class ClaudeConversationSummarizer implements ConversationSummarizer
{
    private const int MAX_TOKENS = 600;

    public function __construct(private Client $client, private string $model) {}

    public function summarize(string $transcript): string
    {
        try {
            $message = $this->client->messages->create(
                model: $this->model,
                maxTokens: self::MAX_TOKENS,
                system: [['type' => 'text', 'text' => self::systemPrompt()]],
                messages: [['role' => 'user', 'content' => [['type' => 'text', 'text' => $transcript]]]],
                outputConfig: ['effort' => 'low'],
            );
        } catch (Throwable $exception) {
            throw new SummaryUnavailable($exception->getMessage(), previous: $exception);
        }

        $text = trim((string) (collect($message->content)->firstWhere('type', 'text')?->text ?? ''));

        if ($text === '') {
            throw new SummaryUnavailable('Resposta vazia do modelo');
        }

        return $text;
    }

    public static function systemPrompt(): string
    {
        return <<<'PROMPT'
Você resume atendimentos de uma empresa de transfer executivo (Seu Transfer) para a equipe comercial.
Receberá a transcrição de uma conversa de WhatsApp entre o cliente, a assistente Bela (IA) e os atendentes.
Escreva um resumo em português, em até cinco linhas, cobrindo nesta ordem:
1. Demanda: serviço pedido, datas, trajeto, quantidade de pessoas e bagagem.
2. Situação final: contratou, desistiu, ficou de responder, ou outro desfecho.
3. Pendências ou combinados importantes (pagamento, horários, contrato).
Não invente dados que não estejam na conversa. Não use saudações nem comentários sobre a transcrição.
PROMPT;
    }
}
```

`app/Providers/AppServiceProvider.php`, em `register()`:

```php
        $this->app->singleton(AnthropicClient::class, fn (): AnthropicClient => new AnthropicClient(
            apiKey: (string) config('services.anthropic.key'),
            requestOptions: ['timeout' => 20, 'maxRetries' => 1],
        ));

        $this->app->bind(ConversationSummarizer::class, function (Application $app): ConversationSummarizer {
            if ((string) config('services.anthropic.key') === '') {
                return new NullConversationSummarizer;
            }

            return new ClaudeConversationSummarizer($app->make(AnthropicClient::class), (string) config('services.anthropic.summary_model'));
        });
```

com os imports `Anthropic\Client as AnthropicClient`, `App\Services\Ai\ClaudeConversationSummarizer`, `App\Services\Ai\ConversationSummarizer`, `App\Services\Ai\NullConversationSummarizer`, `Illuminate\Contracts\Foundation\Application`. Se o construtor de `Anthropic\Client` da versão instalada não aceitar `requestOptions` com `timeout`, conferir em `vendor/anthropic-ai/sdk/src/Client.php` o nome do parâmetro e usar o que existir; o central (`2026-apptransfer-mobile/app/Providers/AppServiceProvider.php:94`) passa `requestOptions: ['transporter' => ..., 'maxRetries' => 1]`.

- [ ] **Step 6: Action**

`app/Actions/Atendimento/SuggestConversationSummary.php`:

```php
<?php

namespace App\Actions\Atendimento;

use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Ai\ConversationSummarizer;
use App\Services\Ai\SummaryUnavailable;

class SuggestConversationSummary
{
    public const int TRANSCRIPT_MAX_CHARS = 60000;

    public function __construct(private ConversationSummarizer $summarizer) {}

    /**
     * Ask the model for a closing summary. Null means "no suggestion": the attendant writes it.
     */
    public function handle(Conversation $conversation): ?string
    {
        $transcript = self::transcriptOf($conversation);

        if ($transcript === '') {
            return null;
        }

        try {
            return $this->summarizer->summarize($transcript);
        } catch (SummaryUnavailable) {
            return null;
        }
    }

    /**
     * Customer, attendant, AI and internal notes, with author and time; events left out.
     * Only the tail fits when the conversation is huge.
     */
    public static function transcriptOf(Conversation $conversation): string
    {
        $lines = $conversation->messages()
            ->whereIn('type', [MessageType::Inbound, MessageType::Outbound, MessageType::Ai, MessageType::Note])
            ->orderBy('id')
            ->get()
            ->map(fn (Message $message): ?string => self::line($message))
            ->filter()
            ->implode("\n");

        return mb_strlen($lines) > self::TRANSCRIPT_MAX_CHARS
            ? mb_substr($lines, -self::TRANSCRIPT_MAX_CHARS)
            : $lines;
    }

    private static function line(Message $message): ?string
    {
        $body = trim($message->body);

        if ($body === '') {
            return null;
        }

        $author = match ($message->type) {
            MessageType::Inbound => 'Cliente',
            MessageType::Ai => ($message->sender_name ?? 'IA').' (IA)',
            MessageType::Note => 'Nota interna ('.($message->sender_name ?? 'Equipe').')',
            default => $message->sender_name ?? 'Atendente',
        };

        return sprintf('[%s] %s: %s', $message->created_at?->format('d/m/Y H:i') ?? '', $author, $body);
    }
}
```

- [ ] **Step 7: Rodar e ver passar**

Run: `vendor/bin/sail test --compact tests/Feature/Actions/SuggestConversationSummaryTest.php tests/Feature/Services/ConversationSummarizerBindingTest.php`
Expected: PASS.

- [ ] **Step 8: Portões e commit**

```bash
vendor/bin/sail test --compact && vendor/bin/phpstan analyse --no-progress && vendor/bin/pint --dirty --format agent
git add composer.json composer.lock config .env.example app tests
git commit -m "feat: AI-suggested closing summary via Claude with null fallback

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 7: Modal de fechamento no Chat com a sugestão

**Files:**
- Modify: `app/Livewire/Chat/ConversationThread.php` (`closeAction`)
- Create: `tests/Feature/Livewire/Chat/CloseConversationModalTest.php`

**Interfaces:**
- Consumes: `SuggestConversationSummary` (Task 6), `CloseConversation` (Task 3).
- Produces: propriedade pública `bool $summarySuggestionFailed` em `ConversationThread`.

- [ ] **Step 1: Escrever os testes que falham**

`tests/Feature/Livewire/Chat/CloseConversationModalTest.php`:

```php
<?php

use App\Livewire\Chat\ConversationThread;
use App\Models\ClosingReason;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Ai\ConversationSummarizer;
use Livewire\Livewire;
use Tests\Support\FakeConversationSummarizer;

beforeEach(function () {
    $this->me = loginAsAttendant();
    $this->conversation = Conversation::factory()->assignedTo($this->me)->create();
    Message::factory()->for($this->conversation)->create(['body' => 'Quero um transfer']);
});

it('prefills the summary with the ai suggestion', function () {
    app()->instance(ConversationSummarizer::class, new FakeConversationSummarizer('Cliente quer um transfer.'));

    Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
        ->mountAction('close')
        ->assertActionDataSet(['summary' => 'Cliente quer um transfer.'])
        ->assertSet('summarySuggestionFailed', false)
        ->assertSee('Sugestão gerada pela IA');
});

it('leaves the summary empty with a notice when the suggestion fails', function () {
    app()->instance(ConversationSummarizer::class, new FakeConversationSummarizer(null));

    Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
        ->mountAction('close')
        ->assertActionDataSet(['summary' => ''])
        ->assertSet('summarySuggestionFailed', true)
        ->assertSee('Não foi possível gerar a sugestão');
});

it('closes with the edited summary and the chosen reason', function () {
    app()->instance(ConversationSummarizer::class, new FakeConversationSummarizer('Sugestão'));
    $reason = ClosingReason::factory()->create(['name' => 'Contratou']);
    ClosingReason::factory()->inactive()->create(['name' => 'Inativo']);

    Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
        ->mountAction('close')
        ->assertDontSee('Inativo')
        ->callAction('close', data: ['closing_reason_id' => $reason->id, 'summary' => 'Texto editado'])
        ->assertHasNoFormErrors()
        ->assertNotified('Conversa fechada');

    $this->conversation->refresh();
    expect($this->conversation->isOpen())->toBeFalse()
        ->and($this->conversation->summary)->toBe('Texto editado')
        ->and($this->conversation->closing_reason_id)->toBe($reason->id);
});

it('requires reason and summary', function () {
    app()->instance(ConversationSummarizer::class, new FakeConversationSummarizer(null));

    Livewire::test(ConversationThread::class, ['conversationId' => $this->conversation->id])
        ->callAction('close', data: ['closing_reason_id' => null, 'summary' => ''])
        ->assertHasFormErrors(['closing_reason_id' => 'required', 'summary' => 'required']);
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Livewire/Chat/CloseConversationModalTest.php`
Expected: FAIL (`summarySuggestionFailed` inexistente; campo vazio).

- [ ] **Step 3: Implementar**

Em `app/Livewire/Chat/ConversationThread.php`:

- Propriedade, após `public string $body = '';`:

```php
    public bool $summarySuggestionFailed = false;
```

- Importar `App\Actions\Atendimento\SuggestConversationSummary`.
- Em `closeAction()`, inserir antes de `->schema([...])`:

```php
            ->fillForm(function (): array {
                $conversation = $this->conversation;
                $suggestion = $conversation === null ? null : app(SuggestConversationSummary::class)->handle($conversation);
                $this->summarySuggestionFailed = $suggestion === null;

                return ['summary' => $suggestion ?? ''];
            })
```

- No `Textarea::make('summary')`, acrescentar:

```php
                    ->helperText(fn (): string => $this->summarySuggestionFailed
                        ? 'Não foi possível gerar a sugestão; escreva o resumo.'
                        : 'Sugestão gerada pela IA. Revise e edite antes de fechar.')
```

- [ ] **Step 4: Rodar e ver passar**

Run: `vendor/bin/sail test --compact tests/Feature/Livewire/Chat/CloseConversationModalTest.php tests/Feature/Livewire/Chat/ConversationThreadTest.php`
Expected: PASS.

- [ ] **Step 5: Portões e commit**

```bash
vendor/bin/sail test --compact && vendor/bin/phpstan analyse --no-progress && vendor/bin/pint --dirty --format agent && npm run build
git add app tests public/build
git commit -m "feat: close modal in the chat prefilled with the AI summary suggestion

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 8: Bloco "Histórico com este contato" no Chat

**Files:**
- Modify: `app/Livewire/Chat/ConversationThread.php`
- Create: `resources/views/livewire/chat/contact-history.blade.php`
- Modify: `resources/views/livewire/chat/conversation-thread.blade.php`
- Create: `tests/Feature/Livewire/Chat/ContactHistoryTest.php`

**Interfaces:**
- Consumes: `Conversation::previousOf()` (Task 2).
- Produces: em `ConversationThread`: constantes `HISTORY_FULL = 1`, `HISTORY_PAGE = 2`; propriedades `#[Locked] int $previousLimit = 3`, `array<int> $expandedPreviousIds = []`, `bool $historyOpen = false`; computed `previousConversations(): Collection<int, Conversation>` (com `closingReason`, `closedBy`), `hasMorePrevious(): bool`, `previousMessages(): Collection<int, Collection<int, Message>>` (chave: id da conversa); métodos `toggleHistory()`, `expandPrevious(int $conversationId)`, `loadMorePrevious()`.

- [ ] **Step 1: Escrever os testes que falham**

`tests/Feature/Livewire/Chat/ContactHistoryTest.php`:

```php
<?php

use App\Livewire\Chat\ConversationThread;
use App\Models\ClosingReason;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = loginAsAttendant();
    $this->contact = Contact::factory()->create();
    $this->noon = CarbonImmutable::parse('2026-10-15 12:00:00');
});

function previousConversation(Contact $contact, CarbonImmutable $openedAt, string $reason, string $summary, string $messageBody): Conversation
{
    $conversation = Conversation::factory()->for($contact)->closed()->openedAt($openedAt)->create([
        'closing_reason_id' => ClosingReason::factory()->create(['name' => $reason])->id,
        'summary' => $summary,
    ]);
    Message::factory()->for($conversation)->create(['body' => $messageBody]);

    return $conversation;
}

it('hides the history block when the contact has no previous conversation', function () {
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->create();

    Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->assertDontSee('Histórico com este contato');
});

it('shows the last previous conversation in full and the two before it as summaries', function () {
    previousConversation($this->contact, $this->noon->subDays(40), 'Sem resposta', 'Resumo quatro', 'Mensagem quatro');
    previousConversation($this->contact, $this->noon->subDays(30), 'Preço', 'Resumo três', 'Mensagem três');
    previousConversation($this->contact, $this->noon->subDays(20), 'Duplicado', 'Resumo dois', 'Mensagem dois');
    previousConversation($this->contact, $this->noon->subDays(10), 'Contratou', 'Resumo um', 'Mensagem um');
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->openedAt($this->noon)->create();

    Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->assertSee('Histórico com este contato (4 conversas anteriores)')
        ->call('toggleHistory')
        ->assertSee('Resumo um')->assertSee('Mensagem um')->assertSee('Contratou')
        ->assertSee('Resumo dois')->assertDontSee('Mensagem dois')
        ->assertSee('Resumo três')->assertDontSee('Mensagem três')
        ->assertDontSee('Resumo quatro')
        ->assertSee('Carregar mais');
});

it('expands a summarized conversation on demand', function () {
    previousConversation($this->contact, $this->noon->subDays(20), 'Preço', 'Resumo dois', 'Mensagem dois');
    previousConversation($this->contact, $this->noon->subDays(10), 'Contratou', 'Resumo um', 'Mensagem um');
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->openedAt($this->noon)->create();
    $second = Conversation::previousOf($current)->get()->last();

    Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->call('toggleHistory')
        ->assertDontSee('Mensagem dois')
        ->call('expandPrevious', $second->id)
        ->assertSee('Mensagem dois')
        ->assertDontSee('Carregar mais');
});

it('loads two more summaries at a time until none remain', function () {
    foreach (range(1, 6) as $i) {
        previousConversation($this->contact, $this->noon->subDays(70 - $i * 10), 'Outro', "Resumo {$i}", "Mensagem {$i}");
    }
    $current = Conversation::factory()->for($this->contact)->assignedTo($this->me)->openedAt($this->noon)->create();

    Livewire::test(ConversationThread::class, ['conversationId' => $current->id])
        ->call('toggleHistory')
        ->assertSee('Resumo 6')->assertSee('Resumo 5')->assertSee('Resumo 4')->assertDontSee('Resumo 3')
        ->call('loadMorePrevious')
        ->assertSee('Resumo 3')->assertSee('Resumo 2')->assertDontSee('Resumo 1')
        ->assertSee('Carregar mais')
        ->call('loadMorePrevious')
        ->assertSee('Resumo 1')
        ->assertDontSee('Carregar mais');
});

it('shows the block on a closed conversation opened from Fechados', function () {
    previousConversation($this->contact, $this->noon->subDays(10), 'Contratou', 'Resumo anterior', 'Mensagem anterior');
    $closed = Conversation::factory()->for($this->contact)->closed()->openedAt($this->noon)->create();

    Livewire::test(ConversationThread::class, ['conversationId' => $closed->id])
        ->assertSee('Histórico com este contato (1 conversa anterior)')
        ->call('toggleHistory')
        ->assertSee('Resumo anterior');
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Livewire/Chat/ContactHistoryTest.php`
Expected: FAIL (texto ausente, métodos inexistentes).

- [ ] **Step 3: Componente**

Em `app/Livewire/Chat/ConversationThread.php`:

- Constantes, após `MESSAGES_PER_PAGE`:

```php
    public const int HISTORY_FULL = 1;

    public const int HISTORY_PAGE = 2;
```

- Propriedades, após `$summarySuggestionFailed`:

```php
    #[Locked]
    public int $previousLimit = self::HISTORY_FULL + self::HISTORY_PAGE;

    /** @var list<int> */
    public array $expandedPreviousIds = [];

    public bool $historyOpen = false;
```

- PHPDoc da classe: acrescentar `@property-read Collection<int, Conversation> $previousConversations`, `@property-read bool $hasMorePrevious`, `@property-read int $previousCount`, `@property-read array<int, Collection<int, Message>> $previousMessages`.

- Métodos públicos:

```php
    public function toggleHistory(): void
    {
        $this->historyOpen = ! $this->historyOpen;
    }

    public function expandPrevious(int $conversationId): void
    {
        $allowed = $this->previousConversations->pluck('id')->all();

        if (! in_array($conversationId, $allowed, true) || in_array($conversationId, $this->expandedPreviousIds, true)) {
            return;
        }

        $this->expandedPreviousIds[] = $conversationId;
        unset($this->previousMessages);
    }

    public function loadMorePrevious(): void
    {
        if (! $this->hasMorePrevious) {
            return;
        }

        $this->previousLimit += self::HISTORY_PAGE;
        unset($this->previousConversations, $this->hasMorePrevious, $this->previousMessages);
    }

    #[Computed]
    public function previousCount(): int
    {
        $conversation = $this->conversation;

        return $conversation === null ? 0 : Conversation::previousOf($conversation)->count();
    }

    /**
     * @return Collection<int, Conversation>
     */
    #[Computed]
    public function previousConversations(): Collection
    {
        $conversation = $this->conversation;

        if ($conversation === null) {
            return new Collection;
        }

        return Conversation::previousOf($conversation)
            ->with(['closingReason', 'closedBy'])
            ->limit($this->previousLimit)
            ->get();
    }

    #[Computed]
    public function hasMorePrevious(): bool
    {
        return $this->previousCount > $this->previousLimit;
    }

    /**
     * Messages of the previous conversations shown in full: the most recent one and the expanded ones.
     *
     * @return array<int, Collection<int, Message>>
     */
    #[Computed]
    public function previousMessages(): array
    {
        $ids = $this->previousConversations->take(self::HISTORY_FULL)->pluck('id')->all();
        $ids = array_values(array_unique(array_merge($ids, $this->expandedPreviousIds)));

        if ($ids === []) {
            return [];
        }

        return Message::query()
            ->whereIn('conversation_id', $ids)
            ->orderBy('id')
            ->get()
            ->groupBy('conversation_id')
            ->all();
    }
```

- Em `forgetComputed()`, acrescentar `$this->previousConversations, $this->hasMorePrevious, $this->previousCount, $this->previousMessages` ao `unset`.
- Quando o `conversationId` muda (o componente é remontado pela página), as propriedades voltam ao padrão. Nada a fazer.

- [ ] **Step 4: Views**

`resources/views/livewire/chat/contact-history.blade.php`:

```blade
@php
    /** @var \App\Livewire\Chat\ConversationThread $this */
    $count = $this->previousCount;
    $label = $count === 1 ? '1 conversa anterior' : "{$count} conversas anteriores";
@endphp

@if ($count > 0)
    <section class="mb-3 rounded-lg border border-gray-200 bg-white dark:border-white/10 dark:bg-gray-900">
        <button type="button" wire:click="toggleHistory" class="flex w-full items-center justify-between px-3 py-2 text-left text-sm font-medium text-gray-700 dark:text-gray-200">
            <span>Histórico com este contato ({{ $label }})</span>
            <x-filament::icon :icon="$this->historyOpen ? 'heroicon-m-chevron-up' : 'heroicon-m-chevron-down'" class="size-4" />
        </button>

        @if ($this->historyOpen)
            <div class="space-y-3 border-t border-gray-200 p-3 dark:border-white/10">
                @foreach ($this->previousConversations as $index => $previous)
                    @php($messages = $this->previousMessages[$previous->id] ?? null)
                    <article class="rounded-md bg-gray-50 p-3 dark:bg-gray-950/40" wire:key="previous-{{ $previous->id }}">
                        <header class="text-xs text-gray-600 dark:text-gray-300">
                            <p class="font-semibold text-gray-800 dark:text-gray-100">
                                {{ $previous->opened_at->format('d/m/Y H:i') }} → {{ $previous->closed_at?->format('d/m/Y H:i') ?? 'em aberto' }}
                                @if ($previous->closingReason)
                                    · <x-filament::badge size="xs" color="gray">{{ $previous->closingReason->name }}</x-filament::badge>
                                @endif
                                @if ($previous->closedBy)
                                    · fechada por {{ $previous->closedBy->name }}
                                @endif
                            </p>
                            <p class="mt-1 whitespace-pre-line break-words">{{ $previous->summary ?? 'Sem resumo' }}</p>
                        </header>

                        @if ($messages !== null)
                            <div class="mt-3 space-y-2">
                                @foreach ($messages as $message)
                                    <div wire:key="previous-message-{{ $message->id }}">
                                        @include('livewire.chat.message', ['message' => $message])
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="mt-2">
                                <x-filament::button size="xs" color="gray" wire:click="expandPrevious({{ $previous->id }})">
                                    Ver conversa completa
                                </x-filament::button>
                            </div>
                        @endif
                    </article>
                @endforeach

                @if ($this->hasMorePrevious)
                    <div class="flex justify-center">
                        <x-filament::button size="xs" color="gray" wire:click="loadMorePrevious">Carregar mais</x-filament::button>
                    </div>
                @endif
            </div>
        @endif
    </section>
@endif
```

Em `resources/views/livewire/chat/conversation-thread.blade.php`, dentro de `<div x-ref="messages" class="space-y-2">`, antes do `@if ($this->hasOlderMessages)`:

```blade
                @include('livewire.chat.contact-history')
```

- [ ] **Step 5: Rodar e ver passar**

Run: `vendor/bin/sail test --compact tests/Feature/Livewire/Chat/ContactHistoryTest.php tests/Feature/Livewire/Chat/ConversationThreadTest.php`
Expected: PASS.

- [ ] **Step 6: Portões e commit**

```bash
vendor/bin/sail test --compact && vendor/bin/phpstan analyse --no-progress && vendor/bin/pint --dirty --format agent && npm run build
git add app resources tests public/build
git commit -m "feat: contact history block in the chat with full last conversation and summaries

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 9: CRUD de Motivos de Fechamento e listagem de Conversas

**Files:**
- Create: `app/Filament/Resources/ClosingReasons/ClosingReasonResource.php`, `.../Schemas/ClosingReasonForm.php`, `.../Tables/ClosingReasonsTable.php`, `.../Pages/ListClosingReasons.php`, `.../Pages/CreateClosingReason.php`, `.../Pages/EditClosingReason.php`
- Modify: `app/Filament/Resources/Conversations/Tables/ConversationsTable.php` (colunas e filtro)
- Modify: `app/Filament/Resources/Conversations/Schemas/ConversationForm.php` (campos de fechamento só leitura)
- Test: `tests/Feature/Filament/ClosingReasonResourceTest.php`, `tests/Feature/Filament/ConversationResourceTest.php`

- [ ] **Step 1: Gerar o Resource**

Run: `vendor/bin/sail artisan make:filament-resource ClosingReason --generate --no-interaction` e depois ajustar os arquivos gerados para o conteúdo abaixo (o gerador cria a estrutura `Schemas/`, `Tables/`, `Pages/`).

- [ ] **Step 2: Escrever os testes que falham**

`tests/Feature/Filament/ClosingReasonResourceTest.php`:

```php
<?php

use App\Filament\Resources\ClosingReasons\Pages\CreateClosingReason;
use App\Filament\Resources\ClosingReasons\Pages\EditClosingReason;
use App\Filament\Resources\ClosingReasons\Pages\ListClosingReasons;
use App\Models\ClosingReason;
use App\Models\Conversation;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseHas;

beforeEach(fn () => loginAsAttendant());

it('lists reasons', function () {
    $reasons = ClosingReason::factory()->count(2)->create();

    Livewire::test(ListClosingReasons::class)->assertOk()->assertCanSeeTableRecords($reasons);
});

it('creates a reason at the last position', function () {
    ClosingReason::factory()->create(['position' => 0]);

    Livewire::test(CreateClosingReason::class)
        ->fillForm(['name' => 'Remarcou', 'is_active' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    assertDatabaseHas(ClosingReason::class, ['name' => 'Remarcou', 'position' => 1]);
});

it('requires a unique name', function () {
    ClosingReason::factory()->create(['name' => 'Contratou']);

    Livewire::test(CreateClosingReason::class)
        ->fillForm(['name' => 'Contratou'])
        ->call('create')
        ->assertHasFormErrors(['name' => 'unique']);
});

it('edits a reason', function () {
    $reason = ClosingReason::factory()->create();

    Livewire::test(EditClosingReason::class, ['record' => $reason->getRouteKey()])
        ->fillForm(['name' => 'Novo nome', 'is_active' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($reason->refresh())->name->toBe('Novo nome')->is_active->toBeFalse();
});

it('blocks deleting a reason used by conversations', function () {
    $used = ClosingReason::factory()->create();
    Conversation::factory()->closed()->create(['closing_reason_id' => $used->id]);

    Livewire::test(EditClosingReason::class, ['record' => $used->getRouteKey()])
        ->callAction('delete')
        ->assertNotified('Motivo em uso');

    expect(ClosingReason::query()->whereKey($used->id)->exists())->toBeTrue();
});

it('deletes an unused reason', function () {
    $unused = ClosingReason::factory()->create();

    Livewire::test(EditClosingReason::class, ['record' => $unused->getRouteKey()])
        ->callAction('delete');

    expect(ClosingReason::query()->whereKey($unused->id)->exists())->toBeFalse();
});
```

Em `tests/Feature/Filament/ConversationResourceTest.php`, acrescentar:

```php
it('shows and filters the closing reason', function () {
    $reason = ClosingReason::factory()->create(['name' => 'Contratou']);
    $closed = Conversation::factory()->closed()->create(['closing_reason_id' => $reason->id]);
    $other = Conversation::factory()->closed()->create();

    Livewire::test(ListConversations::class)
        ->assertTableColumnFormattedStateSet('closingReason.name', 'Contratou', $closed)
        ->filterTable('closing_reason_id', $reason->id)
        ->assertCanSeeTableRecords([$closed])
        ->assertCanNotSeeTableRecords([$other]);
});
```

- [ ] **Step 3: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Filament/ClosingReasonResourceTest.php tests/Feature/Filament/ConversationResourceTest.php`
Expected: FAIL.

- [ ] **Step 4: Resource**

`app/Filament/Resources/ClosingReasons/ClosingReasonResource.php`:

```php
<?php

namespace App\Filament\Resources\ClosingReasons;

use App\Filament\Resources\ClosingReasons\Pages\CreateClosingReason;
use App\Filament\Resources\ClosingReasons\Pages\EditClosingReason;
use App\Filament\Resources\ClosingReasons\Pages\ListClosingReasons;
use App\Filament\Resources\ClosingReasons\Schemas\ClosingReasonForm;
use App\Filament\Resources\ClosingReasons\Tables\ClosingReasonsTable;
use App\Models\ClosingReason;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class ClosingReasonResource extends Resource
{
    protected static ?string $model = ClosingReason::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 15;

    protected static ?string $modelLabel = 'motivo de fechamento';

    protected static ?string $pluralModelLabel = 'motivos de fechamento';

    protected static ?string $navigationLabel = 'Motivos de fechamento';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return ClosingReasonForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ClosingReasonsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClosingReasons::route('/'),
            'create' => CreateClosingReason::route('/create'),
            'edit' => EditClosingReason::route('/{record}/edit'),
        ];
    }
}
```

`Schemas/ClosingReasonForm.php`:

```php
<?php

namespace App\Filament\Resources\ClosingReasons\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class ClosingReasonForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label('Nome')
                ->required()
                ->maxLength(80)
                ->unique(ignoreRecord: true),
            Toggle::make('is_active')
                ->label('Ativo')
                ->helperText('Motivo inativo não aparece ao fechar, mas continua nas conversas antigas.')
                ->default(true),
        ]);
    }
}
```

`Tables/ClosingReasonsTable.php`:

```php
<?php

namespace App\Filament\Resources\ClosingReasons\Tables;

use App\Models\ClosingReason;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class ClosingReasonsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable(),
                IconColumn::make('is_active')->label('Ativo')->boolean(),
                TextColumn::make('conversations_count')->label('Conversas')->counts('conversations'),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, Collection $records): void {
                            $inUse = $records->contains(
                                fn (Model $reason): bool => $reason instanceof ClosingReason && $reason->conversations()->exists(),
                            );

                            if (! $inUse) {
                                return;
                            }

                            Notification::make()
                                ->danger()
                                ->title('Motivo em uso')
                                ->body('Desative o motivo em vez de excluí-lo: há conversas fechadas com ele.')
                                ->send();

                            $action->cancel();
                        }),
                ]),
            ]);
    }
}
```

`Pages/ListClosingReasons.php`:

```php
<?php

namespace App\Filament\Resources\ClosingReasons\Pages;

use App\Filament\Resources\ClosingReasons\ClosingReasonResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListClosingReasons extends ListRecords
{
    protected static string $resource = ClosingReasonResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
```

`Pages/CreateClosingReason.php`:

```php
<?php

namespace App\Filament\Resources\ClosingReasons\Pages;

use App\Filament\Resources\ClosingReasons\ClosingReasonResource;
use Filament\Resources\Pages\CreateRecord;

class CreateClosingReason extends CreateRecord
{
    protected static string $resource = ClosingReasonResource::class;
}
```

`Pages/EditClosingReason.php`:

```php
<?php

namespace App\Filament\Resources\ClosingReasons\Pages;

use App\Filament\Resources\ClosingReasons\ClosingReasonResource;
use App\Models\ClosingReason;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditClosingReason extends EditRecord
{
    protected static string $resource = ClosingReasonResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (DeleteAction $action, ClosingReason $record): void {
                    if (! $record->conversations()->exists()) {
                        return;
                    }

                    Notification::make()
                        ->danger()
                        ->title('Motivo em uso')
                        ->body('Desative o motivo em vez de excluí-lo: há conversas fechadas com ele.')
                        ->send();

                    $action->cancel();
                }),
        ];
    }
}
```

- [ ] **Step 5: Listagem e formulário de Conversas**

Em `ConversationsTable.php`, após a coluna `closed_at`:

```php
                TextColumn::make('closingReason.name')
                    ->label('Motivo')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('closedBy.name')
                    ->label('Fechada por')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
```

e nos filtros:

```php
                SelectFilter::make('closing_reason_id')
                    ->label('Motivo')
                    ->options(fn (): array => ClosingReason::query()->ordered()->pluck('name', 'id')->all()),
```

Em `ConversationForm.php`, ao fim dos componentes (importar `Filament\Forms\Components\Textarea` já existe; importar `App\Models\Conversation`):

```php
                Select::make('closing_reason_id')
                    ->label('Motivo de fechamento')
                    ->relationship(name: 'closingReason', titleAttribute: 'name')
                    ->disabled()
                    ->dehydrated(false)
                    ->visible(fn (?Conversation $record): bool => $record !== null && ! $record->isOpen()),
                Textarea::make('summary')
                    ->label('Resumo do atendimento')
                    ->rows(5)
                    ->disabled()
                    ->dehydrated(false)
                    ->visible(fn (?Conversation $record): bool => $record !== null && ! $record->isOpen()),
```

- [ ] **Step 6: Rodar e ver passar**

Run: `vendor/bin/sail test --compact tests/Feature/Filament`
Expected: PASS.

- [ ] **Step 7: Portões e commit**

```bash
vendor/bin/sail test --compact && vendor/bin/phpstan analyse --no-progress && vendor/bin/pint --dirty --format agent && npm run build
git add app tests public/build
git commit -m "feat: closing reasons CRUD and reason column and filter on conversations

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 10: Dados de exemplo com histórico encadeado

**Files:**
- Modify: `database/seeders/DemoSeeder.php`
- Modify: `tests/Feature/Seeders/DemoSeederTest.php`

- [ ] **Step 1: Atualizar o teste**

Em `tests/Feature/Seeders/DemoSeederTest.php`:

- `creates six conversations spread across tabs and stages` vira:

```php
it('creates nine conversations spread across tabs and stages', function () {
    $this->seed(DemoSeeder::class);

    expect(Conversation::query()->count())->toBe(9)
        ->and(Conversation::query()->closed()->count())->toBe(4)
        ->and(Conversation::query()->closed()->where(fn ($q) => $q->whereNull('closing_reason_id')->orWhereNull('summary'))->count())->toBe(0)
        ->and(Conversation::query()->pending()->count())->toBe(1)
        ->and(Conversation::query()->open()->whereHas('stage', fn ($q) => $q->where('handled_by_ai', true))->count())->toBe(1);
});

it('chains three closed conversations before the open one of the returning contact', function () {
    $this->seed(DemoSeeder::class);

    $contact = Contact::query()->where('phone', '+5511990000001')->firstOrFail();
    $open = $contact->conversations()->whereNull('closed_at')->firstOrFail();

    expect(Conversation::previousOf($open)->count())->toBe(3)
        ->and(Conversation::previousOf($open)->get()->every(fn (Conversation $c): bool => ! $c->isOpen() && $c->summary !== null))->toBeTrue();
});
```

- Em `builds a long history...`, trocar `->conversations()->firstOrFail()` por `->conversations()->whereNull('closed_at')->firstOrFail()`.

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Seeders/DemoSeederTest.php`
Expected: FAIL (contagens).

- [ ] **Step 3: Seeder**

Em `database/seeders/DemoSeeder.php`, no início dos `steps` de `formulaOneScript()` (antes do passo `[-14, '22:58', 'inbound', ...]`), inserir três conversas fechadas. Como `play()` abre uma conversa nova sempre que a anterior está fechada, basta encadear os passos:

```php
                // 1ª conversa: transfer de aeroporto, contratou
                [-200, '09:10', 'inbound', 'Oi! Preciso de um transfer de Guarulhos para o Itaim na próxima terça, chegada às 14h. Duas pessoas, duas malas.'],
                [-200, '09:10', 'ai', 'Olá! Sou a Bela, da Seu Transfer. Anotado: Guarulhos → Itaim, terça, 14h, 2 pessoas e 2 malas. Vou passar para a equipe fechar o valor.'],
                [-200, '09:11', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Mariana Teixeira\n💬 Contexto: transfer aeroporto → Itaim na terça, 14h.\n📊 2 passageiros, 2 malas.\n🎯 Motivo da transferência: orçamento\n⚡ Urgência: média"],
                [-200, '09:40', 'accept', 'aliah'],
                [-200, '09:41', 'agent', 'aliah', 'Oi, Mariana! Sedan executivo fica R$ 260,00. Posso reservar?'],
                [-200, '10:02', 'inbound', 'Pode sim! Pago no PIX.'],
                [-200, '10:05', 'agent', 'aliah', 'Reservado! O motorista acompanha o voo e te espera no desembarque.'],
                [-198, '18:00', 'close', 'aliah', 'Contratou', 'Transfer Guarulhos → Itaim na terça às 14h, 2 passageiros e 2 malas, sedan executivo por R$ 260. Pagou no PIX e o serviço foi executado.'],
                // 2ª conversa: pediu valor para casamento, achou caro
                [-120, '15:20', 'inbound', 'Oi, Bela! Quanto fica um carro para levar a noiva num casamento em Campinas?'],
                [-120, '15:20', 'ai', 'Oi, Mariana! Que legal! Me conta a data, de onde sai e para onde vai?'],
                [-120, '15:25', 'inbound', 'Dia 20 do mês que vem, de um hotel no centro de Campinas até uma fazenda a 30 km.'],
                [-120, '15:26', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Mariana Teixeira\n💬 Contexto: carro para a noiva em casamento em Campinas.\n📊 Hotel no centro → fazenda a 30 km, dia 20.\n🎯 Motivo da transferência: orçamento\n⚡ Urgência: baixa"],
                [-120, '16:00', 'accept', 'ingrid'],
                [-120, '16:02', 'agent', 'ingrid', 'Oi, Mariana! Sedan de luxo decorado, à disposição por 6 horas: R$ 1.900,00.'],
                [-120, '16:30', 'inbound', 'Nossa, é mais do que eu imaginava. Vou ver outras opções, obrigada!'],
                [-119, '10:00', 'close', 'ingrid', 'Preço', 'Pediu valor de carro para a noiva em casamento em Campinas (hotel → fazenda, 6 h à disposição). Orçado R$ 1.900 em sedan de luxo; achou caro e foi procurar outras opções.'],
                // 3ª conversa: só uma pergunta, sem retorno
                [-60, '20:10', 'inbound', 'Vocês atendem em Santos?'],
                [-60, '20:10', 'ai', 'Oi, Mariana! Atendemos sim, na Baixada Santista. Qual seria o trajeto e a data?'],
                [-58, '09:00', 'close', 'aliah', 'Sem resposta', 'Perguntou se atendemos em Santos. A Bela confirmou e pediu trajeto e data; não respondeu mais.'],
```

Ajustar `play()` para que o passo `close` em conversa com a IA (3ª conversa) funcione: `CloseConversation` não exige atendente, então nada muda. Depois das três, o roteiro atual do GP continua e abre a quarta conversa, que fica aberta em LOGISTICA.

- [ ] **Step 4: Rodar e ver passar**

Run: `vendor/bin/sail test --compact tests/Feature/Seeders/DemoSeederTest.php` e depois a suíte toda.
Expected: PASS.

- [ ] **Step 5: Entregar ao dono o comando do banco local**

Não rodar. Registrar na mensagem final: `vendor/bin/sail artisan migrate:fresh --seed` recria o banco local com os dados novos (comando do dono).

- [ ] **Step 6: Portões e commit**

```bash
vendor/bin/phpstan analyse --no-progress && vendor/bin/pint --dirty --format agent
git add database tests
git commit -m "feat: demo data with a returning contact and three closed conversations

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 11: Documentação e fechamento da fase

**Files:**
- Modify: `docs/dominio.md` (ciclo de vida, Motivo de Fechamento, histórico)
- Modify: `docs/superpowers/specs/2026-10-15-historico-do-contato-design.md` (nota "Estado")
- Modify: `CLAUDE.md` ("Estado atual", contagem de testes, próxima fase)
- Modify: `docs/ecossistema.md` ("Retomada": 3a implementada, 3b é a próxima)

- [ ] **Step 1: `docs/dominio.md`**

- No glossário, acrescentar após **Atendente**:

```markdown
**Motivo de fechamento.** Cadastro (Contratou, Sem resposta, Preço, Fora da área, Duplicado, Outro…) escolhido ao fechar uma conversa, para medir o resultado dos atendimentos. Motivo inativo não aparece ao fechar, mas continua nas conversas antigas.
```

- Em **Conversa**, trocar a definição por: "Um atendimento de um contato, da primeira mensagem ao fechamento. Fica em uma etapa, tem uma posição dentro dela, pode ter um atendente e guarda a prévia da última mensagem, o horário dela e a contagem de não lidas. Fechar é definitivo: a conversa fechada guarda motivo, resumo e quem fechou. Se o contato escreve de novo, ou a equipe clica em Reabrir, nasce outra conversa; as anteriores ficam encadeadas pelo contato e pela data e hora de abertura."

- Substituir o diagrama e a linha "Reabrir, pela equipe ou pelo cliente, remove o atendente..." por:

```
                 mensagem do cliente
                        │
                        ▼
              ┌───────────────────┐
              │  com a IA (SDR)   │
              └───────────────────┘
          IA transfere │        │ atendente clica
          com resumo   │        │ "Iniciar atendimento"
                       ▼        ▼
              ┌───────────┐  ┌───────────────────┐
              │ pendente  │─►│   com atendente   │
              └───────────┘  └───────────────────┘
                 ▲   aceitar,      │   ▲   transferir
                 │   responder     │   │   (troca o atendente)
                 └── retornar ─────┘   │
                                       │ fechar (motivo + resumo)
                                       ▼
              ┌────────────────────────────────┐
              │     fechada (definitivo)       │
              └────────────────────────────────┘
                 cliente escreve de novo → nova conversa em SDR
                 equipe clica "Reabrir"  → nova conversa pendente
```

e a regra: "Fechar exige motivo e resumo. A IA sugere o resumo e o atendente edita. Reabrir, pela equipe, abre uma conversa nova, pendente na primeira etapa humana; mensagem nova do cliente abre uma conversa nova na etapa da IA. A conversa fechada nunca muda."

- Em **Onde cada tela entra**, no item Chat, acrescentar: "Acima da conversa, o bloco **Histórico com este contato** mostra a última conversa anterior na íntegra, o resumo das duas anteriores a ela, e permite expandir qualquer uma e carregar mais." E em Cadastros, acrescentar "motivos de fechamento".

- [ ] **Step 2: Spec, `CLAUDE.md` e `docs/ecossistema.md`**

- Na spec 3a, trocar a nota `> **Estado:**` por `> **Estado:** implementado em 2026-10-15 na branch \`feature/historico-do-contato\`, aguardando merge.` (ajustar para "mergeado" quando o dono aprovar).
- `CLAUDE.md`, seção "Estado atual": acrescentar a linha da branch `feature/historico-do-contato` com "fase 3a: fechamento com motivo e resumo, conversa nova por retorno, histórico no Chat" e situação "aguardando merge"; atualizar a contagem de testes (`vendor/bin/sail test --compact` mostra o total) e "Próxima fase: API para o n8n (spec 3b já escrita)". Em "Fora de escopo até nova fase" nada muda.
- `docs/ecossistema.md`, na nota de atualização em "Retomada": acrescentar "3a implementada em `feature/historico-do-contato`; a próxima é a 3b."

- [ ] **Step 3: Portões e commit**

```bash
vendor/bin/sail test --compact && vendor/bin/phpstan analyse --no-progress && vendor/bin/pint --dirty --format agent
git add docs CLAUDE.md
git commit -m "docs: contact history lifecycle, closing reasons and phase 3a state

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

- [ ] **Step 4: Revisão fresca e parada**

Pedir revisão de código a um subagente sem o contexto da implementação (`superpowers:requesting-code-review`), passando as regras absolutas do `CLAUDE.md`. Corrigir o que for real. Depois, parar no último commit local e perguntar ao dono sobre merge na `dev` e push. Entregar também o comando `vendor/bin/sail artisan migrate:fresh --seed` para ele recriar o banco local.
