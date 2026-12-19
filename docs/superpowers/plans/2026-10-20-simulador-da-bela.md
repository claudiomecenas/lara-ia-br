# Simulador da Bela — Plano de implementação

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** O time conversa com a Bela de dentro do Lara Atende, como lead novo ou como um cliente real escolhido por nome, pelo mesmo workflow do n8n; cada simulação fica guardada com a avaliação de quem testou.

**Architecture:** A simulação é uma `Conversation` de verdade (etapa da Bela, mensagens na tabela `messages`) marcada `is_simulation` e escondida de todo o resto por um escopo global; o contexto da Bela vem do telefone real guardado em `simulations.phone`. O Lara Atende grava a mensagem do testador e aciona um webhook novo do workflow, que entra no mesmo ponto das mensagens da Meta e só pula o envio pelo WhatsApp. Duas telas: o simulador (página Filament com componentes Livewire) e o Resource "Simulações".

**Tech Stack:** Laravel 13, Filament 5, Livewire 4, Pest 4, Larastan 7, Reverb; n8n (API pública) e LaraTransfer-V2 (Laravel, Pest 3).

**Spec:** `docs/superpowers/specs/2026-10-20-simulador-da-bela-design.md`

## Global Constraints

- Regras absolutas do `CLAUDE.md` (repassar a todo subagente): nada destrutivo no banco (`migrate:fresh/refresh/reset/rollback`, `db:wipe`, `db:seed`, DELETE/UPDATE/TRUNCATE à mão, `docker compose down -v`); nunca produção; commit só em `feature/simulador-da-bela` (a partir da `dev`); nunca `merge`/`push` sem o dono; nunca git destrutivo. Banco só pelo Sail: `vendor/bin/sail test --compact`, `vendor/bin/sail artisan make:*`; Pint/PHPStan no host.
- Portões antes de todo commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress` (nível 7, zero erros, sem baseline), `vendor/bin/pint --dirty --format agent`. View Blade ou classe Tailwind nova → `npm run build`.
- Regra de negócio só em `app/Actions/Atendimento/`, `handle()`, `LocksConversation` + `DB::transaction`, `ConversationActionNotAllowed`. Nenhum model em propriedade pública Livewire. Autorização por policy e nível, nunca por nome de papel. Código em inglês; rótulos, mensagens e docs em português. Dados de exemplo inventados. Segredos só no `.env` (`N8N_API_URL`, `N8N_API_KEY`, `N8N_WORKFLOW_ID` já estão no `.env` local; nunca no repositório, nunca ecoados).
- n8n: **só o workflow `Lara-Atende-Bela`** (id em `N8N_WORKFLOW_ID`). Nunca listar, ler, editar ou ativar outro workflow.
- Models estritos (`nunomaduro/essentials`): ao criar registros lidos na mesma requisição, passar todas as colunas.
- Faixa de telefone sintético: `+55119` + 8 dígitos a partir de `00000001` (`+5511900000001`, `+5511900000002`, …), sempre `PhoneNormalizer`-válido.
- Valores fixos da spec: sem atividade por **2 horas** → `abandoned`; "digitando" por **60 s**; mensagem do testador até **4000** caracteres; busca por nome com **2+** caracteres e até **20** resultados; `handoff`/`close` de simulação **sem** `ConversationHandedOff`, `MessageReceived` e `ConversationClosedByAi`.
- LaraTransfer-V2: branch `feature/clients-search` a partir da `dev`; testes com `docker run --rm -e WWWUSER=$(id -u) -e WWWGROUP=$(id -g) -v /home/mecenas/Projects/LaraTransfer-V2:/var/www/html -w /var/www/html sail-8.4/app php vendor/bin/pest` (host tem PHP 8.3; `phpunit.xml` usa SQLite em memória); não tocar em `.serena/project.yml` nem em `@..comandos-importantes/`.

## Review Focus

1. **`Conversation` escondida por escopo global quebra quem busca por id** (route binding da API, `LocksConversation`, Livewire com `findOrFail`): uma simulação deve ser achada por `Conversation::withSimulations()`; testes nas Tasks 1 e 2.
2. **Um escopo global em `Contact` apagaria `$conversation->contact`** nas Actions (`HandOffFromAi` lê `contact->name`): `Contact` **não** tem escopo global, só `Contact::real()` onde há listagem; teste na Task 1.
3. **Dois testadores começando ao mesmo tempo** não podem receber o mesmo telefone sintético; teste de colisão na Task 5.
4. **Cliente real com conversa simulada ontem e conversa real hoje**: `previous` e `returning` da conversa real não contam a simulação; teste na Task 3.
5. **Webhook do n8n fora do ar**: a mensagem do testador fica gravada, um `event` explica e a tela mostra o erro sem travar; teste na Task 5.

---

### Task 1: Esquema, model `Simulation` e escopo global

**Files:**
- Create: `database/migrations/2026_10_20_100000_add_is_simulation_to_conversations_and_contacts.php`
- Create: `database/migrations/2026_10_20_100100_create_simulations_table.php`
- Create: `app/Models/Simulation.php`, `app/Models/Scopes/NotSimulated.php`, `app/Enums/SimulationMode.php`, `app/Enums/SimulationOutcome.php`, `app/Enums/SimulationVerdict.php`, `database/factories/SimulationFactory.php`
- Modify: `app/Models/Conversation.php` (PHPDoc `@property bool $is_simulation`, `#[Fillable]`, cast, `$attributes`, `#[ScopedBy(NotSimulated::class)]`, `withSimulations()`, relação `simulation()`), `app/Models/Contact.php` (`is_simulation`, scope `real()`), `app/Actions/Atendimento/Concerns/LocksConversation.php` (`Conversation::withSimulations()->lockForUpdate()->findOrFail(...)`), `database/factories/ConversationFactory.php` (state `simulation()`), `database/factories/ContactFactory.php` (state `simulation()` com telefone da faixa), `app/Filament/Resources/Contacts/Tables/ContactsTable.php` (`->modifyQueryUsing(fn ($q) => $q->real())`)
- Test: `tests/Feature/Models/SimulationScopeTest.php`

