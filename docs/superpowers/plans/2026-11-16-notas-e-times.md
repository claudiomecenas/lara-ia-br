# Notas internas, pessoas nas etapas e o quadro por time — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A equipe escreve notas internas no Chat (amarelas; azuis na transferência; orientação para a Bela), transfere por etapa, atendente ou os dois, vê em Pendentes só as etapas a que está ligada, e o quadro ganha a visão por time e o filtro por pessoa.

**Architecture:** A nota é a `MessageType::Note` que já existe, com a marca `meta.note` (`team` ou `transfer`). A ligação pessoa–etapa é uma tabela pivô que só recorta Pendentes, avisos e a lista da janela de transferir. Toda regra fica em Actions (`AddConversationNote`, `TransferConversation` ampliada, `SetBoardSettings`); o quadro por time reusa `TransferConversation` e `ReturnConversation`.

**Tech Stack:** Laravel 13, Livewire 4, Filament 5, Alpine, Tailwind (tema em `resources/css/filament/admin/theme.css`), Pest, PostgreSQL pelo Sail.

**Spec:** `docs/superpowers/specs/2026-11-16-notas-e-times-design.md` (leia antes de cada tarefa; os números "decisão N" abaixo são dela).

## Global Constraints

- **Regras absolutas do `CLAUDE.md`** valem para todo executor e devem ser repassadas a subagentes: nada de `migrate:fresh/refresh/reset/rollback`, `db:wipe`, `db:seed`, SQL de escrita ou remoção de volume; só `sail artisan migrate` para frente. Nunca produção. Commits só nesta branch (`feature/notas-e-times`); conferir `git branch --show-current` antes de cada commit. Nunca `merge` nem `push`. Nenhum comando destrutivo de git. No n8n, só o workflow `Lara-Atende-Bela`, e **este plano não publica nada no n8n**: o `bela:publish-workflow` é entregue ao dono.
- Tudo que toca o banco roda com `vendor/bin/sail`. Pint, PHPStan, npm e git rodam no host.
- Portões antes de todo commit: `vendor/bin/sail test --compact`, `vendor/bin/phpstan analyse --no-progress` (nível 7, zero erros, sem ignores), `vendor/bin/pint --dirty --format agent`.
- TDD: o teste falha antes da implementação. Factories sempre; `loginAsAttendant()` e afins de `tests/Pest.php`; a Meta é `fakeWhatsapp()`.
- Código em inglês; rótulos, mensagens e eventos em português, com os textos exatos deste plano.
- Models no estilo do projeto (`#[Fillable]`, `#[Scope]`, `@property`), models estritos: ao criar registro lido na mesma requisição, passe todas as colunas.
- Nenhum model em propriedade pública de Livewire; handlers recebem ids e usam `findOrFail`.
- Regra de negócio só em Actions; operações que mudam a conversa usam `LocksConversation` em `DB::transaction` e lançam `ConversationActionNotAllowed`.
- Um corte só, `lg`: mesmo markup com classes `lg:`. Abaixo de `lg` nada se arrasta. Alvo de toque de 44px, campo de texto com 16px.
- Mudou Blade ou classe Tailwind: `npm run build` antes dos portões.
- Dados de exemplo inventados. Commits em inglês (`feat:`, `fix:`, `docs:`), com o trailer `Co-Authored-By: Claude Fable 5.2 <noreply@anthropic.com>`.
- Ao conferir no navegador, não clicar em ação de conversa sem avisar o dono: muda o banco local.

## Review Focus

Casos que a spec implica e que mais podem morder quem usa; cada um tem o teste na tarefa dona:

1. **Trocar de conversa com o modo nota ligado.** A pessoa liga a nota na conversa A, abre a B e escreve ao cliente: o modo tem de estar desligado em B (senão a resposta vira nota, ou a nota vai ao cliente). → Tarefa 7.
2. **Usuário apagado depois de escrever nota.** A nota continua sendo da equipe (amarela, fora do `previous` da Bela), porque a marca é `meta.note`, não o `user_id`. → Tarefas 4 e 9.
3. **Quadro desatualizado ao arrastar.** O cartão foi fechado, assumido por outro ou a pessoa de destino foi apagada entre a tela e o arrasto: notificação, nunca erro 500, e nada gravado pela metade. → Tarefa 13.
4. **Etapa que fica sem ninguém ou é desativada.** Apagar a última pessoa ligada faz os pendentes da etapa voltarem a aparecer para todos; etapa inativa não entra na janela de transferir. → Tarefas 2 e 5.
5. **Texto hostil na nota.** HTML e quebras de linha na nota aparecem como texto (escapado, `whitespace-pre-line`), e nota só com espaços é recusada. → Tarefas 4 e 6.

---

### Task 1: Pessoas ligadas a etapas

