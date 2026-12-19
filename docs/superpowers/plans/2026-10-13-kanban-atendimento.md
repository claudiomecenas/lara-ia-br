# Kanban de Atendimento (fase 1: board) — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Página customizada do Filament com um Kanban de conversas de atendimento (colunas = etapas, cards = conversas), com drag-and-drop nativo do Livewire, etapas gerenciáveis e Resources de apoio.

**Architecture:** Três models (`Stage`, `Contact`, `Conversation`) com posições sequenciais. Duas ações transacionais (`MoveConversation`, `ReorderStages`) encapsulam a renumeração. Uma `Page` do Filament (`Atendimento`) renderiza o board a partir de uma propriedade computada e recebe os eventos de `wire:sort`. Três Resources (Etapas, Contatos, Conversas) fazem o CRUD. Um tema customizado do painel compila o Tailwind da view.

**Tech Stack:** Laravel 13, Filament 5.10, Livewire 4.4 (`wire:sort`), Tailwind 4, PostgreSQL (via Sail), Pest 4, Larastan nível 7, nunomaduro/essentials.

**Spec:** `docs/superpowers/specs/2026-10-13-kanban-atendimento-design.md`

## Global Constraints

- Código em inglês; rótulos de interface em português (ex.: "Etapas", "Nova etapa", "Sem atendente").
- Essentials ativo: models estritos (sem lazy loading, `$fillable` explícito via atributo `#[Fillable]`, sem acessar atributos inexistentes), datas são `CarbonImmutable`, relações são eager-loaded automaticamente.
- PHPStan nível 7 (`vendor/bin/phpstan analyse`) e Pint (`vendor/bin/pint --dirty`) sem erros ao final de cada tarefa.
- Banco PostgreSQL roda no Docker (Sail). O host não resolve `pgsql`, então **todo comando que toca o banco (testes, migrations, tinker, seeders, make:* que consultam o banco) roda via `vendor/bin/sail artisan ...` ou `vendor/bin/sail test ...`**. Pint, PHPStan, npm e git rodam no host.
- Não adicionar dependências Composer. A única mudança em `package.json` permitida é a feita pelo comando `make:filament-theme` (tarefa 9).
- Siga o padrão do `app/Models/User.php`: atributos `#[Fillable([...])]`, PHPDoc com `@property`, método `casts()`.
- Nunca guardar model em propriedade pública do Livewire. Handlers recebem ids escalares e consultam com `findOrFail`.
- Commits pequenos e frequentes, mensagem terminando com `Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>`.

## Review Focus

1. **Posição além do fim da lista** ao mover um card (ex.: `position = 99` numa coluna com 2 cards): deve ir para o fim, sem lacunas. Teste em Task 4.
2. **Mover conversa fechada** (UI desatualizada por causa do poll): a ação não deve alterar nada nem lançar exceção. Teste em Task 4.
3. **Reordenar etapa inativa** ou mover card para etapa inativa: o board não exibe inativas, mas um request forjado pode tentar. Mover para inativa → 404; reordenar inativa → no-op. Testes em Task 5 e Task 11.
4. **Excluir etapa com conversas** pelo Resource: deve ser bloqueado com notificação, e as conversas continuam existindo. Teste em Task 6.
5. **Nome de contato vazio ou só com espaços**: a inicial do avatar não pode quebrar o board. `initial` retorna `?` quando não há letra. Teste em Task 2.

---

### Task 1: Model `Stage` + migration + factory + seeder

**Files:**
- Create: `app/Models/Stage.php`
- Create: `database/migrations/<timestamp>_create_stages_table.php`
- Create: `database/factories/StageFactory.php`
- Create: `database/seeders/StageSeeder.php`
- Modify: `database/seeders/DatabaseSeeder.php`
- Modify: `tests/Pest.php` (habilitar `RefreshDatabase` e helper de login)
- Test: `tests/Feature/Models/StageTest.php`, `tests/Feature/Seeders/StageSeederTest.php`

**Interfaces:**
- Produces: `App\Models\Stage` com `name`, `color`, `position`, `is_active`; scopes `active()` e `ordered()`; relação `conversations()` (adicionada na Task 3); auto-posição no `creating`.
- Produces: `Database\Seeders\StageSeeder` idempotente.
- Produces: helper global de teste `loginAsAttendant(): User` em `tests/Pest.php`.

- [ ] **Step 1: Preparar o Pest para banco e Filament**

Substitua o bloco `pest()->extend(...)` e a função `something()` em `tests/Pest.php` por:

```php
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/**
 * Authenticate a fresh user against the admin panel for Filament tests.
 */
function loginAsAttendant(): User
{
    $user = User::factory()->create();

    test()->actingAs($user);
    Filament::setCurrentPanel('admin');

    return $user;
}
```

- [ ] **Step 2: Gerar model, migration e factory**

Run: `vendor/bin/sail artisan make:model Stage --migration --factory --no-interaction`

- [ ] **Step 3: Escrever os testes que falham**

`tests/Feature/Models/StageTest.php`:

```php
<?php

use App\Models\Stage;

it('assigns the next position when creating a stage without one', function () {
    Stage::factory()->create(['position' => 0]);
    Stage::factory()->create(['position' => 1]);

    $stage = Stage::factory()->create();

    expect($stage->position)->toBe(2);
});

it('keeps an explicit position when given', function () {
    $stage = Stage::factory()->create(['position' => 7]);

    expect($stage->position)->toBe(7);
});

it('orders stages by position and filters active ones', function () {
    $second = Stage::factory()->create(['position' => 1]);
    $first = Stage::factory()->create(['position' => 0]);
    Stage::factory()->inactive()->create(['position' => 2]);

    $ids = Stage::query()->active()->ordered()->pluck('id')->all();

    expect($ids)->toBe([$first->id, $second->id]);
});
```

`tests/Feature/Seeders/StageSeederTest.php`:

```php
<?php

use App\Models\Stage;
use Database\Seeders\StageSeeder;

it('creates the four initial stages in order', function () {
    $this->seed(StageSeeder::class);

    expect(Stage::query()->ordered()->pluck('name')->all())
        ->toBe(['SDR', 'ATENDIMENTO', 'LOGISTICA', 'POS-VENDA']);
    expect(Stage::query()->ordered()->pluck('position')->all())->toBe([0, 1, 2, 3]);
});

it('is idempotent', function () {
    $this->seed(StageSeeder::class);
    $this->seed(StageSeeder::class);

    expect(Stage::query()->count())->toBe(4);
});
```

- [ ] **Step 4: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Models/StageTest.php tests/Feature/Seeders/StageSeederTest.php`
Expected: FAIL (tabela `stages` inexistente / factory sem `inactive()` / seeder inexistente).

- [ ] **Step 5: Migration**

Substitua o `up()` do arquivo gerado `database/migrations/<timestamp>_create_stages_table.php`:

```php
Schema::create('stages', function (Blueprint $table) {
    $table->id();
    $table->string('name', 100);
    $table->string('color', 7);
    $table->unsignedInteger('position')->default(0)->index();
    $table->boolean('is_active')->default(true);
    $table->timestamps();
});
```

- [ ] **Step 6: Model**

`app/Models/Stage.php`:

```php
<?php

namespace App\Models;

use Database\Factories\StageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $color
 * @property int $position
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'color', 'position', 'is_active'])]
class Stage extends Model
{
    /** @use HasFactory<StageFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Stage $stage): void {
            if ($stage->getAttribute('position') === null) {
                $stage->position = (int) static::query()->max('position') + (static::query()->exists() ? 1 : 0);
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
     * @param  Builder<Stage>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<Stage>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }
}
```

A relação `conversations()` é adicionada na Task 3, quando o model `Conversation` existir.

- [ ] **Step 7: Factory**

`database/factories/StageFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\Stage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Stage>
 */
class StageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => mb_strtoupper(fake()->unique()->word()),
            'color' => fake()->hexColor(),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }
}
```

- [ ] **Step 8: Seeder**

Run: `vendor/bin/sail artisan make:seeder StageSeeder --no-interaction`

`database/seeders/StageSeeder.php`:

```php
<?php

namespace Database\Seeders;

use App\Models\Stage;
use Illuminate\Database\Seeder;

class StageSeeder extends Seeder
{
    /**
     * @var list<array{name: string, color: string}>
     */
    private const array STAGES = [
        ['name' => 'SDR', 'color' => '#F59E0B'],
        ['name' => 'ATENDIMENTO', 'color' => '#3B82F6'],
        ['name' => 'LOGISTICA', 'color' => '#8B5CF6'],
        ['name' => 'POS-VENDA', 'color' => '#10B981'],
    ];