**Interfaces:**
- Produces: `Conversation::withSimulations(): Builder` (query sem o escopo `NotSimulated`); `Conversation::simulation(): HasOne<Simulation>`; `Contact::real()` scope; `Simulation` com `#[Fillable(['conversation_id','user_id','mode','phone','client_name','outcome','closing_reason','ai_messages','verdict','comment','finished_at'])]`, casts `mode => SimulationMode`, `outcome => SimulationOutcome`, `verdict => SimulationVerdict`, `finished_at => immutable_datetime`, relações `conversation()` (BelongsTo, **`withoutGlobalScope(NotSimulated::class)`** no builder da relação) e `user()`; métodos `isOpen(): bool` (`outcome === null`), `isEvaluated(): bool`; enums string-backed: `SimulationMode { New='new', Client='client' }`, `SimulationOutcome { Handoff='handoff', Closed='closed', Abandoned='abandoned' }` com `label()` ("Transferida", "Fechada", "Abandonada"), `SimulationVerdict { Ok='ok', Wrong='wrong' }` com `label()` ("Comportou-se bem", "Errou"). Factories: `Simulation::factory()` cria contato e conversa simulados; `Conversation::factory()->simulation()`; `Contact::factory()->simulation()`.

Colunas de `simulations`: as da spec ("Modelo de dados"), `conversation_id` unique, índices em `user_id`, `outcome`, `created_at`.

- [ ] **Step 1: Escrever os testes que falham**

```php
it('hides simulated conversations from every query and relation', function () {
    $stage = Stage::factory()->create();
    $real = Conversation::factory()->for($stage)->create();
    $simulated = Conversation::factory()->for($stage)->simulation()->create();

    expect(Conversation::query()->pluck('id')->all())->toBe([$real->id])
        ->and(Conversation::withSimulations()->pluck('id')->all())->toBe([$real->id, $simulated->id])
        ->and($stage->conversations()->pluck('id')->all())->toBe([$real->id])
        ->and(Conversation::query()->find($simulated->id))->toBeNull()
        ->and(Conversation::withSimulations()->find($simulated->id)?->id)->toBe($simulated->id);
});
it('keeps the contact reachable from a simulated conversation', ...); // $simulated->contact não é null; Contact::query() ainda devolve o sintético; Contact::real() não devolve
it('hides simulated contacts from the contacts table', ...);           // livewire(ListContacts::class)->assertCanNotSeeTableRecords([$synthetic])
it('locks a simulated conversation inside an action', ...);            // app(RecordAiMessage::class)->handle($simulated, 'oi', 'Bela') grava a mensagem (prova que LocksConversation acha a simulada)
it('builds a simulation from the factory', ...);                       // Simulation::factory()->create(): conversation is_simulation, contact is_simulation, mode New, outcome null, isOpen()
```

- [ ] **Step 2: Rodar e ver falhar** — `vendor/bin/sail test --compact tests/Feature/Models/SimulationScopeTest.php` → FAIL (coluna/model inexistentes).
- [ ] **Step 3: Migrations, model, escopo, enums, factories, trait, tabela de contatos.** `NotSimulated` implementa `Scope` com `where('is_simulation', false)`. `withSimulations()` = `static::query()->withoutGlobalScope(NotSimulated::class)`. Rodar `vendor/bin/sail artisan migrate`.
- [ ] **Step 4: Rodar e ver passar** — o arquivo e depois a suíte inteira (o escopo pode derrubar testes que criam conversas sem `is_simulation`: o `$attributes` default `false` resolve).
- [ ] **Step 5: Portões e commit** — `git commit -m "feat: simulation schema, model and global scope"`.

---

### Task 2: Simulações invisíveis no painel, visíveis na API

**Files:**
- Modify: `app/Http/Controllers/Api/Integrations/ConversationController.php` (métodos recebem `int $conversation` e resolvem por `Conversation::withSimulations()->findOrFail($conversation)` num helper privado `find()`), `routes/api.php` (nada muda nos paths), `app/Http/Resources/Integrations/ConversationStateResource.php` (`summary()` ganha `'is_simulation' => $conversation->is_simulation`), `docs/api-n8n.md` (campo novo no bloco `conversation`)
- Test: `tests/Feature/Api/Integrations/SimulationVisibilityTest.php`, acrescentar casos em `tests/Feature/Livewire/Chat/ConversationListTest.php`, `tests/Feature/Filament/ConversationResourceTest.php`, `tests/Feature/Livewire/AiClosuresBellTest.php`, `tests/Feature/Console/CloseSilentAiConversationsTest.php`