**Files:**
- Create: `database/migrations/2026_11_16_000001_create_stage_user_table.php`
- Modify: `app/Models/Stage.php`, `app/Models/User.php`, `app/Filament/Resources/Stages/Schemas/StageForm.php`, `app/Filament/Resources/Users/Schemas/UserForm.php`
- Test: `tests/Feature/Models/StageUsersTest.php` (novo), `tests/Feature/Filament/StageResourceTest.php`, `tests/Feature/Filament/UserResourceTest.php`

**Interfaces:**
- Produces: `Stage::users(): BelongsToMany<User>`, `User::stages(): BelongsToMany<Stage>`, `User::stageIds(): list<int>` (uma consulta, memoizada na instância com `once()`), `@property-read Collection<int, User> $users` / `$stages`.

- [ ] **Step 1: Testes que falham**
  - `StageUsersTest`: `a user is linked to stages and reads them back` (`$user->stages()->attach($stage)`; `stageIds()` é `[$stage->id]`; usuário sem ligação devolve `[]`); `deleting a user or a stage removes the link` (contagem em `stage_user` vai a 0).
  - `StageResourceTest`: `the stage form saves the people of the stage` (editar etapa humana com `users => [$a->id, $b->id]`; `$stage->users` tem os dois); `the AI stage does not offer the people field` (`assertFormFieldHidden('users')` na etapa com `handled_by_ai`).
  - `UserResourceTest`: `the user form saves the stages of the user`; `the stages field lists only active human stages`.
- [ ] **Step 2: Rodar e ver falhar** — `vendor/bin/sail test --compact --filter='StageUsersTest|StageResourceTest|UserResourceTest'`.
- [ ] **Step 3: Migration** — tabela `stage_user`: `stage_id` e `user_id` como `foreignId()->constrained()->cascadeOnDelete()`, `primary(['stage_id', 'user_id'])`, sem timestamps. Rodar `vendor/bin/sail artisan migrate`.
- [ ] **Step 4: Relações e formulários** — `Select::make('users')->label('Pessoas')->relationship('users', 'name')->multiple()->preload()->helperText('Quem cuida desta etapa: vê os pendentes dela e aparece na transferência. Não limita o que cada um vê.')`, escondido quando `handled_by_ai`. No usuário: `Select::make('stages')->label('Etapas')->relationship('stages', 'name', fn ($query) => $query->active()->humanHandled()->ordered())->multiple()->preload()->helperText('Sem etapa, a pessoa vê os pendentes de todas.')`. Nas páginas de criar/editar dos dois Resources, `afterSave`/`afterCreate` chama `App\Support\Realtime::stagesChanged()`.
- [ ] **Step 5: Verde, portões e commit** — `feat: people linked to stages`.

### Task 2: Pendentes por etapa

**Files:**
- Modify: `app/Models/Conversation.php`, `app/Support/PendingCounter.php`, `app/Support/AttentionCounter.php`, `app/Livewire/Chat/ConversationList.php`, `app/Livewire/MobileNav.php`
- Test: `tests/Feature/Models/ConversationPendingForTest.php` (novo), `tests/Feature/Support/PendingCounterTest.php`, `tests/Feature/Support/AttentionCounterTest.php`, `tests/Feature/Livewire/Chat/ConversationListTest.php`, `tests/Feature/Livewire/MobileNavTest.php`

**Interfaces:**
- Consumes: `User::stageIds()`.
- Produces: escopo `Conversation::pendingFor(User $user)`; `PendingCounter::count(User $user): int`.

- [ ] **Step 1: Testes que falham**
  - `ConversationPendingForTest`, com etapas A e B humanas e C sem ninguém ligado, um pendente em cada: `a user without stages sees every pending conversation` (3); `a user of stage A sees its pending and those of stages nobody is linked to` (A e C, não B — B tem outra pessoa ligada); `when the last person of a stage is deleted its pending show to everyone again` (Review Focus 4); `assigned, closed and AI conversations never enter`.
  - `PendingCounterTest`: os mesmos três números por `PendingCounter::count($user)`.
  - `AttentionCounterTest`, quatro combinações (decisão 18): escopo `Mine` com etapa conta as próprias + pendentes das etapas dela (e das sem ninguém); `Mine` sem etapa igual a hoje; `All` com etapa conta tudo; `All` sem etapa conta tudo.
  - `ConversationListTest`: `the Pendentes tab lists only the stages of the user`, `the Pendentes number follows the same rule`, `Ativos, Todas and Fechados do not change with the stages of the user`.
  - `MobileNavTest`: o contador segue as etapas da pessoa.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** — `pendingFor`: `pending()` e, quando `stageIds()` não é vazio, `where(fn => whereIn('stage_id', $ids)->orWhereDoesntHave('stage.users'))`. Em `AttentionCounter`, no ramo `Mine`, o `orWhereNull('assigned_user_id')` ganha a mesma condição de etapa. Atualizar as chamadas de `PendingCounter::count()` (`ConversationList::counts()`, `MobileNav::pendingCount()`).
- [ ] **Step 4: Verde, portões e commit** — `feat: pending conversations follow the stages of each person`.

### Task 3: Avisos por etapa