    public function run(): void
    {
        foreach (self::STAGES as $position => $stage) {
            Stage::query()->firstOrCreate(
                ['name' => $stage['name']],
                ['color' => $stage['color'], 'position' => $position, 'is_active' => true],
            );
        }
    }
}
```

Em `database/seeders/DatabaseSeeder.php`, adicione dentro de `run()`, antes da criação do usuário:

```php
$this->call(StageSeeder::class);
```

- [ ] **Step 9: Rodar os testes**

Run: `vendor/bin/sail test --compact tests/Feature/Models/StageTest.php tests/Feature/Seeders/StageSeederTest.php`
Expected: PASS (5 testes).

- [ ] **Step 10: Pint + PHPStan**

Run: `vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress`
Expected: zero erros.

- [ ] **Step 11: Commit**

```bash
git add app/Models/Stage.php database tests/Pest.php tests/Feature
git commit -m "feat: add Stage model, migration, factory and seeder

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 2: Model `Contact` + migration + factory

**Files:**
- Create: `app/Models/Contact.php`
- Create: `database/migrations/<timestamp>_create_contacts_table.php`
- Create: `database/factories/ContactFactory.php`
- Test: `tests/Feature/Models/ContactTest.php`

**Interfaces:**
- Produces: `App\Models\Contact` com `name`, `phone` (único) e accessor `initial` (string).

- [ ] **Step 1: Gerar**

Run: `vendor/bin/sail artisan make:model Contact --migration --factory --no-interaction`

- [ ] **Step 2: Teste que falha**

`tests/Feature/Models/ContactTest.php`:

```php
<?php

use App\Models\Contact;
use Illuminate\Database\UniqueConstraintViolationException;

it('exposes the uppercase initial of the name', function () {
    expect(Contact::factory()->make(['name' => 'rafaela ferreira'])->initial)->toBe('R');
});

it('falls back to a question mark when the name has no letter', function () {
    expect(Contact::factory()->make(['name' => '   '])->initial)->toBe('?');
});

it('rejects duplicated phones', function () {
    Contact::factory()->create(['phone' => '+5511999990000']);

    Contact::factory()->create(['phone' => '+5511999990000']);
})->throws(UniqueConstraintViolationException::class);
```

- [ ] **Step 3: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Models/ContactTest.php`
Expected: FAIL.

- [ ] **Step 4: Migration**

```php
Schema::create('contacts', function (Blueprint $table) {
    $table->id();
    $table->string('name', 150);
    $table->string('phone', 20)->unique();
    $table->timestamps();
});
```

- [ ] **Step 5: Model**

`app/Models/Contact.php`:

```php
<?php

namespace App\Models;

use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $phone
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read string $initial
 */
#[Fillable(['name', 'phone'])]
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use HasFactory;

    /**
     * @return Attribute<string, never>
     */
    protected function initial(): Attribute
    {
        return Attribute::get(function (): string {
            $trimmed = trim($this->name);

            return $trimmed === '' ? '?' : mb_strtoupper(mb_substr($trimmed, 0, 1));
        });
    }
}
```

A relação `conversations()` é adicionada na Task 3.

- [ ] **Step 6: Factory**

```php
<?php

namespace Database\Factories;

use App\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '+55'.fake()->unique()->numerify('11#########'),
        ];
    }
}
```

- [ ] **Step 7: Rodar os testes**

Run: `vendor/bin/sail test --compact tests/Feature/Models/ContactTest.php`
Expected: PASS (3 testes).

- [ ] **Step 8: Pint + PHPStan + commit**

```bash
vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add app/Models/Contact.php database tests
git commit -m "feat: add Contact model, migration and factory

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 3: Model `Conversation` + migration + factory + relações

**Files:**
- Create: `app/Models/Conversation.php`
- Create: `database/migrations/<timestamp>_create_conversations_table.php`
- Create: `database/factories/ConversationFactory.php`
- Modify: `app/Models/Stage.php` (adicionar `conversations()`)
- Modify: `app/Models/Contact.php` (adicionar `conversations()`)
- Test: `tests/Feature/Models/ConversationTest.php`

**Interfaces:**
- Produces: `App\Models\Conversation` com `contact_id`, `stage_id`, `assigned_user_id`, `position`, `last_message_preview`, `last_message_at`, `unread_count`, `opened_at`, `closed_at`; relações `contact()`, `stage()`, `assignee()`; scopes `open()`, `ordered()`; métodos `isOpen(): bool`, `lastActivityAt(): CarbonImmutable`, `formattedLastActivity(): string`, `formattedOpenDuration(): string`; auto-posição por etapa no `creating`; `opened_at` default agora.
- Produces: `ConversationFactory` com estados `closed()` e `assignedTo(User $user)`.

- [ ] **Step 1: Gerar**

Run: `vendor/bin/sail artisan make:model Conversation --migration --factory --no-interaction`

- [ ] **Step 2: Testes que falham**

`tests/Feature/Models/ConversationTest.php`:

```php
<?php

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Support\Carbon;

it('assigns the next position within its stage when created', function () {
    $stage = Stage::factory()->create();
    $otherStage = Stage::factory()->create();
    Conversation::factory()->for($stage)->create();
    Conversation::factory()->for($stage)->create();
    Conversation::factory()->for($otherStage)->create();

    $conversation = Conversation::factory()->for($stage)->create();

    expect($conversation->position)->toBe(2);
});

it('defaults opened_at to now', function () {
    Carbon::setTestNow('2026-10-13 15:00:00');

    $conversation = Conversation::factory()->create(['opened_at' => null]);

    expect($conversation->opened_at->toDateTimeString())->toBe('2026-10-13 15:00:00');
});

it('filters open conversations and orders by position', function () {
    $stage = Stage::factory()->create();
    $second = Conversation::factory()->for($stage)->create(['position' => 1]);
    $first = Conversation::factory()->for($stage)->create(['position' => 0]);
    Conversation::factory()->for($stage)->closed()->create(['position' => 2]);

    expect(Conversation::query()->open()->ordered()->pluck('id')->all())
        ->toBe([$first->id, $second->id]);
});

it('loads contact, stage and assignee', function () {
    $user = User::factory()->create();
    $conversation = Conversation::factory()->assignedTo($user)->create();

    $fresh = Conversation::query()->with(['contact', 'stage', 'assignee'])->findOrFail($conversation->id);

    expect($fresh->contact)->toBeInstanceOf(Contact::class)
        ->and($fresh->stage)->toBeInstanceOf(Stage::class)
        ->and($fresh->assignee?->id)->toBe($user->id);
});

it('formats last activity as time today and date otherwise', function () {
    Carbon::setTestNow('2026-10-13 15:00:00');

    $today = Conversation::factory()->make(['last_message_at' => '2026-10-13 09:05:00']);
    $past = Conversation::factory()->make(['last_message_at' => null, 'opened_at' => '2026-10-01 09:05:00']);

    expect($today->formattedLastActivity())->toBe('09:05')
        ->and($past->formattedLastActivity())->toBe('01/10/2026');
});

it('formats open duration in hours and minutes or days and hours', function () {
    Carbon::setTestNow('2026-10-13 15:00:00');

    $short = Conversation::factory()->make(['opened_at' => '2026-10-12 15:16:00']);
    $long = Conversation::factory()->make(['opened_at' => '2026-10-10 12:00:00']);

    expect($short->formattedOpenDuration())->toBe('23h 44m')
        ->and($long->formattedOpenDuration())->toBe('3d 3h');
});
```

- [ ] **Step 3: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Models/ConversationTest.php`
Expected: FAIL.

- [ ] **Step 4: Migration**

```php
Schema::create('conversations', function (Blueprint $table) {
    $table->id();
    $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
    $table->foreignId('stage_id')->constrained()->restrictOnDelete();
    $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
    $table->unsignedInteger('position')->default(0);
    $table->string('last_message_preview', 255)->nullable();
    $table->timestamp('last_message_at')->nullable();
    $table->unsignedInteger('unread_count')->default(0);
    $table->timestamp('opened_at');
    $table->timestamp('closed_at')->nullable();
    $table->timestamps();

    $table->index(['stage_id', 'position']);
});
```

- [ ] **Step 5: Model**

`app/Models/Conversation.php`:

```php
<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $contact_id
 * @property int $stage_id
 * @property int|null $assigned_user_id
 * @property int $position
 * @property string|null $last_message_preview
 * @property CarbonImmutable|null $last_message_at
 * @property int $unread_count
 * @property CarbonImmutable $opened_at
 * @property CarbonImmutable|null $closed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Contact $contact
 * @property-read Stage $stage
 * @property-read User|null $assignee
 */