**Interfaces:**
- Consumes: `Conversation::withSimulations()` (Task 1).
- Produces: API `GET/POST /api/integrations/conversations/{id}...` aceitam conversas simuladas; `conversation.is_simulation` no JSON.

- [ ] **Step 1: Testes que falham**

```php
it('serves a simulated conversation to the integration api', function () {
    $simulation = Simulation::factory()->create();
    $this->withHeaders(integrationHeaders())->getJson("/api/integrations/conversations/{$simulation->conversation_id}")
        ->assertOk()->assertJsonPath('conversation.is_simulation', true);
    $this->withHeaders(integrationHeaders())->postJson("/api/integrations/conversations/{$simulation->conversation_id}/ai-messages", ['body' => 'Oi!'])->assertCreated();
});
it('reports is_simulation false for a real conversation', ...);
// Em cada arquivo existente, um caso: a simulada não aparece no Chat (aba Todas e Fechados), no Resource Conversas, no sino (AiClosureCounter com closedByAi()->simulation()), e bela:close-silent não a fecha.
// No Kanban: livewire(Atendimento::class) não lista a simulada (tests/Feature/Filament/AtendimentoPageTest.php ou o arquivo existente da página).
```

- [ ] **Step 2: Rodar e ver falhar** (API responde 404 para a simulada).
- [ ] **Step 3: Implementar.**
- [ ] **Step 4: Rodar e ver passar.**
- [ ] **Step 5: Portões e commit** — `git commit -m "feat: simulated conversations hidden from the panel, served to the n8n api"`.

---

### Task 3: Contexto da Bela pelo telefone real

**Files:**
- Modify: `app/Support/ContactContext.php` (`capture(Conversation $conversation, ?string $phone = null): array`; `$phone ?? $conversation->contact->phone`; `previous_conversations` conta pelo contato real quando é simulação: `Conversation::previousOf()` se não for simulação, senão `self::realPreviousOf($conversation)`), `app/Models/Conversation.php` (`public static function realPreviousOf(Conversation $simulated): Builder` → conversas **fechadas** do `Contact::findByPhone($simulated->simulation->phone)`, newest first, vazio quando não há telefone ou contato), `app/Http/Resources/Integrations/ConversationStateResource.php` (`previous`/`has_more_previous`/`returning` usam `realPreviousOf` quando `is_simulation`), `app/Http/Controllers/Api/Integrations/ConversationController.php` (`show` reconsulta com `$conversation->simulation?->phone`)
- Test: `tests/Feature/Support/ContactContextTest.php` (casos novos), `tests/Feature/Api/Integrations/SimulationVisibilityTest.php` (casos novos)

**Interfaces:**
- Produces: `ContactContext::capture(Conversation, ?string $phone = null)`; `Conversation::realPreviousOf(Conversation): Builder`.

- [ ] **Step 1: Testes que falham**

```php
it('captures the context of an explicit phone for a simulation', function () {
    $fake = app(FakeLaraTransferClient::class)->withClient('+5511999990000', new ClientLookup('Mariana Exemplo', '2024-05-16', 4, []));
    app()->instance(LaraTransferClient::class, $fake);
    $simulation = Simulation::factory()->create(['mode' => SimulationMode::Client, 'phone' => '+5511999990000']);
    $context = app(ContactContext::class)->capture($simulation->conversation, '+5511999990000');
    expect($context['kind'])->toBe('client')->and($context['client']['name'])->toBe('Mariana Exemplo');
});
it('serves the real contact previous conversations to a simulation', ...); // contato real com 1 conversa fechada → GET da simulada: previous tem 1 item, returning true; a simulada não aparece no previous da conversa real seguinte desse contato
it('keeps a real conversation unaware of yesterday simulations', ...);     // Review Focus 4
it('re-captures with the real phone when the lookup was unavailable', ...);// GET show com contact_context lookup unavailable chama o fake com '+5511999990000', não com o sintético
```

- [ ] **Step 2: Ver falhar.** — [ ] **Step 3: Implementar.** — [ ] **Step 4: Ver passar.**
- [ ] **Step 5: Portões e commit** — `git commit -m "feat: contact context and previous conversations by the simulated real phone"`.

---

### Task 4: Serviço do n8n

**Files:**
- Create: `app/Services/N8n/N8nClient.php` (interface), `app/Services/N8n/HttpN8nClient.php`, `app/Services/N8n/UnconfiguredN8nClient.php`, `app/Services/N8n/N8nUnavailable.php` (RuntimeException), `tests/Support/FakeN8nClient.php`
- Modify: `config/services.php` (`n8n.simulation_webhook_url` = `env('N8N_SIMULATION_WEBHOOK_URL')`, `n8n.simulation_timeout` = `(int) env('N8N_SIMULATION_TIMEOUT', 5)`), `.env.example`, `app/Providers/AppServiceProvider.php` (binding por `simulation_webhook_url`, como o do LaraTransfer)
- Test: `tests/Feature/Services/N8nClientTest.php`