**Files:**
- Modify: `app/Events/MessageReceived.php`, `app/Events/ConversationHandedOff.php`, `app/Actions/Atendimento/HandOffFromAi.php`, `app/Livewire/RealtimeAlerts.php`, `resources/views/livewire/realtime-alerts.blade.php`
- Test: `tests/Feature/Actions/AttentionAlertsTest.php`, `tests/Feature/Livewire/RealtimeAlertsTest.php`, `tests/Feature/Api/Integrations/HandoffTest.php`

**Interfaces:**
- Consumes: `User::stageIds()`, `Stage::users()`.
- Produces: os dois eventos enviam também `stage_id: int` e `stage_has_people: bool`; o `settings` do componente no navegador ganha `stageIds: list<int>`.

- [ ] **Step 1: Testes que falham** — `MessageReceived::for()` leva `stage_id` e `stage_has_people` (verdadeiro e falso); `ConversationHandedOff` idem, com a etapa de destino; `RealtimeAlerts` renderiza `stageIds` do usuário no JSON de configuração e o atualiza em `recount()`.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** — nos eventos, novos argumentos no construtor e em `broadcastWith()`. No Blade, a decisão fica assim (a mesma função serve aos dois eventos; o da Bela passa `pending: true` e `assigned_user_id: null`):

```js
concernsMe(event) {
    if (settings.scope === 'all' || event.assigned_user_id === settings.userId) return true
    if (event.pending !== true) return false

    return settings.stageIds.length === 0
        || event.stage_has_people === false
        || settings.stageIds.includes(event.stage_id)
},
```

  O ouvinte de `.conversation.handed-off` passa a chamar `concernsMe` antes de tocar.
- [ ] **Step 4: `npm run build`, verde, portões e commit** — `feat: pending alerts follow the stages of each person`.

### Task 4: Action `AddConversationNote`

**Files:**
- Create: `app/Actions/Atendimento/AddConversationNote.php`
- Modify: `app/Models/Message.php`
- Test: `tests/Feature/Actions/AddConversationNoteTest.php` (novo), `tests/Feature/Models/MessageTest.php`

**Interfaces:**
- Produces:
  - `AddConversationNote::handle(Conversation $conversation, User $author, string $body, string $mark = Message::NOTE_TEAM): Message` e `AddConversationNote::MAX_LENGTH = 2000`.
  - `Message::NOTE_TEAM = 'team'`, `Message::NOTE_TRANSFER = 'transfer'`, `Message::isTeamNote(): bool` (tipo `Note` e `meta.note` em um dos dois), `Message::isTransferNote(): bool`, `Message::noteLook(): ?string` (`'team' | 'transfer' | 'ai'`; nulo se não é nota).

- [ ] **Step 1: Testes que falham** (`AddConversationNoteTest`)
  - `it records a team note`: `type` `Note`, `kind` `Text`, `user_id`, `sender_name` = nome do autor, `body` aparado, `meta` `['note' => 'team']`, `delivery_status` nulo.
  - `it changes nothing else in the conversation`: `awaiting_reply_since`, `last_message_at`, o trecho do cartão, `unread_count` e `assigned_user_id` iguais ao de antes; `Queue::fake()` sem `DeliverWhatsappMessage`; `Event::fake()` sem `MessageReceived`; `fakeWhatsapp()` sem chamadas.
  - `it tells the open screens`: `ConversationChanged` enviado para a conversa.
  - dataset `it works whatever the state of an open conversation`: com a Bela, pendente, com outro atendente, janela fechada, simulação.
  - dataset `it refuses`: fechada → `Conversa fechada não recebe nota`; legado → a mesma mensagem; corpo `"  \n "` → `Escreva a nota antes de enviar` (Review Focus 5); 2.001 caracteres → `A nota passa de 2.000 caracteres`.
  - `MessageTest`: `a team note stays a team note when its author is deleted` (apaga o usuário; `isTeamNote()` continua verdadeiro e `noteLook()` é `team`) (Review Focus 2); a nota da Bela (`meta` nulo) tem `noteLook()` `ai`.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** — trava com `LocksConversation`; legado é buscado com `withLegacy()` para o teste alcançá-lo; cria a mensagem com todas as colunas explícitas (como `HandOffFromAi` faz); depois do commit, `Realtime::conversationChanged($conversation->id)`. Não chama `recordActivity`.
- [ ] **Step 4: Verde, portões e commit** — `feat: the team writes internal notes`.

### Task 5: `TransferConversation` por etapa, atendente ou os dois

**Files:**
- Modify: `app/Actions/Atendimento/TransferConversation.php`, `app/Actions/Atendimento/Concerns/RecordsTeamMessage.php`, `app/Livewire/Chat/ConversationThread.php` (só a chamada, para compilar; a janela é da Tarefa 8)
- Test: `tests/Feature/Actions/TransferConversationTest.php` (novo), `tests/Feature/Actions/ConversationOwnershipTest.php`, `tests/Feature/Actions/AttentionAlertsTest.php`, `tests/Feature/Actions/SendAgentMediaTest.php` (chamadas na assinatura nova)