#[Fillable([
    'contact_id',
    'stage_id',
    'assigned_user_id',
    'position',
    'last_message_preview',
    'last_message_at',
    'unread_count',
    'opened_at',
    'closed_at',
])]
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Conversation $conversation): void {
            if ($conversation->getAttribute('opened_at') === null) {
                $conversation->opened_at = now()->toImmutable();
            }

            if ($conversation->getAttribute('position') === null) {
                $stageQuery = static::query()->where('stage_id', $conversation->stage_id);
                $conversation->position = $stageQuery->exists() ? (int) $stageQuery->max('position') + 1 : 0;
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
            'unread_count' => 'integer',
            'last_message_at' => 'immutable_datetime',
            'opened_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /**
     * @return BelongsTo<Stage, $this>
     */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    /**
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereNull('closed_at');
    }

    /**
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    public function lastActivityAt(): CarbonImmutable
    {
        return $this->last_message_at ?? $this->opened_at;
    }

    public function formattedLastActivity(): string
    {
        $at = $this->lastActivityAt();

        return $at->isToday() ? $at->format('H:i') : $at->format('d/m/Y');
    }

    public function formattedOpenDuration(): string
    {
        $minutes = max(0, (int) floor($this->opened_at->diffInMinutes(now(), absolute: true)));
        $days = intdiv($minutes, 1440);
        $hours = intdiv($minutes % 1440, 60);
        $remainingMinutes = $minutes % 60;

        return $days > 0 ? "{$days}d {$hours}h" : "{$hours}h {$remainingMinutes}m";
    }
}
```

Nota: o cast `immutable_datetime` garante `CarbonImmutable` mesmo fora do Essentials.

- [ ] **Step 6: Relações inversas**

Em `app/Models/Stage.php`, adicione o `use Illuminate\Database\Eloquent\Collection;`, `use Illuminate\Database\Eloquent\Relations\HasMany;`, a linha `@property-read Collection<int, Conversation> $conversations` no PHPDoc e o método:

```php
/**
 * @return HasMany<Conversation, $this>
 */
public function conversations(): HasMany
{
    return $this->hasMany(Conversation::class);
}
```

Faça exatamente o mesmo em `app/Models/Contact.php`.

- [ ] **Step 7: Factory**

`database/factories/ConversationFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Conversation>
 */
class ConversationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'contact_id' => Contact::factory(),
            'stage_id' => Stage::factory(),
            'assigned_user_id' => null,
            'last_message_preview' => fake()->sentence(6),
            'last_message_at' => now(),
            'unread_count' => 0,
            'opened_at' => now()->subHours(2),
            'closed_at' => null,
        ];
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'closed_at' => now(),
        ]);
    }

    public function assignedTo(User $user): static
    {
        return $this->state(fn (array $attributes): array => [
            'assigned_user_id' => $user->id,
        ]);
    }
}
```

- [ ] **Step 8: Rodar os testes**

Run: `vendor/bin/sail test --compact tests/Feature/Models`
Expected: PASS (todos os testes de models).

- [ ] **Step 9: Pint + PHPStan + commit**

```bash
vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add app/Models database tests
git commit -m "feat: add Conversation model with relations, scopes and formatting helpers

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 4: Ação `MoveConversation`

**Files:**
- Create: `app/Actions/Atendimento/MoveConversation.php`
- Test: `tests/Feature/Actions/MoveConversationTest.php`

**Interfaces:**
- Consumes: `Conversation` (scopes `open()`, `ordered()`), `Stage`.
- Produces: `App\Actions\Atendimento\MoveConversation::handle(Conversation $conversation, Stage $targetStage, int $position): void`.

- [ ] **Step 1: Testes que falham**

```php
<?php

use App\Actions\Atendimento\MoveConversation;
use App\Models\Conversation;
use App\Models\Stage;

/**
 * @return list<int>
 */
function openIdsIn(Stage $stage): array
{
    return Conversation::query()->open()->where('stage_id', $stage->id)->ordered()->pluck('id')->all();
}

/**
 * @return list<int>
 */
function positionsIn(Stage $stage): array
{
    return Conversation::query()->open()->where('stage_id', $stage->id)->ordered()->pluck('position')->all();
}

it('moves a conversation to another stage at the given position and resequences both', function () {
    $source = Stage::factory()->create();
    $target = Stage::factory()->create();
    [$a, $b, $c] = Conversation::factory()->for($source)->count(3)->create();
    [$x, $y] = Conversation::factory()->for($target)->count(2)->create();

    app(MoveConversation::class)->handle($b, $target, 1);

    expect(openIdsIn($source))->toBe([$a->id, $c->id])
        ->and(positionsIn($source))->toBe([0, 1])
        ->and(openIdsIn($target))->toBe([$x->id, $b->id, $y->id])
        ->and(positionsIn($target))->toBe([0, 1, 2])
        ->and($b->refresh()->stage_id)->toBe($target->id);
});

it('reorders within the same stage', function () {
    $stage = Stage::factory()->create();
    [$a, $b, $c] = Conversation::factory()->for($stage)->count(3)->create();

    app(MoveConversation::class)->handle($c, $stage, 0);

    expect(openIdsIn($stage))->toBe([$c->id, $a->id, $b->id])
        ->and(positionsIn($stage))->toBe([0, 1, 2]);
});

it('clamps a position beyond the end to the last slot', function () {
    $source = Stage::factory()->create();
    $target = Stage::factory()->create();
    $moved = Conversation::factory()->for($source)->create();
    [$x, $y] = Conversation::factory()->for($target)->count(2)->create();

    app(MoveConversation::class)->handle($moved, $target, 99);

    expect(openIdsIn($target))->toBe([$x->id, $y->id, $moved->id])
        ->and(positionsIn($target))->toBe([0, 1, 2]);
});

it('ignores closed conversations in the sequence', function () {
    $stage = Stage::factory()->create();
    $closed = Conversation::factory()->for($stage)->closed()->create(['position' => 0]);
    $open = Conversation::factory()->for($stage)->create(['position' => 1]);
    $target = Stage::factory()->create();

    app(MoveConversation::class)->handle($open, $target, 0);

    expect($closed->refresh()->stage_id)->toBe($stage->id)
        ->and(openIdsIn($target))->toBe([$open->id]);
});

it('does nothing when the conversation is closed', function () {
    $source = Stage::factory()->create();
    $target = Stage::factory()->create();
    $closed = Conversation::factory()->for($source)->closed()->create();

    app(MoveConversation::class)->handle($closed, $target, 0);

    expect($closed->refresh()->stage_id)->toBe($source->id);
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Actions/MoveConversationTest.php`
Expected: FAIL (classe inexistente).

- [ ] **Step 3: Implementação**

Run: `vendor/bin/sail artisan make:class Actions/Atendimento/MoveConversation --no-interaction`

```php
<?php

namespace App\Actions\Atendimento;

use App\Models\Conversation;
use App\Models\Stage;
use Illuminate\Support\Facades\DB;

class MoveConversation
{
    /**
     * Move an open conversation to the given zero-based position inside the target stage,
     * resequencing the positions of the source and target stages.
     */
    public function handle(Conversation $conversation, Stage $targetStage, int $position): void
    {
        if (! $conversation->isOpen()) {
            return;
        }

        DB::transaction(function () use ($conversation, $targetStage, $position): void {
            $sourceStageId = $conversation->stage_id;

            if ($sourceStageId !== $targetStage->id) {
                $this->resequence($sourceStageId, except: $conversation->id);
            }

            $targetIds = $this->openIdsOrdered($targetStage->id, except: $conversation->id);
            $index = max(0, min($position, count($targetIds)));
            array_splice($targetIds, $index, 0, [$conversation->id]);

            $conversation->forceFill(['stage_id' => $targetStage->id, 'position' => $index])->save();

            $this->applyPositions($targetIds);
        });
    }

    private function resequence(int $stageId, int $except): void
    {
        $this->applyPositions($this->openIdsOrdered($stageId, $except));
    }

    /**
     * @return list<int>
     */
    private function openIdsOrdered(int $stageId, int $except): array
    {
        return Conversation::query()
            ->open()
            ->where('stage_id', $stageId)
            ->whereKeyNot($except)
            ->ordered()
            ->pluck('id')
            ->all();
    }

    /**
     * @param  list<int>  $orderedIds
     */
    private function applyPositions(array $orderedIds): void
    {
        foreach ($orderedIds as $index => $id) {
            Conversation::query()->whereKey($id)->update(['position' => $index]);
        }
    }
}
```

- [ ] **Step 4: Rodar os testes**

Run: `vendor/bin/sail test --compact tests/Feature/Actions/MoveConversationTest.php`
Expected: PASS (5 testes).