**Interfaces:**
- Produces: `interface N8nClient { public function isConfigured(): bool; /** @throws N8nUnavailable */ public function triggerSimulation(int $conversationId, int $messageId): void; }`. `HttpN8nClient::__construct(string $webhookUrl, string $secret, int $timeout)` faz `POST $webhookUrl` com JSON `{conversation_id, message_id}`, cabeçalhos `X-Integration-Secret: $secret` e `Accept: application/json`; qualquer status fora de 2xx ou exceção de conexão → `N8nUnavailable`. `FakeN8nClient` guarda `calls(): array<int, array{conversation_id:int, message_id:int}>` e tem `failing(): self`.

- [ ] **Step 1: Testes que falham** (Http::fake: payload, cabeçalho com o `services.n8n.secret` configurado, 500 → exceção, timeout → exceção; binding devolve `Unconfigured` sem URL e `Http` com URL; `Unconfigured::triggerSimulation` lança `N8nUnavailable('Webhook do n8n não configurado')`).
- [ ] **Step 2: Ver falhar.** — [ ] **Step 3: Implementar.** — [ ] **Step 4: Ver passar.**
- [ ] **Step 5: Portões e commit** — `git commit -m "feat: n8n simulation webhook client"`.

---

### Task 5: Actions `StartSimulation` e `SendSimulatedLeadMessage`

**Files:**
- Create: `app/Actions/Atendimento/StartSimulation.php`, `app/Actions/Atendimento/SendSimulatedLeadMessage.php`, `app/Support/SimulationPhones.php`
- Modify: `app/Actions/Atendimento/RecordInboundMessage.php` (não envia `MessageReceived` quando `$locked->is_simulation`; já não envia quando está com a IA, mas a simulação transferida continua sem aviso)
- Test: `tests/Feature/Actions/StartSimulationTest.php`, `tests/Feature/Actions/SendSimulatedLeadMessageTest.php`

**Interfaces:**
- Consumes: `N8nClient` (Task 4), `ContactContext::capture($conversation, $phone)` (Task 3), `OpenConversation::handle(Contact, Stage)`, `RecordInboundMessage::handle(Conversation, string)`, `RecordConversationEvent::handle(Conversation, string)`, `Stage::aiStage()` (o método estático existente que devolve a etapa `handled_by_ai`; conferir o nome em `app/Models/Stage.php:106`).
- Produces: `StartSimulation::handle(User $user, SimulationMode $mode, ?string $phone = null, ?string $clientName = null): Simulation` — `phone` canônico obrigatório em `Client` (senão `ConversationActionNotAllowed('Informe o telefone do cliente')`), ignorado em `New`; sem etapa da Bela ativa → `ConversationActionNotAllowed('Nenhuma etapa da Bela ativa')`; cria `Contact` sintético (`name` = `$clientName ?? 'Simulação'`, `phone` = `SimulationPhones::next()`, `is_simulation` true), a conversa pela `OpenConversation` + `forceFill(['is_simulation' => true])`, a `Simulation`, e captura o contexto **fora** da transação com o telefone real (ou o sintético em `New`, que resulta em `kind: new`). `SimulationPhones::next(): string` = maior telefone sintético existente + 1, dentro de `DB::transaction` com `lockForUpdate` na consulta (`Contact::query()->where('is_simulation', true)->lockForUpdate()->max('phone')`). `SendSimulatedLeadMessage::handle(Simulation $simulation, string $body): Message` — `trim`, vazio ou > 4000 → `ConversationActionNotAllowed`; simulação terminada → `ConversationActionNotAllowed('A simulação já terminou')`; grava `inbound` via `RecordInboundMessage`; chama `N8nClient::triggerSimulation`; em `N8nUnavailable` grava `event` "Não foi possível acionar a Bela: <mensagem>" via `RecordConversationEvent` e relança como `ConversationActionNotAllowed('Não foi possível acionar a Bela')`.

- [ ] **Step 1: Testes que falham**

```php
it('starts a new-lead simulation with a synthetic contact in the ai stage', function () {
    $user = loginAsAttendant(); $ai = Stage::factory()->create(['handled_by_ai' => true]);
    $simulation = app(StartSimulation::class)->handle($user, SimulationMode::New);
    expect($simulation->conversation->is_simulation)->toBeTrue()
        ->and($simulation->conversation->stage_id)->toBe($ai->id)
        ->and($simulation->conversation->contact->phone)->toBe('+5511900000001')
        ->and($simulation->conversation->contact->is_simulation)->toBeTrue()
        ->and($simulation->conversation->contact_context['kind'])->toBe('new')
        ->and($simulation->mode)->toBe(SimulationMode::New)->and($simulation->user_id)->toBe($user->id);
});
it('starts a client simulation with the real phone context', ...);     // fake LaraTransfer com cliente → kind client, simulations.phone = real, contact.phone sintético, client_name
it('allocates distinct synthetic phones', ...);                         // duas simulações → ...0001 e ...0002 (Review Focus 3)
it('refuses a client simulation without a phone', ...);
it('refuses without an active ai stage', ...);
it('records the lead message and triggers n8n', ...);                   // FakeN8nClient calls()[0] == [conversation_id, message_id]; sem MessageReceived (Event::fake + assertNotDispatched)
it('accepts two messages in a row', ...);
it('refuses after the simulation finished', ...);
it('records an event and fails when n8n is down', ...);                 // Review Focus 5: inbound gravado, event gravado, exceção
it('refuses an empty or too long message', ...);
```