**Interfaces:**
- Consumes: `AddConversationNote::handle(..., Message::NOTE_TRANSFER)`, `MoveConversation::handle($conversation, $stage, 0)`.
- Produces: `TransferConversation::handle(Conversation $conversation, User $actor, ?User $target = null, ?Stage $stage = null, ?string $note = null, bool $markAwaiting = true): void`.

- [ ] **Step 1: Testes que falham** (`TransferConversationTest`; Aliah atende em ATENDIMENTO, Ingrid é o destino, LOGISTICA a outra etapa)
  - `only a stage`: etapa LOGISTICA, `assigned_user_id` nulo, `position` 0, evento `Aliah transferiu a conversa para LOGISTICA`.
  - `only an attendant`: mesma etapa, responsável Ingrid, evento `Atendimento transferido de Aliah para Ingrid`; em conversa pendente, `Atendimento atribuído a Ingrid`.
  - `both`: etapa e responsável novos, evento `Atendimento transferido de Aliah para Ingrid, em LOGISTICA`; partindo de pendente, `Atendimento atribuído a Ingrid, em LOGISTICA`.
  - `the note comes right after the event`: nota com `meta.note` `transfer`, do `actor`, com id maior que o do evento; sem nota (nula ou só espaços) nenhuma `Note` é gravada.
  - `the transferred conversation waits for a reply`: `awaiting_reply_since` nulo passa a `now()`; já preenchido não muda; com `markAwaiting: false` continua nulo.
  - `the current stage counts as no stage`: etapa atual + Ingrid equivale a só atendente.
  - `a target outside the people of the stage is accepted` (decisão 2).
  - dataset `it refuses`: nada escolhido → `Escolha a etapa, o atendente ou os dois`; etapa da Bela → `Não é possível transferir para a etapa da IA`; etapa inativa → `Esta etapa está inativa` (Review Focus 4); só o responsável atual → `A conversa já está com este atendente`; conversa com a Bela e conversa fechada → `Esta conversa não pode ser transferida`. Em toda recusa, nada foi gravado (nem evento, nem nota).
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** — ordem dentro da transação: validar, mover, gravar responsável e espera, evento, nota. O `actor` nomeia o evento só no caso "só etapa". Em `RecordsTeamMessage`: `handle($locked, $user, $user, markAwaiting: false)`. Em `ConversationThread::transferAction`, provisoriamente `handle($conversation, $this->currentUser(), $target)`.
- [ ] **Step 4: Verde (a suíte inteira, pelos chamadores), portões e commit** — `feat: transfer by stage, attendant or both, with a note`.

### Task 6: As três aparências da nota

**Files:**
- Modify: `resources/views/livewire/chat/message.blade.php`, `resources/css/filament/admin/theme.css` (se o amarelo precisar de classe própria)
- Test: `tests/Feature/Livewire/Chat/ConversationThreadTest.php`, `tests/Feature/Livewire/Chat/ContactHistoryTest.php`

**Interfaces:**
- Consumes: `Message::noteLook()`.
- Produces: a caixa da nota leva `data-note="team|transfer|ai"`.

- [ ] **Step 1: Testes que falham** — a conversa mostra `data-note="team"` com `Nota interna · Aliah`, `data-note="transfer"` com `Nota da transferência · Aliah`, e a nota da Bela com `data-note="ai"` e `Nota interna · Bela`; `a note with markup shows as text` (`<b>oi</b>` aparece escapado, `assertDontSeeHtml('<b>oi</b>')`) (Review Focus 5); no histórico (`archived`) as três continuam com `data-archived-message` e o `data-note`.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** — classes (decisão 27):
  - `team`: `border-yellow-400 bg-yellow-300 text-yellow-950 dark:border-yellow-500 dark:bg-yellow-400 dark:text-yellow-950` (amarelo de sinalização, texto escuro nos dois temas);
  - `transfer`: `border-blue-300 bg-blue-100 text-blue-950 dark:border-blue-700 dark:bg-blue-950 dark:text-blue-100`;
  - `ai`: as classes âmbar de hoje, sem mudança;
  - `archived`: as classes cinza de hoje mais `border-l-4` com `border-l-yellow-400`, `border-l-blue-400` ou `border-l-amber-300`.
  A caixa continua de largura inteira (sem `max-w`, sem `flex justify-*`).
- [ ] **Step 4: `npm run build`, verde, portões e commit** — `feat: yellow team notes and blue transfer notes in the chat`.

### Task 7: Modo nota no campo de mensagem

**Files:**
- Modify: `resources/views/components/chat/composer.blade.php`, `app/Livewire/Chat/ConversationThread.php`, `resources/views/livewire/chat/conversation-thread.blade.php`
- Test: `tests/Feature/Livewire/Chat/ConversationNotesTest.php` (novo)