- [ ] **Step 5: Pint + PHPStan + commit**

```bash
vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add app/Actions tests/Feature/Actions
git commit -m "feat: add MoveConversation action

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 5: Ação `ReorderStages`

**Files:**
- Create: `app/Actions/Atendimento/ReorderStages.php`
- Test: `tests/Feature/Actions/ReorderStagesTest.php`

**Interfaces:**
- Produces: `App\Actions\Atendimento\ReorderStages::handle(Stage $stage, int $position): void`.

- [ ] **Step 1: Testes que falham**

```php
<?php

use App\Actions\Atendimento\ReorderStages;
use App\Models\Stage;

it('moves an active stage to the given position among active stages', function () {
    [$a, $b, $c] = [
        Stage::factory()->create(['position' => 0]),
        Stage::factory()->create(['position' => 1]),
        Stage::factory()->create(['position' => 2]),
    ];

    app(ReorderStages::class)->handle($c, 0);

    expect(Stage::query()->ordered()->pluck('id')->all())->toBe([$c->id, $a->id, $b->id])
        ->and(Stage::query()->ordered()->pluck('position')->all())->toBe([0, 1, 2]);
});

it('keeps inactive stages after the active ones', function () {
    $a = Stage::factory()->create(['position' => 0]);
    $inactive = Stage::factory()->inactive()->create(['position' => 1]);
    $b = Stage::factory()->create(['position' => 2]);

    app(ReorderStages::class)->handle($b, 0);

    expect(Stage::query()->ordered()->pluck('id')->all())->toBe([$b->id, $a->id, $inactive->id])
        ->and(Stage::query()->ordered()->pluck('position')->all())->toBe([0, 1, 2]);
});

it('clamps positions beyond the end', function () {
    $a = Stage::factory()->create(['position' => 0]);
    $b = Stage::factory()->create(['position' => 1]);

    app(ReorderStages::class)->handle($a, 50);

    expect(Stage::query()->ordered()->pluck('id')->all())->toBe([$b->id, $a->id]);
});

it('does nothing for an inactive stage', function () {
    $a = Stage::factory()->create(['position' => 0]);
    $inactive = Stage::factory()->inactive()->create(['position' => 1]);

    app(ReorderStages::class)->handle($inactive, 0);

    expect(Stage::query()->ordered()->pluck('id')->all())->toBe([$a->id, $inactive->id]);
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Actions/ReorderStagesTest.php`
Expected: FAIL.

- [ ] **Step 3: Implementação**

Run: `vendor/bin/sail artisan make:class Actions/Atendimento/ReorderStages --no-interaction`

```php
<?php

namespace App\Actions\Atendimento;

use App\Models\Stage;
use Illuminate\Support\Facades\DB;

class ReorderStages
{
    /**
     * Place an active stage at the given zero-based position among the active stages,
     * then resequence all stages (active first, inactive after).
     */
    public function handle(Stage $stage, int $position): void
    {
        if (! $stage->is_active) {
            return;
        }

        DB::transaction(function () use ($stage, $position): void {
            $activeIds = Stage::query()->active()->whereKeyNot($stage->id)->ordered()->pluck('id')->all();
            $index = max(0, min($position, count($activeIds)));
            array_splice($activeIds, $index, 0, [$stage->id]);

            $inactiveIds = Stage::query()->where('is_active', false)->ordered()->pluck('id')->all();

            foreach ([...$activeIds, ...$inactiveIds] as $newPosition => $id) {
                Stage::query()->whereKey($id)->update(['position' => $newPosition]);
            }
        });
    }
}
```

- [ ] **Step 4: Rodar os testes**

Run: `vendor/bin/sail test --compact tests/Feature/Actions/ReorderStagesTest.php`
Expected: PASS (4 testes).

- [ ] **Step 5: Pint + PHPStan + commit**

```bash
vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add app/Actions tests/Feature/Actions
git commit -m "feat: add ReorderStages action

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 6: `StageResource` (Etapas)

**Files:**
- Create: `app/Filament/Resources/Stages/StageResource.php`
- Create: `app/Filament/Resources/Stages/Schemas/StageForm.php`
- Create: `app/Filament/Resources/Stages/Tables/StagesTable.php`
- Create: `app/Filament/Resources/Stages/Pages/{ListStages,CreateStage,EditStage}.php`
- Test: `tests/Feature/Filament/StageResourceTest.php`

**Interfaces:**
- Produces: `App\Filament\Resources\Stages\StageResource` (usado pela página do board via `StageResource::getUrl()`).

- [ ] **Step 1: Gerar o resource**

Run: `vendor/bin/sail artisan make:filament-resource Stage --no-interaction`

Isso cria os arquivos listados acima com `StageForm::configure()` e `StagesTable::configure()` vazios.

- [ ] **Step 2: Testes que falham**

`tests/Feature/Filament/StageResourceTest.php`:

```php
<?php

use App\Filament\Resources\Stages\Pages\CreateStage;
use App\Filament\Resources\Stages\Pages\EditStage;
use App\Filament\Resources\Stages\Pages\ListStages;
use App\Models\Conversation;
use App\Models\Stage;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseHas;

beforeEach(fn () => loginAsAttendant());

it('lists stages', function () {
    $stages = Stage::factory()->count(2)->create();

    Livewire::test(ListStages::class)
        ->assertOk()
        ->assertCanSeeTableRecords($stages);
});

it('creates a stage at the last position', function () {
    Stage::factory()->create(['position' => 0]);

    Livewire::test(CreateStage::class)
        ->fillForm(['name' => 'FOLLOW UP', 'color' => '#123456', 'is_active' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    assertDatabaseHas(Stage::class, ['name' => 'FOLLOW UP', 'color' => '#123456', 'position' => 1]);
});

it('validates required fields', function () {
    Livewire::test(CreateStage::class)
        ->fillForm(['name' => '', 'color' => ''])
        ->call('create')
        ->assertHasFormErrors(['name' => 'required', 'color' => 'required']);
});

it('edits a stage', function () {
    $stage = Stage::factory()->create();

    Livewire::test(EditStage::class, ['record' => $stage->getRouteKey()])
        ->fillForm(['name' => 'NOVO NOME', 'is_active' => false])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($stage->refresh())->name->toBe('NOVO NOME')->is_active->toBeFalse();
});

it('blocks deleting a stage that still has conversations', function () {
    $stage = Stage::factory()->create();
    Conversation::factory()->for($stage)->create();

    Livewire::test(EditStage::class, ['record' => $stage->getRouteKey()])
        ->callAction('delete')
        ->assertNotified('Etapa possui conversas');

    expect(Stage::query()->whereKey($stage->id)->exists())->toBeTrue();
});

it('deletes an empty stage', function () {
    $stage = Stage::factory()->create();

    Livewire::test(EditStage::class, ['record' => $stage->getRouteKey()])
        ->callAction('delete');

    expect(Stage::query()->whereKey($stage->id)->exists())->toBeFalse();
});
```

- [ ] **Step 3: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Filament/StageResourceTest.php`
Expected: FAIL (form vazio → campos inexistentes; notificação ausente).

- [ ] **Step 4: Resource**

`app/Filament/Resources/Stages/StageResource.php` — substitua as propriedades no topo da classe por:

```php
protected static ?string $model = Stage::class;

protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedViewColumns;

protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

protected static ?int $navigationSort = 10;

protected static ?string $modelLabel = 'etapa';

protected static ?string $pluralModelLabel = 'etapas';

protected static ?string $recordTitleAttribute = 'name';
```

Adicione `use UnitEnum;` aos imports.

- [ ] **Step 5: Formulário**

`app/Filament/Resources/Stages/Schemas/StageForm.php`:

```php
<?php

namespace App\Filament\Resources\Stages\Schemas;

use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class StageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nome')
                    ->required()
                    ->maxLength(100),
                ColorPicker::make('color')
                    ->label('Cor')
                    ->required()
                    ->rules(['regex:/^#[0-9A-Fa-f]{6}$/']),
                Toggle::make('is_active')
                    ->label('Ativa')
                    ->default(true),
            ]);
    }
}
```

- [ ] **Step 6: Tabela**

`app/Filament/Resources/Stages/Tables/StagesTable.php`:

```php
<?php