- [ ] **Step 2: Ver falhar.** — [ ] **Step 3: Implementar.** — [ ] **Step 4: Ver passar.**
- [ ] **Step 5: Portões e commit** — `git commit -m "feat: start a simulation and send the lead message to n8n"`.

---

### Task 6: `FinishSimulation`, `EvaluateSimulation` e os desfechos vindos da Bela

**Files:**
- Create: `app/Actions/Atendimento/FinishSimulation.php`, `app/Actions/Atendimento/EvaluateSimulation.php`
- Modify: `app/Actions/Atendimento/HandOffFromAi.php`, `app/Actions/Atendimento/CloseConversationByAi.php` (sem `Realtime::send` quando `$locked->is_simulation`; depois do commit, se `is_simulation`, chamam `FinishSimulation` com `Handoff` / `Closed` + nome do motivo)
- Test: `tests/Feature/Actions/FinishSimulationTest.php`, `tests/Feature/Actions/EvaluateSimulationTest.php`, casos novos em `tests/Feature/Api/Integrations/CloseByAiTest.php` e `tests/Feature/Api/Integrations/HandoffTest.php` (ou o arquivo existente de handoff)

**Interfaces:**
- Produces: `FinishSimulation::handle(Simulation $simulation, SimulationOutcome $outcome, ?string $closingReason = null, ?User $by = null): Simulation` — já terminada → `ConversationActionNotAllowed('A simulação já terminou')`; grava `outcome`, `closing_reason`, `ai_messages = conversation->aiMessagesCount()`, `finished_at = now()`; em `Abandoned` com a conversa aberta, fecha a conversa (`forceFill` `closed_at`, `closing_reason_id` do motivo "Outro" via `AiClosingReasons::resolve('other')`, `summary` = "Simulação encerrada por {nome}" ou "Simulação abandonada" quando `$by` é null, `closed_by_user_id = $by?->id`) e grava `event` "Simulação encerrada". `EvaluateSimulation::handle(Simulation $simulation, User $user, SimulationVerdict $verdict, ?string $comment): Simulation` — aberta → `ConversationActionNotAllowed('Encerre a simulação antes de avaliar')`; já avaliada → `('A simulação já foi avaliada')`; `$user->id !== $simulation->user_id` → `('Só quem testou pode avaliar')`; `comment` até 1000 caracteres.

- [ ] **Step 1: Testes que falham**

```php
it('finishes a simulation as abandoned and closes the conversation', ...);   // outcome, ai_messages, finished_at, conversa fechada com "Outro", summary "Simulação encerrada por Ana"
it('finishes with handoff when the ai hands off a simulation', function () {
    Event::fake([ConversationHandedOff::class]);
    $simulation = Simulation::factory()->create(); Stage::factory()->create(['handled_by_ai' => false, 'position' => 2]);
    app(HandOffFromAi::class)->handle($simulation->conversation, 'Lead: Ana (novo)', 'Bela');
    expect($simulation->refresh()->outcome)->toBe(SimulationOutcome::Handoff);
    Event::assertNotDispatched(ConversationHandedOff::class);
});
it('finishes with closed and the reason when the ai closes a simulation', ...); // closing_reason 'Preço', sem ConversationClosedByAi; conversa fechada por IA mas AiClosureCounter::count() == 0
it('refuses to finish twice', ...);
it('evaluates once by the tester', ...);                                        // verdict, comment
it('refuses evaluation while open, twice, or by someone else', ...);
it('keeps alerting the team for real conversations', ...);                      // regressão: handoff real ainda dispara ConversationHandedOff
```

- [ ] **Step 2: Ver falhar.** — [ ] **Step 3: Implementar.** — [ ] **Step 4: Ver passar.**
- [ ] **Step 5: Portões e commit** — `git commit -m "feat: finish and evaluate simulations; ai handoff and close without team alerts"`.

---

### Task 7: `bela:abandon-simulations`

**Files:**
- Create: `app/Console/Commands/AbandonStaleSimulations.php`
- Modify: `routes/console.php` (`Schedule::command('bela:abandon-simulations')->hourly()`), `README.md` (linha do scheduler)
- Test: `tests/Feature/Console/AbandonStaleSimulationsTest.php`

**Interfaces:**
- Consumes: `FinishSimulation` (Task 6).
- Produces: comando `bela:abandon-simulations` — simulações com `outcome` null cuja conversa não tem mensagem (`messages.created_at`) nem `created_at` há mais de 2 horas → `FinishSimulation` com `Abandoned`; imprime "N simulação(ões) abandonada(s)".

