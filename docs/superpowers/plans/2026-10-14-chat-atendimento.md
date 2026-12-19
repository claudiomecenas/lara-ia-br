# Chat de Atendimento Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Página Filament "Chat" com abas Ativos/Pendentes/Fechados e painel de conversa com mensagens, ações de atendimento, papéis de usuário e dados de exemplo.

**Architecture:** Regras de negócio em Actions de `app/Actions/Atendimento` (uma por operação, com lock de linha nas que mudam estado). A página `Chat` guarda a conversa na URL e monta dois componentes Livewire de classe: `Chat\ConversationList` e `Chat\ConversationThread`, este com Filament Actions. Papéis via `spatie/laravel-permission`.

**Tech Stack:** Laravel 13, Filament 5.10, Livewire 4.4, Tailwind 4, PostgreSQL (Sail), Pest 4, Larastan nível 7, nunomaduro/essentials, spatie/laravel-permission ^8.3.

**Spec:** `docs/superpowers/specs/2026-10-14-chat-atendimento-design.md`

## Global Constraints

- Código em inglês; rótulos, mensagens de erro e eventos em português.
- Essentials ativo: models estritos (acesso a atributo ausente lança exceção), datas `CarbonImmutable`. Ao criar registros cujos atributos serão lidos na mesma requisição, passe todas as colunas explicitamente.
- Models usam atributo `#[Fillable([...])]`, scopes com `#[Scope]` e PHPDoc `@property`.
- Comandos que tocam o banco rodam via Sail: `vendor/bin/sail artisan ...`, `vendor/bin/sail test --compact ...`. Pint, PHPStan, npm e git rodam no host.
- Toda tarefa termina com Pest verde, `vendor/bin/pint --dirty --format agent` e `vendor/bin/phpstan analyse --no-progress` com 0 erros.
- Componentes Livewire são de classe: `vendor/bin/sail artisan make:livewire Nome --class --no-interaction`.
- Testes de Filament usam `loginAsAttendant()` (em `tests/Pest.php`).
- Dados de exemplo inventados: nenhum CPF, e-mail, endereço ou link real.
- Commits terminam com a linha `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. Dois atendentes aceitam a mesma conversa pendente quase ao mesmo tempo: o segundo deve receber erro, não roubar a conversa. Teste em Task 5 (instância desatualizada).
2. Conversa fechada por outra pessoa enquanto a tela está aberta, e o atendente envia mensagem: deve falhar com notificação, sem gravar. Teste em Task 9.
3. Mensagem do cliente com 4000 caracteres: a prévia precisa caber na coluna de 255. Teste em Task 4.
4. Corpo de mensagem com HTML ou `<script>`: deve aparecer escapado, com quebras de linha preservadas. Teste em Task 9.
5. Conversa apagada enquanto aberta no Chat: o polling deve mostrar o aviso, não erro 500. Teste em Task 9.

---

### Task 1: Papéis de usuário (spatie/laravel-permission)

**Files:**
- Modify: `composer.json`, `composer.lock` (via composer)
- Create: `config/permission.php`, `database/migrations/*_create_permission_tables.php` (via vendor:publish)
- Create: `app/Enums/UserRole.php`
- Create: `database/seeders/RoleSeeder.php`
- Modify: `app/Models/User.php`
- Modify: `database/seeders/DatabaseSeeder.php`
- Test: `tests/Feature/Seeders/RoleSeederTest.php`

**Interfaces:**
- Produces: `App\Enums\UserRole` com casos `Attendant='atendente'`, `Manager='gerente'`, `Administrator='administrador'` e `label(): string`. `Database\Seeders\RoleSeeder` idempotente. `User` usa `Spatie\Permission\Traits\HasRoles`.

- [ ] **Step 1: Instalar o pacote e publicar**

```bash
composer require spatie/laravel-permission:^8.3
vendor/bin/sail artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider" --no-interaction
vendor/bin/sail artisan migrate --no-interaction
```
Expected: pacote instalado, `config/permission.php` e migration `create_permission_tables` criados, migração aplicada.

- [ ] **Step 2: Escrever o teste que falha**

Create `tests/Feature/Seeders/RoleSeederTest.php`:

```php
<?php

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Spatie\Permission\Models\Role;

it('creates the three roles', function () {
    $this->seed(RoleSeeder::class);

    expect(Role::query()->orderBy('name')->pluck('name')->all())
        ->toBe(['administrador', 'atendente', 'gerente']);
});

it('is idempotent', function () {
    $this->seed(RoleSeeder::class);
    $this->seed(RoleSeeder::class);

    expect(Role::query()->count())->toBe(3);
});

it('labels roles in portuguese', function () {
    expect(UserRole::Attendant->label())->toBe('Atendente')
        ->and(UserRole::Manager->label())->toBe('Gerente')
        ->and(UserRole::Administrator->label())->toBe('Administrador');
});

it('lets a user hold several roles', function () {
    $this->seed(RoleSeeder::class);
    $user = User::factory()->create();

    $user->assignRole(UserRole::Manager->value, UserRole::Administrator->value);

    expect($user->fresh()?->hasAllRoles(['gerente', 'administrador']))->toBeTrue();
});
```

- [ ] **Step 3: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Seeders/RoleSeederTest.php`
Expected: FAIL com "Class "Database\Seeders\RoleSeeder" not found" / "Class "App\Enums\UserRole" not found".

- [ ] **Step 4: Implementar**

Create `app/Enums/UserRole.php`:

```php
<?php

namespace App\Enums;

enum UserRole: string
{
    case Attendant = 'atendente';
    case Manager = 'gerente';
    case Administrator = 'administrador';

    public function label(): string
    {
        return match ($this) {
            self::Attendant => 'Atendente',
            self::Manager => 'Gerente',
            self::Administrator => 'Administrador',
        };
    }
}
```

Create `database/seeders/RoleSeeder.php`:

```php
<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        foreach (UserRole::cases() as $role) {
            Role::findOrCreate($role->value, 'web');
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
```

In `app/Models/User.php` add `use Spatie\Permission\Traits\HasRoles;` and change the trait line to:

```php
    use HasFactory, HasRoles, Notifiable;
```

In `database/seeders/DatabaseSeeder.php` change `$this->call(StageSeeder::class);` to:

```php
        $this->call([StageSeeder::class, RoleSeeder::class]);
```

- [ ] **Step 5: Rodar e ver passar**

Run: `vendor/bin/sail test --compact tests/Feature/Seeders/RoleSeederTest.php`
Expected: PASS (4 testes).

- [ ] **Step 6: Suíte, Pint, PHPStan e commit**

```bash
vendor/bin/sail test --compact
vendor/bin/pint --dirty --format agent
vendor/bin/phpstan analyse --no-progress
git add -A
git commit -m "feat: user roles with spatie/laravel-permission

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```
Expected: suíte verde, PHPStan 0 erros.

---

### Task 2: Etapa atendida pela IA

**Files:**
- Create: `database/migrations/*_add_handled_by_ai_to_stages_table.php`
- Modify: `app/Models/Stage.php`, `database/factories/StageFactory.php`, `database/seeders/StageSeeder.php`
- Modify: `app/Filament/Resources/Stages/Schemas/StageForm.php`, `app/Filament/Resources/Stages/Tables/StagesTable.php`
- Test: `tests/Feature/Models/StageTest.php`, `tests/Feature/Seeders/StageSeederTest.php`, `tests/Feature/Filament/StageResourceTest.php`

**Interfaces:**
- Produces: coluna `stages.handled_by_ai` (bool, padrão false); `Stage::$handled_by_ai`; scope `humanHandled()`; `Stage::firstHumanStage(): ?Stage`; factory state `handledByAi()`.

- [ ] **Step 1: Escrever os testes que falham**

Append to `tests/Feature/Models/StageTest.php`:

```php
it('finds the first active stage not handled by the ai', function () {
    Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    Stage::factory()->inactive()->create(['name' => 'ARQUIVO', 'position' => 1]);
    Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 2]);
    Stage::factory()->create(['name' => 'LOGISTICA', 'position' => 3]);

    expect(Stage::firstHumanStage()?->name)->toBe('ATENDIMENTO');
});

it('returns null when there is no active human stage', function () {
    Stage::factory()->handledByAi()->create();
    Stage::factory()->inactive()->create();

    expect(Stage::firstHumanStage())->toBeNull();
});
```

Append to `tests/Feature/Seeders/StageSeederTest.php`:

```php
it('marks only SDR as handled by the ai', function () {
    $this->seed(StageSeeder::class);

    expect(Stage::query()->where('handled_by_ai', true)->pluck('name')->all())->toBe(['SDR']);
});
```

Append to `tests/Feature/Filament/StageResourceTest.php`:

```php
it('toggles handled by ai on a stage', function () {
    $stage = Stage::factory()->create();

    Livewire::test(EditStage::class, ['record' => $stage->getRouteKey()])
        ->fillForm(['handled_by_ai' => true])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($stage->refresh()->handled_by_ai)->toBeTrue();
});
```

(Check the `use` lines of each file; `Stage`, `StageSeeder`, `EditStage`, `Livewire` are already imported there.)

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact --filter="handled by|human stage|first active stage"`
Expected: FAIL (undefined method `handledByAi`, column `handled_by_ai` does not exist).

- [ ] **Step 3: Implementar**

```bash
vendor/bin/sail artisan make:migration add_handled_by_ai_to_stages_table --table=stages --no-interaction
```

Migration body:

```php
    public function up(): void
    {
        Schema::table('stages', function (Blueprint $table) {
            $table->boolean('handled_by_ai')->default(false)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('stages', function (Blueprint $table) {
            $table->dropColumn('handled_by_ai');
        });
    }
```

`app/Models/Stage.php`:
- PHPDoc: add ` * @property bool $handled_by_ai` after `is_active`.
- Fillable: `#[Fillable(['name', 'color', 'position', 'is_active', 'handled_by_ai'])]`.
- Casts: add `'handled_by_ai' => 'boolean',`.
- Add:

```php
    /**
     * @param  Builder<Stage>  $query
     */
    #[Scope]
    protected function humanHandled(Builder $query): void
    {
        $query->where('handled_by_ai', false);
    }

    /**
     * The first active stage, in board order, where humans take over conversations.
     */
    public static function firstHumanStage(): ?Stage
    {
        return static::query()->active()->humanHandled()->ordered()->first();
    }
```

`database/factories/StageFactory.php`: add `'handled_by_ai' => false,` to `definition()` and:

```php
    public function handledByAi(): static
    {
        return $this->state(fn (array $attributes): array => [
            'handled_by_ai' => true,
        ]);
    }
```

`database/seeders/StageSeeder.php`: in the `firstOrCreate` defaults array add `'handled_by_ai' => $stage['name'] === 'SDR',`.

`StageForm.php`: after the `is_active` toggle add:

```php
                Toggle::make('handled_by_ai')
                    ->label('Atendida pela IA')
                    ->helperText('Conversas nesta etapa ficam com a IA até um atendente iniciar o atendimento humano.')
                    ->default(false),
```

`StagesTable.php`: after the `is_active` column add:

```php
                IconColumn::make('handled_by_ai')
                    ->label('IA')
                    ->boolean(),
```

Then: `vendor/bin/sail artisan migrate --no-interaction`.

- [ ] **Step 4: Rodar e ver passar**

Run: `vendor/bin/sail test --compact tests/Feature/Models/StageTest.php tests/Feature/Seeders/StageSeederTest.php tests/Feature/Filament/StageResourceTest.php`
Expected: PASS.

- [ ] **Step 5: Suíte, Pint, PHPStan e commit**

```bash
vendor/bin/sail test --compact && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add -A
git commit -m "feat: mark stages handled by the ai

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 3: Mensagens e estado da conversa

**Files:**
- Create: `app/Enums/MessageType.php`, `app/Models/Message.php`, `database/factories/MessageFactory.php`, `database/migrations/*_create_messages_table.php`
- Modify: `app/Models/Conversation.php`
- Test: `tests/Feature/Models/MessageTest.php`, `tests/Feature/Models/ConversationTest.php`

**Interfaces:**
- Consumes: `Stage::$handled_by_ai`, factory `Stage::factory()->handledByAi()` (Task 2).
- Produces:
  - `App\Enums\MessageType` (`Inbound`, `Outbound`, `Ai`, `Note`, `Event`; `label(): string`; `countsAsActivity(): bool`).
  - `App\Models\Message` com `conversation()`, `author()`; props `conversation_id`, `type`, `user_id`, `sender_name`, `body`, `created_at`.
  - `MessageFactory` states `outbound(User)`, `ai(string $name = 'Bela')`, `note()`, `event()`.
  - `Conversation::messages(): HasMany`; scopes `assignedTo(User)`, `pending()`, `closed()`; `isPending()`, `isHandledByAi()`, `isWritable()`, `recordActivity(Message): void`.

- [ ] **Step 1: Escrever os testes que falham**

Create `tests/Feature/Models/MessageTest.php`:

```php
<?php

use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;

it('counts only customer, agent and ai messages as activity', function () {
    expect(MessageType::Inbound->countsAsActivity())->toBeTrue()
        ->and(MessageType::Outbound->countsAsActivity())->toBeTrue()
        ->and(MessageType::Ai->countsAsActivity())->toBeTrue()
        ->and(MessageType::Note->countsAsActivity())->toBeFalse()
        ->and(MessageType::Event->countsAsActivity())->toBeFalse();
});

it('belongs to a conversation and optionally to an author', function () {
    $user = User::factory()->create();
    $message = Message::factory()->outbound($user)->create();

    expect($message->conversation)->toBeInstanceOf(Conversation::class)
        ->and($message->author?->is($user))->toBeTrue()
        ->and($message->type)->toBe(MessageType::Outbound)
        ->and($message->sender_name)->toBe($user->name);
});

it('is deleted with its conversation', function () {
    $message = Message::factory()->create();

    $message->conversation->delete();

    expect(Message::query()->count())->toBe(0);
});
```

Append to `tests/Feature/Models/ConversationTest.php` (add `use App\Models\Message;` and `use App\Enums\MessageType;` if missing):