namespace App\Filament\Resources\Stages\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\ColorColumn;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class StagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->searchable(),
                ColorColumn::make('color')
                    ->label('Cor'),
                IconColumn::make('is_active')
                    ->label('Ativa')
                    ->boolean(),
                TextColumn::make('conversations_count')
                    ->label('Conversas')
                    ->counts('conversations'),
            ])
            ->filters([
                //
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
```

- [ ] **Step 7: Bloquear exclusão com conversas**

`app/Filament/Resources/Stages/Pages/EditStage.php`:

```php
<?php

namespace App\Filament\Resources\Stages\Pages;

use App\Filament\Resources\Stages\StageResource;
use App\Models\Stage;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditStage extends EditRecord
{
    protected static string $resource = StageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (DeleteAction $action, Stage $record): void {
                    if (! $record->conversations()->exists()) {
                        return;
                    }

                    Notification::make()
                        ->danger()
                        ->title('Etapa possui conversas')
                        ->body('Mova ou feche as conversas desta etapa antes de excluí-la.')
                        ->send();

                    $action->cancel();
                }),
        ];
    }
}
```

- [ ] **Step 8: Rodar os testes**

Run: `vendor/bin/sail test --compact tests/Feature/Filament/StageResourceTest.php`
Expected: PASS (6 testes).

- [ ] **Step 9: Pint + PHPStan + commit**

```bash
vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add app/Filament tests/Feature/Filament
git commit -m "feat: add StageResource with reorderable table and guarded delete

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 7: `ContactResource` (Contatos)

**Files:**
- Create: `app/Filament/Resources/Contacts/**` (gerado)
- Test: `tests/Feature/Filament/ContactResourceTest.php`

**Interfaces:**
- Produces: `App\Filament\Resources\Contacts\ContactResource`.

- [ ] **Step 1: Gerar**

Run: `vendor/bin/sail artisan make:filament-resource Contact --no-interaction`

- [ ] **Step 2: Testes que falham**

```php
<?php

use App\Filament\Resources\Contacts\Pages\CreateContact;
use App\Filament\Resources\Contacts\Pages\ListContacts;
use App\Models\Contact;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseHas;

beforeEach(fn () => loginAsAttendant());

it('lists contacts', function () {
    $contacts = Contact::factory()->count(2)->create();

    Livewire::test(ListContacts::class)
        ->assertOk()
        ->assertCanSeeTableRecords($contacts);
});

it('creates a contact', function () {
    Livewire::test(CreateContact::class)
        ->fillForm(['name' => 'Rafaela Ferreira', 'phone' => '+5511999990001'])
        ->call('create')
        ->assertHasNoFormErrors();

    assertDatabaseHas(Contact::class, ['name' => 'Rafaela Ferreira', 'phone' => '+5511999990001']);
});

it('validates phone format and uniqueness', function (string $phone, string $rule) {
    Contact::factory()->create(['phone' => '+5511999990002']);

    Livewire::test(CreateContact::class)
        ->fillForm(['name' => 'Alguém', 'phone' => $phone])
        ->call('create')
        ->assertHasFormErrors(['phone' => $rule]);
})->with([
    'not E.164' => ['11999990002', 'regex'],
    'duplicated' => ['+5511999990002', 'unique'],
]);
```

- [ ] **Step 3: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Filament/ContactResourceTest.php`
Expected: FAIL.

- [ ] **Step 4: Resource**

Em `app/Filament/Resources/Contacts/ContactResource.php` substitua as propriedades por:

```php
protected static ?string $model = Contact::class;

protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

protected static ?int $navigationSort = 20;

protected static ?string $modelLabel = 'contato';

protected static ?string $pluralModelLabel = 'contatos';

protected static ?string $recordTitleAttribute = 'name';
```

Adicione `use UnitEnum;`.

- [ ] **Step 5: Formulário**

`app/Filament/Resources/Contacts/Schemas/ContactForm.php`:

```php
<?php

namespace App\Filament\Resources\Contacts\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class ContactForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nome')
                    ->required()
                    ->maxLength(150),
                TextInput::make('phone')
                    ->label('Telefone')
                    ->helperText('Formato internacional, ex.: +5511999999999')
                    ->required()
                    ->maxLength(20)
                    ->regex('/^\+[1-9]\d{7,14}$/')
                    ->unique(ignoreRecord: true),
            ]);
    }
}
```

- [ ] **Step 6: Tabela**

`app/Filament/Resources/Contacts/Tables/ContactsTable.php` — substitua o `columns([...])` por:

```php
->columns([
    TextColumn::make('name')
        ->label('Nome')
        ->searchable(),
    TextColumn::make('phone')
        ->label('Telefone')
        ->searchable(),
    TextColumn::make('conversations_count')
        ->label('Conversas')
        ->counts('conversations'),
])
```

Adicione `use Filament\Tables\Columns\TextColumn;`.

- [ ] **Step 7: Rodar os testes**

Run: `vendor/bin/sail test --compact tests/Feature/Filament/ContactResourceTest.php`
Expected: PASS (4 testes, dataset com 2 casos).

- [ ] **Step 8: Pint + PHPStan + commit**

```bash
vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add app/Filament tests/Feature/Filament
git commit -m "feat: add ContactResource

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 8: `ConversationResource` (Conversas)

**Files:**
- Create: `app/Filament/Resources/Conversations/**` (gerado)
- Test: `tests/Feature/Filament/ConversationResourceTest.php`

**Interfaces:**
- Produces: `App\Filament\Resources\Conversations\ConversationResource` com ação de tabela `toggleClosed`.

- [ ] **Step 1: Gerar**

Run: `vendor/bin/sail artisan make:filament-resource Conversation --no-interaction`

- [ ] **Step 2: Testes que falham**

```php
<?php

use App\Filament\Resources\Conversations\Pages\CreateConversation;
use App\Filament\Resources\Conversations\Pages\ListConversations;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseHas;

beforeEach(fn () => loginAsAttendant());

it('lists conversations', function () {
    $conversations = Conversation::factory()->count(2)->create();

    Livewire::test(ListConversations::class)
        ->assertOk()
        ->assertCanSeeTableRecords($conversations);
});

it('creates a conversation at the end of the stage', function () {
    $stage = Stage::factory()->create();
    $contact = Contact::factory()->create();
    $user = User::factory()->create();
    Conversation::factory()->for($stage)->create();

    Livewire::test(CreateConversation::class)
        ->fillForm([
            'contact_id' => $contact->id,
            'stage_id' => $stage->id,
            'assigned_user_id' => $user->id,
            'last_message_preview' => 'Olá, preciso de ajuda',
            'unread_count' => 2,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    assertDatabaseHas(Conversation::class, [
        'contact_id' => $contact->id,
        'stage_id' => $stage->id,
        'assigned_user_id' => $user->id,
        'position' => 1,
        'unread_count' => 2,
    ]);
});

it('requires contact and stage', function () {
    Livewire::test(CreateConversation::class)
        ->fillForm(['contact_id' => null, 'stage_id' => null])
        ->call('create')
        ->assertHasFormErrors(['contact_id' => 'required', 'stage_id' => 'required']);
});

it('closes and reopens a conversation from the table', function () {
    $conversation = Conversation::factory()->create();

    Livewire::test(ListConversations::class)
        ->callAction(TestAction::make('toggleClosed')->table($conversation));

    expect($conversation->refresh()->closed_at)->not->toBeNull();

    Livewire::test(ListConversations::class)
        ->callAction(TestAction::make('toggleClosed')->table($conversation));

    expect($conversation->refresh()->closed_at)->toBeNull();
});

it('filters by stage', function () {
    $stage = Stage::factory()->create();
    $inStage = Conversation::factory()->for($stage)->create();
    $other = Conversation::factory()->create();

    Livewire::test(ListConversations::class)
        ->filterTable('stage_id', $stage->id)
        ->assertCanSeeTableRecords([$inStage])
        ->assertCanNotSeeTableRecords([$other]);
});
```

- [ ] **Step 3: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Filament/ConversationResourceTest.php`
Expected: FAIL.

- [ ] **Step 4: Resource**

Em `app/Filament/Resources/Conversations/ConversationResource.php` substitua as propriedades por:

```php
protected static ?string $model = Conversation::class;

protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

protected static ?int $navigationSort = 30;

protected static ?string $modelLabel = 'conversa';

protected static ?string $pluralModelLabel = 'conversas';
```

Adicione `use UnitEnum;`.

- [ ] **Step 5: Formulário**

`app/Filament/Resources/Conversations/Schemas/ConversationForm.php`:

```php
<?php

namespace App\Filament\Resources\Conversations\Schemas;