- [ ] **Step 1: Testes que falham** (uma com mensagem há 3 h → abandonada e conversa fechada; uma com mensagem há 1 h → intacta; uma já terminada → intacta; sem atividade mas criada há 1 h → intacta; agendamento horário presente).
- [ ] **Step 2–4.** — [ ] **Step 5: Portões e commit** — `git commit -m "feat: abandon stale simulations hourly"`.

---

### Task 8: LaraTransfer-V2: `q` em `GET /api/clients`

**Files (em `../LaraTransfer-V2`, branch `feature/clients-search` a partir da `dev`):**
- Modify: `app/Http/Controllers/Api/ClientController.php` (`index`: valida `q` nullable string; com `q` de 2+ caracteres devolve `['data' => [...]]` com até 20 clientes cujo `name` ou `phone_number` contém `q` (`LIKE %q%`, case-insensitive pelo `LOWER`), ordenados por `name`, sem `current_page`/`last_page`; `q` de 1 caractere → tratado como ausente), `README.md` (seção da API: o parâmetro)
- Test: `tests/Feature/Api/ClientSearchTest.php`

**Interfaces:**
- Produces: `GET /api/clients?q=mar` → `200 {"data": [ClientController::toSyncArray()…]}` (campos `id`, `name`, `phone_number`, `email`, `client_type`, `status`, `updated_at`).

- [ ] **Step 1: Testes que falham** (busca por parte do nome ignorando maiúsculas; por dígitos do telefone; `q=m` → lista paginada normal; limite 20; sem token → 401).
- [ ] **Step 2: Ver falhar** (`docker run … php vendor/bin/pest tests/Feature/Api/ClientSearchTest.php`).
- [ ] **Step 3–4: Implementar e ver passar**, depois a suíte inteira e `php vendor/bin/pint --test` nos arquivos tocados.
- [ ] **Step 5: Commit** — `git -C ../LaraTransfer-V2 add app/Http/Controllers/Api/ClientController.php tests/Feature/Api/ClientSearchTest.php README.md && git -C ../LaraTransfer-V2 commit -m "feat: search clients by name or phone"`. Parar aí: merge e push são do dono.

---

### Task 9: Busca por nome no Lara Atende

**Files:**
- Modify: `app/Services/LaraTransfer/LaraTransferClient.php` (`/** @return list<array{name: string, phone: string}> @throws LaraTransferUnavailable */ public function searchClients(string $query): array;`), `HttpLaraTransferClient.php` (`GET {url}/clients?q=`; telefones passam por `PhoneNormalizer::key`, os que não normalizam são descartados), `UnconfiguredLaraTransferClient.php` (`[]`), `tests/Support/FakeLaraTransferClient.php` (`withSearchResults(array $results): self`)
- Create: `app/Support/ContactSearch.php`
- Test: `tests/Feature/Services/LaraTransferClientTest.php` (casos novos), `tests/Feature/Support/ContactSearchTest.php`

**Interfaces:**
- Produces: `ContactSearch::__construct(LaraTransferClient $client)`; `ContactSearch::search(string $query): list<array{phone: string, name: string, source: 'client'|'contact', label: string}>` — `query` com menos de 2 caracteres → `[]`; junta os clientes do LaraTransfer (`source: client`) e `Contact::real()` com `name ILIKE %q%` ou `phone LIKE %dígitos%` (`source: contact`), sem duplicar telefone (cliente vence), até 20, `label` = "{name} · {PhoneNormalizer::format(phone)} · Cliente|Contato"; `LaraTransferUnavailable` → só contatos, e `unavailable(): bool` fica `true` para a tela avisar.

- [ ] **Step 1: Testes que falham** (`searchClients` Http::fake com `q`; não configurado → `[]`; `ContactSearch` junta, deduplica, rotula, respeita 20, cai para contatos quando o fake `failing()`; ignora contatos sintéticos).
- [ ] **Step 2–4.** — [ ] **Step 5: Portões e commit** — `git commit -m "feat: contact search by name across LaraTransfer and local contacts"`.

---

### Task 10: Policy e página "Simulador da Bela"

**Files:**
- Create: `app/Policies/SimulationPolicy.php`, `app/Filament/Pages/BelaSimulator.php` (slug `simulador`, grupo de navegação "Bela", ícone `Heroicon::OutlinedBeaker`, título "Simulador da Bela"), `resources/views/filament/pages/bela-simulator.blade.php`, `app/Livewire/Simulator/StartSimulationForm.php` + `resources/views/livewire/simulator/start-simulation-form.blade.php`, `app/Livewire/Simulator/SimulationThread.php` + `resources/views/livewire/simulator/simulation-thread.blade.php`
- Modify: `app/Providers/AppServiceProvider.php` (registrar a policy se o projeto registra à mão; conferir como as outras estão registradas), `resources/css/filament/admin/theme.css` se precisar de classe nova; `npm run build`
- Test: `tests/Feature/Livewire/Simulator/StartSimulationFormTest.php`, `tests/Feature/Livewire/Simulator/SimulationThreadTest.php`, `tests/Feature/Filament/BelaSimulatorPageTest.php`, `tests/Feature/Policies/SimulationPolicyTest.php`