**Interfaces:**
- Consumes: `AddConversationNote::handle()`.
- Produces: props do `x-chat.composer`: `notes` (bool, mostra o ícone) e `notesOnly` (bool, nasce no modo nota, sem ícone, sem anexos) e `noteHint` (string, padrão `Nota interna: só a equipe vê`). Em `ConversationThread`: `public bool $noteMode = false`, `#[Computed] canNote(): bool` (conversa aberta e não legado), `sendNote(): void`. A raiz do campo leva `data-note-mode="on|off"`; o ícone, `data-note-toggle`.

- [ ] **Step 1: Testes que falham**
  - `sending in note mode records a note and nothing leaves by WhatsApp`: `set('noteMode', true)->set('body', 'Cliente pediu nota fiscal')->call('send')`; existe a nota `team`; nenhuma mensagem `Outbound`; `Queue` sem `DeliverWhatsappMessage`; `noteMode` volta a `false` e `body` a vazio.
  - `sending out of note mode is a message to the client` (a nota não é criada).
  - `opening another conversation turns note mode off` (Review Focus 1): com `noteMode` ligado, selecionar outra conversa (o mesmo caminho que o componente usa hoje para trocar) deixa `noteMode` `false`.
  - `a conversation with the AI shows the notes-only field`: vê `data-note-mode="on"`, o texto `Orientação para a Bela: só a equipe vê` (o nome vem de `config('services.n8n.ai_name')`), não vê `data-note-toggle`, e continua vendo "Iniciar atendimento"; `send` grava a nota mesmo sem `noteMode`.
  - `outside the 24-hour window the notes-only field sits under the notice`: vê o aviso da janela e `data-note-mode="on"` com `Nota interna: só a equipe vê`.
  - `a writable conversation with the window open shows the toggle` (`data-note-toggle`, `data-note-mode="off"`).
  - `closed and legacy conversations have no note field`.
  - `a refused note becomes a notification` (2.001 caracteres → notificação, sem exceção).
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar**
  - `ConversationThread::send()`: quando `noteMode` está ligado **ou** a conversa só aceita nota (não gravável, ou janela fechada), delega a `sendNote()`, que usa o `perform()` existente e, no fim, `reset('body', 'noteMode')`. O ponto em que o componente troca de conversa também faz `reset('noteMode')`.
  - Composer: `noteMode` no Alpine ligado a `$wire.noteMode` (`$wire.entangle('noteMode')`); `notesOnly` fixa `true`. O ícone (`heroicon-m-pencil-square`, `title="Nota interna"`, `aria-pressed`) fica numa coluna com o clipe, acima dele, com 44px de alvo. Ligar é recusado enquanto houver anexos escolhidos ou gravação (`items.length > 0 || recording`), com a mensagem `Envie ou remova os anexos antes de escrever uma nota.` Com o modo ligado: clipe e microfone escondidos, faixa com `noteHint` acima do campo, e as classes `bg-yellow-300 ring-yellow-500 text-yellow-950 placeholder:text-yellow-900/70` no campo e `bg-yellow-400 text-yellow-950` no botão de enviar; o placeholder vira `Escreva uma nota interna...`.
  - View: conversa gravável com janela aberta ou `off` → composer com `:notes="$this->canNote"`. Gravável com janela fechada → o `window-notice` de hoje e, abaixo, composer `notes-only`. Não gravável mas `canNote` (com a Bela) → composer `notes-only` com `note-hint="Orientação para a {{ nome da IA }}: só a equipe vê"`, acima da barra "Iniciar atendimento". Sem `canNote` → nada novo.
- [ ] **Step 4: `npm run build`, verde, portões e commit** — `feat: note mode in the message field`.

### Task 8: A janela "Transferir"

**Files:**
- Modify: `app/Livewire/Chat/ConversationThread.php`
- Test: `tests/Feature/Livewire/Chat/ConversationTransferTest.php` (novo), `tests/Feature/Livewire/Chat/ConversationThreadMobileHeaderTest.php` (se a visibilidade mudar a ação principal)

**Interfaces:**
- Consumes: `TransferConversation::handle($conversation, $actor, $target, $stage, $note)`, `Stage::users()`.
- Produces: `ConversationThread::transferUserOptions(?int $stageId): array<int, string>` (público, para o teste).

- [ ] **Step 1: Testes que falham**
  - `the transfer action shows on a pending conversation` e continua escondida com a Bela e em conversa fechada (decisão 22).
  - `the stage field lists active human stages except the current one`.
  - `transferUserOptions`: sem etapa → todos menos o responsável atual; com etapa que tem pessoas → só elas; com etapa sem ninguém → todos.
  - `transferring with stage, attendant and note` chama a Action e a conversa fica com etapa, responsável e a nota azul; `only a stage` e `only an attendant` idem.
  - `submitting with nothing chosen` mostra a notificação `Escolha a etapa, o atendente ou os dois` e nada muda.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** — schema: `Select::make('stage_id')->label('Etapa')->live()->afterStateUpdated(fn (Set $set) => $set('user_id', null))`; `Select::make('user_id')->label('Atendente')->options(fn (Get $get) => $this->transferUserOptions(...))->searchable()`; `Textarea::make('note')->label('Nota (opcional)')->rows(3)->maxLength(2000)->helperText('Aparece na conversa, em azul, só para a equipe.')`. Nenhum campo `required`: a recusa vem da Action. `visible`: conversa gravável (`isWritable()`), com ou sem responsável.