use App\Models\Stage;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class ConversationForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('contact_id')
                    ->label('Contato')
                    ->relationship(name: 'contact', titleAttribute: 'name')
                    ->searchable(['name', 'phone'])
                    ->preload()
                    ->required()
                    ->createOptionForm([
                        TextInput::make('name')
                            ->label('Nome')
                            ->required()
                            ->maxLength(150),
                        TextInput::make('phone')
                            ->label('Telefone')
                            ->required()
                            ->maxLength(20)
                            ->regex('/^\+[1-9]\d{7,14}$/')
                            ->unique(),
                    ]),
                Select::make('stage_id')
                    ->label('Etapa')
                    ->options(fn (): array => Stage::query()->active()->ordered()->pluck('name', 'id')->all())
                    ->required(),
                Select::make('assigned_user_id')
                    ->label('Atendente')
                    ->relationship(name: 'assignee', titleAttribute: 'name')
                    ->searchable()
                    ->preload()
                    ->nullable(),
                Textarea::make('last_message_preview')
                    ->label('Prévia da última mensagem')
                    ->maxLength(255)
                    ->rows(2)
                    ->nullable(),
                TextInput::make('unread_count')
                    ->label('Não lidas')
                    ->integer()
                    ->minValue(0)
                    ->default(0),
            ]);
    }
}
```

- [ ] **Step 6: Tabela**

`app/Filament/Resources/Conversations/Tables/ConversationsTable.php`:

```php
<?php

namespace App\Filament\Resources\Conversations\Tables;