**Interfaces:**
- Consumes: `StartSimulation`, `SendSimulatedLeadMessage`, `FinishSimulation`, `EvaluateSimulation`, `ContactSearch`, `N8nClient::isConfigured()`.
- Produces: `SimulationPolicy` (`viewAny`, `view`, `create` → `true`; `update(User, Simulation)` → `$user->id === $simulation->user_id`; sem `delete`). Página `BelaSimulator` com `#[Url(as: 'simulacao')] public ?int $simulationId`; ao montar, se null, procura a simulação aberta do usuário (`Simulation::query()->where('user_id', …)->whereNull('outcome')->latest()->first()`) e a abre. `StartSimulationForm`: propriedades `bool $isClient = false`, `?string $phone = null`, `?string $manualPhone = null`; `search(string $query): array` (opções do select via `ContactSearch`, chave = telefone); `start(): void` → despacha `simulation-started` com o id; sem webhook configurado, mostra "Configure N8N_SIMULATION_WEBHOOK_URL" e desabilita. `SimulationThread`: `public int $simulationId`; computed `simulation`, `messages` (ordem cronológica, sem `note`), `context` (`kind`, `ai_messages` via `AiMessageBudget::for`, etapa, última nota da Bela = `summary` da conversa ou última mensagem `note`), `isTyping()` (última mensagem é `inbound` há menos de 60 s), `timedOut()` (última é `inbound` há 60 s ou mais); ações `send(): void`, `finish(): void` (Abandoned), `evaluate(): void` (`verdict`, `comment`); escuta `#[On('echo-private:atendimento,.conversation.changed')]` filtrando `conversation_id` e `wire:poll.5s` só enquanto `isTyping()` (o Reverb pode não estar ligado em desenvolvimento); exceções `ConversationActionNotAllowed` viram `Notification::make()->danger()`.

- [ ] **Step 1: Testes que falham**

```php
it('opens the simulator for an attendant', ...);                              // loginAsAttendant(); get('/admin/simulador')->assertOk()
it('starts a new lead simulation from the form', ...);                        // livewire(StartSimulationForm::class)->call('start')->assertDispatched('simulation-started'); Simulation count 1
it('requires a phone for a client simulation', ...);                          // isClient true sem phone → erro de validação
it('offers search results from both sources', ...);                            // fake withSearchResults + Contact real → search('mar') tem 2 opções rotuladas
it('sends a message and shows typing until the ai replies', ...);            // call('send') → inbound gravado, FakeN8nClient chamado, isTyping true; RecordAiMessage grava → refresh → isTyping false, mensagem da Bela na tela
it('shows the timeout notice after 60 seconds', ...);                         // travel(61s)
it('locks the thread and asks for the verdict after the ai hands off', ...);
it('finishes and evaluates from the thread', ...);
it('reopens the open simulation of the user', ...);                           // página sem id abre a simulação aberta
it('allows only the tester to evaluate', ...);                                // policy
```

- [ ] **Step 2–4.** `npm run build`.
- [ ] **Step 5: Portões e commit** — `git commit -m "feat: Bela simulator page"`.

---

### Task 11: Resource "Simulações"

**Files:**
- Create: `app/Filament/Resources/Simulations/SimulationResource.php` (grupo "Bela", rótulo "Simulações", ícone `Heroicon::OutlinedClipboardDocumentCheck`, `canCreate` false, `canEdit` false), `Tables/SimulationsTable.php`, `Pages/ListSimulations.php`, `Pages/ViewSimulation.php`, `app/Filament/Resources/Simulations/Widgets/SimulationStats.php` (3 números: simulações no filtro de período, % `ok` entre as avaliadas, média de `ai_messages` das terminadas), `resources/views/filament/resources/simulations/transcript.blade.php` (lista as mensagens da conversa reaproveitando `@include('livewire.chat.message', ['message' => $message])`; conferir o que o partial espera e passar o que falta)
- Test: `tests/Feature/Filament/SimulationResourceTest.php`

**Interfaces:**
- Consumes: `Simulation`, `SimulationPolicy`.
- Produces: tabela com colunas data, testador, começo ("Lead novo" / "Cliente: {client_name}"), mensagens da Bela, desfecho (badge por `SimulationOutcome`), avaliação (badge por `SimulationVerdict`), comentário (limit 40); filtros `outcome`, `verdict`, `user_id`, período (`created_at`); página de visualização com os dados, a transcrição e a nota de resumo (o `summary` da conversa); widget de estatísticas no cabeçalho da listagem.

- [ ] **Step 1: Testes que falham** (Atendente vê todas, inclusive as de outros; filtros por desfecho e avaliação; view mostra a transcrição com a mensagem da Bela e o comentário; números do widget com 3 simulações inventadas: 3, 50 %, 2,5; sem botão criar/editar/excluir).
- [ ] **Step 2–4.** `npm run build`.
- [ ] **Step 5: Portões e commit** — `git commit -m "feat: simulations resource with transcript and stats"`.

---

### Task 12: Workflow do n8n: nós da simulação e comando de publicação