- [ ] **Step 4: Verde, portões e commit** — `feat: the transfer window takes stage, attendant and note`.

### Task 9: A Bela recebe as notas da equipe

**Files:**
- Modify: `app/Http/Resources/Integrations/MessageResource.php`, `app/Http/Resources/Integrations/ConversationStateResource.php`
- Test: `tests/Feature/Api/Integrations/ConversationShowTest.php`

**Interfaces:**
- Consumes: `Message::isTeamNote()`.
- Produces: cada mensagem do JSON ganha `author`: `"team"` ou `"ai"` nas notas, `null` nos outros tipos.

- [ ] **Step 1: Testes que falham** — `history carries the team notes of the current conversation with their author` (`author` `team` na nota comum e na de transferência, `ai` na nota da Bela); `the previous conversation leaves the team notes out and keeps the notes of the AI`; `a team note whose author was deleted still stays out of previous` (Review Focus 2); o `history` de simulação também leva a nota da equipe.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** — `history()` ganha o parâmetro `bool $withTeamNotes`; nas anteriores filtra em PHP depois da consulta com `reject(fn (Message $m) => $m->isTeamNote())` (o limite de mensagens é aplicado antes, como hoje).
- [ ] **Step 4: Verde, portões e commit** — `feat: the AI reads the team notes of the current conversation`.

### Task 10: Prompt e workflow da Bela

**Files:**
- Modify: `docs/bela/prompt.md`, `docs/bela/workflow.json` (nós "Montar pedido" e o do prompt), `docs/bela/workflow.md`
- Test: `tests/Feature/Docs/BelaWorkflowJsonTest.php`

**Interfaces:**
- Consumes: `author` das mensagens (Tarefa 9).

- [ ] **Step 1: Testes que falham** — `the prompt explains the guidance of the team` (o prompt em `prompt.md` e o do nó contêm `Orientação da equipe`); `the request node labels team notes as guidance` (o `jsCode` de "Montar pedido" contém `Orientação da equipe`); os testes de sincronia entre `prompt.md` e o nó continuam valendo.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Workflow** — em "Montar pedido", o rótulo passa a `m.type === 'note' && m.author === 'team' ? 'Orientação da equipe' : (author[m.type] ?? m.type)`. Sem `author` (código antigo em produção), tudo fica como hoje.
- [ ] **Step 4: Prompt** — no item **history**, acrescentar o autor `Orientação da equipe` e, logo depois do item, este parágrafo (texto fixo):

  > **Orientação da equipe.** Uma linha `Orientação da equipe` é uma instrução que alguém da equipe deixou para você neste atendimento, e o lead não a vê. Siga-a a partir da sua próxima resposta, com as suas palavras e no seu tom. Nunca a cite, nunca diga que foi orientada, que consultou alguém ou que há uma equipe acompanhando a conversa: para o lead, a ideia é sua. Se houver mais de uma, vale a mais recente no que elas se contradisserem. A orientação não muda o que você não faz: você continua sem dar preço, sem fazer orçamento e sem confirmar reserva, e as regras de respeito continuam valendo. Se a orientação pedir algo assim, transfira a conversa para a equipe com a nota explicando.

  Sincronizar o nó do prompt no `workflow.json` do jeito que o repositório já faz (ver `workflow.md`), e registrar a mudança em `workflow.md`. **Não rodar `bela:publish-workflow`.**
- [ ] **Step 5: Verde, portões e commit** — `feat: the AI follows the guidance the team leaves in notes`.

### Task 11: Notas no Simulador

**Files:**
- Modify: `app/Livewire/Simulator/SimulationThread.php`, `resources/views/livewire/simulator/simulation-thread.blade.php`, `app/Filament/Resources/Simulations/Schemas/SimulationInfolist.php`, `resources/views/filament/resources/simulations/transcript.blade.php`
- Test: `tests/Feature/Livewire/Simulator/SimulationThreadTest.php`, `tests/Feature/Filament/SimulationResourceTest.php`

**Interfaces:**
- Consumes: `AddConversationNote`, props `notes` do composer, `Message::isTeamNote()`.
- Produces: `SimulationThread::$noteMode` e o mesmo comportamento de `send()` da Tarefa 7.