```php
it('scopes conversations assigned to a user', function () {
    $user = User::factory()->create();
    $mine = Conversation::factory()->assignedTo($user)->create();
    Conversation::factory()->create();

    expect(Conversation::query()->assignedTo($user)->pluck('id')->all())->toBe([$mine->id]);
});

it('scopes pending conversations as open, unassigned and outside the ai stage', function () {
    $human = Stage::factory()->create();
    $ai = Stage::factory()->handledByAi()->create();
    $pending = Conversation::factory()->for($human)->create();
    Conversation::factory()->for($human)->assignedTo(User::factory()->create())->create();
    Conversation::factory()->for($human)->closed()->create();
    Conversation::factory()->for($ai)->create();

    expect(Conversation::query()->pending()->pluck('id')->all())->toBe([$pending->id])
        ->and($pending->isPending())->toBeTrue();
});

it('scopes closed conversations', function () {
    $closed = Conversation::factory()->closed()->create();
    Conversation::factory()->create();

    expect(Conversation::query()->closed()->pluck('id')->all())->toBe([$closed->id]);
});

it('is writable only when open and outside the ai stage', function () {
    $open = Conversation::factory()->create();
    $closed = Conversation::factory()->closed()->create();
    $withAi = Conversation::factory()->for(Stage::factory()->handledByAi())->create();

    expect($open->isWritable())->toBeTrue()
        ->and($closed->isWritable())->toBeFalse()
        ->and($withAi->isWritable())->toBeFalse()
        ->and($withAi->isHandledByAi())->toBeTrue();
});

it('records activity from customer messages but not from notes', function () {
    $conversation = Conversation::factory()->create(['last_message_preview' => null, 'last_message_at' => null]);
    $note = Message::factory()->for($conversation)->note()->create(['body' => 'Nota']);

    $conversation->recordActivity($note);
    expect($conversation->last_message_preview)->toBeNull();

    $inbound = Message::factory()->for($conversation)->create(['body' => 'Olá, tudo bem?']);
    $conversation->recordActivity($inbound);

    expect($conversation->refresh()->last_message_preview)->toBe('Olá, tudo bem?')
        ->and($conversation->last_message_at?->equalTo($inbound->created_at))->toBeTrue();
});

it('lists messages of a conversation', function () {
    $conversation = Conversation::factory()->create();
    Message::factory()->count(2)->for($conversation)->create();

    expect($conversation->messages()->count())->toBe(2);
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Models/MessageTest.php tests/Feature/Models/ConversationTest.php`
Expected: FAIL com "Class "App\Enums\MessageType" not found".

- [ ] **Step 3: Implementar**

```bash
vendor/bin/sail artisan make:model Message --migration --factory --no-interaction
```

Migration `up()`:

```php
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sender_name')->nullable();
            $table->text('body');
            $table->timestamps();

            $table->index(['conversation_id', 'id']);
        });
```

Create `app/Enums/MessageType.php`:

```php
<?php

namespace App\Enums;

enum MessageType: string
{
    case Inbound = 'inbound';
    case Outbound = 'outbound';
    case Ai = 'ai';
    case Note = 'note';
    case Event = 'event';

    public function label(): string
    {
        return match ($this) {
            self::Inbound => 'Cliente',
            self::Outbound => 'Atendente',
            self::Ai => 'IA',
            self::Note => 'Nota interna',
            self::Event => 'Evento',
        };
    }

    /**
     * Whether a message of this type updates the conversation preview and last activity time.
     */
    public function countsAsActivity(): bool
    {
        return in_array($this, [self::Inbound, self::Outbound, self::Ai], true);
    }
}
```

Replace `app/Models/Message.php`:

```php
<?php

namespace App\Models;

use App\Enums\MessageType;
use Carbon\CarbonImmutable;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $conversation_id
 * @property MessageType $type
 * @property int|null $user_id
 * @property string|null $sender_name
 * @property string $body
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Conversation $conversation
 * @property-read User|null $author
 */
#[Fillable(['conversation_id', 'type', 'user_id', 'sender_name', 'body'])]
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MessageType::class,
        ];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
```

Replace `database/factories/MessageFactory.php`:

```php
<?php

namespace Database\Factories;

use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'type' => MessageType::Inbound,
            'user_id' => null,
            'sender_name' => null,
            'body' => fake()->sentence(8),
        ];
    }

    public function outbound(User $user): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => MessageType::Outbound,
            'user_id' => $user->id,
            'sender_name' => $user->name,
        ]);
    }

    public function ai(string $name = 'Bela'): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => MessageType::Ai,
            'sender_name' => $name,
        ]);
    }

    public function note(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => MessageType::Note,
        ]);
    }

    public function event(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => MessageType::Event,
        ]);
    }
}
```

`app/Models/Conversation.php`:
- Imports: `use Illuminate\Database\Eloquent\Relations\HasMany;`, `use Illuminate\Support\Str;`, `use Illuminate\Database\Eloquent\Collection;`.
- PHPDoc: add ` * @property-read Collection<int, Message> $messages`.
- Add methods:

```php
    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function assignedTo(Builder $query, User $user): void
    {
        $query->where('assigned_user_id', $user->id);
    }

    /**
     * Open conversations without an attendant that already left the AI stage.
     *
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->whereNull('closed_at')
            ->whereNull('assigned_user_id')
            ->whereHas('stage', fn (Builder $stageQuery) => $stageQuery->where('handled_by_ai', false));
    }

    /**
     * @param  Builder<Conversation>  $query
     */
    #[Scope]
    protected function closed(Builder $query): void
    {
        $query->whereNotNull('closed_at');
    }

    public function isHandledByAi(): bool
    {
        return $this->stage->handled_by_ai;
    }

    public function isPending(): bool
    {
        return $this->isOpen() && $this->assigned_user_id === null && ! $this->isHandledByAi();
    }

    /**
     * Whether attendants may send messages and transfer this conversation.
     */
    public function isWritable(): bool
    {
        return $this->isOpen() && ! $this->isHandledByAi();
    }

    /**
     * Update the preview and last activity time from a message that counts as activity.
     */
    public function recordActivity(Message $message): void
    {
        if (! $message->type->countsAsActivity()) {
            return;
        }

        $this->forceFill([
            'last_message_preview' => Str::limit($message->body, 120),
            'last_message_at' => $message->created_at,
        ])->save();
    }
```

Then `vendor/bin/sail artisan migrate --no-interaction`.

- [ ] **Step 4: Rodar e ver passar**

Run: `vendor/bin/sail test --compact tests/Feature/Models`
Expected: PASS.

- [ ] **Step 5: Suíte, Pint, PHPStan e commit**

```bash
vendor/bin/sail test --compact && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add -A
git commit -m "feat: messages and conversation state helpers

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 4: Actions de registro de mensagens

**Files:**
- Create: `app/Exceptions/Atendimento/ConversationActionNotAllowed.php`
- Create: `app/Actions/Atendimento/Concerns/LocksConversation.php`
- Create: `app/Actions/Atendimento/RecordConversationEvent.php`, `RecordInboundMessage.php`, `RecordAiMessage.php`, `MarkConversationAsRead.php`
- Test: `tests/Feature/Actions/RecordMessagesTest.php`

**Interfaces:**
- Consumes: Task 3 (`Message`, `MessageType`, `Conversation::recordActivity`, `isHandledByAi`).
- Produces:
  - `ConversationActionNotAllowed extends \DomainException`.
  - Trait `LocksConversation` com `protected function lockConversation(Conversation $conversation): Conversation` (deve ser chamado dentro de `DB::transaction`).
  - `RecordConversationEvent::handle(Conversation, string $body): Message`
  - `RecordInboundMessage::handle(Conversation, string $body): Message`
  - `RecordAiMessage::handle(Conversation, string $body, string $aiName): Message`
  - `MarkConversationAsRead::handle(Conversation): void`

- [ ] **Step 1: Escrever os testes que falham**

Create `tests/Feature/Actions/RecordMessagesTest.php`:

```php
<?php

use App\Actions\Atendimento\MarkConversationAsRead;
use App\Actions\Atendimento\RecordAiMessage;
use App\Actions\Atendimento\RecordConversationEvent;
use App\Actions\Atendimento\RecordInboundMessage;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;

it('records an event message', function () {
    $conversation = Conversation::factory()->create();

    $event = app(RecordConversationEvent::class)->handle($conversation, 'Algo aconteceu');

    expect($event->type)->toBe(MessageType::Event)
        ->and($event->body)->toBe('Algo aconteceu')
        ->and($event->user_id)->toBeNull();
});

it('records an inbound message, updating preview and unread count', function () {
    $conversation = Conversation::factory()->create(['unread_count' => 1]);

    $message = app(RecordInboundMessage::class)->handle($conversation, 'Bom dia!');

    $conversation->refresh();
    expect($message->type)->toBe(MessageType::Inbound)
        ->and($conversation->last_message_preview)->toBe('Bom dia!')
        ->and($conversation->unread_count)->toBe(2);
});

it('truncates the preview of very long inbound messages', function () {
    $conversation = Conversation::factory()->create();

    app(RecordInboundMessage::class)->handle($conversation, str_repeat('a', 4000));

    expect(mb_strlen((string) $conversation->refresh()->last_message_preview))->toBeLessThanOrEqual(123);
});

it('reopens a closed conversation as pending when the customer writes', function () {
    $conversation = Conversation::factory()->closed()->assignedTo(User::factory()->create())->create();

    app(RecordInboundMessage::class)->handle($conversation, 'Oi, voltei');

    $conversation->refresh();
    expect($conversation->isOpen())->toBeTrue()
        ->and($conversation->assigned_user_id)->toBeNull()
        ->and($conversation->messages()->where('type', MessageType::Event)->value('body'))
        ->toBe('Conversa reaberta pelo cliente');
});

it('records an ai message while the conversation is with the ai', function () {
    $conversation = Conversation::factory()->for(Stage::factory()->handledByAi())->create();

    $message = app(RecordAiMessage::class)->handle($conversation, 'Olá! Sou a Bela.', 'Bela');

    expect($message->type)->toBe(MessageType::Ai)
        ->and($message->sender_name)->toBe('Bela')
        ->and($conversation->refresh()->last_message_preview)->toBe('Olá! Sou a Bela.');
});

it('refuses ai messages outside the ai stage', function () {
    $conversation = Conversation::factory()->create();

    app(RecordAiMessage::class)->handle($conversation, 'Oi', 'Bela');
})->throws(ConversationActionNotAllowed::class, 'A conversa não está com a IA');