**Files:**
- Modify: `docs/bela/workflow.json` (nós novos e ligações), `docs/bela/workflow.md` (seção "Simulação", variável `LARA_ATENDE_SECRET` no n8n, `N8N_SIMULATION_WEBHOOK_URL` no Lara Atende, o comando de publicação), `docs/api-n8n.md` (já tem `is_simulation`; acrescentar o webhook de simulação na seção do workflow se houver)
- Create: `app/Console/Commands/PublishBelaWorkflow.php`, `tests/Feature/Console/PublishBelaWorkflowTest.php`, `tests/Feature/Docs/BelaWorkflowJsonTest.php`

**Interfaces:**
- Produces, no `workflow.json`: nó **"Webhook Simulação"** (`n8n-nodes-base.webhook` v2, `httpMethod: POST`, `path: bela-simulacao`, `responseMode: onReceived`, `webhookId: bela-simulacao-post`) → **"Simulação: checar segredo"** (`n8n-nodes-base.if` ou Code: `$json.headers['x-integration-secret'] === $env.LARA_ATENDE_SECRET`; falso → nó **"Simulação: recusada"** `stopAndError` "Segredo inválido") → **"Simulação: montar item"** (Code: `return [{ json: { conversation_id: Number($json.body.conversation_id), message_id: Number($json.body.message_id), wa_id: null, status: 'recorded' } }]`) → **"Um por vez"** (entrada 0, ao lado do "Filtro"). Entre "Tem resposta?" (saída 0) e "Enviar WhatsApp": nó **"É simulação?"** (`switch` por expressão `={{ $('Consultar conversa').first().json.conversation.is_simulation ? 1 : 0 }}`, saída 0 → "Enviar WhatsApp", saída 1 → "Gravar resposta"). Posições: webhook em `[0, 700]`, os três nós seguintes a cada 220 px em x; "É simulação?" em `[4660, 420]` deslocando "Enviar WhatsApp" para `[4880, 200]` e "Gravar resposta" para `[5100, 300]` se precisar. Sticky "Leia antes" ganha o parágrafo da simulação e a variável `LARA_ATENDE_SECRET`.
- Comando `bela:publish-workflow`: lê `env('N8N_API_URL')`, `env('N8N_API_KEY')`, `env('N8N_WORKFLOW_ID')`; `app()->environment('production')` → erro "Este comando não roda em produção" (FAILURE); faltando qualquer env → FAILURE com a mensagem; `GET {url}/workflows/{id}` com cabeçalho `X-N8N-API-KEY`; `name !== 'Lara-Atende-Bela'` → FAILURE "O workflow {id} chama-se '{name}', não 'Lara-Atende-Bela'; nada foi alterado"; para cada nó do JSON do repositório, se existe nó de mesmo `name` no n8n com `credentials`, copia esse `credentials`; `PUT {url}/workflows/{id}` com `{name, nodes, connections, settings}` do JSON (sem `active`, `tags`, `pinData`, `meta`); imprime "Workflow Lara-Atende-Bela publicado (N nós); ative-o no n8n depois de ligar as credenciais". Nunca imprime a chave.
- `BelaWorkflowJsonTest`: o JSON é válido; existem os nós novos com os nomes acima; a conexão "Simulação: montar item" → "Um por vez"; "Tem resposta?" saída 0 → "É simulação?"; o nó do prompt continua byte-idêntico ao bloco de `docs/bela/prompt.md`.

- [ ] **Step 1: Testes que falham** (JSON: nós e conexões; comando: produção, env faltando, nome errado sem PUT, PUT com credenciais preservadas de "Consultar conversa" (Http::fake com `credentials` no GET), saída sem a chave).
- [ ] **Step 2: Ver falhar.** — [ ] **Step 3: Editar o JSON (script Python ou PHP, nunca à mão) e escrever o comando.** — [ ] **Step 4: Ver passar.**
- [ ] **Step 5: Portões e commit** — `git commit -m "feat: n8n simulation entry in the Bela workflow and publish command"`. **Não executar o comando contra o n8n real: o controlador executa depois, com o `.env` local.**

---

### Task 13: Documentação e estado

**Files:**
- Modify: `README.md` (variáveis `N8N_SIMULATION_WEBHOOK_URL`, `N8N_SIMULATION_TIMEOUT`; comando `bela:abandon-simulations`; o comando de publicação local e as três envs do n8n só no `.env` local), `docs/dominio.md` (simulação: o que é, invisibilidade, histórico), `docs/ecossistema.md` ("Retomada": fase 7 implementada; o que falta: ativar o workflow, deploy do LaraTransfer com `q`), `CLAUDE.md` ("Estado atual": linha da `feature/simulador-da-bela`, contagem de testes, regra do n8n em "Regras absolutas" → subseção "n8n"), spec (nota "Estado": implementada, aguardando o merge), `docs/bela/prompt.md` (roteiro de teste manual: "pelo Simulador da Bela, sem precisar do console da Anthropic")
- Test: nenhum novo; suíte inteira verde.

- [ ] **Step 1: Escrever.** — [ ] **Step 2: Portões.** — [ ] **Step 3: Commit** — `git commit -m "docs: Bela simulator (phase 7) state and operations"`.