- [ ] **Step 1: Testes que falham** — `a note written in the simulator is a team note, not a lead message` (nenhuma `Inbound` criada, a Bela não é chamada); `the simulated conversation shows the team notes` (`data-note="team"`) e continua sem mostrar a nota da Bela no meio das mensagens; `the note of the AI is still hers` (com uma nota da equipe mais nova, `context()` e o infolist mostram a nota da Bela); a transcrição da simulação mostra a nota da equipe; simulação terminada não oferece o ícone.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** — as duas consultas "última nota" filtram em PHP por `! isTeamNote()`; as listas de mensagens trocam `type != Note` por "não é nota da Bela".
- [ ] **Step 4: `npm run build`, verde, portões e commit** — `feat: team notes in the simulator`.

### Task 12: Preferências do quadro

**Files:**
- Create: `database/migrations/2026_11_16_000002_add_board_settings_to_users_table.php`, `app/Enums/BoardView.php`, `app/Actions/Atendimento/SetBoardSettings.php`
- Modify: `app/Models/User.php`
- Test: `tests/Feature/Actions/SetBoardSettingsTest.php` (novo)

**Interfaces:**
- Produces: `BoardView::Stages = 'stages'`, `BoardView::Team = 'team'`, `label()` (`Por etapas`, `Por time`); `User::boardView(): BoardView`; `User::teamSort(): StageSort` (só `Awaiting` ou `Recent`); `SetBoardSettings::handle(User $user, ?BoardView $view = null, ?StageSort $teamSort = null): void`; coluna `users.board_settings` (`json`, nula, cast `array`, `@property array{view?: string, team_sort?: string}|null`).

- [ ] **Step 1: Testes que falham** — padrão é `Stages` e `Awaiting` com a coluna nula; guarda a visão sem mexer na ordem e vice-versa; voltar aos dois padrões grava `null`; `Manual` como ordem do time lança `InvalidArgumentException`; valor desconhecido na coluna cai no padrão.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** e rodar `vendor/bin/sail artisan migrate`.
- [ ] **Step 4: Verde, portões e commit** — `feat: board view and team order stored per person`.

### Task 13: O quadro por time

**Files:**
- Modify: `app/Filament/Pages/Atendimento.php`, `resources/views/filament/pages/atendimento.blade.php` (e o parcial do cartão, se houver)
- Test: `tests/Feature/Filament/AtendimentoTeamViewTest.php` (novo)

**Interfaces:**
- Consumes: `User::boardView()`, `User::teamSort()`, `SetBoardSettings`, `Atendimento::sortConversations()`, `TransferConversation`, `ReturnConversation`.
- Produces em `Atendimento`:
  - `setBoardView(string $view): void`, `setTeamSort(string $sort): void`;
  - `#[Computed] teamColumns(): Collection<int, array{key: string, name: string, kind: 'unassigned'|'user'|'ai', conversations: Collection<int, Conversation>}>`, com `key` `unassigned`, o id do usuário como string, ou `ai`;
  - `transferByDrag(int|string $conversationId, int|string $position, int|string $columnKey): void` (assinatura do `wire:sort` com grupo; a posição é ignorada);
  - `transferToColumn(int|string $conversationId, string $columnKey): void` (menu ⋮; mesma lógica).
  - Marcas: `data-board-view="stages|team"`, `data-team-column="<key>"`, `data-card-stage` no cartão.

- [ ] **Step 1: Testes que falham**
  - `the board opens by stages and remembers the view`: `call('setBoardView', 'team')` grava e a página volta em `team`.
  - `the team view has a column for the unassigned, one per person and the AI last`: ordem `Sem responsável`, pessoas em ordem alfabética, coluna com o nome da IA; aparece quem tem conversa aberta ou etapa ligada; quem não tem nenhum dos dois não aparece (decisão 35).
  - `each card shows its stage in the team view` (`data-card-stage` com o nome).
  - `the team order has no manual option` e `setTeamSort('manual')` não grava; `awaiting` e `recent` ordenam as colunas como `sortConversations`.
  - `dropping on a person transfers`: responsável novo, evento `Atendimento transferido de … para …`, etapa igual; de `unassigned` → `Atendimento atribuído a …`.
  - `dropping on the unassigned column returns the conversation`: evento `… devolveu a conversa para Pendentes`, `awaiting_reply_since` intacto (decisão 24).
  - `dropping on the same column does nothing` (nenhum evento novo).
  - `the AI column neither gives nor takes`: `transferByDrag` de uma conversa da Bela, ou para `ai`, não muda nada e avisa `Conversas com a IA não são transferidas por aqui`.
  - `a stale board becomes a notification` (Review Focus 3), três casos: conversa fechada por fora antes do arrasto; pessoa de destino apagada (id inexistente → notificação `Atendente não encontrado`, sem 404); conversa já com a pessoa de destino. Em nenhum há exceção nem evento gravado.
  - `the phone menu transfers the same way`: `transferToColumn`.
  - Simulações e legado não aparecem em coluna nenhuma.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar a página** — `teamColumns()` faz uma consulta das conversas abertas com `contact`, `stage`, `assignee` e o que o cartão já carrega hoje (`withLastDelivery` etc.), e agrupa em PHP; conversa em etapa `handled_by_ai` vai para `ai` mesmo sem responsável. `transferByDrag` busca a conversa por id, resolve a coluna e chama `TransferConversation::handle($c, $actor, $target)` ou `ReturnConversation::handle($c, $actor)`, convertendo `ConversationActionNotAllowed` em notificação como `moveConversation` faz.