use App\Models\Conversation;
use App\Models\Stage;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ConversationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('last_message_at', 'desc')
            ->columns([
                TextColumn::make('contact.name')
                    ->label('Contato')
                    ->searchable(),
                TextColumn::make('stage.name')
                    ->label('Etapa')
                    ->badge()
                    ->color(fn (Conversation $record): array => self::colorFromHex($record->stage->color)),
                TextColumn::make('assignee.name')
                    ->label('Atendente')
                    ->placeholder('Sem atendente'),
                TextColumn::make('last_message_at')
                    ->label('Última atividade')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('unread_count')
                    ->label('Não lidas'),
                TextColumn::make('closed_at')
                    ->label('Estado')
                    ->formatStateUsing(fn (?string $state): string => $state === null ? 'Aberta' : 'Fechada')
                    ->default('Aberta'),
            ])
            ->filters([
                SelectFilter::make('stage_id')
                    ->label('Etapa')
                    ->options(fn (): array => Stage::query()->ordered()->pluck('name', 'id')->all()),
                SelectFilter::make('assigned_user_id')
                    ->label('Atendente')
                    ->relationship('assignee', 'name'),
                TernaryFilter::make('closed')
                    ->label('Estado')
                    ->trueLabel('Fechadas')
                    ->falseLabel('Abertas')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('closed_at'),
                        false: fn (Builder $query): Builder => $query->whereNull('closed_at'),
                    ),
            ])
            ->recordActions([
                Action::make('toggleClosed')
                    ->label(fn (Conversation $record): string => $record->isOpen() ? 'Fechar' : 'Reabrir')
                    ->icon(fn (Conversation $record) => $record->isOpen() ? Heroicon::OutlinedLockClosed : Heroicon::OutlinedLockOpen)
                    ->action(function (Conversation $record): void {
                        $record->forceFill(['closed_at' => $record->isOpen() ? now() : null])->save();
                    }),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Build a Filament color palette from a hex color so the badge follows the stage color.
     *
     * @return array<int|string, string>
     */
    private static function colorFromHex(string $hex): array
    {
        return \Filament\Support\Colors\Color::hex($hex);
    }
}
```

`Color::hex()` existe em `Filament\Support\Colors\Color` (verificado no vendor).

- [ ] **Step 7: Rodar os testes**

Run: `vendor/bin/sail test --compact tests/Feature/Filament/ConversationResourceTest.php`
Expected: PASS (5 testes).

- [ ] **Step 8: Pint + PHPStan + commit**

```bash
vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add app/Filament tests/Feature/Filament
git commit -m "feat: add ConversationResource with close/reopen action and filters

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 9: Tema do painel + página `Atendimento` (casca) + `FilamentUser`

**Files:**
- Create: `resources/css/filament/admin/theme.css` (gerado)
- Modify: `vite.config.js` (gerado/automático)
- Modify: `app/Providers/Filament/AdminPanelProvider.php`
- Modify: `app/Models/User.php` (implementar `FilamentUser`)
- Create: `app/Filament/Pages/Atendimento.php`
- Create: `resources/views/filament/pages/atendimento.blade.php`
- Test: `tests/Feature/Filament/AtendimentoPageTest.php`

**Interfaces:**
- Produces: `App\Filament\Pages\Atendimento` acessível em `/admin/atendimento`.

- [ ] **Step 1: Teste que falha**

`tests/Feature/Filament/AtendimentoPageTest.php`:

```php
<?php

use App\Filament\Pages\Atendimento;
use Livewire\Livewire;

it('redirects guests to the login page', function () {
    $this->get('/admin/atendimento')->assertRedirect('/admin/login');
});

it('renders for an authenticated attendant', function () {
    loginAsAttendant();

    $this->get('/admin/atendimento')->assertOk()->assertSee('Atendimento');

    Livewire::test(Atendimento::class)->assertOk();
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Filament/AtendimentoPageTest.php`
Expected: FAIL (404 / classe inexistente).

- [ ] **Step 3: User implementa FilamentUser**

O middleware do Filament retorna 403 fora do ambiente `local` quando o `User` não implementa `FilamentUser` (os testes rodam em `testing`). Em `app/Models/User.php`:

```php
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;

class User extends Authenticatable implements FilamentUser
{
    // ...

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }
}
```

- [ ] **Step 4: Gerar a página**

Run: `vendor/bin/sail artisan make:filament-page Atendimento --no-interaction`

`app/Filament/Pages/Atendimento.php`:

```php
<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class Atendimento extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $navigationLabel = 'Atendimento';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Atendimento';

    protected static ?string $slug = 'atendimento';

    protected string $view = 'filament.pages.atendimento';
}
```

A view gerada (`resources/views/filament/pages/atendimento.blade.php`) fica por enquanto:

```blade
<x-filament-panels::page>
    <div class="text-sm text-gray-500">Board em construção.</div>
</x-filament-panels::page>
```

- [ ] **Step 5: Rodar o teste**

Run: `vendor/bin/sail test --compact tests/Feature/Filament/AtendimentoPageTest.php`
Expected: PASS (2 testes).

- [ ] **Step 6: Criar o tema**

Run no host (Node 22 instalado): `php artisan make:filament-theme admin --no-interaction`

O comando instala `tailwindcss@latest` e `@tailwindcss/vite` como devDependencies (já existem como dependencies, a mudança em `package.json` é aceitável), cria `resources/css/filament/admin/theme.css`, tenta adicionar a entrada em `vite.config.js` e `->viteTheme()` no provider. Confira a saída: se disser que não conseguiu, faça manualmente:

Em `vite.config.js`, no array `input`:

```js
input: ['resources/css/app.css', 'resources/js/app.js', 'resources/css/filament/admin/theme.css'],
```

Em `AdminPanelProvider::panel()`, após `->colors([...])`:

```php
->viteTheme('resources/css/filament/admin/theme.css')
```

- [ ] **Step 7: Conferir o theme.css**

`resources/css/filament/admin/theme.css` deve conter (ajuste se o gerado divergir):

```css
@import '../../../../vendor/filament/filament/resources/css/theme.css';

@source '../../../../app/Filament/**/*';
@source '../../../../resources/views/filament/**/*';
```

- [ ] **Step 8: Compilar e verificar**

Run: `npm run build`
Expected: build sem erros, com `public/build/assets/theme-*.css` no manifesto.

Run: `vendor/bin/sail test --compact tests/Feature/Filament/AtendimentoPageTest.php`
Expected: PASS.

- [ ] **Step 9: Pint + PHPStan + commit**

```bash
vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add app resources vite.config.js package.json package-lock.json tests
git commit -m "feat: add Atendimento page shell, panel theme and FilamentUser contract

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 10: Renderização do board (colunas e cards)

**Files:**
- Modify: `app/Filament/Pages/Atendimento.php`
- Modify: `resources/views/filament/pages/atendimento.blade.php`
- Create: `resources/views/filament/pages/atendimento/conversation-card.blade.php`
- Test: `tests/Feature/Filament/AtendimentoPageTest.php`

**Interfaces:**
- Produces: propriedade computada `Atendimento::stages(): Collection<int, Stage>` com `conversations` abertas ordenadas e `contact`/`assignee` carregados.

- [ ] **Step 1: Testes que falham** (adicionar ao arquivo existente)

```php
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;

it('renders active stages in order and hides inactive ones', function () {
    loginAsAttendant();
    Stage::factory()->create(['name' => 'LOGISTICA', 'position' => 2]);
    Stage::factory()->create(['name' => 'SDR', 'position' => 0]);
    Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
    Stage::factory()->inactive()->create(['name' => 'ARQUIVO', 'position' => 3]);

    Livewire::test(Atendimento::class)
        ->assertSeeInOrder(['SDR', 'ATENDIMENTO', 'LOGISTICA'])
        ->assertDontSee('ARQUIVO');
});

it('renders open conversation cards inside their stage and hides closed ones', function () {
    loginAsAttendant();
    $user = User::factory()->create(['name' => 'Felipe Transfer']);
    $stage = Stage::factory()->create(['name' => 'SDR']);
    Conversation::factory()->for($stage)->assignedTo($user)->create([
        'last_message_preview' => 'Preciso de algumas informações',
        'unread_count' => 3,
    ])->contact->update(['name' => 'Rafaela Ferreira']);
    Conversation::factory()->for($stage)->closed()->create()->contact->update(['name' => 'Fechada Silva']);
    Conversation::factory()->for($stage)->create(['last_message_preview' => null]);

    Livewire::test(Atendimento::class)
        ->assertSee('Rafaela Ferreira')
        ->assertSee('Preciso de algumas informações')
        ->assertSee('Felipe Transfer')
        ->assertSee('Sem atendente')
        ->assertSee('Sem mensagens')
        ->assertDontSee('Fechada Silva');
});

it('shows a placeholder for empty stages', function () {
    loginAsAttendant();
    Stage::factory()->create();

    Livewire::test(Atendimento::class)->assertSee('Nenhuma conversa');
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Filament/AtendimentoPageTest.php`
Expected: FAIL (nomes não aparecem).

- [ ] **Step 3: Propriedade computada**

Em `app/Filament/Pages/Atendimento.php` adicione os imports e o método:

```php
use App\Models\Stage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Livewire\Attributes\Computed;

/**
 * @return Collection<int, Stage>
 */
#[Computed]
public function stages(): Collection
{
    return Stage::query()
        ->active()
        ->ordered()
        ->with(['conversations' => fn (HasMany $query) => $query->open()->ordered()->with(['contact', 'assignee'])])
        ->get();
}
```

- [ ] **Step 4: View do board**

`resources/views/filament/pages/atendimento.blade.php`:

```blade
<x-filament-panels::page>
    <div class="flex items-start gap-4 overflow-x-auto pb-4">
        @foreach ($this->stages as $stage)
            <section
                wire:key="stage-{{ $stage->id }}"
                class="flex w-80 shrink-0 flex-col rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"
                style="max-height: calc(100vh - 12rem); border-top: 4px solid {{ $stage->color }};"
            >
                <header class="flex items-center justify-between px-4 py-3">
                    <h2 class="truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $stage->name }}</h2>
                    <x-filament::badge color="gray">{{ $stage->conversations->count() }}</x-filament::badge>
                </header>

                <ul class="flex min-h-24 flex-1 flex-col gap-2 overflow-y-auto px-3 pb-3">
                    @forelse ($stage->conversations as $conversation)
                        <li wire:key="conversation-{{ $conversation->id }}">
                            @include('filament.pages.atendimento.conversation-card', ['conversation' => $conversation])
                        </li>
                    @empty
                        <li class="rounded-lg border border-dashed border-gray-200 p-4 text-center text-sm text-gray-500 dark:border-gray-700">
                            Nenhuma conversa
                        </li>
                    @endforelse
                </ul>
            </section>
        @endforeach
    </div>
</x-filament-panels::page>
```

- [ ] **Step 5: Card**

`resources/views/filament/pages/atendimento/conversation-card.blade.php`:

```blade
@php
    /** @var \App\Models\Conversation $conversation */
@endphp
<article class="rounded-lg bg-gray-50 p-3 ring-1 ring-gray-950/5 dark:bg-gray-800 dark:ring-white/10">
    <div class="flex items-start gap-3">
        <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-gray-200 text-base font-semibold text-gray-700 dark:bg-gray-700 dark:text-gray-200">
            {{ $conversation->contact->initial }}
        </div>

        <div class="min-w-0 flex-1">
            <div class="flex items-center justify-between gap-2">
                <p class="truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $conversation->contact->name }}</p>
                <span class="shrink-0 text-xs text-gray-500">{{ $conversation->formattedLastActivity() }}</span>
            </div>

            <div class="flex items-center justify-between gap-2">
                <p class="truncate text-sm text-gray-600 dark:text-gray-300">{{ $conversation->last_message_preview ?? 'Sem mensagens' }}</p>
                @if ($conversation->unread_count > 0)
                    <span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-red-500 text-xs font-semibold text-white">
                        {{ $conversation->unread_count }}
                    </span>
                @endif
            </div>
        </div>
    </div>

    <div class="mt-3 flex items-center justify-between gap-2">
        <x-filament::badge color="danger" icon="heroicon-m-clock" size="sm">
            {{ $conversation->formattedOpenDuration() }}
        </x-filament::badge>
        <span class="truncate text-xs text-gray-500">{{ $conversation->assignee?->name ?? 'Sem atendente' }}</span>
    </div>
</article>
```

- [ ] **Step 6: Rodar os testes**

Run: `vendor/bin/sail test --compact tests/Feature/Filament/AtendimentoPageTest.php`
Expected: PASS (5 testes).

- [ ] **Step 7: Recompilar o tema e conferir no navegador**

Run: `npm run build`
Depois: `vendor/bin/sail artisan db:seed --class=StageSeeder` e, se quiser cards de exemplo, `vendor/bin/sail artisan tinker --execute 'App\Models\Conversation::factory()->count(6)->create();'` (apenas em desenvolvimento). Abra `/admin/atendimento` e confira colunas coloridas e cards.

- [ ] **Step 8: Pint + PHPStan + commit**

```bash
vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add app resources tests
git commit -m "feat: render kanban columns and conversation cards

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 11: Drag-and-drop com `wire:sort` + polling

**Files:**
- Modify: `app/Filament/Pages/Atendimento.php`
- Modify: `resources/views/filament/pages/atendimento.blade.php`
- Test: `tests/Feature/Filament/AtendimentoPageTest.php`

**Interfaces:**
- Consumes: `MoveConversation::handle(Conversation, Stage, int)`, `ReorderStages::handle(Stage, int)`.
- Produces: `Atendimento::moveConversation(int|string $conversationId, int|string $position, int|string $stageId): void` e `Atendimento::reorderStages(int|string $stageId, int|string $position): void`.

- [ ] **Step 1: Testes que falham** (adicionar ao arquivo)

```php
it('moves a conversation between stages via drag and drop', function () {
    loginAsAttendant();
    $source = Stage::factory()->create(['position' => 0]);
    $target = Stage::factory()->create(['position' => 1]);
    $moved = Conversation::factory()->for($source)->create();
    $existing = Conversation::factory()->for($target)->create();

    Livewire::test(Atendimento::class)
        ->call('moveConversation', (string) $moved->id, 0, (string) $target->id)
        ->assertOk();

    expect($moved->refresh())->stage_id->toBe($target->id)->position->toBe(0)
        ->and($existing->refresh()->position)->toBe(1);
});

it('reorders stages via drag and drop', function () {
    loginAsAttendant();
    $a = Stage::factory()->create(['position' => 0]);
    $b = Stage::factory()->create(['position' => 1]);

    Livewire::test(Atendimento::class)
        ->call('reorderStages', (string) $b->id, 0)
        ->assertOk();

    expect(Stage::query()->ordered()->pluck('id')->all())->toBe([$b->id, $a->id]);
});

it('returns 404 when moving to an inactive or unknown stage', function () {
    loginAsAttendant();
    $conversation = Conversation::factory()->create();
    $inactive = Stage::factory()->inactive()->create();

    Livewire::test(Atendimento::class)
        ->call('moveConversation', $conversation->id, 0, $inactive->id)
        ->assertNotFound();

    Livewire::test(Atendimento::class)
        ->call('moveConversation', $conversation->id, 0, 999999)
        ->assertNotFound();
});

it('renders the sortable attributes and polling', function () {
    loginAsAttendant();
    $stage = Stage::factory()->create();
    Conversation::factory()->for($stage)->create();

    Livewire::test(Atendimento::class)
        ->assertSeeHtml('wire:poll.15s')
        ->assertSeeHtml('wire:sort="reorderStages"')
        ->assertSeeHtml('wire:sort="moveConversation"')
        ->assertSeeHtml('wire:sort:group="conversations"')
        ->assertSeeHtml('wire:sort:group-id="'.$stage->id.'"');
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Filament/AtendimentoPageTest.php`
Expected: FAIL (métodos inexistentes).

- [ ] **Step 3: Handlers na página**

Adicione a `app/Filament/Pages/Atendimento.php`:

```php
use App\Actions\Atendimento\MoveConversation;
use App\Actions\Atendimento\ReorderStages;
use App\Models\Conversation;

public function moveConversation(int|string $conversationId, int|string $position, int|string $stageId): void
{
    $conversation = Conversation::query()->findOrFail((int) $conversationId);
    $stage = Stage::query()->active()->findOrFail((int) $stageId);

    app(MoveConversation::class)->handle($conversation, $stage, (int) $position);

    unset($this->stages);
}

public function reorderStages(int|string $stageId, int|string $position): void
{
    $stage = Stage::query()->active()->findOrFail((int) $stageId);

    app(ReorderStages::class)->handle($stage, (int) $position);

    unset($this->stages);
}
```

`wire:sort` envia o id do `wire:sort:item` como string; por isso os parâmetros aceitam `int|string` e são convertidos.

- [ ] **Step 4: Atributos na view**

Em `resources/views/filament/pages/atendimento.blade.php`:

- No `<div>` raiz do board, adicione `wire:poll.15s` e `wire:sort="reorderStages"`.
- Em cada `<section>` de etapa, adicione `wire:sort:item="{{ $stage->id }}"`.
- No `<header>` da etapa, adicione `wire:sort:handle` e a classe `cursor-grab`.
- No `<ul>` de cards, adicione `wire:sort="moveConversation" wire:sort:group="conversations" wire:sort:group-id="{{ $stage->id }}"`.
- Em cada `<li>` de card, adicione `wire:sort:item="{{ $conversation->id }}"` e a classe `cursor-grab`.
- No `<li>` do placeholder "Nenhuma conversa", adicione `wire:sort:ignore`.

Resultado esperado do topo da view:

```blade
<x-filament-panels::page>
    <div
        wire:poll.15s
        wire:sort="reorderStages"
        class="flex items-start gap-4 overflow-x-auto pb-4"
    >
        @foreach ($this->stages as $stage)
            <section
                wire:key="stage-{{ $stage->id }}"
                wire:sort:item="{{ $stage->id }}"
                class="flex w-80 shrink-0 flex-col rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"
                style="max-height: calc(100vh - 12rem); border-top: 4px solid {{ $stage->color }};"
            >
                <header wire:sort:handle class="flex cursor-grab items-center justify-between px-4 py-3">
                    ...
                </header>

                <ul
                    wire:sort="moveConversation"
                    wire:sort:group="conversations"
                    wire:sort:group-id="{{ $stage->id }}"
                    class="flex min-h-24 flex-1 flex-col gap-2 overflow-y-auto px-3 pb-3"
                >
                    @forelse ($stage->conversations as $conversation)
                        <li wire:key="conversation-{{ $conversation->id }}" wire:sort:item="{{ $conversation->id }}" class="cursor-grab">
                            @include('filament.pages.atendimento.conversation-card', ['conversation' => $conversation])
                        </li>
                    @empty
                        <li wire:sort:ignore class="...">Nenhuma conversa</li>
                    @endforelse
                </ul>
            </section>
        @endforeach
    </div>
</x-filament-panels::page>
```

- [ ] **Step 5: Rodar os testes**

Run: `vendor/bin/sail test --compact tests/Feature/Filament/AtendimentoPageTest.php`
Expected: PASS (9 testes).

- [ ] **Step 6: Verificação manual do arrastar**

Run: `npm run build`. No navegador, em `/admin/atendimento`: arraste um card para outra coluna (deve persistir após recarregar) e arraste uma coluna pelo cabeçalho. Se o arrasto de coluna "capturar" os cards (sortables aninhados conflitando), remova `wire:sort="reorderStages"`/`wire:sort:item` das colunas, mantenha o reordenamento apenas pelo `StageResource` e registre isso no commit.

- [ ] **Step 7: Pint + PHPStan + commit**

```bash
vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add app resources tests
git commit -m "feat: drag and drop conversations and stages with wire:sort

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 12: Ações do cabeçalho: "Nova etapa" e "Gerenciar etapas"

**Files:**
- Modify: `app/Filament/Pages/Atendimento.php`
- Test: `tests/Feature/Filament/AtendimentoPageTest.php`

**Interfaces:**
- Consumes: `StageResource::getUrl()`.
- Produces: ações `createStage` (modal) e `manageStages` (link) em `Atendimento::getHeaderActions()`.

- [ ] **Step 1: Testes que falham**

```php
it('creates a stage at the last position from the header action', function () {
    loginAsAttendant();
    Stage::factory()->create(['position' => 0]);

    Livewire::test(Atendimento::class)
        ->callAction('createStage', data: ['name' => 'FOLLOW UP', 'color' => '#ABCDEF'])
        ->assertHasNoFormErrors()
        ->assertNotified('Etapa criada')
        ->assertSee('FOLLOW UP');

    expect(Stage::query()->where('name', 'FOLLOW UP')->firstOrFail())
        ->position->toBe(1)
        ->is_active->toBeTrue();
});

it('validates the new stage form', function () {
    loginAsAttendant();

    Livewire::test(Atendimento::class)
        ->callAction('createStage', data: ['name' => '', 'color' => 'blue'])
        ->assertHasFormErrors(['name' => 'required', 'color' => 'regex']);
});

it('links to the stage resource', function () {
    loginAsAttendant();

    Livewire::test(Atendimento::class)
        ->assertActionExists('manageStages')
        ->assertActionHasUrl('manageStages', \App\Filament\Resources\Stages\StageResource::getUrl());
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Filament/AtendimentoPageTest.php`
Expected: FAIL (ações inexistentes).

- [ ] **Step 3: Implementar as ações**

Em `app/Filament/Pages/Atendimento.php`:

```php
use App\Filament\Resources\Stages\StageResource;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;

/**
 * @return array<Action>
 */
protected function getHeaderActions(): array
{
    return [
        Action::make('createStage')
            ->label('Nova etapa')
            ->icon(Heroicon::OutlinedPlus)
            ->modalHeading('Nova etapa')
            ->modalSubmitActionLabel('Criar')
            ->schema([
                TextInput::make('name')
                    ->label('Nome')
                    ->required()
                    ->maxLength(100),
                ColorPicker::make('color')
                    ->label('Cor')
                    ->required()
                    ->rules(['regex:/^#[0-9A-Fa-f]{6}$/']),
            ])
            ->action(function (array $data): void {
                Stage::query()->create([
                    'name' => $data['name'],
                    'color' => $data['color'],
                    'is_active' => true,
                ]);

                unset($this->stages);

                Notification::make()
                    ->success()
                    ->title('Etapa criada')
                    ->send();
            }),
        Action::make('manageStages')
            ->label('Gerenciar etapas')
            ->icon(Heroicon::OutlinedCog6Tooth)
            ->color('gray')
            ->url(StageResource::getUrl()),
    ];
}
```

- [ ] **Step 4: Rodar os testes**

Run: `vendor/bin/sail test --compact tests/Feature/Filament/AtendimentoPageTest.php`
Expected: PASS (12 testes).

- [ ] **Step 5: Pint + PHPStan + commit**

```bash
vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add app tests
git commit -m "feat: add create stage and manage stages header actions to the board

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```

---

### Task 13: Verificação final

**Files:** nenhum novo.

- [ ] **Step 1: Suíte completa**

Run: `vendor/bin/sail test --compact`
Expected: todos os testes passam.

- [ ] **Step 2: Qualidade**

Run: `vendor/bin/pint --format agent && vendor/bin/phpstan analyse --no-progress`
Expected: zero alterações do Pint, zero erros do PHPStan.

- [ ] **Step 3: Build e seed**

Run: `npm run build && vendor/bin/sail artisan migrate --no-interaction && vendor/bin/sail artisan db:seed --class=StageSeeder --no-interaction`
Expected: build ok; `/admin/atendimento` mostra SDR, ATENDIMENTO, LOGISTICA e POS-VENDA nessa ordem; menu tem "Atendimento" no topo e o grupo "Cadastros" com Etapas, Contatos e Conversas.

- [ ] **Step 4: Checagem manual (navegador)**

1. Criar um contato e uma conversa pelo Resource; o card aparece na etapa escolhida.
2. Arrastar o card para outra coluna; recarregar; o card permanece na nova coluna.
3. Criar etapa pelo botão "Nova etapa"; a coluna aparece no fim.
4. Fechar a conversa pelo Resource; o card some do board.
5. Tentar excluir uma etapa com conversa; a notificação de bloqueio aparece.

- [ ] **Step 5: Commit final (se houver ajustes)**

```bash
git add -A
git commit -m "chore: final verification adjustments for kanban board

Co-Authored-By: Claude Fable 5.1 <noreply@anthropic.com>"
```