it('marks a conversation as read', function () {
    $conversation = Conversation::factory()->create(['unread_count' => 4]);

    app(MarkConversationAsRead::class)->handle($conversation);

    expect($conversation->refresh()->unread_count)->toBe(0);
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Actions/RecordMessagesTest.php`
Expected: FAIL com classes inexistentes.

- [ ] **Step 3: Implementar**

`app/Exceptions/Atendimento/ConversationActionNotAllowed.php`:

```php
<?php

namespace App\Exceptions\Atendimento;

use DomainException;

/**
 * Thrown when an attendance operation does not apply to the conversation's current state.
 */
class ConversationActionNotAllowed extends DomainException {}
```

`app/Actions/Atendimento/Concerns/LocksConversation.php`:

```php
<?php

namespace App\Actions\Atendimento\Concerns;

use App\Models\Conversation;

trait LocksConversation
{
    /**
     * Re-read the conversation with a row lock. Call inside a database transaction.
     */
    protected function lockConversation(Conversation $conversation): Conversation
    {
        return Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
    }
}
```

`app/Actions/Atendimento/RecordConversationEvent.php`:

```php
<?php

namespace App\Actions\Atendimento;

use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\Message;

class RecordConversationEvent
{
    public function handle(Conversation $conversation, string $body): Message
    {
        return $conversation->messages()->create([
            'type' => MessageType::Event,
            'user_id' => null,
            'sender_name' => null,
            'body' => $body,
        ]);
    }
}
```

`app/Actions/Atendimento/RecordInboundMessage.php`:

```php
<?php

namespace App\Actions\Atendimento;

use App\Enums\MessageType;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\DB;

class RecordInboundMessage
{
    public function __construct(private RecordConversationEvent $recordEvent) {}

    /**
     * Store a customer message. A closed conversation is reopened without an attendant.
     */
    public function handle(Conversation $conversation, string $body): Message
    {
        return DB::transaction(function () use ($conversation, $body): Message {
            if (! $conversation->isOpen()) {
                $conversation->forceFill(['closed_at' => null, 'assigned_user_id' => null])->save();
                $conversation->unsetRelation('assignee');
                $this->recordEvent->handle($conversation, 'Conversa reaberta pelo cliente');
            }

            $message = $conversation->messages()->create([
                'type' => MessageType::Inbound,
                'user_id' => null,
                'sender_name' => null,
                'body' => $body,
            ]);

            $conversation->recordActivity($message);
            $conversation->increment('unread_count');

            return $message;
        });
    }
}
```

`app/Actions/Atendimento/RecordAiMessage.php`:

```php
<?php

namespace App\Actions\Atendimento;

use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\DB;

class RecordAiMessage
{
    public function handle(Conversation $conversation, string $body, string $aiName): Message
    {
        if (! $conversation->isOpen() || ! $conversation->isHandledByAi()) {
            throw new ConversationActionNotAllowed('A conversa não está com a IA');
        }

        return DB::transaction(function () use ($conversation, $body, $aiName): Message {
            $message = $conversation->messages()->create([
                'type' => MessageType::Ai,
                'user_id' => null,
                'sender_name' => $aiName,
                'body' => $body,
            ]);

            $conversation->recordActivity($message);

            return $message;
        });
    }
}
```

`app/Actions/Atendimento/MarkConversationAsRead.php`:

```php
<?php

namespace App\Actions\Atendimento;

use App\Models\Conversation;

class MarkConversationAsRead
{
    public function handle(Conversation $conversation): void
    {
        if ($conversation->unread_count === 0) {
            return;
        }

        $conversation->forceFill(['unread_count' => 0])->save();
    }
}
```

- [ ] **Step 4: Rodar e ver passar**

Run: `vendor/bin/sail test --compact tests/Feature/Actions/RecordMessagesTest.php`
Expected: PASS (7 testes).

- [ ] **Step 5: Suíte, Pint, PHPStan e commit**

```bash
vendor/bin/sail test --compact && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add -A
git commit -m "feat: actions to record customer, ai and event messages

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 5: Actions de atribuição e fechamento

**Files:**
- Create: `app/Actions/Atendimento/AcceptConversation.php`, `ReturnConversation.php`, `TransferConversation.php`, `CloseConversation.php`, `ReopenConversation.php`
- Modify: `app/Filament/Resources/Conversations/Tables/ConversationsTable.php`
- Test: `tests/Feature/Actions/ConversationOwnershipTest.php`, `tests/Feature/Filament/ConversationResourceTest.php`

**Interfaces:**
- Consumes: Task 4 (`RecordConversationEvent`, `LocksConversation`, `ConversationActionNotAllowed`).
- Produces:
  - `AcceptConversation::handle(Conversation, User): void`
  - `ReturnConversation::handle(Conversation, User $actor): void`
  - `TransferConversation::handle(Conversation, User $target): void`
  - `CloseConversation::handle(Conversation, User $actor): void`
  - `ReopenConversation::handle(Conversation, User $actor): void`
  - Todas recarregam a instância recebida (`$conversation->refresh()`) ao final.

- [ ] **Step 1: Escrever os testes que falham**

Create `tests/Feature/Actions/ConversationOwnershipTest.php`:

```php
<?php

use App\Actions\Atendimento\AcceptConversation;
use App\Actions\Atendimento\CloseConversation;
use App\Actions\Atendimento\ReopenConversation;
use App\Actions\Atendimento\ReturnConversation;
use App\Actions\Atendimento\TransferConversation;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;

function lastEventBody(Conversation $conversation): ?string
{
    return $conversation->messages()->where('type', MessageType::Event)->latest('id')->value('body');
}

it('accepts a pending conversation', function () {
    $user = User::factory()->create(['name' => 'Ingrid']);
    $conversation = Conversation::factory()->create();

    app(AcceptConversation::class)->handle($conversation, $user);

    expect($conversation->assigned_user_id)->toBe($user->id)
        ->and(lastEventBody($conversation))->toBe('Ingrid aceitou o atendimento');
});

it('refuses to accept a conversation that is not pending', function () {
    $conversation = Conversation::factory()->assignedTo(User::factory()->create())->create();

    app(AcceptConversation::class)->handle($conversation, User::factory()->create());
})->throws(ConversationActionNotAllowed::class, 'Só conversas pendentes podem ser aceitas');

it('does not let a stale screen steal a conversation another attendant accepted', function () {
    $conversation = Conversation::factory()->create();
    $stale = Conversation::query()->findOrFail($conversation->id);
    $first = User::factory()->create();

    app(AcceptConversation::class)->handle($conversation, $first);

    expect(fn () => app(AcceptConversation::class)->handle($stale, User::factory()->create()))
        ->toThrow(ConversationActionNotAllowed::class);
    expect($conversation->refresh()->assigned_user_id)->toBe($first->id);
});

it('returns a conversation to pending', function () {
    $conversation = Conversation::factory()->assignedTo(User::factory()->create())->create();
    $actor = User::factory()->create(['name' => 'Felipe']);

    app(ReturnConversation::class)->handle($conversation, $actor);

    expect($conversation->assigned_user_id)->toBeNull()
        ->and(lastEventBody($conversation))->toBe('Felipe devolveu a conversa para Pendentes');
});

it('refuses to return a conversation without attendant', function () {
    app(ReturnConversation::class)->handle(Conversation::factory()->create(), User::factory()->create());
})->throws(ConversationActionNotAllowed::class, 'A conversa não tem atendente');

it('transfers a conversation between attendants', function () {
    $from = User::factory()->create(['name' => 'Ingrid']);
    $to = User::factory()->create(['name' => 'Felipe']);
    $conversation = Conversation::factory()->assignedTo($from)->create();

    app(TransferConversation::class)->handle($conversation, $to);

    expect($conversation->assigned_user_id)->toBe($to->id)
        ->and(lastEventBody($conversation))->toBe('Atendimento transferido de Ingrid para Felipe');
});

it('assigns a pending conversation through transfer', function () {
    $to = User::factory()->create(['name' => 'Aliah']);
    $conversation = Conversation::factory()->create();

    app(TransferConversation::class)->handle($conversation, $to);

    expect(lastEventBody($conversation))->toBe('Atendimento atribuído a Aliah');
});

it('refuses to transfer to the current attendant', function () {
    $user = User::factory()->create();
    $conversation = Conversation::factory()->assignedTo($user)->create();

    app(TransferConversation::class)->handle($conversation, $user);
})->throws(ConversationActionNotAllowed::class, 'A conversa já está com este atendente');

it('refuses to transfer a conversation that is with the ai', function () {
    $conversation = Conversation::factory()->for(Stage::factory()->handledByAi())->create();

    app(TransferConversation::class)->handle($conversation, User::factory()->create());
})->throws(ConversationActionNotAllowed::class, 'Esta conversa não pode ser transferida');

it('closes and reopens a conversation, reopening without attendant', function () {
    $actor = User::factory()->create(['name' => 'Claudio']);
    $conversation = Conversation::factory()->assignedTo($actor)->create();

    app(CloseConversation::class)->handle($conversation, $actor);
    expect($conversation->isOpen())->toBeFalse()
        ->and(lastEventBody($conversation))->toBe('Claudio fechou a conversa');

    app(ReopenConversation::class)->handle($conversation, $actor);
    expect($conversation->isOpen())->toBeTrue()
        ->and($conversation->assigned_user_id)->toBeNull()
        ->and(lastEventBody($conversation))->toBe('Claudio reabriu a conversa');
});

it('refuses to close a closed conversation and to reopen an open one', function () {
    $actor = User::factory()->create();

    expect(fn () => app(CloseConversation::class)->handle(Conversation::factory()->closed()->create(), $actor))
        ->toThrow(ConversationActionNotAllowed::class, 'A conversa já está fechada');
    expect(fn () => app(ReopenConversation::class)->handle(Conversation::factory()->create(), $actor))
        ->toThrow(ConversationActionNotAllowed::class, 'A conversa já está aberta');
});
```

Append to `tests/Feature/Filament/ConversationResourceTest.php` (add `use App\Enums\MessageType;`):

```php
it('records events when closing and reopening from the table', function () {
    $conversation = Conversation::factory()->create();

    Livewire::test(ListConversations::class)
        ->callAction(TestAction::make('toggleClosed')->table($conversation));
    Livewire::test(ListConversations::class)
        ->callAction(TestAction::make('toggleClosed')->table($conversation));

    expect($conversation->messages()->where('type', MessageType::Event)->count())->toBe(2);
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Actions/ConversationOwnershipTest.php tests/Feature/Filament/ConversationResourceTest.php`
Expected: FAIL com classes inexistentes.

- [ ] **Step 3: Implementar**

`app/Actions/Atendimento/AcceptConversation.php`:

```php
<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AcceptConversation
{
    use LocksConversation;

    public function __construct(private RecordConversationEvent $recordEvent) {}

    public function handle(Conversation $conversation, User $user): void
    {
        DB::transaction(function () use ($conversation, $user): void {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isPending()) {
                throw new ConversationActionNotAllowed('Só conversas pendentes podem ser aceitas');
            }

            $locked->forceFill(['assigned_user_id' => $user->id])->save();
            $this->recordEvent->handle($locked, "{$user->name} aceitou o atendimento");
        });

        $conversation->refresh();
    }
}
```

`app/Actions/Atendimento/ReturnConversation.php`:

```php
<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReturnConversation
{
    use LocksConversation;

    public function __construct(private RecordConversationEvent $recordEvent) {}

    public function handle(Conversation $conversation, User $actor): void
    {
        DB::transaction(function () use ($conversation, $actor): void {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isOpen() || $locked->assigned_user_id === null) {
                throw new ConversationActionNotAllowed('A conversa não tem atendente');
            }

            $locked->forceFill(['assigned_user_id' => null])->save();
            $this->recordEvent->handle($locked, "{$actor->name} devolveu a conversa para Pendentes");
        });

        $conversation->refresh();
    }
}
```

`app/Actions/Atendimento/TransferConversation.php`:

```php
<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TransferConversation
{
    use LocksConversation;

    public function __construct(private RecordConversationEvent $recordEvent) {}

    public function handle(Conversation $conversation, User $target): void
    {
        DB::transaction(function () use ($conversation, $target): void {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isWritable()) {
                throw new ConversationActionNotAllowed('Esta conversa não pode ser transferida');
            }

            if ($locked->assigned_user_id === $target->id) {
                throw new ConversationActionNotAllowed('A conversa já está com este atendente');
            }

            $previousName = $locked->assignee?->name;

            $locked->forceFill(['assigned_user_id' => $target->id])->save();

            $this->recordEvent->handle($locked, $previousName === null
                ? "Atendimento atribuído a {$target->name}"
                : "Atendimento transferido de {$previousName} para {$target->name}");
        });

        $conversation->refresh();
    }
}
```

`app/Actions/Atendimento/CloseConversation.php`:

```php
<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CloseConversation
{
    use LocksConversation;

    public function __construct(private RecordConversationEvent $recordEvent) {}

    public function handle(Conversation $conversation, User $actor): void
    {
        DB::transaction(function () use ($conversation, $actor): void {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isOpen()) {
                throw new ConversationActionNotAllowed('A conversa já está fechada');
            }

            $locked->forceFill(['closed_at' => now()])->save();
            $this->recordEvent->handle($locked, "{$actor->name} fechou a conversa");
        });

        $conversation->refresh();
    }
}
```

`app/Actions/Atendimento/ReopenConversation.php`:

```php
<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReopenConversation
{
    use LocksConversation;

    public function __construct(private RecordConversationEvent $recordEvent) {}

    public function handle(Conversation $conversation, User $actor): void
    {
        DB::transaction(function () use ($conversation, $actor): void {
            $locked = $this->lockConversation($conversation);

            if ($locked->isOpen()) {
                throw new ConversationActionNotAllowed('A conversa já está aberta');
            }

            $locked->forceFill(['closed_at' => null, 'assigned_user_id' => null])->save();
            $this->recordEvent->handle($locked, "{$actor->name} reabriu a conversa");
        });

        $conversation->refresh();
    }
}
```

In `ConversationsTable.php`, add imports `use App\Actions\Atendimento\CloseConversation;`, `use App\Actions\Atendimento\ReopenConversation;`, `use App\Models\User;` and replace the `toggleClosed` `->action(...)` with:

```php
                    ->action(function (Conversation $record): void {
                        /** @var User $actor */
                        $actor = auth()->user();

                        $record->isOpen()
                            ? app(CloseConversation::class)->handle($record, $actor)
                            : app(ReopenConversation::class)->handle($record, $actor);
                    }),
```

- [ ] **Step 4: Rodar e ver passar**

Run: `vendor/bin/sail test --compact tests/Feature/Actions/ConversationOwnershipTest.php tests/Feature/Filament/ConversationResourceTest.php`
Expected: PASS.

- [ ] **Step 5: Suíte, Pint, PHPStan e commit**

```bash
vendor/bin/sail test --compact && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add -A
git commit -m "feat: accept, return, transfer, close and reopen actions

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 6: Fronteira com a IA e envio do atendente

**Files:**
- Create: `app/Actions/Atendimento/TakeOverFromAi.php`, `HandOffFromAi.php`, `SendAgentMessage.php`
- Test: `tests/Feature/Actions/AiBoundaryTest.php`, `tests/Feature/Actions/SendAgentMessageTest.php`

**Interfaces:**
- Consumes: `MoveConversation::handle(Conversation, Stage, int)` (fase 1), `Stage::firstHumanStage()` (Task 2), `AcceptConversation` (Task 5), `RecordConversationEvent`, `LocksConversation` (Task 4).
- Produces:
  - `TakeOverFromAi::handle(Conversation, User): void`
  - `HandOffFromAi::handle(Conversation, string $summary, string $aiName): void`
  - `SendAgentMessage::handle(Conversation, User, string $body): Message`

- [ ] **Step 1: Escrever os testes que falham**

Create `tests/Feature/Actions/AiBoundaryTest.php`:

```php
<?php

use App\Actions\Atendimento\HandOffFromAi;
use App\Actions\Atendimento\TakeOverFromAi;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;

beforeEach(function () {
    $this->sdr = Stage::factory()->handledByAi()->create(['name' => 'SDR', 'position' => 0]);
    $this->atendimento = Stage::factory()->create(['name' => 'ATENDIMENTO', 'position' => 1]);
});

it('lets an attendant take a conversation over from the ai', function () {
    $user = User::factory()->create(['name' => 'Aliah']);
    Conversation::factory()->for($this->atendimento)->create();
    $conversation = Conversation::factory()->for($this->sdr)->create();

    app(TakeOverFromAi::class)->handle($conversation, $user);

    expect($conversation->stage_id)->toBe($this->atendimento->id)
        ->and($conversation->position)->toBe(1)
        ->and($conversation->assigned_user_id)->toBe($user->id)
        ->and($conversation->messages()->where('type', MessageType::Event)->value('body'))
        ->toBe('Aliah iniciou o atendimento humano');
});

it('refuses to take over a conversation that is not with the ai', function () {
    $conversation = Conversation::factory()->for($this->atendimento)->create();

    app(TakeOverFromAi::class)->handle($conversation, User::factory()->create());
})->throws(ConversationActionNotAllowed::class, 'A conversa não está com a IA');

it('fails to take over when there is no active human stage', function () {
    $this->atendimento->update(['is_active' => false]);
    $conversation = Conversation::factory()->for($this->sdr)->create();

    app(TakeOverFromAi::class)->handle($conversation, User::factory()->create());
})->throws(ConversationActionNotAllowed::class, 'Nenhuma etapa de atendimento humano ativa');

it('hands a conversation off from the ai to the first human stage as pending', function () {
    $conversation = Conversation::factory()->for($this->sdr)->create();

    app(HandOffFromAi::class)->handle($conversation, "RESUMO DO ATENDIMENTO\nCliente quer orçamento", 'Bela');

    expect($conversation->stage_id)->toBe($this->atendimento->id)
        ->and($conversation->isPending())->toBeTrue();

    $note = $conversation->messages()->where('type', MessageType::Note)->firstOrFail();
    expect($note->sender_name)->toBe('Bela')
        ->and($note->body)->toContain('RESUMO DO ATENDIMENTO')
        ->and($conversation->messages()->where('type', MessageType::Event)->value('body'))
        ->toBe('Bela transferiu a conversa para ATENDIMENTO');
});

it('refuses to hand off a conversation that is not with the ai', function () {
    $conversation = Conversation::factory()->for($this->atendimento)->create();

    app(HandOffFromAi::class)->handle($conversation, 'Resumo', 'Bela');
})->throws(ConversationActionNotAllowed::class, 'A conversa não está com a IA');
```

Create `tests/Feature/Actions/SendAgentMessageTest.php`:

```php
<?php

use App\Actions\Atendimento\SendAgentMessage;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;

it('sends an agent message, updating preview and clearing unread', function () {
    $user = User::factory()->create(['name' => 'Ingrid']);
    $conversation = Conversation::factory()->assignedTo($user)->create(['unread_count' => 3]);

    $message = app(SendAgentMessage::class)->handle($conversation, $user, 'Olá, tudo bem?');

    $conversation->refresh();
    expect($message->type)->toBe(MessageType::Outbound)
        ->and($message->user_id)->toBe($user->id)
        ->and($message->sender_name)->toBe('Ingrid')
        ->and($conversation->last_message_preview)->toBe('Olá, tudo bem?')
        ->and($conversation->unread_count)->toBe(0);
});

it('accepts a pending conversation when replying to it', function () {
    $user = User::factory()->create(['name' => 'Aliah']);
    $conversation = Conversation::factory()->create();

    app(SendAgentMessage::class)->handle($conversation, $user, 'Oi!');

    expect($conversation->refresh()->assigned_user_id)->toBe($user->id)
        ->and($conversation->messages()->where('type', MessageType::Event)->value('body'))
        ->toBe('Aliah aceitou o atendimento');
});

it('refuses to send to a closed conversation', function () {
    $conversation = Conversation::factory()->closed()->create();

    app(SendAgentMessage::class)->handle($conversation, User::factory()->create(), 'Oi');
})->throws(ConversationActionNotAllowed::class, 'Esta conversa não aceita mensagens');

it('refuses to send while the ai handles the conversation', function () {
    $conversation = Conversation::factory()->for(Stage::factory()->handledByAi())->create();

    app(SendAgentMessage::class)->handle($conversation, User::factory()->create(), 'Oi');
})->throws(ConversationActionNotAllowed::class, 'Esta conversa não aceita mensagens');

it('refuses to send through a stale instance of a conversation someone closed', function () {
    $conversation = Conversation::factory()->create();
    $stale = Conversation::query()->findOrFail($conversation->id);
    $conversation->forceFill(['closed_at' => now()])->save();

    expect(fn () => app(SendAgentMessage::class)->handle($stale, User::factory()->create(), 'Oi'))
        ->toThrow(ConversationActionNotAllowed::class);
    expect($conversation->messages()->where('type', MessageType::Outbound)->count())->toBe(0);
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Actions/AiBoundaryTest.php tests/Feature/Actions/SendAgentMessageTest.php`
Expected: FAIL com classes inexistentes.

- [ ] **Step 3: Implementar**

`app/Actions/Atendimento/TakeOverFromAi.php`:

```php
<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class TakeOverFromAi
{
    use LocksConversation;

    public function __construct(
        private MoveConversation $moveConversation,
        private RecordConversationEvent $recordEvent,
    ) {}

    public function handle(Conversation $conversation, User $user): void
    {
        DB::transaction(function () use ($conversation, $user): void {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isOpen() || ! $locked->isHandledByAi()) {
                throw new ConversationActionNotAllowed('A conversa não está com a IA');
            }

            $humanStage = Stage::firstHumanStage()
                ?? throw new ConversationActionNotAllowed('Nenhuma etapa de atendimento humano ativa');

            $this->moveConversation->handle($locked, $humanStage, PHP_INT_MAX);
            $locked->forceFill(['assigned_user_id' => $user->id])->save();

            $this->recordEvent->handle($locked, "{$user->name} iniciou o atendimento humano");
        });

        $conversation->refresh();
    }
}
```

`app/Actions/Atendimento/HandOffFromAi.php`:

```php
<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Stage;
use Illuminate\Support\Facades\DB;

class HandOffFromAi
{
    use LocksConversation;

    public function __construct(
        private MoveConversation $moveConversation,
        private RecordConversationEvent $recordEvent,
    ) {}

    /**
     * Move a conversation from the AI stage to the first human stage, unassigned, with the AI's summary as an internal note.
     */
    public function handle(Conversation $conversation, string $summary, string $aiName): void
    {
        DB::transaction(function () use ($conversation, $summary, $aiName): void {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isOpen() || ! $locked->isHandledByAi()) {
                throw new ConversationActionNotAllowed('A conversa não está com a IA');
            }

            $humanStage = Stage::firstHumanStage()
                ?? throw new ConversationActionNotAllowed('Nenhuma etapa de atendimento humano ativa');

            $this->moveConversation->handle($locked, $humanStage, PHP_INT_MAX);
            $locked->forceFill(['assigned_user_id' => null])->save();

            $locked->messages()->create([
                'type' => MessageType::Note,
                'user_id' => null,
                'sender_name' => $aiName,
                'body' => $summary,
            ]);

            $this->recordEvent->handle($locked, "{$aiName} transferiu a conversa para {$humanStage->name}");
        });

        $conversation->refresh();
    }
}
```

`app/Actions/Atendimento/SendAgentMessage.php`:

```php
<?php

namespace App\Actions\Atendimento;

use App\Actions\Atendimento\Concerns\LocksConversation;
use App\Enums\MessageType;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SendAgentMessage
{
    use LocksConversation;

    public function __construct(private AcceptConversation $acceptConversation) {}

    /**
     * Store an attendant reply. Replying to a pending conversation accepts it first.
     */
    public function handle(Conversation $conversation, User $user, string $body): Message
    {
        $message = DB::transaction(function () use ($conversation, $user, $body): Message {
            $locked = $this->lockConversation($conversation);

            if (! $locked->isWritable()) {
                throw new ConversationActionNotAllowed('Esta conversa não aceita mensagens');
            }

            if ($locked->isPending()) {
                $this->acceptConversation->handle($locked, $user);
            }

            $message = $locked->messages()->create([
                'type' => MessageType::Outbound,
                'user_id' => $user->id,
                'sender_name' => $user->name,
                'body' => $body,
            ]);

            $locked->recordActivity($message);
            $locked->forceFill(['unread_count' => 0])->save();

            return $message;
        });

        $conversation->refresh();

        return $message;
    }
}
```

- [ ] **Step 4: Rodar e ver passar**

Run: `vendor/bin/sail test --compact tests/Feature/Actions`
Expected: PASS.

- [ ] **Step 5: Suíte, Pint, PHPStan e commit**

```bash
vendor/bin/sail test --compact && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add -A
git commit -m "feat: ai take over, ai hand off and agent replies

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 7: Cadastro de Usuários

**Files:**
- Create: `app/Filament/Resources/Users/UserResource.php`, `Schemas/UserForm.php`, `Tables/UsersTable.php`, `Pages/ListUsers.php`, `Pages/CreateUser.php`, `Pages/EditUser.php`
- Test: `tests/Feature/Filament/UserResourceTest.php`

**Interfaces:**
- Consumes: `UserRole`, `RoleSeeder`, `HasRoles` (Task 1).
- Produces: `App\Filament\Resources\Users\UserResource` no grupo "Cadastros".

- [ ] **Step 1: Escrever o teste que falha**

Create `tests/Feature/Filament/UserResourceTest.php`:

```php
<?php

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->me = loginAsAttendant();
});

it('lists users with their roles', function () {
    $manager = User::factory()->create();
    $manager->assignRole('gerente');

    Livewire::test(ListUsers::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$manager])
        ->assertSee('Gerente');
});

it('creates a user with several roles', function () {
    $roleIds = Role::query()->whereIn('name', ['gerente', 'administrador'])->pluck('id')->all();

    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Claudio CEO',
            'email' => 'ceo@exemplo.com',
            'password' => 'segredo123',
            'roles' => $roleIds,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $user = User::query()->where('email', 'ceo@exemplo.com')->firstOrFail();
    expect($user->hasAllRoles(['gerente', 'administrador']))->toBeTrue()
        ->and(Hash::check('segredo123', $user->password))->toBeTrue();
});

it('requires a password only when creating', function () {
    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'Sem Senha', 'email' => 'sem@exemplo.com', 'password' => null])
        ->call('create')
        ->assertHasFormErrors(['password' => 'required']);
});

it('keeps the password when editing without filling it', function () {
    $user = User::factory()->create();
    $originalHash = $user->password;

    Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['name' => 'Nome Novo', 'password' => null])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($user->refresh()->name)->toBe('Nome Novo')
        ->and($user->password)->toBe($originalHash);
});

it('rejects a duplicated email', function () {
    User::factory()->create(['email' => 'dup@exemplo.com']);

    Livewire::test(CreateUser::class)
        ->fillForm(['name' => 'Outro', 'email' => 'dup@exemplo.com', 'password' => 'segredo123'])
        ->call('create')
        ->assertHasFormErrors(['email' => 'unique']);
});

it('does not let users delete themselves', function () {
    Livewire::test(EditUser::class, ['record' => $this->me->getRouteKey()])
        ->callAction('delete')
        ->assertNotified('Você não pode excluir o próprio usuário');

    expect(User::query()->whereKey($this->me->id)->exists())->toBeTrue();
});

it('does not let users delete themselves in bulk', function () {
    $other = User::factory()->create();

    Livewire::test(ListUsers::class)
        ->selectTableRecords([$this->me->id, $other->id])
        ->callAction(TestAction::make('delete')->table()->bulk())
        ->assertNotified('Você não pode excluir o próprio usuário');

    expect(User::query()->count())->toBe(2);
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Filament/UserResourceTest.php`
Expected: FAIL com classes inexistentes.

- [ ] **Step 3: Implementar**

`app/Filament/Resources/Users/UserResource.php`:

```php
<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Cadastros';

    protected static ?int $navigationSort = 40;

    protected static ?string $modelLabel = 'usuário';

    protected static ?string $pluralModelLabel = 'usuários';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
```

`app/Filament/Resources/Users/Schemas/UserForm.php`:

```php
<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\UserRole;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Spatie\Permission\Models\Role;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nome')
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->label('E-mail')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                TextInput::make('password')
                    ->label('Senha')
                    ->password()
                    ->revealable()
                    ->minLength(8)
                    ->maxLength(255)
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->helperText(fn (string $operation): ?string => $operation === 'edit' ? 'Deixe em branco para manter a senha atual.' : null),
                CheckboxList::make('roles')
                    ->label('Papéis')
                    ->relationship('roles', 'name')
                    ->getOptionLabelFromRecordUsing(fn (Role $record): string => UserRole::tryFrom($record->name)?->label() ?? $record->name),
            ]);
    }
}
```

`app/Filament/Resources/Users/Tables/UsersTable.php`:

```php
<?php

namespace App\Filament\Resources\Users\Tables;

use App\Enums\UserRole;
use App\Models\User;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('E-mail')
                    ->searchable(),
                TextColumn::make('roles.name')
                    ->label('Papéis')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => UserRole::tryFrom($state)?->label() ?? $state),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->before(function (DeleteBulkAction $action, Collection $records): void {
                            $includesSelf = $records->contains(
                                fn (Model $user): bool => $user instanceof User && $user->is(auth()->user()),
                            );

                            if (! $includesSelf) {
                                return;
                            }

                            Notification::make()
                                ->danger()
                                ->title('Você não pode excluir o próprio usuário')
                                ->send();

                            $action->cancel();
                        }),
                ]),
            ]);
    }
}
```

`app/Filament/Resources/Users/Pages/ListUsers.php`:

```php
<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListUsers extends ListRecords
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
```

`app/Filament/Resources/Users/Pages/CreateUser.php`:

```php
<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;
}
```

`app/Filament/Resources/Users/Pages/EditUser.php`:

```php
<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->before(function (DeleteAction $action, User $record): void {
                    if (! $record->is(auth()->user())) {
                        return;
                    }

                    Notification::make()
                        ->danger()
                        ->title('Você não pode excluir o próprio usuário')
                        ->send();

                    $action->cancel();
                }),
        ];
    }
}
```

- [ ] **Step 4: Rodar e ver passar**

Run: `vendor/bin/sail test --compact tests/Feature/Filament/UserResourceTest.php`
Expected: PASS (7 testes).

- [ ] **Step 5: Suíte, Pint, PHPStan e commit**

```bash
vendor/bin/sail test --compact && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add -A
git commit -m "feat: users resource with roles

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 8: Página Chat e lista de conversas

**Files:**
- Create: `app/Filament/Pages/Chat.php`, `resources/views/filament/pages/chat.blade.php`
- Create: `app/Livewire/Chat/ConversationList.php`, `resources/views/livewire/chat/conversation-list.blade.php`
- Create (placeholder until Task 9): `app/Livewire/Chat/ConversationThread.php`, `resources/views/livewire/chat/conversation-thread.blade.php`
- Modify: `resources/css/filament/admin/theme.css`
- Test: `tests/Feature/Filament/ChatPageTest.php`, `tests/Feature/Livewire/Chat/ConversationListTest.php`

**Interfaces:**
- Consumes: scopes `open()`, `assignedTo()`, `pending()`, `closed()` (Task 3); partial `filament.pages.atendimento.conversation-card` (fase 1).
- Produces:
  - `App\Filament\Pages\Chat` (slug `chat`, `#[Url(as: 'conversa')] public ?int $conversationId`, listener `conversation-selected` → `selectConversation(int $conversationId)`).
  - `App\Livewire\Chat\ConversationList` (`selectedConversationId` reactivo, `tab` na URL `aba`, `search`, `setTab(string)`, `select(int)` que despacha `conversation-selected` com `conversationId`, ouve `conversation-updated`).
  - `App\Livewire\Chat\ConversationThread` com `#[Locked] public ?int $conversationId` (corpo completo na Task 9).

- [ ] **Step 1: Escrever os testes que falham**

Create `tests/Feature/Filament/ChatPageTest.php`:

```php
<?php

use App\Filament\Pages\Chat;
use App\Livewire\Chat\ConversationList;
use App\Livewire\Chat\ConversationThread;
use App\Models\Conversation;
use Livewire\Livewire;

it('redirects guests to the login page', function () {
    $this->get('/admin/chat')->assertRedirect('/admin/login');
});

it('renders the list and the thread', function () {
    loginAsAttendant();

    $this->get('/admin/chat')->assertOk()->assertSee('Chat');

    Livewire::test(Chat::class)
        ->assertSeeLivewire(ConversationList::class)
        ->assertSeeLivewire(ConversationThread::class);
});

it('reads the open conversation from the url', function () {
    loginAsAttendant();
    $conversation = Conversation::factory()->create();

    Livewire::withQueryParams(['conversa' => $conversation->id])
        ->test(Chat::class)
        ->assertSet('conversationId', $conversation->id);
});

it('switches conversation when one is selected in the list', function () {
    loginAsAttendant();
    $conversation = Conversation::factory()->create();

    Livewire::test(Chat::class)
        ->dispatch('conversation-selected', conversationId: $conversation->id)
        ->assertSet('conversationId', $conversation->id);
});
```

Create `tests/Feature/Livewire/Chat/ConversationListTest.php`:

```php
<?php

use App\Livewire\Chat\ConversationList;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = loginAsAttendant();
    $this->other = User::factory()->create();
    $this->ai = Stage::factory()->handledByAi()->create();

    $this->mine = Conversation::factory()->assignedTo($this->me)
        ->for(Contact::factory()->state(['name' => 'Mariana Ativa', 'phone' => '+5511990000001']))->create();
    $this->othersOpen = Conversation::factory()->assignedTo($this->other)
        ->for(Contact::factory()->state(['name' => 'Rafael De Outro']))->create();
    $this->pending = Conversation::factory()
        ->for(Contact::factory()->state(['name' => 'Camila Pendente']))->create();
    $this->withAi = Conversation::factory()->for($this->ai)
        ->for(Contact::factory()->state(['name' => 'Bruno Com IA']))->create();
    $this->closed = Conversation::factory()->closed()
        ->for(Contact::factory()->state(['name' => 'Juliana Fechada']))->create();
});

it('shows my open conversations in Ativos by default', function () {
    Livewire::test(ConversationList::class)
        ->assertSee('Mariana Ativa')
        ->assertDontSee('Rafael De Outro')
        ->assertDontSee('Camila Pendente')
        ->assertDontSee('Bruno Com IA')
        ->assertDontSee('Juliana Fechada');
});

it('shows only pending conversations outside the ai stage in Pendentes', function () {
    Livewire::test(ConversationList::class)
        ->call('setTab', 'pendentes')
        ->assertSee('Camila Pendente')
        ->assertDontSee('Bruno Com IA')
        ->assertDontSee('Mariana Ativa');
});

it('shows closed conversations in Fechados', function () {
    Livewire::test(ConversationList::class)
        ->call('setTab', 'fechados')
        ->assertSee('Juliana Fechada')
        ->assertDontSee('Mariana Ativa');
});

it('counts active and pending conversations', function () {
    $component = Livewire::test(ConversationList::class);

    expect($component->instance()->counts)->toBe(['ativos' => 1, 'pendentes' => 1]);
});

it('falls back to Ativos for an unknown tab in the url', function () {
    Livewire::withQueryParams(['aba' => 'qualquer'])
        ->test(ConversationList::class)
        ->assertSee('Mariana Ativa')
        ->assertDontSee('Juliana Fechada');
});

it('searches by contact name or phone, ignoring case', function () {
    Conversation::factory()->assignedTo($this->me)
        ->for(Contact::factory()->state(['name' => 'Patrícia Lemos', 'phone' => '+5511990000004']))->create();

    Livewire::test(ConversationList::class)
        ->set('search', 'mariana')
        ->assertSee('Mariana Ativa')
        ->assertDontSee('Patrícia Lemos')
        ->set('search', '0004')
        ->assertSee('Patrícia Lemos')
        ->assertDontSee('Mariana Ativa');
});

it('announces the selected conversation', function () {
    Livewire::test(ConversationList::class)
        ->call('select', $this->mine->id)
        ->assertDispatched('conversation-selected', conversationId: $this->mine->id);
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Filament/ChatPageTest.php tests/Feature/Livewire/Chat/ConversationListTest.php`
Expected: FAIL com classes inexistentes / 404 em `/admin/chat`.

- [ ] **Step 3: Implementar**

```bash
vendor/bin/sail artisan make:livewire Chat/ConversationList --class --no-interaction
vendor/bin/sail artisan make:livewire Chat/ConversationThread --class --no-interaction
```

Replace `app/Livewire/Chat/ConversationList.php`:

```php
<?php

namespace App\Livewire\Chat;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * @property-read Collection<int, Conversation> $conversations
 * @property-read array{ativos: int, pendentes: int} $counts
 */
class ConversationList extends Component
{
    /** @var list<string> */
    public const array TABS = ['ativos', 'pendentes', 'fechados'];

    public const int CLOSED_LIMIT = 50;

    #[Reactive]
    public ?int $selectedConversationId = null;

    #[Url(as: 'aba')]
    public string $tab = 'ativos';

    public string $search = '';

    public function mount(): void
    {
        $this->tab = $this->normalizeTab($this->tab);
    }

    public function setTab(string $tab): void
    {
        $this->tab = $this->normalizeTab($tab);
        unset($this->conversations);
    }

    public function select(int $conversationId): void
    {
        $this->dispatch('conversation-selected', conversationId: $conversationId);
    }

    #[On('conversation-updated')]
    public function refreshList(): void
    {
        unset($this->conversations, $this->counts);
    }

    /**
     * @return Collection<int, Conversation>
     */
    #[Computed]
    public function conversations(): Collection
    {
        $query = Conversation::query()->with(['contact', 'assignee']);

        match ($this->normalizeTab($this->tab)) {
            'pendentes' => $query->pending(),
            'fechados' => $query->closed()->limit(self::CLOSED_LIMIT),
            default => $query->open()->assignedTo($this->currentUser()),
        };

        $term = trim($this->search);

        if ($term !== '') {
            $query->whereHas('contact', function (Builder $contactQuery) use ($term): void {
                $contactQuery->whereLike('name', "%{$term}%")->orWhereLike('phone', "%{$term}%");
            });
        }

        return $query
            ->orderByRaw('coalesce(last_message_at, opened_at) desc')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return array{ativos: int, pendentes: int}
     */
    #[Computed]
    public function counts(): array
    {
        return [
            'ativos' => Conversation::query()->open()->assignedTo($this->currentUser())->count(),
            'pendentes' => Conversation::query()->pending()->count(),
        ];
    }

    public function render(): View
    {
        return view('livewire.chat.conversation-list');
    }

    private function normalizeTab(string $tab): string
    {
        return in_array($tab, self::TABS, true) ? $tab : 'ativos';
    }

    private function currentUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
```

Replace `resources/views/livewire/chat/conversation-list.blade.php`:

```blade
<div class="flex h-full flex-col" wire:poll.15s>
    <nav class="flex border-b border-gray-200 dark:border-white/10">
        @foreach (['ativos' => 'Ativos', 'pendentes' => 'Pendentes', 'fechados' => 'Fechados'] as $key => $label)
            <button
                type="button"
                wire:click="setTab('{{ $key }}')"
                @class([
                    'flex flex-1 items-center justify-center gap-2 border-b-2 px-3 py-3 text-sm font-medium transition',
                    'border-primary-600 text-primary-600 dark:text-primary-400' => $tab === $key,
                    'border-transparent text-gray-500 hover:text-gray-700 dark:text-gray-400' => $tab !== $key,
                ])
            >
                {{ $label }}
                @if ($key === 'ativos')
                    <x-filament::badge size="sm" color="gray">{{ $this->counts['ativos'] }}</x-filament::badge>
                @elseif ($key === 'pendentes')
                    <x-filament::badge size="sm" :color="$this->counts['pendentes'] > 0 ? 'danger' : 'gray'">{{ $this->counts['pendentes'] }}</x-filament::badge>
                @endif
            </button>
        @endforeach
    </nav>

    <div class="p-3">
        <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
            <x-filament::input type="search" wire:model.live.debounce.400ms="search" placeholder="Buscar por nome ou telefone" />
        </x-filament::input.wrapper>
    </div>

    <ul class="flex-1 space-y-2 overflow-y-auto px-3 pb-3">
        @forelse ($this->conversations as $conversation)
            <li wire:key="chat-conversation-{{ $conversation->id }}">
                <button
                    type="button"
                    wire:click="select({{ $conversation->id }})"
                    @class([
                        'block w-full rounded-lg text-left',
                        'ring-2 ring-primary-500' => $conversation->id === $selectedConversationId,
                    ])
                >
                    @include('filament.pages.atendimento.conversation-card', ['conversation' => $conversation])
                </button>
            </li>
        @empty
            <li class="p-6 text-center text-sm text-gray-500">Nenhuma conversa</li>
        @endforelse
    </ul>
</div>
```

Replace `app/Livewire/Chat/ConversationThread.php` (placeholder; Task 9 replaces it):

```php
<?php

namespace App\Livewire\Chat;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ConversationThread extends Component
{
    #[Locked]
    public ?int $conversationId = null;

    public function render(): View
    {
        return view('livewire.chat.conversation-thread');
    }
}
```

Replace `resources/views/livewire/chat/conversation-thread.blade.php`:

```blade
<div class="flex flex-1 items-center justify-center p-6 text-sm text-gray-500">
    Selecione uma conversa na lista
</div>
```

Create `app/Filament/Pages/Chat.php`:

```php
<?php

namespace App\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

class Chat extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleOvalLeftEllipsis;

    protected static ?string $navigationLabel = 'Chat';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Chat';

    protected static ?string $slug = 'chat';

    protected string $view = 'filament.pages.chat';

    #[Url(as: 'conversa')]
    public ?int $conversationId = null;

    #[On('conversation-selected')]
    public function selectConversation(int $conversationId): void
    {
        $this->conversationId = $conversationId;
    }
}
```

Create `resources/views/filament/pages/chat.blade.php`:

```blade
<x-filament-panels::page>
    <div class="flex h-[calc(100vh-12rem)] min-h-[32rem] gap-4">
        <section class="flex w-96 shrink-0 flex-col overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <livewire:chat.conversation-list :selected-conversation-id="$this->conversationId" />
        </section>

        <section class="flex min-w-0 flex-1 flex-col overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <livewire:chat.conversation-thread
                :conversation-id="$this->conversationId"
                :key="'thread-'.($this->conversationId ?? 'none')"
            />
        </section>
    </div>
</x-filament-panels::page>
```

In `resources/css/filament/admin/theme.css` add after the existing `@source` lines:

```css
@source '../../../../app/Livewire/**/*';
@source '../../../../resources/views/livewire/**/*';
```

- [ ] **Step 4: Rodar e ver passar**

Run: `vendor/bin/sail test --compact tests/Feature/Filament/ChatPageTest.php tests/Feature/Livewire/Chat/ConversationListTest.php`
Expected: PASS.

- [ ] **Step 5: Suíte, build, Pint, PHPStan e commit**

```bash
vendor/bin/sail test --compact && npm run build && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add -A
git commit -m "feat: chat page with tabbed conversation list

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 9: Painel da conversa

**Files:**
- Modify: `app/Livewire/Chat/ConversationThread.php`, `resources/views/livewire/chat/conversation-thread.blade.php`
- Create: `resources/views/livewire/chat/message.blade.php`
- Test: `tests/Feature/Livewire/Chat/ConversationThreadTest.php`

**Interfaces:**
- Consumes: todas as Actions das Tasks 4 a 6; `ConversationActionNotAllowed`; `MessageType`.
- Produces: `ConversationThread` com `#[Locked] ?int $conversationId`, `#[Locked] int $messageLimit` (50), `string $body`, métodos `refreshThread()`, `loadOlderMessages()`, `send()`, Filament Actions `takeOver`, `accept`, `returnToPending`, `transfer`, `close`, `reopen`; despacha `conversation-updated` após cada ação.

- [ ] **Step 1: Escrever os testes que falham**

Create `tests/Feature/Livewire/Chat/ConversationThreadTest.php`:

```php
<?php

use App\Enums\MessageType;
use App\Livewire\Chat\ConversationThread;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Stage;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->me = loginAsAttendant();
});

function thread(?Conversation $conversation): Livewire\Features\SupportTesting\Testable
{
    return Livewire::test(ConversationThread::class, ['conversationId' => $conversation?->id]);
}

it('asks to select a conversation when none is open', function () {
    thread(null)->assertSee('Selecione uma conversa na lista');
});

it('shows the notice for an unknown conversation id', function () {
    Livewire::test(ConversationThread::class, ['conversationId' => 999999])
        ->assertSee('Selecione uma conversa na lista');
});

it('shows the notice when the open conversation is deleted while polling', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();
    $component = thread($conversation);

    $conversation->delete();

    $component->call('refreshThread')->assertSee('Selecione uma conversa na lista');
});

it('marks the conversation as read when opened', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create(['unread_count' => 5]);

    thread($conversation);

    expect($conversation->refresh()->unread_count)->toBe(0);
});

it('shows the header with contact, stage and attendant', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();

    thread($conversation)
        ->assertSee($conversation->contact->name)
        ->assertSee($conversation->contact->phone)
        ->assertSee($conversation->stage->name)
        ->assertSee($this->me->name);
});

it('shows the 50 most recent messages and loads older ones on demand', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();
    foreach (range(1, 60) as $number) {
        Message::factory()->for($conversation)->create(['body' => sprintf('Mensagem número %02d', $number)]);
    }

    thread($conversation)
        ->assertSee('Mensagem número 60')
        ->assertSee('Mensagem número 11')
        ->assertDontSee('Mensagem número 10')
        ->assertSee('Carregar mensagens anteriores')
        ->call('loadOlderMessages')
        ->assertSee('Mensagem número 01')
        ->assertDontSee('Carregar mensagens anteriores');
});

it('hides the load older button when everything fits', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();
    Message::factory()->count(3)->for($conversation)->create();

    thread($conversation)->assertDontSee('Carregar mensagens anteriores');
});

it('escapes html in message bodies and keeps line breaks', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();
    Message::factory()->for($conversation)->create(['body' => "<script>alert('x')</script>\nSegunda linha"]);

    thread($conversation)
        ->assertDontSeeHtml("<script>alert('x')</script>")
        ->assertSee("<script>alert('x')</script>")
        ->assertSeeHtml('whitespace-pre-line');
});

it('sends a message and clears the field', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();

    thread($conversation)
        ->set('body', 'Olá, tudo bem?')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('body', '')
        ->assertSee('Olá, tudo bem?')
        ->assertDispatched('conversation-updated');

    expect($conversation->messages()->where('type', MessageType::Outbound)->value('body'))->toBe('Olá, tudo bem?');
});

it('validates the message body', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();

    thread($conversation)->set('body', '   ')->call('send')->assertHasErrors(['body' => 'required']);
    thread($conversation)->set('body', str_repeat('a', 4001))->call('send')->assertHasErrors(['body' => 'max']);
});

it('notifies instead of sending when someone closed the conversation meanwhile', function () {
    $conversation = Conversation::factory()->assignedTo($this->me)->create();
    $component = thread($conversation);

    $conversation->forceFill(['closed_at' => now()])->save();

    $component->set('body', 'Ainda está aí?')
        ->call('send')
        ->assertNotified('Esta conversa não aceita mensagens');

    expect($conversation->messages()->where('type', MessageType::Outbound)->count())->toBe(0);
});

it('hides the composer for closed conversations and for the ai stage', function () {
    thread(Conversation::factory()->closed()->create())
        ->assertSee('Conversa fechada')
        ->assertDontSeeHtml('wire:submit="send"');

    thread(Conversation::factory()->for(Stage::factory()->handledByAi())->create())
        ->assertSee('Esta conversa está com a IA')
        ->assertDontSeeHtml('wire:submit="send"');
});

it('shows each header action only in the right state', function () {
    $ai = Conversation::factory()->for(Stage::factory()->handledByAi())->create();
    thread($ai)->assertActionVisible('takeOver')
        ->assertActionHidden('accept')->assertActionHidden('close')->assertActionHidden('reopen');

    $pending = Conversation::factory()->create();
    thread($pending)->assertActionVisible('accept')
        ->assertActionHidden('takeOver')->assertActionHidden('close')->assertActionHidden('transfer');

    $active = Conversation::factory()->assignedTo($this->me)->create();
    thread($active)->assertActionVisible('close')->assertActionVisible('returnToPending')->assertActionVisible('transfer')
        ->assertActionHidden('accept')->assertActionHidden('reopen');

    $closed = Conversation::factory()->closed()->create();
    thread($closed)->assertActionVisible('reopen')
        ->assertActionHidden('close')->assertActionHidden('accept');
});

it('runs the header actions', function () {
    $target = User::factory()->create();

    $pending = Conversation::factory()->create();
    thread($pending)->callAction('accept')->assertDispatched('conversation-updated');
    expect($pending->refresh()->assigned_user_id)->toBe($this->me->id);

    thread($pending)->callAction('transfer', data: ['user_id' => $target->id]);
    expect($pending->refresh()->assigned_user_id)->toBe($target->id);

    thread($pending)->callAction('close');
    expect($pending->refresh()->isOpen())->toBeFalse();

    thread($pending)->callAction('reopen');
    expect($pending->refresh()->isOpen())->toBeTrue()
        ->and($pending->assigned_user_id)->toBeNull();

    thread($pending)->callAction('accept');
    thread($pending)->callAction('returnToPending');
    expect($pending->refresh()->assigned_user_id)->toBeNull();

    $withAi = Conversation::factory()->for(Stage::factory()->handledByAi()->state(['position' => 0]))->create();
    thread($withAi)->callAction('takeOver');
    expect($withAi->refresh()->assigned_user_id)->toBe($this->me->id)
        ->and($withAi->isHandledByAi())->toBeFalse();
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Livewire/Chat/ConversationThreadTest.php`
Expected: FAIL (placeholder sem header, ações nem envio).

- [ ] **Step 3: Implementar**

Replace `app/Livewire/Chat/ConversationThread.php`:

```php
<?php

namespace App\Livewire\Chat;

use App\Actions\Atendimento\AcceptConversation;
use App\Actions\Atendimento\CloseConversation;
use App\Actions\Atendimento\MarkConversationAsRead;
use App\Actions\Atendimento\ReopenConversation;
use App\Actions\Atendimento\ReturnConversation;
use App\Actions\Atendimento\SendAgentMessage;
use App\Actions\Atendimento\TakeOverFromAi;
use App\Actions\Atendimento\TransferConversation;
use App\Exceptions\Atendimento\ConversationActionNotAllowed;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * @property-read Conversation|null $conversation
 * @property-read Collection<int, Message> $messages
 * @property-read bool $hasOlderMessages
 */
class ConversationThread extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public const int MESSAGES_PER_PAGE = 50;

    #[Locked]
    public ?int $conversationId = null;

    #[Locked]
    public int $messageLimit = self::MESSAGES_PER_PAGE;

    public string $body = '';

    public function mount(): void
    {
        $this->markAsRead();
    }

    public function refreshThread(): void
    {
        $this->forgetComputed();
        $this->markAsRead();
    }

    public function loadOlderMessages(): void
    {
        if (! $this->hasOlderMessages) {
            return;
        }

        $this->messageLimit += self::MESSAGES_PER_PAGE;
        unset($this->messages, $this->hasOlderMessages);
    }

    public function send(): void
    {
        $this->validate(
            ['body' => ['required', 'string', 'max:4000']],
            [
                'body.required' => 'Digite uma mensagem.',
                'body.max' => 'A mensagem pode ter no máximo 4000 caracteres.',
            ],
        );

        $body = trim($this->body);

        $sent = $this->perform(
            fn (Conversation $conversation, User $user) => app(SendAgentMessage::class)->handle($conversation, $user, $body),
        );

        if ($sent) {
            $this->reset('body');
        }
    }

    #[Computed]
    public function conversation(): ?Conversation
    {
        if ($this->conversationId === null) {
            return null;
        }

        return Conversation::query()->with(['contact', 'stage', 'assignee'])->find($this->conversationId);
    }

    /**
     * @return Collection<int, Message>
     */
    #[Computed]
    public function messages(): Collection
    {
        $conversation = $this->conversation;

        if ($conversation === null) {
            return new Collection;
        }

        return $conversation->messages()
            ->latest('id')
            ->limit($this->messageLimit)
            ->get()
            ->reverse()
            ->values();
    }

    #[Computed]
    public function hasOlderMessages(): bool
    {
        return ($this->conversation?->messages()->count() ?? 0) > $this->messageLimit;
    }

    public function takeOverAction(): Action
    {
        return Action::make('takeOver')
            ->label('Iniciar atendimento')
            ->icon(Heroicon::OutlinedUserPlus)
            ->visible(fn (): bool => $this->conversation !== null && $this->conversation->isOpen() && $this->conversation->isHandledByAi())
            ->action(fn () => $this->perform(
                fn (Conversation $conversation, User $user) => app(TakeOverFromAi::class)->handle($conversation, $user),
                'Atendimento iniciado',
            ));
    }

    public function acceptAction(): Action
    {
        return Action::make('accept')
            ->label('Aceitar')
            ->icon(Heroicon::OutlinedCheck)
            ->visible(fn (): bool => $this->conversation?->isPending() ?? false)
            ->action(fn () => $this->perform(
                fn (Conversation $conversation, User $user) => app(AcceptConversation::class)->handle($conversation, $user),
                'Conversa aceita',
            ));
    }

    public function returnToPendingAction(): Action
    {
        return Action::make('returnToPending')
            ->label('Retornar')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->visible(fn (): bool => $this->isActiveWithAttendant())
            ->action(fn () => $this->perform(
                fn (Conversation $conversation, User $user) => app(ReturnConversation::class)->handle($conversation, $user),
                'Conversa devolvida para Pendentes',
            ));
    }

    public function transferAction(): Action
    {
        return Action::make('transfer')
            ->label('Transferir')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('gray')
            ->visible(fn (): bool => $this->isActiveWithAttendant())
            ->modalHeading('Transferir conversa')
            ->modalSubmitActionLabel('Transferir')
            ->schema([
                Select::make('user_id')
                    ->label('Atendente')
                    ->options(fn (): array => User::query()
                        ->when($this->conversation?->assigned_user_id, fn ($query, int $currentId) => $query->whereKeyNot($currentId))
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->required(),
            ])
            ->action(function (array $data): void {
                $target = User::query()->findOrFail((int) $data['user_id']);

                $this->perform(
                    fn (Conversation $conversation) => app(TransferConversation::class)->handle($conversation, $target),
                    'Conversa transferida',
                );
            });
    }

    public function closeAction(): Action
    {
        return Action::make('close')
            ->label('Fechar')
            ->icon(Heroicon::OutlinedXMark)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Fechar conversa')
            ->visible(fn (): bool => $this->isActiveWithAttendant())
            ->action(fn () => $this->perform(
                fn (Conversation $conversation, User $user) => app(CloseConversation::class)->handle($conversation, $user),
                'Conversa fechada',
            ));
    }

    public function reopenAction(): Action
    {
        return Action::make('reopen')
            ->label('Reabrir')
            ->icon(Heroicon::OutlinedLockOpen)
            ->visible(fn (): bool => $this->conversation !== null && ! $this->conversation->isOpen())
            ->action(fn () => $this->perform(
                fn (Conversation $conversation, User $user) => app(ReopenConversation::class)->handle($conversation, $user),
                'Conversa reaberta',
            ));
    }

    public function render(): View
    {
        return view('livewire.chat.conversation-thread');
    }

    /**
     * Run a domain operation on the open conversation, turning domain errors into notifications.
     *
     * @param  Closure(Conversation, User): mixed  $operation
     */
    private function perform(Closure $operation, ?string $successTitle = null): bool
    {
        $conversation = $this->conversation;

        if ($conversation === null) {
            return false;
        }

        try {
            $operation($conversation, $this->currentUser());
        } catch (ConversationActionNotAllowed $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
            $this->forgetComputed();

            return false;
        }

        $this->forgetComputed();
        $this->dispatch('conversation-updated');

        if ($successTitle !== null) {
            Notification::make()->success()->title($successTitle)->send();
        }

        return true;
    }

    private function isActiveWithAttendant(): bool
    {
        $conversation = $this->conversation;

        return $conversation !== null
            && $conversation->isWritable()
            && $conversation->assigned_user_id !== null;
    }

    private function markAsRead(): void
    {
        $conversation = $this->conversation;

        if ($conversation !== null) {
            app(MarkConversationAsRead::class)->handle($conversation);
        }
    }

    private function forgetComputed(): void
    {
        unset($this->conversation, $this->messages, $this->hasOlderMessages);
    }

    private function currentUser(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
```

Replace `resources/views/livewire/chat/conversation-thread.blade.php`:

```blade
<div class="flex h-full min-h-0 flex-col" wire:poll.5s="refreshThread">
    @php($conversation = $this->conversation)

    @if ($conversation === null)
        <div class="flex flex-1 items-center justify-center p-6 text-sm text-gray-500">
            Selecione uma conversa na lista
        </div>
    @else
        <header class="flex items-center justify-between gap-4 border-b border-gray-200 px-4 py-3 dark:border-white/10">
            <div class="flex min-w-0 items-center gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-full bg-gray-200 text-base font-semibold text-gray-700 dark:bg-gray-700 dark:text-gray-200">
                    {{ $conversation->contact->initial }}
                </div>
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-gray-950 dark:text-white">{{ $conversation->contact->name }}</p>
                    <p class="truncate text-xs text-gray-500">
                        {{ $conversation->contact->phone }} · {{ $conversation->assignee?->name ?? 'Sem atendente' }}
                    </p>
                </div>
                <x-filament::badge :color="\Filament\Support\Colors\Color::hex($conversation->stage->color)">
                    {{ $conversation->stage->name }}
                </x-filament::badge>
            </div>

            <div class="flex shrink-0 items-center gap-2">
                {{ $this->takeOverAction }}
                {{ $this->acceptAction }}
                {{ $this->returnToPendingAction }}
                {{ $this->transferAction }}
                {{ $this->closeAction }}
                {{ $this->reopenAction }}
            </div>
        </header>

        <div
            class="flex-1 overflow-y-auto bg-gray-50 px-4 py-3 dark:bg-gray-950/40"
            x-data="{
                atBottom: true,
                ready: false,
                loadingOlder: false,
                previousHeight: 0,
                init() {
                    this.scrollToBottom();
                    new MutationObserver(() => this.onChange()).observe(this.$refs.messages, { childList: true, subtree: true });
                    setTimeout(() => (this.ready = true), 400);
                },
                scrollToBottom() {
                    this.$el.scrollTop = this.$el.scrollHeight;
                },
                onScroll() {
                    this.atBottom = this.$el.scrollHeight - this.$el.scrollTop - this.$el.clientHeight < 80;
                },
                onChange() {
                    if (this.loadingOlder) {
                        this.$el.scrollTop = this.$el.scrollTop + (this.$el.scrollHeight - this.previousHeight);
                        this.loadingOlder = false;

                        return;
                    }

                    if (this.atBottom) {
                        this.scrollToBottom();
                    }
                },
                loadOlder() {
                    if (! this.ready || this.loadingOlder) {
                        return;
                    }

                    this.loadingOlder = true;
                    this.previousHeight = this.$el.scrollHeight;
                    $wire.loadOlderMessages();
                },
            }"
            x-on:scroll.debounce.50ms="onScroll()"
            x-on:chat-sending.window="atBottom = true"
        >
            <div x-ref="messages" class="space-y-2">
                @if ($this->hasOlderMessages)
                    <div class="flex justify-center py-2" x-intersect="loadOlder()">
                        <x-filament::button size="xs" color="gray" x-on:click="loadOlder()">
                            Carregar mensagens anteriores
                        </x-filament::button>
                    </div>
                @endif

                @php($previousDate = null)
                @foreach ($this->messages as $message)
                    @php($messageDate = $message->created_at?->format('d/m/Y'))
                    @if ($messageDate !== $previousDate)
                        <div class="flex justify-center py-2" wire:key="date-{{ $message->id }}">
                            <span class="rounded-md bg-white px-2 py-0.5 text-xs font-medium text-gray-600 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-800 dark:text-gray-300">{{ $messageDate }}</span>
                        </div>
                        @php($previousDate = $messageDate)
                    @endif

                    <div wire:key="message-{{ $message->id }}">
                        @include('livewire.chat.message', ['message' => $message])
                    </div>
                @endforeach
            </div>
        </div>

        @if ($conversation->isWritable())
            <form wire:submit="send" x-on:submit="$dispatch('chat-sending')" class="border-t border-gray-200 p-3 dark:border-white/10">
                <div class="flex items-end gap-2">
                    <textarea
                        wire:model="body"
                        rows="2"
                        placeholder="Digite uma mensagem..."
                        x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $el.form.requestSubmit(); }"
                        class="block w-full resize-none rounded-lg border-0 bg-white px-3 py-2 text-sm text-gray-950 shadow-sm ring-1 ring-gray-950/10 focus:ring-2 focus:ring-primary-600 dark:bg-white/5 dark:text-white dark:ring-white/20"
                    ></textarea>
                    <x-filament::button type="submit" icon="heroicon-m-paper-airplane">Enviar</x-filament::button>
                </div>
                @error('body')
                    <p class="mt-1 text-xs text-danger-600 dark:text-danger-400">{{ $message }}</p>
                @enderror
            </form>
        @elseif (! $conversation->isOpen())
            <div class="border-t border-gray-200 p-4 text-center text-sm text-gray-500 dark:border-white/10">Conversa fechada</div>
        @else
            <div class="flex items-center justify-center gap-3 border-t border-gray-200 p-4 text-sm text-gray-500 dark:border-white/10">
                Esta conversa está com a IA
                {{ $this->takeOverAction }}
            </div>
        @endif
    @endif

    <x-filament-actions::modals />
</div>
```

Create `resources/views/livewire/chat/message.blade.php`:

```blade
@php
    /** @var \App\Models\Message $message */
    $time = $message->created_at?->format('H:i');
@endphp

@switch($message->type)
    @case(\App\Enums\MessageType::Event)
        <div class="flex justify-center">
            <span class="rounded-full bg-gray-200/70 px-3 py-1 text-xs text-gray-600 dark:bg-white/10 dark:text-gray-300">
                {{ $message->body }} · {{ $time }}
            </span>
        </div>
        @break

    @case(\App\Enums\MessageType::Note)
        <div class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100">
            <p class="mb-1 text-xs font-semibold uppercase tracking-wide">Nota interna · {{ $message->sender_name ?? 'Equipe' }}</p>
            <p class="whitespace-pre-line break-words">{{ $message->body }}</p>
            <p class="mt-1 text-right text-[11px] opacity-70">{{ $time }}</p>
        </div>
        @break

    @case(\App\Enums\MessageType::Inbound)
        <div class="flex justify-start">
            <div class="max-w-[75%] rounded-2xl rounded-tl-sm bg-white px-3 py-2 text-sm text-gray-950 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-800 dark:text-white dark:ring-white/10">
                <p class="whitespace-pre-line break-words">{{ $message->body }}</p>
                <p class="mt-1 text-right text-[11px] text-gray-500">{{ $time }}</p>
            </div>
        </div>
        @break

    @default
        <div class="flex justify-end">
            <div class="max-w-[75%] rounded-2xl rounded-tr-sm bg-emerald-50 px-3 py-2 text-sm text-gray-950 ring-1 ring-emerald-200 dark:bg-emerald-950 dark:text-white dark:ring-emerald-900">
                <p class="mb-0.5 flex items-center gap-1 text-xs font-semibold text-emerald-800 dark:text-emerald-300">
                    {{ $message->sender_name }}
                    @if ($message->type === \App\Enums\MessageType::Ai)
                        <x-filament::badge size="xs" color="info">IA</x-filament::badge>
                    @endif
                </p>
                <p class="whitespace-pre-line break-words">{{ $message->body }}</p>
                <p class="mt-1 text-right text-[11px] text-gray-500">{{ $time }}</p>
            </div>
        </div>
@endswitch
```

- [ ] **Step 4: Rodar e ver passar**

Run: `vendor/bin/sail test --compact tests/Feature/Livewire/Chat`
Expected: PASS.

- [ ] **Step 5: Suíte, build, Pint, PHPStan e commit**

```bash
vendor/bin/sail test --compact && npm run build && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add -A
git commit -m "feat: conversation thread with history, actions and composer

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 10: Card do Kanban abre o Chat

**Files:**
- Modify: `resources/views/filament/pages/atendimento.blade.php`
- Test: `tests/Feature/Filament/AtendimentoPageTest.php`

**Interfaces:**
- Consumes: `App\Filament\Pages\Chat::getUrl(['conversa' => int])` (Task 8).

- [ ] **Step 1: Escrever o teste que falha**

Append to `tests/Feature/Filament/AtendimentoPageTest.php` (add `use App\Filament\Pages\Chat;`):

```php
it('links each card to the conversation in the chat', function () {
    loginAsAttendant();
    $conversation = Conversation::factory()->create();

    Livewire::test(Atendimento::class)
        ->assertSeeHtml('href="'.e(Chat::getUrl(['conversa' => $conversation->id])).'"');
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact --filter="links each card"`
Expected: FAIL (href ausente).

- [ ] **Step 3: Implementar**

In `resources/views/filament/pages/atendimento.blade.php`, replace:

```blade
                            @include('filament.pages.atendimento.conversation-card', ['conversation' => $conversation])
```

with:

```blade
                            <a href="{{ \App\Filament\Pages\Chat::getUrl(['conversa' => $conversation->id]) }}" class="block" draggable="false">
                                @include('filament.pages.atendimento.conversation-card', ['conversation' => $conversation])
                            </a>
```

- [ ] **Step 4: Rodar e ver passar**

Run: `vendor/bin/sail test --compact tests/Feature/Filament/AtendimentoPageTest.php`
Expected: PASS.

- [ ] **Step 5: Suíte, build e commit**

```bash
vendor/bin/sail test --compact && npm run build && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add -A
git commit -m "feat: kanban cards open the conversation in the chat

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 11: Dados de exemplo

**Files:**
- Create: `database/seeders/DemoSeeder.php`
- Modify: `database/seeders/DatabaseSeeder.php`
- Test: `tests/Feature/Seeders/DemoSeederTest.php`

**Interfaces:**
- Consumes: `StageSeeder`, `RoleSeeder`, todas as Actions das Tasks 4 a 6 e `MoveConversation`.
- Produces: `Database\Seeders\DemoSeeder` (idempotente; chamado só em `local`).

- [ ] **Step 1: Escrever o teste que falha**

Create `tests/Feature/Seeders/DemoSeederTest.php`:

```php
<?php

use App\Enums\MessageType;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;

it('creates the demo users with their roles', function () {
    $this->seed(DemoSeeder::class);

    $roles = fn (string $email): array => User::query()->where('email', $email)->firstOrFail()
        ->getRoleNames()->sort()->values()->all();

    expect($roles('aliah@seutransfer.com.br'))->toBe(['atendente'])
        ->and($roles('ingrid@seutransfer.com.br'))->toBe(['atendente'])
        ->and($roles('felipe@seutransfer.com.br'))->toBe(['gerente'])
        ->and($roles('mecenas@seutransfer.com.br'))->toBe(['administrador', 'gerente']);
});

it('creates six conversations spread across tabs and stages', function () {
    $this->seed(DemoSeeder::class);

    expect(Conversation::query()->count())->toBe(6)
        ->and(Conversation::query()->closed()->count())->toBe(1)
        ->and(Conversation::query()->pending()->count())->toBe(1)
        ->and(Conversation::query()->open()->whereHas('stage', fn ($q) => $q->where('handled_by_ai', true))->count())->toBe(1);
});

it('builds a long history with ai, notes, events and agent messages', function () {
    $this->seed(DemoSeeder::class);

    $f1 = Contact::query()->where('phone', '+5511990000001')->firstOrFail()->conversations()->firstOrFail();

    expect($f1->messages()->count())->toBeGreaterThan(50)
        ->and($f1->messages()->where('type', MessageType::Ai)->exists())->toBeTrue()
        ->and($f1->messages()->where('type', MessageType::Note)->exists())->toBeTrue()
        ->and($f1->messages()->where('type', MessageType::Event)->exists())->toBeTrue()
        ->and($f1->messages()->where('type', MessageType::Outbound)->exists())->toBeTrue()
        ->and($f1->messages()->min('created_at'))->not->toBe($f1->messages()->max('created_at'));
});

it('is idempotent', function () {
    $this->seed(DemoSeeder::class);
    $this->seed(DemoSeeder::class);

    expect(Conversation::query()->count())->toBe(6)
        ->and(User::query()->where('email', 'like', '%@seutransfer.com.br')->count())->toBe(4);
});

it('does not run from the database seeder outside the local environment', function () {
    $this->seed(DatabaseSeeder::class);

    expect(User::query()->where('email', 'aliah@seutransfer.com.br')->exists())->toBeFalse();
});
```

- [ ] **Step 2: Rodar e ver falhar**

Run: `vendor/bin/sail test --compact tests/Feature/Seeders/DemoSeederTest.php`
Expected: FAIL com "Class "Database\Seeders\DemoSeeder" not found".

- [ ] **Step 3: Implementar**

Create `database/seeders/DemoSeeder.php`:

```php
<?php

namespace Database\Seeders;

use App\Actions\Atendimento\AcceptConversation;
use App\Actions\Atendimento\CloseConversation;
use App\Actions\Atendimento\HandOffFromAi;
use App\Actions\Atendimento\MoveConversation;
use App\Actions\Atendimento\RecordAiMessage;
use App\Actions\Atendimento\RecordInboundMessage;
use App\Actions\Atendimento\SendAgentMessage;
use App\Actions\Atendimento\TransferConversation;
use App\Enums\UserRole;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Stage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Local-only sample data: Seu Transfer attendants and fictional transfer conversations.
 */
class DemoSeeder extends Seeder
{
    private const string AI_NAME = 'Bela';

    /** @var array<string, User> */
    private array $users = [];

    public function run(): void
    {
        $this->callSilent([StageSeeder::class, RoleSeeder::class]);

        $this->seedUsers();

        if (Contact::query()->where('phone', '+5511990000001')->exists()) {
            return;
        }

        try {
            foreach ($this->scripts() as $script) {
                $this->play($script);
            }
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }
    }

    private function seedUsers(): void
    {
        $people = [
            'aliah' => ['Aliah da Seu Transfer', 'aliah@seutransfer.com.br', [UserRole::Attendant]],
            'ingrid' => ['Ingrid da Seu Transfer', 'ingrid@seutransfer.com.br', [UserRole::Attendant]],
            'felipe' => ['Felipe COO da Seu Transfer', 'felipe@seutransfer.com.br', [UserRole::Manager]],
            'claudio' => ['Claudio CEO da Seu Transfer', 'mecenas@seutransfer.com.br', [UserRole::Manager, UserRole::Administrator]],
        ];

        foreach ($people as $key => [$name, $email, $roles]) {
            $user = User::query()->firstOrCreate(['email' => $email], ['name' => $name, 'password' => 'password']);
            $user->syncRoles(array_map(fn (UserRole $role): string => $role->value, $roles));
            $this->users[$key] = $user;
        }
    }

    /**
     * @param  array{contact: array{0: string, 1: string}, steps: list<list<mixed>>}  $script
     */
    private function play(array $script): void
    {
        [$name, $phone] = $script['contact'];
        $contact = Contact::query()->create(['name' => $name, 'phone' => $phone]);
        $conversation = null;

        foreach ($script['steps'] as $step) {
            [$day, $time, $kind] = $step;
            $this->travelTo((int) $day, (string) $time);

            $conversation ??= Conversation::query()->create([
                'contact_id' => $contact->id,
                'stage_id' => $this->stage('SDR')->id,
                'assigned_user_id' => null,
                'last_message_preview' => null,
                'last_message_at' => null,
                'unread_count' => 0,
                'closed_at' => null,
            ]);

            match ($kind) {
                'inbound' => app(RecordInboundMessage::class)->handle($conversation, (string) $step[3]),
                'ai' => app(RecordAiMessage::class)->handle($conversation, (string) $step[3], self::AI_NAME),
                'handoff' => app(HandOffFromAi::class)->handle($conversation, (string) $step[3], self::AI_NAME),
                'accept' => app(AcceptConversation::class)->handle($conversation, $this->users[(string) $step[3]]),
                'agent' => app(SendAgentMessage::class)->handle($conversation, $this->users[(string) $step[3]], (string) $step[4]),
                'transfer' => app(TransferConversation::class)->handle($conversation, $this->users[(string) $step[3]]),
                'move' => app(MoveConversation::class)->handle($conversation, $this->stage((string) $step[3]), PHP_INT_MAX),
                'close' => app(CloseConversation::class)->handle($conversation, $this->users[(string) $step[3]]),
                default => throw new \InvalidArgumentException("Unknown demo step [{$kind}]"),
            };

            $conversation->refresh();
        }
    }

    private function travelTo(int $dayOffset, string $time): void
    {
        [$hour, $minute] = array_map(intval(...), explode(':', $time));
        $moment = CarbonImmutable::today()->addDays($dayOffset)->setTime($hour, $minute);

        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
    }

    private function stage(string $name): Stage
    {
        return Stage::query()->where('name', $name)->firstOrFail();
    }

    /**
     * Each step: [day offset from today, 'H:i', kind, ...arguments].
     *
     * @return list<array{contact: array{0: string, 1: string}, steps: list<list<mixed>>}>
     */
    private function scripts(): array
    {
        return [
            $this->formulaOneScript(),
            [
                'contact' => ['Rafael Moura', '+5511990000002'],
                'steps' => [
                    [-1, '21:40', 'inbound', 'Olá! Preciso de um transfer do aeroporto de Guarulhos para um hotel em Moema na próxima sexta.'],
                    [-1, '21:40', 'ai', 'Olá! Sou a Bela, assistente de atendimento da Seu Transfer. Vou te ajudar com isso!'],
                    [-1, '21:41', 'ai', 'Pode me informar o número do voo, o horário de chegada e quantas pessoas e malas serão?'],
                    [-1, '21:45', 'inbound', 'O voo chega às 6h40. Somos 3 pessoas com 4 malas grandes.'],
                    [-1, '21:46', 'ai', 'Perfeito! Para 3 pessoas e 4 malas grandes, o ideal é uma SUV ou minivan. O motorista acompanha o voo em tempo real, então não se preocupe com atrasos.'],
                    [-1, '21:50', 'inbound', 'Ótimo. Qual o valor?'],
                ],
            ],
            [
                'contact' => ['Camila Rocha', '+5521990000003'],
                'steps' => [
                    [-1, '19:05', 'inbound', 'Oi! Vou me casar em dezembro e queria orçar carros para levar a noiva e os padrinhos.'],
                    [-1, '19:05', 'ai', 'Que alegria, parabéns pelo casamento! 💍 Sou a Bela, da Seu Transfer.'],
                    [-1, '19:06', 'ai', 'Pode me contar a data, os endereços de saída, da cerimônia e da festa, e quantos veículos imagina?'],
                    [-1, '19:12', 'inbound', "Dia 12/12.\nSaída de um salão em Botafogo, cerimônia numa igreja no Centro e festa em Santa Teresa.\nSeria 1 carro para a noiva e 2 para os padrinhos."],
                    [-1, '19:13', 'ai', 'Anotado! Vou passar para o nosso time preparar uma proposta especial para o seu dia. 😊'],
                    [-1, '19:13', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Camila Rocha\n💬 Contexto: casamento em 12/12 no Rio de Janeiro.\n📊 3 veículos: 1 para a noiva e 2 para os padrinhos. Salão em Botafogo → igreja no Centro → festa em Santa Teresa.\n🎯 Motivo da transferência: proposta personalizada\n⚡ Urgência: baixa"],
                ],
            ],
            [
                'contact' => ['Patrícia Lemos', '+5511990000004'],
                'steps' => [
                    [-2, '14:20', 'inbound', 'Boa tarde! Vocês fazem transfer para show no estádio?'],
                    [-2, '14:20', 'ai', 'Olá! Sou a Bela, da Seu Transfer. Fazemos sim! Qual a data do show e de onde vocês sairiam?'],
                    [-2, '14:25', 'inbound', 'Sábado que vem, saindo de Alphaville. Somos 4 amigas.'],
                    [-2, '14:26', 'ai', 'Perfeito! Vou te passar para uma especialista finalizar o orçamento. 😊'],
                    [-2, '14:26', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Patrícia Lemos\n💬 Contexto: show no estádio no próximo sábado.\n📊 4 passageiras, saída de Alphaville, ida e volta.\n🎯 Motivo da transferência: orçamento\n⚡ Urgência: alta"],
                    [-2, '15:02', 'accept', 'ingrid'],
                    [-2, '15:03', 'agent', 'ingrid', 'Oi, Patrícia! Aqui é a Ingrid. Para 4 pessoas, indico uma SUV executiva. O valor ida e volta fica R$ 680,00.'],
                    [-2, '15:04', 'agent', 'ingrid', 'O motorista aguarda vocês na saída do show, num ponto combinado com antecedência.'],
                    [-1, '09:30', 'inbound', 'Fechado! Como faço o pagamento?'],
                    [-1, '09:31', 'inbound', 'Pode ser PIX?'],
                ],
            ],
            [
                'contact' => ['Eduardo Pires', '+5511990000005'],
                'steps' => [
                    [-6, '10:00', 'inbound', 'Bom dia! Preciso de um carro à disposição por um dia inteiro para reuniões na cidade.'],
                    [-6, '10:01', 'ai', 'Bom dia! Sou a Bela, da Seu Transfer. Temos o serviço à disposição, com motorista exclusivo pelo período contratado. Qual a data e o horário?'],
                    [-6, '10:05', 'inbound', 'Quinta, das 8h às 18h, saindo do Itaim.'],
                    [-6, '10:06', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Eduardo Pires\n💬 Contexto: carro à disposição por 10 horas para reuniões.\n📊 Quinta-feira, 8h às 18h, saída do Itaim Bibi.\n🎯 Motivo da transferência: orçamento corporativo\n⚡ Urgência: média"],
                    [-6, '10:30', 'accept', 'felipe'],
                    [-6, '10:31', 'agent', 'felipe', 'Bom dia, Eduardo! Felipe aqui. O pacote de 10 horas com sedan executivo fica R$ 1.150,00.'],
                    [-6, '10:40', 'inbound', 'Perfeito, pode reservar.'],
                    [-6, '10:41', 'agent', 'felipe', 'Reservado! O motorista estará no Itaim às 7h50.'],
                    [-2, '19:10', 'move', 'POS-VENDA'],
                    [-2, '19:12', 'agent', 'felipe', 'Eduardo, tudo certo com o serviço de hoje? Pode avaliar nosso atendimento de 1 a 5?'],
                    [-2, '19:40', 'inbound', 'Nota 5! Motorista excelente.'],
                    [-2, '19:41', 'agent', 'felipe', 'Muito obrigado! 💙'],
                ],
            ],
            [
                'contact' => ['Juliana Castro', '+5531990000006'],
                'steps' => [
                    [-10, '08:00', 'inbound', 'Olá! Preciso de um transfer de Belo Horizonte para Ouro Preto no feriado.'],
                    [-10, '08:01', 'ai', 'Olá! Sou a Bela, da Seu Transfer. Claro! Quantas pessoas e qual a data?'],
                    [-10, '08:10', 'inbound', 'Duas pessoas, sábado de manhã, com retorno no domingo à tarde.'],
                    [-10, '08:11', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Juliana Castro\n💬 Contexto: viagem intermunicipal BH → Ouro Preto.\n📊 2 passageiras, ida no sábado de manhã e volta no domingo à tarde.\n🎯 Motivo da transferência: orçamento\n⚡ Urgência: baixa"],
                    [-10, '09:15', 'accept', 'aliah'],
                    [-10, '09:16', 'agent', 'aliah', 'Oi, Juliana! A viagem ida e volta fica R$ 890,00, com sedan executivo.'],
                    [-10, '09:40', 'inbound', 'Achei um pouco acima do que eu esperava. Vou pensar, obrigada.'],
                    [-10, '09:41', 'agent', 'aliah', 'Imagina! Se precisar, é só chamar. 😊'],
                    [-8, '18:00', 'close', 'aliah'],
                ],
            ],
        ];
    }

    /**
     * @return array{contact: array{0: string, 1: string}, steps: list<list<mixed>>}
     */
    private function formulaOneScript(): array
    {
        return [
            'contact' => ['Mariana Teixeira', '+5511990000001'],
            'steps' => [
                [-14, '22:58', 'inbound', "Boa noite! Tudo bem?\n\nGostaria de solicitar um orçamento de transporte executivo para o GP de Fórmula 1 em Interlagos, em novembro.\n\nSeremos duas pessoas, saindo de um hotel na região da Av. Paulista até o autódromo, com retorno ao mesmo endereço, nos três dias do evento."],
                [-14, '22:59', 'inbound', 'Tenho duas dúvidas: vocês já fizeram transporte para o GP em anos anteriores? E qual o ponto mais próximo onde conseguem nos deixar?'],
                [-14, '22:59', 'ai', 'Olá! Sou a Bela, assistente de atendimento da Seu Transfer. Obrigada por compartilhar os detalhes do seu transporte para o GP de Fórmula 1.'],
                [-14, '22:59', 'ai', 'Temos bastante experiência com transfers para eventos em Interlagos, incluindo o GP, sempre com pontualidade e conforto.'],
                [-14, '22:59', 'ai', 'Sobre o ponto de desembarque: o motorista deixa vocês no local seguro mais próximo do portão de acesso, respeitando as regras de trânsito do evento.'],
                [-14, '23:00', 'ai', "Para preparar o orçamento, preciso confirmar algumas informações:\n- As datas exatas dos três dias\n- O horário desejado de chegada ao autódromo\n- O horário aproximado de retorno\n- Se haverá malas ou volumes"],
                [-14, '23:01', 'inbound', "6, 7 e 8 de novembro.\nQueremos chegar por volta das 7h.\nO retorno deve ser entre 18h e 18h30.\nSem malas."],
                [-14, '23:01', 'ai', 'Perfeito! Vou recapitular para garantir que está tudo certo:'],
                [-14, '23:01', 'ai', "📋 Resumo da sua necessidade:\n- Serviço: transporte privativo para o GP de Fórmula 1\n- Datas: 6, 7 e 8 de novembro\n- Ida: chegada por volta das 7h\n- Retorno: entre 18h e 18h30\n- Trajeto: hotel na Av. Paulista ↔ Autódromo de Interlagos\n- Passageiros: 2, sem bagagem\n\nEstá correto?"],
                [-14, '23:01', 'inbound', 'Correto'],
                [-14, '23:02', 'ai', 'Ótimo! Vou te direcionar para o nosso time humano, que vai preparar o orçamento detalhado. Pode haver um pequeno tempo de espera devido à alta demanda. 😊'],
                [-14, '23:02', 'handoff', "RESUMO DO ATENDIMENTO\n👤 Cliente: Mariana Teixeira\n💬 Contexto: orçamento de transfer privativo para o GP de Fórmula 1, de 6 a 8 de novembro.\n📊 Ida às 7h, retorno entre 18h e 18h30, 2 passageiros, sem bagagem.\n🎯 Motivo da transferência: orçamento e condições de pagamento\n⚡ Urgência: média"],
                [-13, '08:10', 'accept', 'aliah'],
                [-13, '08:10', 'agent', 'aliah', 'Olá, Mariana! Tudo bem? Me chamo Aliah e vou dar continuidade ao seu atendimento.'],
                [-13, '08:10', 'agent', 'aliah', 'Vi aqui que você tem interesse em um orçamento para o GP.'],
                [-13, '08:11', 'agent', 'aliah', "Como funciona:\n\nNosso serviço é 100% privativo: o veículo fica reservado só para vocês, com motorista dedicado.\n\nTrabalhamos com sedans, sedans de luxo e SUVs, sempre modernos e bem cuidados."],
                [-13, '08:18', 'agent', 'aliah', "ORÇAMENTO\n\nHotel (Av. Paulista) ↔ Autódromo de Interlagos\nDatas: 6, 7 e 8/11 — 7h às 18h30\nVeículo: sedan executivo, até 4 lugares\n\nR$ 520,00 por dia (ida e volta)\nTOTAL DOS TRÊS DIAS: R$ 1.560,00\n\nPagamento via PIX ou cartão de crédito."],
                [-13, '08:18', 'agent', 'aliah', 'Comprando agora você garante o valor do primeiro lote. 😉'],
                [-13, '08:19', 'agent', 'aliah', 'Após o pagamento, enviamos o contrato digital para assinatura e o setor de logística assume a organização.'],
                [-13, '09:02', 'inbound', 'Obrigada! Vou conversar com meu namorado e retorno.'],
                [-13, '09:03', 'agent', 'aliah', 'Combinado, Mariana! Fico à disposição.'],
                [-7, '15:53', 'inbound', 'Boa tarde! O orçamento ainda está válido? Quais as condições no cartão?'],
                [-7, '15:55', 'inbound', 'E consigo definir o horário de saída mais perto do dia?'],
                [-7, '16:40', 'transfer', 'ingrid'],
                [-7, '16:44', 'agent', 'ingrid', 'Olá, Mariana! Boa tarde, aqui é a Ingrid.'],
                [-7, '16:44', 'agent', 'ingrid', 'Desculpe a demora, hoje a procura está bem alta.'],
                [-7, '16:50', 'inbound', 'Sem problemas'],
                [-7, '16:53', 'agent', 'ingrid', 'Sim, o orçamento continua válido.'],
                [-7, '16:53', 'agent', 'ingrid', 'No cartão de crédito é possível parcelar em até 5x sem juros.'],
                [-7, '16:54', 'agent', 'ingrid', 'E sim, o horário pode ser definido mais perto da data, no grupo de logística.'],
                [-7, '16:55', 'agent', 'ingrid', '⏳ Pedimos apenas um prazo mínimo de 2h para alterações de horário, para o motorista se planejar.'],
                [-7, '17:01', 'inbound', 'Perfeito, muito obrigada! Vou decidir e retorno.'],
                [-7, '17:04', 'agent', 'ingrid', 'Só fique atenta: o lote deve mudar em breve e a disponibilidade para o evento está baixa.'],
                [-7, '17:08', 'inbound', 'Ok!'],
                [-7, '17:12', 'agent', 'ingrid', '💙'],
                [-2, '11:17', 'inbound', 'Oi, bom dia!'],
                [-2, '11:17', 'inbound', 'Quero fechar o transfer do orçamento da semana passada.'],
                [-2, '12:11', 'agent', 'ingrid', 'Bom dia, Mariana! Que ótimo!'],
                [-2, '12:11', 'agent', 'ingrid', 'Qual será a forma de pagamento?'],
                [-2, '12:38', 'inbound', 'Cartão em 3x é sem juros?'],
                [-2, '12:45', 'agent', 'ingrid', 'Isso, até 5x sem juros no cartão.'],
                [-2, '12:45', 'agent', 'ingrid', 'Me passa seu e-mail para eu gerar o link de pagamento?'],
                [-2, '12:47', 'inbound', 'mariana.teixeira@exemplo.com'],
                [-2, '12:57', 'agent', 'ingrid', "Aqui está o link de pagamento: https://pagamento.exemplo.com/seu-transfer/f1-demo\n\nDepois do pagamento, nos envie o comprovante para seguirmos com o contrato."],
                [-2, '13:16', 'inbound', 'Pagamento feito! Segue o comprovante.'],
                [-2, '13:22', 'agent', 'ingrid', 'Muito obrigada pela confiança! Faremos o possível para que tenham uma experiência incrível. 😁'],
                [-2, '13:22', 'agent', 'ingrid', 'Para a nota fiscal, preciso do nome completo, documento, e-mail e endereço do contratante.'],
                [-2, '13:29', 'inbound', 'Enviei os dados por e-mail, tudo bem?'],
                [-2, '13:34', 'agent', 'ingrid', 'Tudo certo, recebi! Agora vou te transferir para o setor responsável pelo contrato e pela logística.'],
                [-2, '13:35', 'agent', 'ingrid', 'Pedimos um prazo de até 48h para o retorno do setor, combinado?'],
                [-2, '13:35', 'inbound', 'Ok!'],
                [-2, '13:38', 'agent', 'ingrid', 'Obrigada, Mariana! Um ótimo evento em Interlagos! 💙'],
                [-1, '00:47', 'transfer', 'felipe'],
                [-1, '00:47', 'move', 'LOGISTICA'],
                [-1, '10:46', 'agent', 'felipe', 'Bom dia, Mariana! Seja bem-vinda à família Seu Transfer 😃'],
                [-1, '10:48', 'agent', 'felipe', 'Enviei o contrato digital por e-mail. Em seguida vamos criar o grupo de logística, onde combinaremos os detalhes.'],
                [-1, '11:14', 'agent', 'felipe', 'https://chat.whatsapp.com/EXEMPLO-GRUPO-F1'],
                [-1, '11:50', 'inbound', 'Maravilha, obrigada!'],
                [-1, '11:56', 'inbound', 'Os horários eu defino no grupo ou por aqui?'],
                [-1, '16:16', 'agent', 'felipe', 'Oi, Mariana! Os detalhes de horário vamos tratar no grupo, combinado?'],
                [-1, '16:21', 'inbound', 'Ok, obrigada!'],
            ],
        ];
    }
}
```

In `database/seeders/DatabaseSeeder.php`, at the end of `run()` add:

```php
        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
```

- [ ] **Step 4: Rodar e ver passar**

Run: `vendor/bin/sail test --compact tests/Feature/Seeders`
Expected: PASS.

- [ ] **Step 5: Suíte, Pint, PHPStan e commit**

```bash
vendor/bin/sail test --compact && vendor/bin/pint --dirty --format agent && vendor/bin/phpstan analyse --no-progress
git add -A
git commit -m "feat: local demo users and transfer conversations

Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>"
```

---

### Task 12: Verificação final no ambiente local

**Files:** nenhum novo.

- [ ] **Step 1: Portões de qualidade**

```bash
vendor/bin/sail test --compact
vendor/bin/phpstan analyse --no-progress
vendor/bin/pint --dirty --format agent
npm run build
```
Expected: suíte verde, 0 erros, Pint limpo, build ok.

- [ ] **Step 2: Recriar o banco local com os dados de exemplo**

Isto apaga os dados de desenvolvimento. O usuário aprovou recriar o banco local no spec ("Após `migrate:fresh --seed` local").

```bash
vendor/bin/sail artisan migrate:fresh --seed --no-interaction
vendor/bin/sail artisan tinker --execute 'App\Models\User::query()->firstOrCreate(["email" => "claudio@penseon.com.br"], ["name" => "Claudio", "password" => "password"]);'
```
Expected: migrações e seeders sem erro; o usuário local claudio@penseon.com.br existe de novo.

- [ ] **Step 3: Conferir os dados**

Run: `vendor/bin/sail artisan tinker --execute 'echo App\Models\Conversation::query()->count()." conversas, ".App\Models\Message::query()->count()." mensagens";'`
Expected: `6 conversas, ` seguido de mais de 100 mensagens.

- [ ] **Step 4: Verificação manual (usuário, no navegador)**

Listar para o usuário em `/admin/chat` e `/admin/atendimento`:
- Clicar num card do Kanban abre o Chat com a conversa; arrastar o card continua movendo-o.
- Abas mostram as conversas certas para cada usuário de exemplo.
- Conversa de F1: rolar para cima carrega mensagens anteriores sem pular a posição.
- Enviar com Enter, quebrar linha com Shift+Enter.
- Aceitar, Transferir, Retornar, Fechar, Reabrir e Iniciar atendimento.