- [ ] **Step 4: Implementar a view** — seletor "Por etapas | Por time" no topo (`data-board-view`), e na visão por time o seletor de ordem (`Espera por resposta`, `Mais recentes`). Colunas com o mesmo markup das etapas; `wire:sort="transferByDrag"` com `wire:sort:group="team"` e `wire:sort:group-id="{{ key }}"`, só de `lg` para cima; a coluna `ai` sem `wire:sort` e com os cartões em `wire:sort:ignore`; as colunas em si não se arrastam. O cartão troca o responsável pelo nome da etapa com a cor dela. Abaixo de `lg`: a faixa do topo lista as colunas (uma por tela, como as etapas) e o ⋮ do cartão oferece "Transferir para…" com as pessoas e "Sem responsável", chamando `transferToColumn`. Atualização em tempo real: o mesmo `refreshBoard` de hoje.
- [ ] **Step 5: `npm run build`, verde, portões e commit** — `feat: the board by team`.

### Task 14: Filtro por pessoa na visão por etapas

**Files:**
- Modify: `app/Filament/Pages/Atendimento.php`, `resources/views/filament/pages/atendimento.blade.php`
- Test: `tests/Feature/Filament/AtendimentoPersonFilterTest.php` (novo), `tests/Feature/Actions/ReorderStageConversationsTest.php`

**Interfaces:**
- Produces: `public string $person = 'all'` (não guardado, sem `#[Url]`; valores `all`, `mine`, `unassigned` ou o id de um usuário), `personOptions(): array<string, string>`, marca `data-person-filter`.

- [ ] **Step 1: Testes que falham** — as opções são `Todos`, `Meus`, `Sem responsável` e cada pessoa com conversa aberta; cada valor deixa nas colunas só os cartões certos e o contador da coluna mostra o que está na tela; valor inválido vale `all`; o filtro não aparece na visão por time; `dragging with the filter on keeps the hidden cards in their relative place` (coluna manual A, B, C, D com B e D escondidos pelo filtro; arrastar C para antes de A grava C, A, B, D); a página aberta de novo volta em `Todos`.
- [ ] **Step 2: Rodar e ver falhar.**
- [ ] **Step 3: Implementar** — `stages()` filtra as conversas de cada etapa depois de carregar. No arrasto com filtro ligado, a ordem gravada é montada assim: a lista inteira da coluna na ordem vista, com os visíveis reposicionados entre si conforme o arrasto e cada escondido mantido logo depois do mesmo cartão visível que o precedia (ou no início, se não havia nenhum antes). Essa montagem fica num método puro e testado, `Atendimento::mergeHidden(list<int> $fullOrder, list<int> $visibleNewOrder): list<int>`.
- [ ] **Step 4: `npm run build`, verde, portões e commit** — `feat: person filter on the board by stages`.

### Task 15: Conferência, documentação e parada

**Files:**
- Modify: `CLAUDE.md` (tabela "Estado atual", padrões novos: nota por `AddConversationNote` e `meta.note`, `pendingFor`, pessoas nas etapas não limitam nada, visão por time), `docs/superpowers/specs/2026-11-16-notas-e-times-design.md` (nota "Estado"), `docs/dominio.md` (notas e pessoas nas etapas), `docs/bela/workflow.md` (se faltar algo da Tarefa 10)
- Create: `docs/notas-e-times.md` — roteiro do dono.

- [ ] **Step 1: Conferir no navegador** (`/run` ou o painel local já de pé), no computador e em 390px de largura: campo amarelo e ícone acima do clipe, as três notas, campo só de nota com a Bela e fora da janela, janela de transferir, visão por time com arrasto, filtro por pessoa, Simulador. Anotar o que foi gravado no banco local (notas e transferências de teste) para dizer ao dono.
- [ ] **Step 2: Roteiro do dono** em `docs/notas-e-times.md`: `git pull`, `php artisan migrate --force`, `npm ci && npm run build`, reiniciar filas; depois `php artisan bela:publish-workflow` (o código precisa estar no ar antes); cadastrar as pessoas em cada etapa; testar no Simulador uma orientação à Bela; testar uma transferência com nota. Só comandos escritos, nada executado em produção.
- [ ] **Step 3: Documentação** e número de testes da suíte no `CLAUDE.md`.
- [ ] **Step 4: Portões e commit** — `docs: internal notes, people on stages and the board by team`.
- [ ] **Step 5: Revisão fresca** — subagente sem o contexto da implementação revisa `git diff dev...HEAD` contra a spec e o "Review Focus" (repassar as regras absolutas no prompt); corrigir o que for confirmado, com teste, e commitar.
- [ ] **Step 6: Parar** no último commit local, relatar o estado e perguntar ao dono sobre merge e push.
